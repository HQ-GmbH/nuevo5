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

namespace Nuevo5\AdminApi\DocumentType;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\Components\Document\DocumentTypes;

/**
 * Reads a document type with its elements.
 *
 * @phpstan-type Element array{name: string, value: string, style: string, standard: bool}
 * @phpstan-type Stored array{id: int, name: string, key: string|null, numbers: string, template: string, left: int, right: int, top: int, bottom: int, pageBreak: int, elements: list<Element>}
 */
final class DocumentTypeReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The stored state. Elements of the core that are missing are empty; those of plugins come last.
     *
     * @param bool $lock locks the type until the end of the transaction
     *
     * @return Stored
     */
    public function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, name, `key`, numbers, template, `left`, `right`, `top`, `bottom`, pagebreak FROM s_core_documents WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown document type.');
        }
        $elements = [];
        foreach (array_keys(DocumentTypes::ELEMENTS) as $name) {
            $elements[$name] = ['name' => $name, 'value' => '', 'style' => '', 'standard' => true];
        }
        // Of two elements with the same name the last one counts, as for the document itself
        foreach ($this->connection->fetchAllAssociative("SELECT name, value, style FROM s_core_documents_box WHERE documentID = ? AND name <> '' ORDER BY id", [$id]) as $element) {
            $name = (string) $element['name'];
            $elements[$name] = ['name' => $name, 'value' => (string) $element['value'], 'style' => (string) $element['style'], 'standard' => isset(DocumentTypes::ELEMENTS[$name])];
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'key' => (string) $row['key'] !== '' ? (string) $row['key'] : null,
            'numbers' => (string) $row['numbers'],
            'template' => (string) $row['template'],
            'left' => (int) $row['left'],
            'right' => (int) $row['right'],
            'top' => (int) $row['top'],
            'bottom' => (int) $row['bottom'],
            'pageBreak' => (int) $row['pagebreak'],
            'elements' => array_values($elements),
        ];
    }

    /**
     * Locks several types until the end of the transaction, always in the same order: two requests that copy between the
     * same types in opposite directions would otherwise wait for each other. Call it before the first read of the
     * transaction, so that the reads that follow see what was saved before.
     *
     * @param list<int> $ids
     */
    public function lock(array $ids): void
    {
        $this->connection->fetchFirstColumn('SELECT id FROM s_core_documents WHERE id IN (?) ORDER BY id FOR UPDATE', [$ids], [ArrayParameterType::INTEGER]);
    }

    /**
     * @param Stored $stored
     */
    public static function fingerprint(array $stored): string
    {
        return ChangeGuard::fingerprint($stored);
    }

    /**
     * The type as the API answers it.
     *
     * @return array<string, mixed>
     */
    public function describe(int $id): array
    {
        $stored = $this->stored($id);
        $documents = DocumentTypes::documentCount($this->connection, $id);
        $delivered = DocumentTypes::isDelivered($id, $stored['key']);

        return $stored + [
            'delivered' => $delivered,
            'documentCount' => $documents,
            'deletable' => !$delivered && $documents === 0,
            // Old own types may have none; it can be set once
            'keyEditable' => $stored['key'] === null,
            'sharesInvoiceNumber' => OrderDocuments::sharesInvoiceNumber($id),
            'changed' => self::fingerprint($stored),
        ];
    }

    /**
     * @param Stored $stored
     *
     * @return list<string>
     */
    public static function elementNames(array $stored): array
    {
        return array_column($stored['elements'], 'name');
    }
}
