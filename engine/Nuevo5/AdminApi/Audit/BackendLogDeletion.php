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

namespace Nuevo5\AdminApi\Audit;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Deletes entries of the backend log, for the new and the Ext JS backend. Entries about deletions and about exports of
 * personal data stay until their retention period ends, so that nobody can remove the trace.
 */
class BackendLogDeletion
{
    public const KEY = 'Backend log: entries deleted';

    /**
     * Keys of the entries nobody can delete by hand
     */
    public const KEPT = [self::KEY, ListExportLog::KEY];

    public function __construct(
        private readonly Connection $connection,
        private readonly BackendLog $log,
    ) {
    }

    /**
     * @param non-empty-list<int> $ids
     *
     * @return array{deleted: int, kept: int} an entry deleted in the meantime counts in neither
     */
    public function delete(array $ids, AdminApiContext $context, Request $request): array
    {
        return $this->connection->transactional(function () use ($ids, $context, $request): array {
            $deleted = (int) $this->connection->executeStatement(
                'DELETE FROM s_core_log WHERE id IN (:ids) AND `key` NOT IN (:kept)',
                ['ids' => $ids, 'kept' => self::KEPT],
                ['ids' => ArrayParameterType::INTEGER, 'kept' => ArrayParameterType::STRING]
            );
            $kept = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_log WHERE id IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
            if ($deleted > 0) {
                $this->log->write(self::KEY, sprintf('%d entries (ids %d to %d), %s', $deleted, min($ids), max($ids), BackendLog::actor($context)), $context, $request);
            }

            return ['deleted' => $deleted, 'kept' => $kept];
        });
    }
}
