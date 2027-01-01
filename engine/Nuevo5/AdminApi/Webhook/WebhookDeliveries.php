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

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Internal\ChangeSet;

/**
 * Messages that wait and those that were sent (tables s_nuevo5_webhook_event and s_nuevo5_webhook_delivery).
 *
 * An entry stands for one change and one webhook. Sending makes entries of the same kind one message; from then on they
 * share the id of the message and are always sent together, so that a repetition is the same message.
 *
 * @phpstan-type Message array{id: string, type: string, body: string, entries: non-empty-list<int>, attempts: int}
 */
final class WebhookDeliveries
{
    public const OPEN = 'open';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const MAX_RESEND = 500;

    /**
     * Entries looked at to fill one message
     */
    private const LOOK_AHEAD = 500;

    /**
     * Rows deleted at once
     */
    private const BATCH = 5000;

    private const FORMAT = 'Y-m-d H:i:s';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * SQL condition of a webhook "w" with something to send; ":now" is the time of PHP, as in all columns.
     */
    public static function due(): string
    {
        return "w.active = 1 AND (w.paused_until IS NULL OR w.paused_until <= :now)
            AND EXISTS (SELECT 1 FROM s_nuevo5_webhook_delivery d WHERE d.webhook_id = w.id AND d.status = 'open' AND d.next_attempt_at <= :now)";
    }

    /**
     * The next message of a webhook. It is noted as tried already: if PHP ends while sending, it is sent again later.
     *
     * @return Message|null null if nothing is due
     */
    public function next(int $webhookId, DateTimeImmutable $now): ?array
    {
        while (($first = $this->first($webhookId, $now)) !== null) {
            $attempts = (int) $first['attempts'];
            $id = $first['message_id'];
            if ($attempts >= WebhookSchedule::MAX_ATTEMPTS) {
                // PHP ended during the last attempt
                $this->connection->executeStatement(
                    'UPDATE s_nuevo5_webhook_delivery SET status = ?, error = ?, finished_at = ? WHERE webhook_id = ? AND message_id = ? AND status = ?',
                    [self::FAILED, 'interrupted', $now->format(self::FORMAT), $webhookId, $id, self::OPEN]
                );
                continue;
            }
            $rows = $id !== null ? $this->entries($webhookId, (string) $id) : $this->unsent($webhookId, (string) $first['type'], $now);
            [$entries, $payload] = self::merge($rows, $first);
            $id = $id !== null ? (string) $id : self::newId();
            $claimed = (int) $this->connection->executeStatement(
                'UPDATE s_nuevo5_webhook_delivery SET message_id = ?, attempts = ?, next_attempt_at = ? WHERE id IN (?) AND status = ? AND attempts = ?',
                [$id, $attempts + 1, $now->modify('+' . (WebhookSchedule::retryAfter($attempts + 1) ?? 300) . ' seconds')->format(self::FORMAT), $entries, self::OPEN, $attempts],
                [3 => ArrayParameterType::INTEGER]
            );
            if ($claimed !== \count($entries)) {
                // Another process was faster, although the lock of the webhook should prevent that; what was claimed
                // here waits for its next attempt
                return null;
            }

            return ['id' => $id, 'type' => (string) $first['type'], 'body' => self::body($id, (string) $first['type'], $payload), 'entries' => $entries, 'attempts' => $attempts + 1];
        }

        return null;
    }

    /**
     * Notes the result of this attempt. It changes nothing if the message was prepared for another one meanwhile; a
     * message that was given up while it was on its way only becomes "done".
     *
     * @param Message $message
     */
    public function finish(array $message, WebhookResult $result, DateTimeImmutable $now): void
    {
        $status = $result->error === null ? self::DONE : ($message['attempts'] >= WebhookSchedule::MAX_ATTEMPTS ? self::FAILED : self::OPEN);
        $this->connection->executeStatement(
            'UPDATE s_nuevo5_webhook_delivery SET status = ?, response_status = ?, duration_ms = ?, error = ?, finished_at = ? WHERE id IN (?) AND attempts = ?' . ($status === self::DONE ? '' : " AND status = 'open'"),
            [$status, $result->status, $result->milliseconds, $result->error, $status === self::OPEN ? null : $now->format(self::FORMAT), $message['entries'], $message['attempts']],
            [5 => ArrayParameterType::INTEGER]
        );
    }

