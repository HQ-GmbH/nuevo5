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

namespace Nuevo5\AdminApi\Webhook;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Nuevo5\PluginSdk\Event\ChangeOriginInfo;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Event\StatusChange;
use Nuevo5\PluginSdk\Internal\CancelledOrders;
use Nuevo5\PluginSdk\Internal\ChangeSet;
use Nuevo5\PluginSdk\Internal\ChangeSink;
use Psr\Log\LoggerInterface;
use Shopware_Components_Config;
use Throwable;

/**
 * Notes saved changes for the webhooks, in the transaction that saves them: a rollback takes the note with it, and
 * nothing is lost if PHP ends right after the commit. {@see WebhookSender} sends them later in the background.
 *
 * A note holds ids, names of fields, numbers of statuses and the kind of origin, never values, names or other data of
 * persons.
 */
final class WebhookOutbox implements ChangeSink
{
    /**
     * Commands and background workers run for long: look again for changed webhooks after this time.
     */
    private const REREAD_SECONDS = 30;

    /**
     * Webhooks in use, null before the first look
     *
     * @var list<array{id: int, events: array<string, int>, ignoredToken: int|null}>|null
     */
    private ?array $webhooks = null;

    private int $readAt = 0;

    /**
     * @param Closure(): Shopware_Components_Config $config   cached, so that shops without webhooks need no query
     * @param Closure(): WebhookSettings            $settings
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $config,
        private readonly Closure $settings,
        private readonly CancelledOrders $cancelledOrders,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isActive(): bool
    {
        return $this->webhooks() !== [];
    }

    /**
     * After a change of the webhooks or their switch in this request.
     */
    public function reset(): void
    {
        $this->webhooks = [];
        $this->readAt = 0;
    }

    public function write(ChangeSet $changes): void
    {
        try {
            $webhooks = $this->webhooks();
            if ($webhooks === []) {
                return;
            }
            $this->cancelledOrders->removeFrom($changes);
            foreach ($changes->changes(new DateTimeImmutable()) as $change) {
                $type = WebhookTypes::of($change->entity, $change->type);
                $receivers = [];
                foreach ($webhooks as $webhook) {
                    if (isset($webhook['events'][$type]) && ($webhook['ignoredToken'] === null || $webhook['ignoredToken'] !== $change->origin->tokenId)) {
                        $receivers[] = $webhook['id'];
                    }
                }
                if ($receivers !== []) {
                    $this->store($type, self::payload($change), $receivers);
                }
            }
        } catch (DeadlockException|LockWaitTimeoutException $exception) {
            if ($this->connection->isTransactionActive()) {
                // The database has given up the transaction, saving must not go on
                throw $exception;
            }
            $this->failed($exception);
        } catch (Throwable $exception) {
            $this->failed($exception);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(EntityChange $change): array
    {
        $data = ['entity' => $change->entity->value, 'ids' => $change->ids, 'fields' => $change->fields];
        if ($change->status !== null) {
            $data['status'] = self::status($change->status);
        }

        return ['time' => $change->time->format(\DATE_ATOM), 'data' => $data, 'origin' => self::origin($change->origin)];
    }

    /**
     * @return array<string, int>
     */
    private static function status(StatusChange $status): array
    {
        return array_filter([
            'orderFrom' => $status->orderFrom,
            'orderTo' => $status->orderTo,
            'paymentFrom' => $status->paymentFrom,
            'paymentTo' => $status->paymentTo,
        ], static fn (?int $value): bool => $value !== null);
    }

    /**
     * Not who it was, only the id of an access token: the receiver needs it to recognize its own changes.
     *
     * @return array{kind: string, tokenId?: int}
     */
    private static function origin(ChangeOriginInfo $origin): array
    {
        return ['kind' => $origin->kind->value] + ($origin->kind === ChangeOriginKind::Token && $origin->tokenId !== null ? ['tokenId' => $origin->tokenId] : []);
    }

    /**
     * @param array<string, mixed> $payload
     * @param non-empty-list<int>  $webhooks
     */
    private function store(string $type, array $payload, array $webhooks): void
    {
        $now = date('Y-m-d H:i:s');
        $this->connection->insert('s_nuevo5_webhook_event', ['type' => $type, 'payload' => json_encode($payload, \JSON_THROW_ON_ERROR), 'created_at' => $now]);
        $event = (int) $this->connection->lastInsertId();
        foreach ($webhooks as $webhook) {
            $this->connection->insert('s_nuevo5_webhook_delivery', [
                'webhook_id' => $webhook,
                'event_id' => $event,
                'status' => WebhookDeliveries::OPEN,
                'next_attempt_at' => $now,
                'created_at' => $now,
            ]);
        }
    }

    /**
     * @return list<array{id: int, events: array<string, int>, ignoredToken: int|null}>
     */
    private function webhooks(): array
    {
        if ($this->webhooks !== null && time() - $this->readAt < self::REREAD_SECONDS) {
            return $this->webhooks;
        }
        $first = $this->webhooks === null;
        $webhooks = [];
        $this->readAt = time();
        // Reading must not ask again
        $this->webhooks = [];
        try {
            if ($first ? ($this->config)()->get(WebhookSettings::SETTING) : ($this->settings)()->isOn()) {
                foreach ($this->connection->fetchAllAssociative('SELECT id, events, ignore_token_id FROM s_nuevo5_webhook WHERE active = 1 ORDER BY id') as $row) {
                    $webhooks[] = [
                        'id' => (int) $row['id'],
                        'events' => array_flip(Webhooks::events($row['events'])),
                        'ignoredToken' => $row['ignore_token_id'] !== null ? (int) $row['ignore_token_id'] : null,
                    ];
                }
            }
        } catch (Throwable $exception) {
            // For example before the migration
            $this->failed($exception);
        }

        return $this->webhooks = $webhooks;
    }

    private function failed(Throwable $exception): void
    {
        $this->logger->error('Webhooks: saved changes could not be noted, they are not sent.', ['exception' => $exception]);
    }
}
