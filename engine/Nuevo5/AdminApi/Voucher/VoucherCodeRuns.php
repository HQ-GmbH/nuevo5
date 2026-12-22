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

namespace Nuevo5\AdminApi\Voucher;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\Components\Dbal\ShopLock;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Voucher\Voucher;
use Throwable;

/**
 * Creates the individual codes of a voucher (docs/backend/vouchers.md). Small numbers are finished within the request,
 * larger ones by the background worker (table s_nuevo5_voucher_code_runs, migration 3203).
 *
 * With "replace" the new codes are created first, then the free ones that existed before are removed; so there are
 * usable codes all the time. Codes that are redeemed, reserved or in a cart always stay.
 *
 * A code is unique in the whole shop: the database has a unique key for individual codes, and {@see self::exclusive()}
 * keeps it apart from the general codes of other vouchers, which are saved under the same lock.
 */
class VoucherCodeRuns implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'voucher_codes';

    public const TABLE = 's_nuevo5_voucher_code_runs';

    public const APPEND = 'append';

    public const REPLACE = 'replace';

    /**
     * Up to this number of codes to create and to remove the request does everything itself.
     */
    public const DIRECT = 5000;

    public const MAX_CODES = 1000000;

    public const STEP = 5000;

    /**
     * Cart positions "b" with an individual code; "articleID" is its id. With a general code it is the id of the
     * voucher. The order number of the voucher does not tell them apart: it can change while a code is in a cart.
     */
    public const CART_POSITION = 'b.modus = 2 AND NOT EXISTS (SELECT 1 FROM s_emarketing_vouchers g WHERE g.id = b.articleID AND g.modus <> 1 AND g.ordercode = b.ordernumber)';

    /**
     * Codes that may be removed: no customer, not redeemed, not handed out by a newsletter and not in the cart of a
     * customer.
     */
    private const REMOVABLE = 's_emarketing_voucher_codes.userID IS NULL AND s_emarketing_voucher_codes.cashed = 0
        AND NOT EXISTS (SELECT 1 FROM s_order_basket b WHERE b.articleID = s_emarketing_voucher_codes.id AND ' . self::CART_POSITION . ')';

    private const CREATING = 'creating';

    private const REMOVING = 'removing';

    private const DONE = 'done';

    private const CANCELLED = 'cancelled';

    private const LOCK = 'nuevo5_voucher_codes';

    private const LOCK_SECONDS = 10;

    private const ROWS_PER_INSERT = 1000;

    /**
     * Attempts to replace codes that exist already; with {@see CodePattern::POSSIBILITIES_PER_CODE} one is rarely needed.
     */
    private const MAX_ATTEMPTS = 20;

    private const KEEP_DAYS = 30;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
    ) {
    }

    /**
     * Runs the call while no other process saves or creates codes in this shop.
     *
     * @template T
     *
     * @param Closure(): T $call
     *
     * @return T
     */
    public function exclusive(Closure $call): mixed
    {
        if (!ShopLock::acquire($this->connection, self::LOCK, self::LOCK_SECONDS)) {
            throw new ProblemException(409, 'Conflict', 'Voucher codes are being created at the moment, try again.', extensions: ['code' => 'busy']);
        }
        try {
            return $call();
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * Free codes of a voucher that customers have in the cart at the moment.
     */
    public static function countInCart(Connection $connection, int $voucherId): int
    {
        return (int) $connection->fetchOne(
            'SELECT COUNT(DISTINCT c.id) FROM s_order_basket b INNER JOIN s_emarketing_voucher_codes c ON c.id = b.articleID
             WHERE c.voucherID = ? AND c.userID IS NULL AND c.cashed = 0 AND ' . self::CART_POSITION,
            [$voucherId]
        );
    }

    /**
     * Starts a run and finishes it at once if it is small. If a step fails, the run stays open with the reason or goes on
     * in the background; the answer says so, otherwise the page would not know about the open run.
     *
     * @return array<string, mixed> the run
     */
    public function start(int $voucherId, string $mode, int $count, ?string $pattern): array
    {
        $runId = $this->exclusive(fn (): int => $this->connection->transactional(fn (): int => $this->create($voucherId, $mode, $count, $pattern)));
        $run = $this->get($runId);
        while (!$run['background'] && !$run['finished']) {
            try {
                $this->workStep($runId, $run['status']);
            } catch (ProblemException $exception) {
                $code = $exception->toArray()['code'] ?? null;
                if ($code === 'busy') {
                    $this->handToBackground($runId);
                } elseif ($code !== 'closed') {
                    $this->stopRun($runId, \is_string($code) ? $code : 'error');

                    return $this->get($runId);
                }
            } catch (Throwable) {
                // The worker tries again and logs the error
                $this->handToBackground($runId);
            }
            $run = $this->get($runId);
        }

        return $run;
    }

    /**
     * Unfinished run of a voucher, so that a page opened later shows it as well.
     *
     * @return array<string, mixed>|null
     */
    public function openRun(int $voucherId): ?array
    {
        $id = $this->connection->fetchOne('SELECT id FROM ' . self::TABLE . ' WHERE voucher_id = ? AND status IN (?) ORDER BY id DESC LIMIT 1', [$voucherId, $this->workingStatuses()], [1 => ArrayParameterType::STRING]);

        return $id !== false ? $this->get((int) $id) : null;
    }

    /**
     * Stops for good. Codes created so far stay, with "replace" also the old ones.
     *
     * @return array<string, mixed>
     */
    public function cancel(int $voucherId, int $runId): array
    {
        $this->exclusive(fn () => $this->connection->transactional(function () use ($voucherId, $runId): void {
            $this->open($voucherId, $runId);
            $this->finish($voucherId, $runId, self::CANCELLED);
        }));

        return $this->get($runId);
    }

    /**
     * Continues a run the background worker has stopped after an error.
     *
     * @return array<string, mixed>
     */
    public function resume(int $voucherId, int $runId): array
    {
        $this->open($voucherId, $runId);
        $this->handToBackground($runId);

        return $this->get($runId);
    }

    /**
     * Removes the free codes of a voucher that is being deleted, in the transaction of the caller.
     *
     * @return bool false if codes are left because they are redeemed, reserved or in a cart
     */
    public function removeAll(int $voucherId): bool
    {
        while ($this->remove($voucherId, null) === self::STEP) {
            continue;
        }
        if ($this->connection->fetchOne('SELECT 1 FROM s_emarketing_voucher_codes WHERE voucherID = ? LIMIT 1', [$voucherId]) !== false) {
            return false;
        }
        $this->connection->delete(self::TABLE, ['voucher_id' => $voucherId]);

        return true;
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    /**
     * @return non-empty-list<string>
     */
    public function workingStatuses(): array
    {
        return [self::CREATING, self::REMOVING];
    }

    public function workStep(int $runId, string $status): int
    {
        return $this->exclusive(fn (): int => $this->connection->transactional(function () use ($runId): int {
            $run = $this->row($runId);
            if ($run === null || !\in_array($run['status'], $this->workingStatuses(), true)) {
                throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
            }

            return $run['status'] === self::CREATING ? $this->createStep($run) : $this->removeStep($run);
        }));
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'status' => (string) $row['status']],
            $this->connection->fetchAllAssociative(
                'SELECT id, status FROM ' . self::TABLE . ' WHERE background = 1 AND status IN (?) ORDER BY id LIMIT ' . max(1, $limit),
                [$this->workingStatuses()],
                [ArrayParameterType::STRING]
            )
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE background = 1 AND status IN (?)', [$this->workingStatuses()], [ArrayParameterType::STRING]);
    }

    public function runStatus(int $runId): ?string
    {
        $run = $this->row($runId);

        return $run !== null ? (string) $run['status'] : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->connection->update(self::TABLE, ['background' => 0, 'background_error' => $reason], ['id' => $runId]);
    }

    public function runRights(): array
    {
        return [['voucher', 'read']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->row($runId);
        if ($run === null) {
            return null;
        }
        $finished = !\in_array($run['status'], $this->workingStatuses(), true);
        $done = (int) $run['created'] + (int) $run['removed'];
        // Codes redeemed or reserved in the meantime are not removed
        $total = $run['status'] === self::DONE ? $done : (int) $run['total'] + (int) $run['remove_total'];

        return RunProgress::ofRow($run, min($done, $total), $total, $finished, ['created' => (int) $run['created'], 'removed' => (int) $run['removed']]);
    }

    private function create(int $voucherId, string $mode, int $count, ?string $pattern): int
    {
        $voucher = $this->connection->fetchAssociative('SELECT modus FROM s_emarketing_vouchers WHERE id = ? FOR UPDATE', [$voucherId]);
        if ($voucher === false) {
            throw ProblemException::notFound('Unknown voucher.');
        }
        if ((int) $voucher['modus'] !== 1) {
            throw new ProblemException(409, 'Conflict', 'The voucher has one general code.', extensions: ['code' => 'not_individual']);
        }
        if ($this->openRun($voucherId) !== null) {
            throw new ProblemException(409, 'Conflict', 'Codes of this voucher are being created already.', extensions: ['code' => 'run_active']);
        }
        $checked = CodePattern::parse($pattern);
        if ($checked === null) {
            throw ProblemException::invalidFields([['field' => 'pattern', 'code' => 'invalid']]);
        }
        $old = $this->connection->fetchAssociative('SELECT COUNT(*) AS number, COALESCE(MAX(id), 0) AS last FROM s_emarketing_voucher_codes WHERE voucherID = ?', [$voucherId]);
        if (!$checked->isEnoughFor((int) ($old['number'] ?? 0) + $count)) {
            throw ProblemException::invalidFields([['field' => 'pattern', 'code' => 'too_simple']]);
        }
        $removable = $mode === self::REPLACE
            ? (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE voucherID = ? AND ' . self::REMOVABLE, [$voucherId])
            : 0;

        $this->connection->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE status IN (?) AND finished_at < ?',
            [[self::DONE, self::CANCELLED], (new DateTimeImmutable('-' . self::KEEP_DAYS . ' days'))->format('Y-m-d H:i:s')],
            [ArrayParameterType::STRING]
        );
        $this->connection->insert(self::TABLE, [
            'voucher_id' => $voucherId,
            'mode' => $mode,
            'pattern' => $pattern !== '' ? $pattern : null,
            'status' => self::CREATING,
            'background' => $count + $removable > self::DIRECT ? 1 : 0,
            'total' => $count,
            'remove_total' => $removable,
            'last_old_id' => (int) ($old['last'] ?? 0),
            'created_at' => self::now(),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $run
     */
    private function createStep(array $run): int
    {
        $pattern = CodePattern::parse($run['pattern'] !== null ? (string) $run['pattern'] : null);
        if ($pattern === null) {
            throw new ProblemException(409, 'Conflict', 'The pattern is invalid.', extensions: ['code' => 'pattern_invalid']);
        }
        $voucherId = (int) $run['voucher_id'];
        $open = (int) $run['total'] - (int) $run['created'];
        $wanted = min(self::STEP, $open);
        $created = 0;
        for ($attempt = 0; $created < $wanted && $attempt < self::MAX_ATTEMPTS; ++$attempt) {
            $created += $this->insert($voucherId, $pattern, $wanted - $created);
        }
        if ($created < $wanted) {
            throw new ProblemException(409, 'Conflict', 'Not enough free codes with this pattern.', extensions: ['code' => 'codes_exhausted']);
        }
        $this->connection->update(self::TABLE, ['created' => (int) $run['created'] + $created], ['id' => (int) $run['id']]);
        if ($created === $open) {
            if ($run['mode'] === self::REPLACE && (int) $run['remove_total'] > 0) {
                $this->connection->update(self::TABLE, ['status' => self::REMOVING], ['id' => (int) $run['id']]);
            } else {
                $this->finish($voucherId, (int) $run['id'], self::DONE);
            }
        }

        return $created;
    }

    /**
     * @param array<string, mixed> $run
     */
    private function removeStep(array $run): int
    {
        $voucherId = (int) $run['voucher_id'];
        $removed = $this->remove($voucherId, (int) $run['last_old_id']);
        $this->connection->update(self::TABLE, ['removed' => (int) $run['removed'] + $removed], ['id' => (int) $run['id']]);
        if ($removed < self::STEP) {
            $this->finish($voucherId, (int) $run['id'], self::DONE);
        }

        return $removed;
    }

    /**
     * @return int number of new codes; fewer than wanted if some exist already
     */
    private function insert(int $voucherId, CodePattern $pattern, int $wanted): int
    {
        $codes = [];
        for ($index = 0; $index < $wanted; ++$index) {
            $codes[] = $pattern->random();
        }
        $created = 0;
        foreach (array_chunk($codes, self::ROWS_PER_INSERT) as $chunk) {
            // The shop looks for a general code first, so an equal individual code could never be redeemed. The database
            // decides what is equal ("Ä" and "a" are the same to it); a chunk with such a code is drawn again
            if ($this->connection->fetchOne('SELECT 1 FROM s_emarketing_vouchers WHERE modus <> 1 AND vouchercode IN (?) LIMIT 1', [$chunk], [ArrayParameterType::STRING]) !== false) {
                continue;
            }
            // Codes that exist already, in upper or lower case, are left out by the unique key
            $created += (int) $this->connection->executeStatement(
                'INSERT IGNORE INTO s_emarketing_voucher_codes (voucherID, code, cashed) VALUES ' . implode(', ', array_fill(0, \count($chunk), '(?, ?, 0)')),
                array_merge(...array_map(static fn (string $code): array => [$voucherId, $code], $chunk))
            );
        }

        return $created;
    }

    /**
     * Removes up to {@see self::STEP} free codes.
     *
     * @param int|null $lastId only codes up to this id
     */
    private function remove(int $voucherId, ?int $lastId): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM s_emarketing_voucher_codes WHERE voucherID = ? AND ' . self::REMOVABLE . ($lastId !== null ? ' AND id <= ' . $lastId : '') . ' LIMIT ' . self::STEP,
            [$voucherId]
        );
    }

    private function handToBackground(int $runId): void
    {
        $this->connection->update(self::TABLE, ['background' => 1, 'background_error' => null], ['id' => $runId]);
    }

    /**
     * Closes a run. The voucher then says how many codes it has, as other parts of the shop show this number.
     */
    private function finish(int $voucherId, int $runId, string $status): void
    {
        $this->connection->update(self::TABLE, ['status' => $status, 'background' => 0, 'background_error' => null, 'finished_at' => self::now()], ['id' => $runId]);
        $voucher = $this->models->find(Voucher::class, $voucherId);
        if (!$voucher instanceof Voucher) {
            return;
        }
        $this->models->refresh($voucher);
        $voucher->setNumberOfUnits((int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE voucherID = ?', [$voucherId]));
        $this->models->flush();
        $this->models->detach($voucher);
    }

    /**
     * 404 or 409 if the run is not an unfinished one of this voucher.
     */
    private function open(int $voucherId, int $runId): void
    {
        $run = $this->row($runId);
        if ($run === null || (int) $run['voucher_id'] !== $voucherId) {
            throw ProblemException::notFound('Unknown run.');
        }
        if (!\in_array($run['status'], $this->workingStatuses(), true)) {
            throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
        }
    }

    /**
     * @return array{id: int, status: string, finished: bool, mode: string, total: int, created: int, removeTotal: int, removed: int, background: bool, backgroundError: string|null, createdAt: string, finishedAt: string|null}
     */
    private function get(int $runId): array
    {
        $run = $this->row($runId) ?? throw ProblemException::notFound('Unknown run.');

        return [
            'id' => $runId,
            'status' => (string) $run['status'],
            'finished' => !\in_array($run['status'], $this->workingStatuses(), true),
            'mode' => (string) $run['mode'],
            'total' => (int) $run['total'],
            'created' => (int) $run['created'],
            'removeTotal' => (int) $run['remove_total'],
            'removed' => (int) $run['removed'],
        ] + BackgroundRuns::present($run) + [
            'createdAt' => (string) $run['created_at'],
            'finishedAt' => $run['finished_at'] !== null ? (string) $run['finished_at'] : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $runId): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]) ?: null;
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
