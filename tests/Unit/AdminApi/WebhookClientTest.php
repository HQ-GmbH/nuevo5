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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Webhook\WebhookClient;
use Nuevo5\AdminApi\Webhook\WebhookTarget;
use Nuevo5\Components\Http\PublicAddress;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Sending to a receiver on this computer, never to a foreign one.
 */
class WebhookClientTest extends TestCase
{
    /**
     * A name nobody can resolve: a request only arrives if the connection goes to the checked address.
     */
    private const HOST = 'receiver.invalid';

    private static ?Process $server = null;

    private static int $port;

    private static string $requests;

    public static function setUpBeforeClass(): void
    {
        self::$requests = (string) tempnam(sys_get_temp_dir(), 'n5_webhook_');
        self::startServer();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop(1);
        self::$server = null;
        unlink(self::$requests);
    }

    protected function setUp(): void
    {
        // Another program may have ended the server, or it has ended itself
        if (!self::answers(1.0)) {
            self::startServer();
        }
        file_put_contents(self::$requests, '');
    }

    public function testAMessageArrivesSigned(): void
    {
        $secrets = [WebhookSignature::newSecret(), WebhookSignature::newSecret()];
        $body = '{"id":"msg_1","fields":["Größe"]}';
        $result = $this->client()->send($this->url('/ok?key=1'), 'msg_1', $body, $secrets);
        static::assertSame([200, null], [$result->status, $result->error]);

        [$request] = $this->requests();
        static::assertSame(['POST', '/ok', $body], [$request['method'], $request['path'], $request['body']]);
        $headers = $request['headers'];
        static::assertSame('application/json', $headers['content-type']);
        static::assertSame('nuevo5-webhooks', $headers['user-agent']);
        static::assertSame(self::HOST . ':' . self::$port, $headers['host']);
        static::assertSame('msg_1', $headers['webhook-id']);
        static::assertEqualsWithDelta(time(), (int) $headers['webhook-timestamp'], 5);
        foreach ($secrets as $secret) {
            static::assertTrue(WebhookSignature::isValid('msg_1', $headers['webhook-timestamp'], $body, $headers['webhook-signature'], $secret));
        }
        static::assertSame([], array_diff(array_keys($headers), ['host', 'user-agent', 'accept', 'content-type', 'content-length', 'webhook-id', 'webhook-timestamp', 'webhook-signature']), 'nothing about the shop');
    }

    public function testAnswers(): void
    {
        foreach ([204 => [null, false, false], 400 => ['status', false, false], 404 => ['status', false, false], 410 => ['status', false, true], 429 => ['status', true, false], 503 => ['status', true, false]] as $status => $expected) {
            $result = $this->client()->send($this->url('/status/' . $status), 'msg_1', '{}', [WebhookSignature::newSecret()]);
            static::assertSame([$status, ...$expected], [$result->status, $result->error, $result->isAway(), $result->isGone()]);
        }
        static::assertNull($this->client()->send($this->url('/long'), 'msg_1', '{}', [WebhookSignature::newSecret()])->error, 'the rest of a long answer is not read');
    }

    public function testRedirectsAreNotFollowed(): void
    {
        $result = $this->client()->send($this->url('/redirect'), 'msg_1', '{}', [WebhookSignature::newSecret()]);
        static::assertSame([307, 'redirect'], [$result->status, $result->error]);
        static::assertSame(['/redirect'], array_column($this->requests(), 'path'));
    }

    public function testAHangingReceiverEndsInTime(): void
    {
        $started = microtime(true);
        $result = $this->client(seconds: 1)->send($this->url('/hangs'), 'msg_1', '{}', [WebhookSignature::newSecret()]);
        static::assertSame([null, 'timeout', true], [$result->status, $result->error, $result->isAway()]);
        static::assertLessThan(3, microtime(true) - $started);
    }

