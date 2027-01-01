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

namespace Nuevo5\Components\Document;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;

/**
 * Stores and reads the positions of accounting documents (s_nuevo5_document_contents, s_nuevo5_document_positions). The
 * only place that writes them: there is no way to change them, no Doctrine model and no API. A checksum shows changes made
 * directly in the database.
 */
final class DocumentPositions
{
    public const CONTENTS = 's_nuevo5_document_contents';

    public const POSITIONS = 's_nuevo5_document_positions';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Stores the positions of a document just created, or those derived for an old invoice.
     *
     * @param bool $aborted the row of the document was left behind by a creation that was aborted before it had a number
     */
    public function save(int $documentId, DocumentContent $content, bool $aborted = false): void
    {
        if ($aborted) {
            $this->connection->delete(self::POSITIONS, ['document_id' => $documentId]);
            $this->connection->delete(self::CONTENTS, ['document_id' => $documentId]);
        } elseif ($this->connection->fetchOne('SELECT 1 FROM ' . self::CONTENTS . ' WHERE document_id = ?', [$documentId]) !== false) {
            throw new LogicException('The positions of a document are not changed.');
        }
        foreach ($content->positions as $position) {
            $this->connection->insert(self::POSITIONS, ['document_id' => $documentId] + $position->toRow());
        }
        $this->connection->insert(self::CONTENTS, [
            'document_id' => $documentId,
            'sha256' => $content->checksum($documentId),
            'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ] + $content->toRow());
    }

    /**
     * Stored positions by id of the document; documents from before they were stored are missing.
     *
     * @param list<int> $documentIds
     *
     * @return array<int, array{content: DocumentContent, intact: bool, createdAt: string}> intact: false if they do not match the checksum
     */
    public function find(array $documentIds): array
    {
        $found = [];
        foreach (array_chunk($documentIds, 1000) as $ids) {
            $positions = [];
            foreach ($this->connection->fetchAllAssociative('SELECT * FROM ' . self::POSITIONS . ' WHERE document_id IN (?) ORDER BY document_id, position', [$ids], [ArrayParameterType::INTEGER]) as $row) {
                $positions[(int) $row['document_id']][] = DocumentPosition::fromRow($row);
            }
            foreach ($this->connection->fetchAllAssociative('SELECT * FROM ' . self::CONTENTS . ' WHERE document_id IN (?) ORDER BY document_id', [$ids], [ArrayParameterType::INTEGER]) as $row) {
                $id = (int) $row['document_id'];
                $content = DocumentContent::fromRow($row, $positions[$id] ?? []);
                $found[$id] = ['content' => $content, 'intact' => hash_equals((string) $row['sha256'], $content->checksum($id)), 'createdAt' => (string) $row['created_at']];
            }
        }

        return $found;
    }

    /**
     * Compares the stored positions of all documents with their checksums. Also finds documents whose positions are there,
     * but not their head, and the other way round.
     *
     * @return iterable<array{id: int, orderId: int, number: string, intact: bool}>
     */
    public function verify(): iterable
    {
        $last = 0;
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT ids.document_id, doc.orderID, doc.docID FROM (
                     SELECT document_id FROM ' . self::CONTENTS . ' WHERE document_id > ?
                     UNION SELECT document_id FROM ' . self::POSITIONS . ' WHERE document_id > ?
                 ) ids LEFT JOIN s_order_documents doc ON doc.id = ids.document_id ORDER BY ids.document_id LIMIT 500',
                [$last, $last]
            );
            $contents = $this->find(array_map(static fn (array $row): int => (int) $row['document_id'], $rows));
            foreach ($rows as $row) {
                $last = (int) $row['document_id'];
                yield [
                    'id' => $last,
                    'orderId' => (int) $row['orderID'],
                    'number' => (string) $row['docID'],
                    'intact' => $row['orderID'] !== null && ($contents[$last]['intact'] ?? false),
                ];
            }
        } while ($rows !== []);
    }
}
