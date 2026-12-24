<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Nuevo5\PluginSdk\Internal;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\Components\Security\InstallationSecret;
use Nuevo5\PluginSdk\Webhook\IncomingMessage;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;
use Nuevo5\PluginSdk\Webhook\IncomingVerifier;
use Nuevo5\PluginSdk\Webhook\IncomingWebhook;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Stands in front of routes with {@see IncomingWebhook}: size, brake, signature, time, and every message only once.
 *
 * Why a request is refused is not part of the answer (401), so that nobody can feel their way forward. Addresses are only
 * kept as a hash with a secret salt, for an hour at most plus the time until the next clean-up.
 */
final class IncomingWebhookGuard
{
    /**
     * Wrong signatures per minute and address
     */
    private const MAX_REJECTED = 20;

    /**
     * After this time a message in process counts as abandoned, because PHP ended.
     */
    private const ABANDONED_SECONDS = 300;

    private const KEEP_MESSAGES = '-1 day';

    private const KEEP_REJECTED = '-1 hour';

    private const SALT = 'webhook-in-address';

    private const FORMAT = 'Y-m-d H:i:s';

    /**
     * @param ContainerInterface $container the verifiers of plugins are public services
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly IncomingSecrets $secrets,
        private readonly InstallationSecret $installationSecret,
        private readonly LoggerInterface $logger,
        private readonly ContainerInterface $container,
    ) {
    }

    /**
     * The attribute of the method, null without one.
     */
    public static function attribute(object|string $controller, string $method): ?IncomingWebhook
    {
        $attributes = method_exists($controller, $method) ? (new ReflectionMethod($controller, $method))->getAttributes(IncomingWebhook::class) : [];

        return $attributes !== [] ? $attributes[0]->newInstance() : null;
    }

    /**
     * @param string              $plugin name of the plugin, empty for a route of the core
     * @param Closure(): Response $call   the controller
     */
    public function handle(IncomingWebhook $webhook, Request $request, string $plugin, string $route, Closure $call): Response
    {
        self::assertSize($request, $webhook->maxBytes);
        $source = mb_substr($plugin !== '' ? $plugin : 'core', 0, 99);
        $address = $this->addressHash($request);
        if ($this->rejected($source, $address) >= self::MAX_REJECTED) {
            throw new ProblemException(429, 'Too Many Requests', null, 'about:blank', ['Retry-After' => '60']);
        }
        $message = $webhook->verifier !== null ? $this->ask($webhook->verifier, $request) : $this->verify($webhook, $request);
        if ($message === null || $message->id === '') {
            $this->reject($source, $address);
            throw ProblemException::unauthorized();
        }
        if (abs(time() - $message->time->getTimestamp()) > $webhook->toleranceSeconds) {
            throw ProblemException::unauthorized();
        }

        $hash = hash('sha256', $route . "\n" . $message->id);
        $claim = $this->claim($source, $hash);
        if ($claim === null) {
            return ResponseFactory::json(['duplicate' => true]);
        }
        $this->logger->info('Incoming webhook accepted.', ['plugin' => $plugin, 'route' => $route, 'message' => mb_substr(mb_scrub($message->id, 'UTF-8'), 0, 100)]);
        try {
            $response = $call();
        } catch (Throwable $exception) {
            $this->release($source, $hash, $claim);
            throw $exception;
        }
        if ($response->getStatusCode() >= 400) {
            $this->release($source, $hash, $claim);
        } else {
            $this->connection->executeStatement("UPDATE s_nuevo5_webhook_received SET state = 'done' WHERE source = ? AND message_hash = ? AND hits = ?", [$source, $hash, $claim]);
        }

        return $response;
    }

    /**
     * @return int number of deleted entries
     */
    public function cleanUp(DateTimeImmutable $now): int
    {
        return $this->cleanUpRejected($now) + (int) $this->connection->executeStatement('DELETE FROM s_nuevo5_webhook_received WHERE received_at < ?', [$now->modify(self::KEEP_MESSAGES)->format(self::FORMAT)]);
    }

    /**
     * Reads at most one byte too much, whatever the header says.
     */
    private static function assertSize(Request $request, int $maxBytes): void
    {
        $tooLarge = (int) $request->headers->get('Content-Length', '0') > $maxBytes;
        if (!$tooLarge) {
            $stream = $request->getContent(true);
            $tooLarge = \strlen((string) stream_get_contents($stream, $maxBytes + 1)) > $maxBytes;
        }
        if ($tooLarge) {
            throw new ProblemException(413, 'Content Too Large');
        }
    }