    /**
     * Notes a test message, which is sent once and at once.
     *
     * @param array<string, mixed> $payload
     */
    public function noteTest(int $webhookId, string $id, array $payload, WebhookResult $result, DateTimeImmutable $now): void
    {
        $time = $now->format(self::FORMAT);
        $this->connection->insert('s_nuevo5_webhook_event', ['type' => WebhookTypes::TEST, 'payload' => json_encode($payload, \JSON_THROW_ON_ERROR), 'created_at' => $time]);
        $this->connection->insert('s_nuevo5_webhook_delivery', [
            'webhook_id' => $webhookId,
            'event_id' => (int) $this->connection->lastInsertId(),
            'message_id' => $id,
            'status' => $result->error === null ? self::DONE : self::FAILED,
            'attempts' => 1,
            'next_attempt_at' => $time,
            'response_status' => $result->status,
            'duration_ms' => $result->milliseconds,
            'error' => $result->error,
            'created_at' => $time,
            'finished_at' => $time,
        ]);
    }

    /**
     * Sends finished messages again, with their ids. Entries that belong to the same message come along. Leaves out test
     * messages, open ones and those of webhooks that are switched off.
     *
     * @param non-empty-list<int> $ids
     *
     * @return int number of entries
     */
    public function resend(array $ids, DateTimeImmutable $now): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT d.id, d.message_id FROM s_nuevo5_webhook_delivery d
             INNER JOIN s_nuevo5_webhook w ON w.id = d.webhook_id AND w.active = 1
             INNER JOIN s_nuevo5_webhook_event e ON e.id = d.event_id AND e.type <> ?
             WHERE d.id IN (?) AND d.status <> ?',
            [WebhookTypes::TEST, $ids, self::OPEN],
            [1 => ArrayParameterType::INTEGER]
        );
        $set = 'UPDATE s_nuevo5_webhook_delivery SET status = ?, attempts = 0, next_attempt_at = ?, response_status = NULL, duration_ms = NULL, error = NULL, finished_at = NULL WHERE status <> ? AND ';
        $values = [self::OPEN, $now->format(self::FORMAT), self::OPEN];
        $count = 0;
        $messages = array_values(array_unique(array_filter(array_column($rows, 'message_id'), \is_string(...))));
        if ($messages !== []) {
            $count += (int) $this->connection->executeStatement($set . 'message_id IN (?)', [...$values, $messages], [3 => ArrayParameterType::STRING]);
        }
        // Given up before they were sent for the first time
        $unsent = array_map(static fn (array $row): int => (int) $row['id'], array_values(array_filter($rows, static fn (array $row): bool => $row['message_id'] === null)));
        if ($unsent !== []) {
            $count += (int) $this->connection->executeStatement($set . 'id IN (?)', [...$values, $unsent], [3 => ArrayParameterType::INTEGER]);
        }

        return $count;
    }

    /**
     * Gives up everything that waits for a webhook that was switched off.
     */
    public function giveUp(int $webhookId, DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            'UPDATE s_nuevo5_webhook_delivery SET status = ?, error = COALESCE(error, ?), finished_at = ? WHERE webhook_id = ? AND status = ?',
            [self::FAILED, 'disabled', $now->format(self::FORMAT), $webhookId, self::OPEN]
        );
    }

    /**
     * Deletes old entries, those of deleted webhooks and the changes nobody needs any more.
     *
     * @return int number of deleted entries
     */
    public function cleanUp(DateTimeImmutable $now): int
    {
        $deleted = $this->delete(
            's_nuevo5_webhook_delivery',
            'SELECT d.id FROM s_nuevo5_webhook_delivery d LEFT JOIN s_nuevo5_webhook w ON w.id = d.webhook_id
             WHERE w.id IS NULL OR d.created_at < ? OR (d.status = ? AND d.created_at < ?)',
            [$now->modify('-' . WebhookSchedule::KEEP_FAILED . ' days')->format(self::FORMAT), self::DONE, $now->modify('-' . WebhookSchedule::KEEP_DONE . ' days')->format(self::FORMAT)]
        );
        // Not the newest: their entries may be written at this moment
        $this->delete(
            's_nuevo5_webhook_event',
            'SELECT e.id FROM s_nuevo5_webhook_event e LEFT JOIN s_nuevo5_webhook_delivery d ON d.event_id = e.id WHERE d.id IS NULL AND e.created_at < ?',
            [$now->modify('-1 hour')->format(self::FORMAT)]
        );

        return $deleted;
    }

    public static function newId(): string
    {
        return 'msg_' . bin2hex(random_bytes(16));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function body(string $id, string $type, array $payload): string
    {
        return json_encode(['id' => $id, 'type' => $type] + $payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function first(int $webhookId, DateTimeImmutable $now): ?array
    {
        return $this->connection->fetchAssociative(
            'SELECT d.id, d.message_id, d.attempts, e.type, e.payload FROM s_nuevo5_webhook_delivery d INNER JOIN s_nuevo5_webhook_event e ON e.id = d.event_id
             WHERE d.webhook_id = ? AND d.status = ? AND d.next_attempt_at <= ? ORDER BY d.next_attempt_at, d.id LIMIT 1',
            [$webhookId, self::OPEN, $now->format(self::FORMAT)]
        ) ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function entries(int $webhookId, string $messageId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT d.id, e.payload FROM s_nuevo5_webhook_delivery d INNER JOIN s_nuevo5_webhook_event e ON e.id = d.event_id
             WHERE d.message_id = ? AND d.webhook_id = ? AND d.status = ? ORDER BY d.id',
            [$messageId, $webhookId, self::OPEN]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function unsent(int $webhookId, string $type, DateTimeImmutable $now): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT d.id, e.payload FROM s_nuevo5_webhook_delivery d INNER JOIN s_nuevo5_webhook_event e ON e.id = d.event_id
             WHERE d.webhook_id = ? AND d.status = ? AND d.next_attempt_at <= ? AND d.message_id IS NULL AND e.type = ?
             ORDER BY d.next_attempt_at, d.id LIMIT ' . self::LOOK_AHEAD,
            [$webhookId, self::OPEN, $now->format(self::FORMAT), $type]
        );
    }

    /**
     * Entries with the same origin and without a change of the status become one message. Those without known fields stay
     * apart from the others, because an empty list means "not known".
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed>       $first
     *
     * @return array{0: non-empty-list<int>, 1: array<string, mixed>}
     */
    private static function merge(array $rows, array $first): array
    {
        $payload = self::decode($first['payload']);
        $entries = [(int) $first['id']];
        $ids = array_fill_keys($payload['data']['ids'], true);
        $fields = array_fill_keys($payload['data']['fields'], true);
        if (!isset($payload['data']['status'])) {
            foreach ($rows as $row) {
                $other = self::decode($row['payload']);
                if ((int) $row['id'] === (int) $first['id']
                    || isset($other['data']['status'])
                    || $other['origin'] !== $payload['origin']
                    || ($other['data']['fields'] === []) !== ($fields === [])) {
                    continue;
                }
                $more = $ids + array_fill_keys($other['data']['ids'], true);
                if (\count($more) > ChangeSet::IDS_PER_CHANGE) {
                    continue;
                }
                $ids = $more;
                $fields += array_fill_keys($other['data']['fields'], true);
                $entries[] = (int) $row['id'];
                $payload['time'] = max($payload['time'], $other['time']);
            }
        }
        // Sorted, so that a repetition is the same text whichever entry comes first
        $payload['data']['ids'] = array_keys($ids);
        sort($payload['data']['ids']);
        $payload['data']['fields'] = array_map(strval(...), array_keys($fields));
        sort($payload['data']['fields']);

        return [$entries, $payload];
    }

    /**
     * @return array{time: string, data: array{entity: string, ids: list<int>, fields: list<string>, status?: array<string, int>}, origin: array<string, mixed>}
     */
    private static function decode(mixed $payload): array
    {
        return json_decode((string) $payload, true, 16, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<mixed> $parameters
     */
    private function delete(string $table, string $select, array $parameters): int
    {
        $deleted = 0;
        do {
            $ids = $this->connection->fetchFirstColumn($select . ' LIMIT ' . self::BATCH, $parameters);
            if ($ids !== []) {
                $deleted += (int) $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE id IN (?)', [array_map(intval(...), $ids)], [ArrayParameterType::INTEGER]);
            }
        } while (\count($ids) === self::BATCH);

        return $deleted;
    }
}
