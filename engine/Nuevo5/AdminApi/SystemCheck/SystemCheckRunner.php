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

namespace Nuevo5\AdminApi\SystemCheck;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs checks and keeps their last results. A check that fails is "unknown" and never stops the others.
 *
 * @phpstan-import-type Detail from CheckResult
 *
 * @phpstan-type StoredResult array{status: string, count: int, details: list<Detail>, checkedAt: string}
 */
class SystemCheckRunner
{
    public const TABLE = 's_nuevo5_system_check_results';

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Without waiting: false if the check is already running somewhere else.
     */
    public function run(SystemCheck $check, CheckContext $context): bool
    {
        if ($check->live) {
            return true;
        }
        $lock = 'nuevo5_check_' . $check->key;
        if (!ShopLock::acquire($this->connection, $lock)) {
            return false;
        }
        try {
            $result = $this->evaluate($check, $context);
            $this->connection->executeStatement(
                'REPLACE INTO ' . self::TABLE . ' (check_key, status, finding_count, details, checked_at) VALUES (?, ?, ?, ?, ?)',
                [$check->key, $result->status->value, $result->count, json_encode($result->details, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE), $context->now->format('Y-m-d H:i:s')]
            );
        } finally {
            ShopLock::release($this->connection, $lock);
        }

        return true;
    }

    public function evaluate(SystemCheck $check, CheckContext $context): CheckResult
    {
        try {
            return $check->run($context);
        } catch (Throwable $exception) {
            // The message may contain SQL and paths: only for the log
            $this->logger->error(sprintf('System check "%s" failed: %s', $check->key, $exception->getMessage()), ['exception' => $exception]);

            return CheckResult::failed();
        }
    }

    /**
     * @return array<string, StoredResult> by check
     */
    public function results(): array
    {
        $results = [];
        foreach ($this->connection->fetchAllAssociative('SELECT * FROM ' . self::TABLE) as $row) {
            /** @var list<Detail>|null $details */
            $details = json_decode((string) $row['details'], true);
            $results[(string) $row['check_key']] = [
                'status' => (string) $row['status'],
                'count' => (int) $row['finding_count'],
                'details' => $details ?? [],
                'checkedAt' => (new DateTimeImmutable((string) $row['checked_at']))->format(DATE_ATOM),
            ];
        }

        return $results;
    }

    /**
     * Results of checks that do not exist any more.
     *
     * @param array<string, SystemCheck> $checks
     */
    public function forgetOthers(array $checks): void
    {
        foreach (array_keys($this->results()) as $key) {
            if (!isset($checks[$key])) {
                $this->connection->delete(self::TABLE, ['check_key' => $key]);
            }
        }
    }
}
