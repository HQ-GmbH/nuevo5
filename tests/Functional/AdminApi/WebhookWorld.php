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

namespace Shopware\Tests\Functional\AdminApi;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Webhook\WebhookClient;
use Nuevo5\AdminApi\Webhook\WebhookDeliveries;
use Nuevo5\AdminApi\Webhook\WebhookOutbox;
use Nuevo5\AdminApi\Webhook\WebhookResult;
use Nuevo5\AdminApi\Webhook\WebhookRuns;
use Nuevo5\AdminApi\Webhook\Webhooks;
use Nuevo5\AdminApi\Webhook\WebhookSender;
use Nuevo5\AdminApi\Webhook\WebhookSettings;
use Nuevo5\AdminApi\Webhook\WebhookTarget;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\Components\Http\PublicAddress;
use Psr\Log\AbstractLogger;
use Shopware\Components\DependencyInjection\Container;
use Stringable;

/**
 * Sends the webhooks of the database with a clock that is set by hand to a receiver that only exists in this class.
 */
final class WebhookWorld
{
    public DateTimeImmutable $now;

    /**
     * Messages the receiver has got: id, decoded body, secrets
     *
     * @var list<array{id: string, body: array<string, mixed>, text: string, secrets: list<string>}>
     */
    public array $received = [];

    /**
     * What the receiver answers
     *
     * @var Closure(): WebhookResult
     */
    public Closure $answer;

    /**
     * @var list<string>
     */
    public array $log = [];

    public readonly WebhookDeliveries $deliveries;

    public readonly Webhooks $webhooks;

    public readonly WebhookSender $sender;

    public readonly WebhookRuns $runs;

    public function __construct(private readonly Container $container, private readonly Connection $connection)
    {
        $this->now = new DateTimeImmutable();
        $this->answer = static fn (): WebhookResult => WebhookResult::ofStatus(204, 5);
        $target = new WebhookTarget(new PublicAddress());
        $this->deliveries = new WebhookDeliveries($connection);
        $this->webhooks = new Webhooks($connection, $target, $this->deliveries, $container->get(WebhookOutbox::class), $container->get(SettingSecrets::class));
        $client = new class($target, $this) extends WebhookClient {
            public function __construct(WebhookTarget $target, private readonly WebhookWorld $world)
            {
                parent::__construct($target);
            }

            public function send(string $url, string $id, string $body, array $secrets): WebhookResult
            {
                $this->world->received[] = ['id' => $id, 'body' => (array) json_decode($body, true, 16, \JSON_THROW_ON_ERROR), 'text' => $body, 'secrets' => $secrets];

                return ($this->world->answer)();
            }
        };
        $logger = new class($this) extends AbstractLogger {
            public function __construct(private readonly WebhookWorld $world)
            {
            }

            /**
             * @param array<mixed> $context
             */
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->world->log[] = $message . ' ' . json_encode($context);
            }
        };
        $this->sender = new WebhookSender($this->webhooks, $this->deliveries, $client, $logger, fn (): DateTimeImmutable => $this->now);
        $this->runs = new WebhookRuns($connection, $this->settings(), $this->webhooks, $this->sender);
    }

    /**
     * The following tests must find a shop without webhooks, whatever this one has read into the memory.
     */
    public static function forget(Container $container): void
    {
        $container->get('shopware.cache_manager')->clearConfigCache();
        $container->get('config')->offsetSet(WebhookSettings::SETTING, false);
        $container->get(WebhookOutbox::class)->reset();
    }

    /**
     * @param array{enabled?: mixed} $config of config.php
     */
    public function settings(array $config = []): WebhookSettings
    {
        return new WebhookSettings($this->container->get('config_writer'), $this->container->get('shopware.cache_manager'), $config);
    }

    public function switchOn(): void
    {
        $this->container->get('config_writer')->save(WebhookSettings::SETTING, true);
        $this->container->get(WebhookOutbox::class)->reset();
    }

    /**
     * @param list<string>         $events
     * @param array<string, mixed> $values other columns
     */
    public function addWebhook(array $events = ['article.updated'], array $values = []): int
    {
        $this->connection->insert('s_nuevo5_webhook', [
            'name' => 'ERP', 'url' => 'https://192.0.2.1/hook', 'events' => json_encode($events, \JSON_THROW_ON_ERROR), 'secret' => 'whsec_' . base64_encode(str_repeat('s', 32)),
            'created_at' => date('Y-m-d H:i:s'), 'changed_at' => date('Y-m-d H:i:s'),
        ]);
        $id = (int) $this->connection->lastInsertId();
        if ($values !== []) {
            $this->connection->executeStatement('UPDATE s_nuevo5_webhook SET ' . implode(' = ?, ', array_keys($values)) . ' = ? WHERE id = ?', [...array_values($values), $id]);
        }
        $this->container->get(WebhookOutbox::class)->reset();

        return $id;
    }

    /**
     * One waiting change for each record, as saved one by one.
     *
     * @param list<int>            $ids
     * @param array<string, mixed> $data   other parts of "data"
     * @param array<string, mixed> $origin
     */
    public function addChanges(int $webhook, array $ids, array $data = [], array $origin = ['kind' => 'console'], string $type = 'article.updated'): void
    {
        $time = $this->now->format('Y-m-d H:i:s');
        foreach (array_chunk($ids, 500) as $chunk) {
            $values = [];
            foreach ($chunk as $id) {
                $payload = ['time' => $this->now->format(\DATE_ATOM), 'data' => $data + ['entity' => explode('.', $type)[0], 'ids' => [$id], 'fields' => ['name']], 'origin' => $origin];
                array_push($values, $type, json_encode($payload), $time);
            }
            $last = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM s_nuevo5_webhook_event');
            $this->connection->executeStatement('INSERT INTO s_nuevo5_webhook_event (type, payload, created_at) VALUES ' . implode(', ', array_fill(0, \count($chunk), '(?, ?, ?)')), $values);
            $this->connection->executeStatement(
                "INSERT INTO s_nuevo5_webhook_delivery (webhook_id, event_id, status, next_attempt_at, created_at) SELECT ?, id, 'open', ?, ? FROM s_nuevo5_webhook_event WHERE id > ? ORDER BY id",
                [$webhook, $time, $time, $last]
            );
        }
    }

    /**
     * Sets the clock behind the changes the shop has noted with the real time.
     */
    public function catchUp(): void
    {
        $this->now = new DateTimeImmutable('+1 minute');
    }

    public function sendAll(int $webhook): int
    {
        for ($count = 0; $this->sender->sendNext($webhook); ++$count) {
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    public function webhook(int $id): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_nuevo5_webhook WHERE id = ?', [$id]) ?: [];
    }

    /**
     * @return array<string, int> number of entries by status
     */
    public function statuses(int $webhook): array
    {
        return array_map(intval(...), $this->connection->fetchAllKeyValue('SELECT status, COUNT(*) FROM s_nuevo5_webhook_delivery WHERE webhook_id = ? GROUP BY status ORDER BY status', [$webhook]));
    }
}