    public function testAServerThatIsAway(): void
    {
        $client = new WebhookClient(new WebhookTarget(new PublicAddress(static fn (): array => ['127.0.0.1']), [self::HOST . ':1']));
        $result = $client->send('http://' . self::HOST . ':1/', 'msg_1', '{}', [WebhookSignature::newSecret()]);
        static::assertSame([null, 'connection', true], [$result->status, $result->error, $result->isAway()]);
        $result = $this->client()->send(str_replace('http:', 'https:', $this->url('/ok')), 'msg_1', '{}', [WebhookSignature::newSecret()]);
        static::assertSame('tls', $result->error, 'the receiver does not speak TLS');
    }

    /**
     * The name was fine when the webhook was saved and leads into the own network later.
     */
    public function testTheAddressIsCheckedAgainWithEveryMessage(): void
    {
        $answers = [['93.184.216.34'], ['127.0.0.1']];
        $target = new WebhookTarget(new PublicAddress(static function () use (&$answers): array {
            return array_shift($answers) ?? [];
        }));
        $url = 'https://' . self::HOST . ':' . self::$port . '/ok';
        static::assertSame(['ip' => '93.184.216.34', 'port' => self::$port], $target->check($url));
        $result = (new WebhookClient($target))->send($url, 'msg_1', '{}', [WebhookSignature::newSecret()]);
        static::assertSame([null, 'host'], [$result->status, $result->error]);
        static::assertSame([], $this->requests());
    }

    /**
     * The name answers differently right after the check. It is not asked again: the message goes to the checked address.
     */
    public function testTheConnectionGoesToTheCheckedAddress(): void
    {
        $asked = 0;
        $client = new WebhookClient(new WebhookTarget(new PublicAddress(static function () use (&$asked): array {
            return ++$asked === 1 ? ['127.0.0.1'] : ['127.0.0.99'];
        }), [self::HOST . ':' . self::$port]));
        static::assertNull($client->send($this->url('/ok'), 'msg_1', '{}', [WebhookSignature::newSecret()])->error);
        static::assertSame(1, $asked);
        static::assertCount(1, $this->requests());
    }

    /**
     * The system chooses a free port. Another program can take it before the server does, then the next one is tried.
     */
    private static function startServer(): void
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            self::$server?->stop(0);
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            static::assertIsResource($socket);
            self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
            fclose($socket);
            self::$server = new Process([\PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/_files/webhook-receiver.php'], null, ['N5_REQUESTS' => self::$requests, 'PHP_CLI_SERVER_WORKERS' => '3']);
            self::$server->disableOutput();
            self::$server->start();
            if (self::answers(10.0)) {
                return;
            }
        }
        static::markTestSkipped('No local server.');
    }

    /**
     * Whether this very server answers, not another one on the same port: it notes the request in the file of this test.
     */
    private static function answers(float $seconds): bool
    {
        $path = '/ready/' . bin2hex(random_bytes(8));
        $end = microtime(true) + $seconds;
        while (self::$server?->isRunning() && microtime(true) < $end) {
            $context = stream_context_create(['http' => ['timeout' => 1.0, 'ignore_errors' => true]]);
            if (@file_get_contents('http://127.0.0.1:' . self::$port . $path, false, $context) !== false) {
                return str_contains((string) file_get_contents(self::$requests), json_encode($path, \JSON_THROW_ON_ERROR));
            }
            usleep(50000);
        }

        return false;
    }

    private function client(int $seconds = WebhookClient::TOTAL_SECONDS): WebhookClient
    {
        return new WebhookClient(new WebhookTarget(new PublicAddress(static fn (): array => ['127.0.0.1']), [self::HOST . ':' . self::$port]), $seconds);
    }

    private function url(string $path): string
    {
        return 'http://' . self::HOST . ':' . self::$port . $path;
    }

    /**
     * @return list<array{method: string, path: string, headers: array<string, string>, body: string}>
     */
    private function requests(): array
    {
        return array_map(static function (string $line): array {
            /** @var array{method: string, path: string, headers: array<string, string>, body: string} $request */
            $request = json_decode($line, true, 16, \JSON_THROW_ON_ERROR);

            return $request;
        }, file(self::$requests, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: []);
    }
}
