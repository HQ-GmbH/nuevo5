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

namespace Nuevo5\AdminApi\NumberRange;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Shopware_Components_Config;

/**
 * What a number range (s_order_number) is for and which of its numbers are already given.
 *
 * @phpstan-type DocumentType array{id: int, name: string, key: string}
 * @phpstan-type Purpose array{kind: 'customers'|'orders'|'articles'|'documents'|'unused'|'unknown', documentTypes: list<DocumentType>, accounting: bool}
 * @phpstan-type Check array{number: int, next: int, nextLabel: string, highest: int|null, issuedAbove: int, nextTaken: bool, complete: bool, decision: 'allowed'|'confirm'|'refused'}
 */
final class NumberRanges
{
    /**
     * Largest value of the column, less one for the next number
     */
    public const MAX = 2147483646;

    /**
     * Ranges the shop is delivered with
     */
    private const CORE = ['user', 'invoice', 'doc_0', 'doc_1', 'doc_2', 'doc_3', 'articleordernumber', 'sSERVICE1', 'sSERVICE2', 'blogordernumber'];

    /**
     * Left over from Shopware 5, nothing takes a number from them
     */
    private const UNUSED = ['sSERVICE1', 'sSERVICE2', 'blogordernumber'];

    private const DIGITS = "'^[0-9]{1,10}$'";

    public function __construct(private readonly Connection $connection, private readonly Shopware_Components_Config $config)
    {
    }

    public static function isCore(string $name): bool
    {
        return \in_array($name, self::CORE, true);
    }

    /**
     * A range of the shop itself can number documents as well, e.g. invoices with the numbers of orders; "documentTypes"
     * then names them.
     *
     * @return Purpose
     */
    public function purpose(string $name): array
    {
        $types = $this->documentTypes()[$name] ?? [];
        $kind = match (true) {
            $name === 'user' => 'customers',
            $name === 'invoice' => 'orders',
            $name === 'articleordernumber' => 'articles',
            $types !== [] => 'documents',
            \in_array($name, self::UNUSED, true) => 'unused',
            default => 'unknown',
        };

        return [
            'kind' => $kind,
            'documentTypes' => $types,
            'accounting' => array_filter($types, static fn (array $type): bool => OrderDocuments::isAccounting($type['key'])) !== [],
        ];
    }

    /**
     * Ranges that document types of the shop need and that do not exist: creating such a document fails.
     *
     * @return list<array{name: string, documentTypes: list<DocumentType>}>
     */
    public function missing(): array
    {
        $existing = array_map(strval(...), $this->connection->fetchFirstColumn('SELECT name FROM s_order_number'));
        $missing = [];
        foreach ($this->documentTypes() as $name => $types) {
            if (!\in_array((string) $name, $existing, true)) {
                $missing[] = ['name' => (string) $name, 'documentTypes' => $types];
            }
        }

        return $missing;
    }

    /**
     * What happens if the range gets the value $number.
     *
     * @return Check
     */
    public function check(string $name, int $current, int $number): array
    {
        $purpose = $this->purpose($name);
        $highest = null;
        $above = 0;
        $nextTaken = false;
        // Nobody knows which numbers a plugin has given
        $complete = $purpose['kind'] !== 'unknown';
        $issued = $this->issued($purpose);
        if ($issued !== null) {
            [$sql, $parameters] = $issued;
            $row = $this->connection->fetchAssociative(
                'SELECT MAX(n.number) AS highest, COUNT(DISTINCT IF(n.number > :above, n.number, NULL)) AS above, MAX(n.number = :next) AS next_taken, MAX(n.number IS NULL) AS other FROM (' . $sql . ') n',
                $parameters + ['above' => $number, 'next' => $number + 1]
            );
            if ($row !== false) {
                $highest = $row['highest'] !== null ? (int) $row['highest'] : null;
                $above = (int) $row['above'];
                $nextTaken = (int) $row['next_taken'] === 1;
                $complete = (int) $row['other'] === 0;
            }
        }

        return [
            'number' => $number,
            'next' => $number + 1,
            'nextLabel' => ($purpose['kind'] === 'articles' ? $this->articlePrefix() : '') . ($number + 1),
            'highest' => $highest,
            'issuedAbove' => $above,
            'nextTaken' => $nextTaken,
            'complete' => $complete,
            'decision' => NumberRangeRule::decide($current, $number, $above, $purpose['accounting'], $purpose['kind'] === 'articles', $complete),
        ];
    }

