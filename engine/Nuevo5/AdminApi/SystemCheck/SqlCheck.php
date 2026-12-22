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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;

/**
 * Check in SQL, for data of which there may be a lot. The query returns "entity_id" and "reason", each pair once; the
 * acknowledged findings are left out in the database.
 *
 * @internal
 */
final class SqlCheck extends SystemCheck
{
    /**
     * Any reason without an entry of its own, e.g. the key of a customer group.
     */
    public const OTHER = '*';

    /**
     * The tables of the shop are utf8, the acknowledgements utf8mb4: without a fixed collation the comparison fails.
     */
    private const OPEN = 'FROM (%s) x WHERE NOT EXISTS (
        SELECT 1 FROM ' . Acknowledgements::TABLE . ' q
        WHERE q.check_key = :key AND q.entity_id = x.entity_id
          AND q.reason = CONVERT(x.reason USING utf8mb4) COLLATE utf8mb4_bin
          AND (q.expires_at IS NULL OR q.expires_at > :now))';

    /**
     * @param list<array{0: string, 1: string}>                        $rights
     * @param array<string, array{0: Severity, 1: string, 2?: string}> $reasons reason => [severity, kind of record, code
     *                                                                          of the text if it differs from the reason]
     */
    public function __construct(
        string $key,
        string $group,
        array $rights,
        private readonly Connection $connection,
        private readonly string $sql,
        private readonly array $reasons,
        bool $onDemand = false,
    ) {
        parent::__construct($key, $group, $rights, onDemand: $onDemand, listed: true);
    }

    public function sql(): string
    {
        return $this->sql;
    }

    public function run(CheckContext $context): CheckResult
    {
        $findings = [];
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT x.reason, COUNT(*) ' . sprintf(self::OPEN, $this->sql) . ' GROUP BY x.reason ORDER BY x.reason',
            $this->parameters($context)
        );
        foreach ($rows as $reason => $count) {
            $findings[] = $this->finding(0, (string) $reason, (int) $count);
        }

        return CheckResult::fromFindings($findings);
    }

    public function findings(CheckContext $context, int $limit, ?array $entityIds = null): array
    {
        if ($entityIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT x.entity_id, x.reason ' . sprintf(self::OPEN, $this->sql) . ($entityIds !== null ? ' AND x.entity_id IN (:ids)' : '') . ' ORDER BY x.entity_id, x.reason LIMIT ' . $limit,
            $this->parameters($context) + ($entityIds !== null ? ['ids' => $entityIds] : []),
            $entityIds !== null ? ['ids' => ArrayParameterType::INTEGER] : []
        );

        return array_map(fn (array $row): CheckFinding => $this->finding((int) $row['entity_id'], (string) $row['reason']), $rows);
    }

    private function finding(int $entityId, string $reason, int $count = 1): CheckFinding
    {
        $definition = $this->reasons[$reason] ?? $this->reasons[self::OTHER] ?? throw new LogicException(sprintf('System check "%s" does not know the reason "%s".', $this->key, $reason));

        return new CheckFinding($reason, $definition[0], $definition[2] ?? $reason, $entityId, $definition[1], count: $count);
    }

    /**
     * @return array{key: string, now: string}
     */
    private function parameters(CheckContext $context): array
    {
        return ['key' => $this->key, 'now' => $context->now->format('Y-m-d H:i:s')];
    }
}
