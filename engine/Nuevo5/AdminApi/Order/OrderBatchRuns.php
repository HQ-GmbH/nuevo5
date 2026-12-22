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

namespace Nuevo5\AdminApi\Order;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Tables of the batch runs in the background: s_nuevo5_order_batch_runs and, one row per order,
 * s_nuevo5_order_batch_items. The rows hold numbers, states and the name of the mail template, but no customer data
 * and no mail texts.
 *
 * Cancelling and pausing need no lock: they only change the row of the run, which the worker reads before each order.
 */
class OrderBatchRuns implements OrderBatchJournal
{
    public const RUNS = 's_nuevo5_order_batch_runs';

    public const ITEMS = 's_nuevo5_order_batch_items';

    public const LOCK_PREFIX = 'nuevo5_order_batch_run_';

    public const CREATE_LOCK = 'nuevo5_order_batch_create';

    public const OPEN = 'open';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    private const INSERT_CHUNK = 500;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Creates a run for the background worker. 409 "orders_in_run" if an open run has one of the orders already, e.g.
     * after a double click or a repeated request: they would get their mails twice.
     *
     * @param list<int>                                        $orderIds
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function create(array $orderIds, OrderBatchOperations $operations, array $user): int
    {
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 10)', [self::CREATE_LOCK]) !== 1) {
            throw self::conflict('Another run is being created. Try again in a moment.', 'busy');
        }
        try {
            $other = $this->connection->fetchAssociative(
                'SELECT r.id, COUNT(*) AS orders FROM ' . self::RUNS . ' r INNER JOIN ' . self::ITEMS . ' i ON i.run_id = r.id
                 WHERE r.status = ? AND i.order_id IN (?) GROUP BY r.id ORDER BY r.id LIMIT 1',
                [self::OPEN, $orderIds],
                [ParameterType::STRING, ArrayParameterType::INTEGER]
            );
            if ($other !== false) {
                throw self::conflict('An open run already works on some of the orders. Wait for it or cancel it first.', 'orders_in_run', ['runId' => (int) $other['id'], 'orders' => (int) $other['orders']]);
            }

            return $this->connection->transactional(function () use ($orderIds, $operations, $user): int {
                $this->connection->insert(self::RUNS, [
                    'status' => self::OPEN,
                    'user_id' => $user['userId'],
                    'token_id' => $user['tokenId'],
                    'user_name' => $user['name'],
                    'worker_user_id' => $user['userId'],
                    'worker_token_id' => $user['tokenId'],
                    'created_at' => self::now(),
                    'operations' => self::json($operations->toArray()),
                    'total' => \count($orderIds),
                    'background' => 1,
                ]);
                $runId = (int) $this->connection->lastInsertId();
                $position = 0;
                foreach (array_chunk($orderIds, self::INSERT_CHUNK) as $chunk) {
                    $numbers = $this->connection->fetchAllKeyValue('SELECT id, ordernumber FROM s_order WHERE id IN (?)', [$chunk], [ArrayParameterType::INTEGER]);
                    $values = [];
                    foreach ($chunk as $orderId) {
                        array_push($values, $runId, ++$position, $orderId, $numbers[$orderId] ?? null);
                    }
                    $this->connection->executeStatement(
                        'INSERT INTO ' . self::ITEMS . ' (run_id, position, order_id, order_number) VALUES ' . implode(', ', array_fill(0, \count($chunk), '(?, ?, ?, ?)')),
                        $values
                    );
                }

                return $runId;
            });
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [self::CREATE_LOCK]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $runId): ?array
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::RUNS . ' WHERE id = ?', [$runId]);

        return $run === false ? null : $run;
    }

    /**
     * Runs, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function latest(int $limit): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM ' . self::RUNS . ' ORDER BY id DESC LIMIT ' . max(1, $limit));
    }

    /**
     * Number of orders per state and per state of the mail, by run, and of those whose document belongs in the merged
     * PDF ({@see self::mergePart()}).
     *
     * @param list<int> $runIds
     *
     * @return array<int, array{states: array<string, int>, mails: array<string, int>, documents: int}>
     */
    public function counts(array $runIds): array
    {
        $empty = [
            'states' => array_fill_keys(OrderBatchItem::STATE_NAMES, 0),
            'mails' => array_fill_keys([OrderBatchItem::MAIL_DRAFT, OrderBatchItem::MAIL_SENT, OrderBatchItem::MAIL_FAILED, OrderBatchItem::MAIL_UNCLEAR, OrderBatchItem::MAIL_NO_TEMPLATE], 0),
            'documents' => 0,
        ];
        $counts = array_fill_keys($runIds, $empty);
        if ($runIds === []) {
            return $counts;
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT run_id, state, mail_state, COUNT(*) AS orders, SUM(state <> ? AND step >= ?) AS documents FROM ' . self::ITEMS . ' WHERE run_id IN (?) GROUP BY run_id, state, mail_state',
            [OrderBatchItem::STATE_OPEN, OrderBatchItem::STEP_DOCUMENT_DONE, $runIds],
            [ParameterType::INTEGER, ParameterType::INTEGER, ArrayParameterType::INTEGER]
        );
        foreach ($rows as $row) {
            $runId = (int) $row['run_id'];
            $count = $counts[$runId] ?? $empty;
            $state = OrderBatchItem::STATE_NAMES[(int) $row['state']] ?? 'open';
            $count['states'][$state] = ($count['states'][$state] ?? 0) + (int) $row['orders'];
            $count['documents'] += (int) $row['documents'];
            $mail = (string) $row['mail_state'];
            if (isset($count['mails'][$mail])) {
                $count['mails'][$mail] += (int) $row['orders'];
            }
            $counts[$runId] = $count;
        }

        return $counts;
    }

    /**
     * Orders of a run with their results, in the order of the run (a page).
     *
     * @param list<int> $states
     *
     * @return array{items: list<OrderBatchItem>, total: int}
     */
    public function items(int $runId, array $states, int $page, int $limit): array
    {
        $where = 'run_id = ?' . ($states !== [] ? ' AND state IN (?)' : '');
        $parameters = $states !== [] ? [$runId, $states] : [$runId];
        $types = $states !== [] ? [ParameterType::INTEGER, ArrayParameterType::INTEGER] : [ParameterType::INTEGER];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . self::ITEMS . ' WHERE ' . $where . ' ORDER BY position LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $parameters,
            $types
        );

        return [
            'items' => array_map(self::item(...), $rows),
            'total' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE ' . $where, $parameters, $types),
        ];
    }

    /**
     * Next order to work on: an interrupted one first, as it has the lowest position.
     */
    public function next(int $runId): ?OrderBatchItem
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT 1', [$runId, OrderBatchItem::STATE_OPEN]);

        return $row === false ? null : self::item($row);
    }

    public function save(OrderBatchItem $item): void
    {
        $this->connection->update(self::ITEMS, [
            'order_number' => $item->orderNumber,
            'state' => $item->state,
            'step' => $item->step,
            'attempts' => $item->attempts,
            'status_before' => $item->statusBefore === null ? null : self::json($item->statusBefore),
            'document_before' => $item->documentBefore,
            'document_id' => $item->documentId,
            'document_number' => $item->documentNumber,
            'document_skipped' => $item->documentSkipped,
            'mail_template' => $item->mailTemplate,
            'mail_state' => $item->mailState,
            'attachments' => $item->attachments === [] ? null : self::json($item->attachments),
            'error' => $item->error === null ? null : mb_substr($item->error, 0, 50),
            'error_detail' => $item->errorDetail === null ? null : mb_substr($item->errorDetail, 0, 255),
        ], ['run_id' => $item->runId, 'position' => $item->position]);
    }

    /**
     * Whether sending ended with an error for the last $count orders that were worked on: probably the mail server is
     * not reachable.
     */
    public function lastMailsFailed(int $runId, int $count): bool
    {
        $errors = $this->connection->fetchFirstColumn(
            'SELECT error FROM ' . self::ITEMS . ' WHERE run_id = ? AND state <> ? ORDER BY position DESC LIMIT ' . max(1, $count),
            [$runId, OrderBatchItem::STATE_OPEN]
        );

        return \count($errors) === $count && array_unique($errors) === ['mail_error'];
    }

    /**
     * Finishes an open run if all its orders are worked on.
     */
    public function finishIfComplete(int $runId): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::RUNS . ' SET status = ?, finished_at = ?, background = 0 WHERE id = ? AND status = ?
             AND NOT EXISTS (SELECT 1 FROM ' . self::ITEMS . ' i WHERE i.run_id = ? AND i.state = ?)',
            [self::DONE, self::now(), $runId, self::OPEN, $runId, OrderBatchItem::STATE_OPEN]
        );
    }

    /**
     * Ends an open run; the order being worked on at this moment is completed, the rest stays as it is. "background"
     * stays 1 until {@see self::settled()}: an order may have been interrupted before.
     */
    public function cancel(int $runId): void
    {
        $this->changeOpen($runId, 'status = ?, finished_at = ?, background = 1, background_error = NULL', [self::CANCELLED, self::now()]);
    }

    /**
     * Orders of a run the work on which began but did not end.
     *
     * @return list<OrderBatchItem>
     */
    public function interrupted(int $runId): array
    {
        return array_map(self::item(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ? AND step > ? ORDER BY position',
            [$runId, OrderBatchItem::STATE_OPEN, OrderBatchItem::STEP_NEW]
        ));
    }

    /**
     * Notes that a cancelled run has no interrupted order without a result any more.
     */
    public function settled(int $runId): void
    {
        $this->connection->executeStatement('UPDATE ' . self::RUNS . ' SET background = 0 WHERE id = ? AND status = ?', [$runId, self::CANCELLED]);
    }

    /**
     * Takes an open run out of the background until {@see self::resume()}.
     */
    public function pause(int $runId): void
    {
        $this->changeOpen($runId, 'background = 0, background_error = NULL', []);
    }

    /**
     * Hands an open run (again) to the worker. It goes on with the privileges of the user who continues it.
     *
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function resume(int $runId, array $user): void
    {
        $this->changeOpen($runId, 'background = 1, background_error = NULL, worker_user_id = ?, worker_token_id = ?', [$user['userId'], $user['tokenId']]);
    }

    /**
     * Notes that the mail of an order was sent by hand or that a person found out that it was sent. 409 "mail_state"
     * if the mail is not a draft, failed or unclear.
     */
    public function confirmMail(int $runId, int $orderId): OrderBatchItem
    {
        $changed = $this->connection->executeStatement(
            'UPDATE ' . self::ITEMS . ' SET mail_state = ?, state = ?, error = NULL, error_detail = NULL WHERE run_id = ? AND order_id = ? AND state <> ? AND mail_state IN (?)',
            [OrderBatchItem::MAIL_SENT, OrderBatchItem::STATE_DONE, $runId, $orderId, OrderBatchItem::STATE_OPEN, [OrderBatchItem::MAIL_DRAFT, OrderBatchItem::MAIL_FAILED, OrderBatchItem::MAIL_UNCLEAR]],
            [5 => ArrayParameterType::STRING]
        );
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . self::ITEMS . ' WHERE run_id = ? AND order_id = ?', [$runId, $orderId]);
        if ($row === false) {
            throw ProblemException::notFound('The run does not have this order.');
        }
        if ((int) $changed === 0) {
            throw self::conflict('The mail of this order is neither open nor unclear.', 'mail_state');
        }

        return self::item($row);
    }

    /**
     * Deletes a finished or cancelled run with its results; 409 "open" or "busy".
     */
    public function delete(int $runId): void
    {
        $this->locked($runId, function () use ($runId): void {
            $run = $this->find($runId);
            if ($run === null) {
                throw ProblemException::notFound('Unknown run.');
            }
            if ($run['status'] === self::OPEN) {
                throw self::conflict('The run is not finished. Cancel it first.', 'open');
            }
            $this->remove($runId);
        });
    }

    /**
     * Deletes runs whose last change is older than $cutoff, also open ones nobody continued. Runs handed to the worker
     * and the run being worked on stay.
     */
    public function cleanup(DateTimeImmutable $cutoff): int
    {
        $deleted = 0;
        $old = ' WHERE background = 0 AND COALESCE(finished_at, created_at) < ?';
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM ' . self::RUNS . $old . ' ORDER BY id', [$cutoff->format('Y-m-d H:i:s')]) as $id) {
            $runId = (int) $id;
            try {
                $deleted += $this->locked($runId, function () use ($runId, $old, $cutoff): int {
                    if ($this->connection->fetchOne('SELECT id FROM ' . self::RUNS . $old . ' AND id = ?', [$cutoff->format('Y-m-d H:i:s'), $runId]) === false) {
                        return 0;
                    }
                    $this->remove($runId);

                    return 1;
                });
            } catch (ProblemException) {
                // Being worked on: next time
            }
        }

        return $deleted;
    }

    /**
     * Orders for one part of the merged PDF, in the order of the run: all whose document is complete, also if the mail
     * is unclear or was not sent.
     *
     * @return list<int>
     */
    public function mergePart(int $runId, int $part, int $size): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT order_id FROM ' . self::ITEMS . ' WHERE run_id = ? AND state <> ? AND step >= ? ORDER BY position LIMIT ' . $size . ' OFFSET ' . (($part - 1) * $size),
            [$runId, OrderBatchItem::STATE_OPEN, OrderBatchItem::STEP_DOCUMENT_DONE]
        ));
    }

    /**
     * Runs handed to the background with work to do, oldest first; cancelled ones until {@see self::settled()}.
     *
     * @return list<array{id: int, status: string}>
     */
    public function pending(int $limit): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'status' => (string) $row['status']],
            $this->connection->fetchAllAssociative('SELECT id, status FROM ' . self::RUNS . ' WHERE background = 1 AND status IN (?, ?) ORDER BY id LIMIT ' . max(1, $limit), [self::OPEN, self::CANCELLED])
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::RUNS . ' WHERE background = 1 AND status = ?', [self::OPEN]);
    }

    /**
     * Takes a run out of the background with the reason; a run a person paused meanwhile keeps no reason.
     */
    public function stop(int $runId, string $reason): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::RUNS . ' SET background = 0, background_error = ? WHERE id = ? AND background = 1 AND status = ?',
            [$reason, $runId, self::OPEN]
        );
    }

    /**
     * Runs $work while holding the lock of the run (one worker at a time per run; 409 "busy").
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function locked(int $runId, callable $work): mixed
    {
        $name = self::LOCK_PREFIX . $runId;
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 0)', [$name]) !== 1) {
            throw self::conflict('The run is being worked on.', 'busy');
        }
        try {
            return $work();
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    /**
     * @return array<mixed>
     */
    public static function decode(mixed $value): array
    {
        $data = \is_string($value) && $value !== '' ? json_decode($value, true) : null;

        return \is_array($data) ? $data : [];
    }

    private function remove(int $runId): void
    {
        $this->connection->delete(self::ITEMS, ['run_id' => $runId]);
        $this->connection->delete(self::RUNS, ['id' => $runId]);
    }

    /**
     * @param list<string|int|null> $values
     */
    private function changeOpen(int $runId, string $set, array $values): void
    {
        $this->connection->executeStatement('UPDATE ' . self::RUNS . ' SET ' . $set . ' WHERE id = ? AND status = ?', [...$values, $runId, self::OPEN]);
        $run = $this->find($runId);
        if ($run === null) {
            throw ProblemException::notFound('Unknown run.');
        }
        if ($run['status'] !== self::OPEN && ($values[0] ?? null) !== $run['status']) {
            throw self::conflict('The run is finished or cancelled.', 'closed');
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function item(array $row): OrderBatchItem
    {
        $item = new OrderBatchItem((int) $row['run_id'], (int) $row['position'], (int) $row['order_id'], self::text($row['order_number']));
        $item->state = (int) $row['state'];
        $item->step = (int) $row['step'];
        $item->attempts = (int) $row['attempts'];
        $before = self::decode($row['status_before']);
        $item->statusBefore = \count($before) === 2 ? [(int) $before[0], (int) $before[1]] : null;
        $item->documentBefore = $row['document_before'] === null ? null : (int) $row['document_before'];
        $item->documentId = $row['document_id'] === null ? null : (int) $row['document_id'];
        $item->documentNumber = self::text($row['document_number']);
        $item->documentSkipped = self::text($row['document_skipped']);
        $item->mailTemplate = self::text($row['mail_template']);
        $item->mailState = (string) $row['mail_state'];
        $item->attachments = array_values(array_map('intval', self::decode($row['attachments'])));
        $item->error = self::text($row['error']);
        $item->errorDetail = self::text($row['error_detail']);

        return $item;
    }

    private static function text(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode($data);
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $extra
     */
    private static function conflict(string $detail, string $code, array $extra = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code] + $extra);
    }
}