    /**
     * Document types by the name of the range they take their number from, as the document component of the core does.
     * The cancellation has the number of the invoice, and with the e-invoice switched on a range of its own.
     *
     * @return array<string, list<DocumentType>>
     */
    private function documentTypes(): array
    {
        $ranges = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, numbers, `key` FROM s_core_documents ORDER BY id') as $row) {
            $type = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'key' => (string) $row['key']];
            $range = OrderDocuments::sharesInvoiceNumber($type['id'])
                ? EInvoiceService::CANCELLATION_NUMBER_RANGE
                : OrderDocuments::numberRange($type['id'], (string) $row['numbers']);
            $ranges[$range][] = $type;
        }

        return $ranges;
    }

    /**
     * Query of the numbers given so far. Numbers of digits count; for others, to which e.g. a plugin has added letters,
     * the number is NULL. Articles have many numbers of their own, there the others are left out.
     *
     * @param Purpose $purpose
     *
     * @return array{0: string, 1: array<string, int|string>}|null
     */
    private function issued(array $purpose): ?array
    {
        $column = static fn (string $column, string $from): string => 'SELECT CASE WHEN ' . $column . ' REGEXP ' . self::DIGITS . ' THEN CAST(' . $column . ' AS UNSIGNED) END AS number FROM ' . $from
            . (str_contains($from, ' WHERE ') ? ' AND ' : ' WHERE ') . $column . " <> ''";
        $parts = [];

        switch ($purpose['kind']) {
            case 'customers':
                // Also of deleted customers, their orders keep the number
                $parts = [$column('customernumber', 's_user'), $column('customernumber', 's_order_billingaddress')];
                break;
            case 'orders':
                $parts = [$column('ordernumber', 's_order')];
                break;
            case 'articles':
                $prefix = $this->articlePrefix();
                if ($prefix === '') {
                    return ['SELECT CAST(ordernumber AS UNSIGNED) AS number FROM s_articles_details WHERE ordernumber REGEXP ' . self::DIGITS, []];
                }
                $length = mb_strlen($prefix);

                return [
                    'SELECT CAST(SUBSTRING(ordernumber, ' . ($length + 1) . ') AS UNSIGNED) AS number FROM s_articles_details WHERE LEFT(ordernumber, ' . $length . ') = :prefix'
                        . ' AND SUBSTRING(ordernumber, ' . ($length + 1) . ') REGEXP ' . self::DIGITS,
                    ['prefix' => $prefix],
                ];
        }
        foreach ($purpose['documentTypes'] as $type) {
            $part = $column('d.docID', 's_order_documents d WHERE d.type = ' . $type['id']);
            if (OrderDocuments::sharesInvoiceNumber($type['id'])) {
                // Without the e-invoice a cancellation has the number of the invoice, not one of the range
                $part .= " AND NOT EXISTS (SELECT 1 FROM s_order_documents i JOIN s_core_documents t ON t.id = i.type AND t.`key` = 'invoice' WHERE i.orderID = d.orderID AND i.docID = d.docID)";
            }
            $parts[] = $part;
        }

        return $parts !== [] ? [implode(' UNION ', $parts), []] : null;
    }

    private function articlePrefix(): string
    {
        return (string) $this->config->get('backendAutoOrderNumberPrefix');
    }
}
