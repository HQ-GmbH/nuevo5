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

namespace Nuevo5\Components\Datev;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Throwable;

/**
 * Documents of the final exports: a document in s_nuevo5_datev_documents is not exported again. Lifting this needs the
 * privilege "datev"/"unlock" and is logged; the documents of that export are then exported again. None of this allows
 * changing a document: that is ruled out from the start, exported or not, see {@see \Nuevo5\Components\Document\DocumentLock}.
 */
class DatevLock
{
    public const DOCUMENTS = 's_nuevo5_datev_documents';

    public const EXPORTS = 's_nuevo5_datev_exports';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Number of the final export of a document, or null.
     */
    public function exportOf(int $documentId): ?int
    {
        try {
            $exportId = $this->connection->fetchOne('SELECT export_id FROM ' . self::DOCUMENTS . ' WHERE document_id = ?', [$documentId]);
        } catch (Throwable) {
            // Table missing before the migration: nothing is locked
            return null;
        }

        return $exportId === false || $exportId === null ? null : (int) $exportId;
    }

    /**
     * Reverses a final export: its documents are exported again with the next one. The export with its evidence stays.
     * Returns the number of documents.
     */
    public function unlock(int $exportId, string $userName, string $reason, DatevSettingsStore $store): int
    {
        $export = $this->connection->fetchAssociative('SELECT id, unlocked_at FROM ' . self::EXPORTS . ' WHERE id = ?', [$exportId]);
        if ($export === false) {
            throw new RuntimeException('Unbekannter Export.');
        }
        if ($export['unlocked_at'] !== null) {
            throw new RuntimeException('Dieser Export ist bereits aufgehoben.');
        }
        $this->connection->beginTransaction();
        try {
            $count = (int) $this->connection->executeStatement('DELETE FROM ' . self::DOCUMENTS . ' WHERE export_id = ?', [$exportId]);
            // The customer accounts of this export are delivered again with the next one
            $this->connection->executeStatement('DELETE FROM ' . DatevRuns::DEBTORS . ' WHERE export_id = ?', [$exportId]);
            $this->connection->update(self::EXPORTS, [
                'unlocked_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                'unlocked_by' => mb_substr($userName, 0, 255),
                'unlock_reason' => mb_substr($reason, 0, 2000),
            ], ['id' => $exportId]);
            $store->log('unlock', $userName, $exportId, sprintf('%d Belege freigegeben. Grund: %s', $count, $reason), LogMessage::UNLOCK, ['count' => $count, 'reason' => $reason]);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return $count;
    }
}