    private function verify(IncomingWebhook $webhook, Request $request): ?IncomingMessage
    {
        $id = (string) $request->headers->get(WebhookSignature::HEADER_ID, '');
        $time = (string) $request->headers->get(WebhookSignature::HEADER_TIME, '');
        $signature = (string) $request->headers->get(WebhookSignature::HEADER_SIGNATURE, '');
        if (preg_match('/^[\x21-\x7e]{1,200}$/D', $id) !== 1 || preg_match('/^[0-9]{1,12}$/D', $time) !== 1
            || !WebhookSignature::isValid($id, $time, $request->getContent(), $signature, $this->secrets->get($webhook->secret))) {
            return null;
        }

        return new IncomingMessage($id, new DateTimeImmutable('@' . $time));
    }

    private function ask(string $verifier, Request $request): ?IncomingMessage
    {
        $service = $this->container->get($verifier, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        if (!$service instanceof IncomingVerifier) {
            throw new RuntimeException(\sprintf('The verifier "%s" of an incoming webhook must be a public service with the interface IncomingVerifier.', $verifier));
        }

        return $service->verify($request);
    }

    /**
     * Notes that this request processes the message; the primary key decides between requests at the same time.
     *
     * @return int|null number of the claim, null if the message was processed already
     */
    private function claim(string $source, string $hash): ?int
    {
        $now = new DateTimeImmutable();
        $time = $now->format(self::FORMAT);
        if ($this->connection->executeStatement("INSERT IGNORE INTO s_nuevo5_webhook_received (source, message_hash, state, hits, received_at) VALUES (?, ?, 'open', 1, ?)", [$source, $hash, $time]) > 0) {
            return 1;
        }
        $row = $this->connection->fetchAssociative('SELECT state, hits, received_at FROM s_nuevo5_webhook_received WHERE source = ? AND message_hash = ?', [$source, $hash]);
        if ($row !== false && $row['state'] === 'done') {
            return null;
        }
        if ($row !== false && $row['received_at'] <= $now->modify('-' . self::ABANDONED_SECONDS . ' seconds')->format(self::FORMAT)
            && $this->connection->executeStatement(
                "UPDATE s_nuevo5_webhook_received SET hits = hits + 1, received_at = ? WHERE source = ? AND message_hash = ? AND state = 'open' AND hits = ?",
                [$time, $source, $hash, (int) $row['hits']]
            ) > 0) {
            return (int) $row['hits'] + 1;
        }

        throw new ProblemException(409, 'Conflict', 'This message is being processed.', 'about:blank', ['Retry-After' => '60'], null, ['code' => 'busy']);
    }

    /**
     * The message may come again, for example after an error of the plugin.
     */
    private function release(string $source, string $hash, int $claim): void
    {
        $this->connection->executeStatement("DELETE FROM s_nuevo5_webhook_received WHERE source = ? AND message_hash = ? AND state = 'open' AND hits = ?", [$source, $hash, $claim]);
    }

    private function rejected(string $source, string $address): int
    {
        return (int) $this->connection->fetchOne('SELECT hits FROM s_nuevo5_webhook_received WHERE source = ? AND message_hash = ?', ['!' . $source, $address]);
    }

    private function reject(string $source, string $address): void
    {
        $now = new DateTimeImmutable();
        $changed = $this->connection->executeStatement(
            "INSERT INTO s_nuevo5_webhook_received (source, message_hash, state, hits, received_at) VALUES (?, ?, 'rejected', 1, ?) ON DUPLICATE KEY UPDATE hits = hits + 1",
            ['!' . $source, $address, $now->format(self::FORMAT)]
        );
        if ($changed === 1) {
            $this->cleanUpRejected($now);
        }
    }

    private function cleanUpRejected(DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement("DELETE FROM s_nuevo5_webhook_received WHERE state = 'rejected' AND received_at < ? LIMIT 1000", [$now->modify(self::KEEP_REJECTED)->format(self::FORMAT)]);
    }

    /**
     * Address and minute. With IPv6 the first 64 bits count, one connection has all addresses of such a network. A server
     * that listens to both kinds may write IPv4 as ::ffff:a.b.c.d: then the IPv4 address counts, otherwise all senders
     * would share one brake.
     */
    private function addressHash(Request $request): string
    {
        $packed = @inet_pton((string) $request->getClientIp());
        $address = match (true) {
            $packed === false => '',
            str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff") => substr($packed, 12),
            \strlen($packed) === 16 => substr($packed, 0, 8),
            default => $packed,
        };

        return hash_hmac('sha256', $address . '|' . intdiv(time(), 60), $this->installationSecret->get(self::SALT));
    }
}
