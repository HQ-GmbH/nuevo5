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

use ArrayObject;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Document\DerivedContent;
use Nuevo5\Components\Document\DocumentContent;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\Document\DocumentPartyReader;
use Nuevo5\Components\Document\DocumentPosition;
use Nuevo5\Components\Document\DocumentPositions;
use Shopware_Models_Document_Order;
use Throwable;

/**
 * Loads documents of the shop for the DATEV export, a block at a time. The positions come from the same model as the
 * PDF and the e-invoice (Shopware_Models_Document_Order, shipping costs as positions), so the tax rates and amounts
 * are those of the document logic of the shop. Countries and VAT ID are the ones stored with the document.
 *
 * Only documents from before their positions were stored ({@see DocumentPositions}) are read from the current order: if
 * it still has the amount of the document, with the same positions a cancellation gets ({@see DerivedContent}), so that
 * invoice and cancellation cancel each other out on every account.
 */
class DatevDocumentLoader
{
    /**
     * @param (Closure(int): list<array<mixed>>)|null $positions positions of an order (for tests)
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?Closure $positions = null,
        private readonly ?DocumentPositions $stored = null,
    ) {
    }

    /**
     * Documents with these IDs; documents that cannot be read are returned as messages.
     *
     * @param list<int> $ids
     *
     * @return array{documents: array<int, DatevDocument>, failed: array<int, string>}
     */
    public function load(array $ids): array
    {
        $stored = $ids === [] ? [] : ($this->stored?->find($ids) ?? []);

        return $this->read($ids, $stored, $this->preceding($stored));
    }

    /**
     * Bank account of the customer of an order (customer master data, only if the settings allow it): from the payment
     * data of the order (s_core_payment_instance), otherwise from the payment data of the customer for the payment
     * method of the order (s_core_payment_data), as for the direct debit of the e-invoice.
     *
     * @return array{iban: string, bic: string}
     */
    public function bankAccount(int $orderId, int $customerId, int $paymentId): array
    {
        $rows = [];
        if ($orderId > 0) {
            $rows[] = $this->connection->fetchAssociative('SELECT iban, bic FROM s_core_payment_instance WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$orderId]);
        }
        if ($customerId > 0 && $paymentId > 0) {
            $rows[] = $this->connection->fetchAssociative('SELECT iban, bic FROM s_core_payment_data WHERE user_id = ? AND payment_mean_id = ? ORDER BY id DESC LIMIT 1', [$customerId, $paymentId]);
        }
        foreach ($rows as $row) {
            $iban = \is_array($row) ? strtoupper((string) preg_replace('/\s+/', '', (string) ($row['iban'] ?? ''))) : '';
            if ($iban !== '') {
                return ['iban' => $iban, 'bic' => strtoupper(trim((string) ($row['bic'] ?? '')))];
            }
        }

        return ['iban' => '', 'bic' => ''];
    }

    /**
     * EU countries for which the shop has active tax rules, i.e. charges the tax of the destination country.
     *
     * @return list<string>
     */
    public function ossCountries(string $sellerCountry): array
    {
        return DocumentPartyReader::countriesWithTaxRules($this->connection, $sellerCountry);
    }

    /**
     * Invoice and earlier corrections of each correction in a foreign currency.
     *
     * @param array<int, array{content: DocumentContent, intact: bool, createdAt: string}> $stored
     *
     * @return array<int, list<DatevDocument>>
     */
    private function preceding(array $stored): array
    {
        $invoices = [];
        foreach ($stored as $id => $row) {
            if ($row['content']->invoiceId !== null && $row['content']->currency !== 'EUR') {
                $invoices[$id] = $row['content']->invoiceId;
            }
        }
        if ($invoices === []) {
            return [];
        }
        $corrections = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT document_id, invoice_document_id FROM ' . DocumentPositions::CONTENTS . ' WHERE invoice_document_id IN (?) ORDER BY document_id',
            [array_values(array_unique($invoices))],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $corrections[(int) $row['invoice_document_id']][] = (int) $row['document_id'];
        }
        $needed = array_values(array_unique([...array_values($invoices), ...array_merge(...array_values($corrections))]));
        $contents = $this->stored?->find($needed) ?? [];
        $documents = $this->read($needed, $contents, [])['documents'];
        $result = [];
        foreach ($invoices as $id => $invoiceId) {
            $chain = [$invoiceId, ...array_filter($corrections[$invoiceId] ?? [], static fn (int $other): bool => $other < $id)];
            $list = [];
            foreach ($chain as $other) {
                // All of them or none: with a gap nobody knows what is left
                if (!isset($documents[$other]) || !$documents[$other]->storedPositions) {
                    continue 2;
                }
                $list[] = $documents[$other];
            }
            $result[$id] = $list;
        }

        return $result;
    }

    /**
     * @param list<int>                                                                    $ids
     * @param array<int, array{content: DocumentContent, intact: bool, createdAt: string}> $stored
     * @param array<int, list<DatevDocument>>                                              $preceding
     *
     * @return array{documents: array<int, DatevDocument>, failed: array<int, string>}
     */
    private function read(array $ids, array $stored, array $preceding): array
    {
        if ($ids === []) {
            return ['documents' => [], 'failed' => []];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT d.id, d.date, d.docID, d.amount, d.orderID, t.`key` AS type_key, c.reference_number,
                    o.ordernumber, o.ordertime, o.userID, o.paymentID, o.taxfree, o.currency, o.currencyFactor,
                    u.customernumber, u.customergroup, u.email, b.street, b.zipcode, b.city,
                    b.company, b.firstname, b.lastname, b.ustid, bc.countryiso AS billing_country, sc.countryiso AS shipping_country,
                    (SELECT COUNT(*) FROM s_order_documents i JOIN s_core_documents it ON it.id = i.type AND it.`key` = 'invoice'
                     WHERE i.orderID = d.orderID AND i.docID = d.docID) AS shares_invoice_number
             FROM s_order_documents d
             JOIN s_core_documents t ON t.id = d.type
             LEFT JOIN " . DocumentLog::DOCUMENTS . ' c ON c.document_id = d.id
             LEFT JOIN s_order o ON o.id = d.orderID
             LEFT JOIN s_user u ON u.id = o.userID
             LEFT JOIN s_order_billingaddress b ON b.orderID = o.id
             LEFT JOIN s_core_countries bc ON bc.id = b.countryID
             LEFT JOIN s_order_shippingaddress s ON s.orderID = o.id
             LEFT JOIN s_core_countries sc ON sc.id = s.countryID
             WHERE d.id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER]
        );
        $baseCurrency = (string) $this->connection->fetchOne('SELECT currency FROM s_core_currencies WHERE standard = 1 ORDER BY id LIMIT 1');

        $documents = [];
        $failed = [];
        $models = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if ($row['ordernumber'] === null) {
                $failed[$id] = 'Bestellung des Belegs nicht gefunden.';
                continue;
            }
            $orderId = (int) $row['orderID'];
            $content = $stored[$id]['content'] ?? null;
            if ($content !== null && !$stored[$id]['intact']) {
                $failed[$id] = 'Die gespeicherten Positionen des Belegs wurden verändert (Prüfsumme). Aus einer Datensicherung wiederherstellen.';
                continue;
            }
            $parties = $content?->parties;
            $amountCents = abs((int) round((float) $row['amount'] * 100));
            $positions = [];
            if ($content === null) {
                try {
                    if ($this->positions !== null) {
                        $positions = ($this->positions)($orderId);
                    } else {
                        $models[$orderId] ??= DerivedContent::model($orderId);
                        $content = DerivedContent::of($models[$orderId], $amountCents)?->content;
                        $positions = $content === null ? self::documentPositions($models[$orderId]) : [];
                    }
                } catch (Throwable $exception) {
                    $failed[$id] = 'Positionen der Bestellung nicht lesbar: ' . mb_substr($exception->getMessage(), 0, 200);
                    continue;
                }
            }
            $billing = $parties !== null ? $parties->billingCountry : strtoupper(trim((string) $row['billing_country']));
            $shipping = $parties !== null ? $parties->shippingCountry : strtoupper(trim((string) ($row['shipping_country'] ?? '')));
            // The address of the document, for older documents the one of the order
            $address = $parties?->billingAddress;
            $customer = [];
            foreach (['street', 'zipcode', 'city', 'company', 'firstname', 'lastname'] as $field) {
                $customer[$field] = trim($address === null ? (string) $row[$field] : $address->text($field));
            }
            $type = (string) $row['type_key'];
            $documents[$id] = new DatevDocument(
                id: $id,
                type: $type,
                number: trim((string) $row['docID']),
                date: self::date((string) $row['date']),
                amountCents: $amountCents,
                orderId: $orderId,
                orderNumber: (string) $row['ordernumber'],
                orderDate: self::date((string) $row['ordertime']),
                customerId: (int) $row['userID'],
                customerNumber: trim((string) $row['customernumber']),
                customerGroup: (string) $row['customergroup'],
                customerName: $customer['company'] !== '' ? $customer['company'] : trim($customer['firstname'] . ' ' . $customer['lastname']),
                billingCountry: $billing,
                shippingCountry: $shipping !== '' ? $shipping : $billing,
                vatId: $parties !== null ? $parties->vatId : (string) $row['ustid'],
                taxFree: $content === null ? (bool) $row['taxfree'] : $content->taxFree,
                currency: $content === null ? strtoupper((string) $row['currency']) : $content->currency,
                currencyFactor: $content === null ? (float) $row['currencyFactor'] : $content->currencyFactor,
                positions: $content === null ? $positions : self::storedPositions($content),
                baseCurrency: $baseCurrency !== '' ? strtoupper($baseCurrency) : 'EUR',
                sharesInvoiceNumber: $type === DatevDocument::TYPE_CANCELLATION && (int) $row['shares_invoice_number'] > 0,
                address: $customer + ['email' => (string) $row['email'], 'paymentId' => (string) (int) $row['paymentID']],
                storedPositions: $content !== null,
                referenceNumber: $type === DatevDocument::TYPE_INVOICE ? '' : trim((string) $row['reference_number']),
                taxCountry: $parties?->taxCountry,
                preceding: $preceding[$id] ?? [],
            );
        }
        foreach ($ids as $id) {
            if (!isset($documents[$id]) && !isset($failed[$id])) {
                $failed[$id] = 'Beleg nicht gefunden.';
            }
        }

        return ['documents' => $documents, 'failed' => $failed];
    }

    /**
     * @return list<array<mixed>>
     */
    private static function documentPositions(Shopware_Models_Document_Order $order): array
    {
        $positions = $order->__get('positions');
        $list = $positions instanceof ArrayObject ? $positions->getArrayCopy() : (\is_array($positions) ? $positions : []);
        $result = [];
        foreach ($list as $position) {
            $position = $position instanceof ArrayObject ? $position->getArrayCopy() : (array) $position;
            // Shipping costs are added by processOrder() without the ID of an order position
            $position['shipping'] = !isset($position['id']) && (int) ($position['modus'] ?? 0) === 1;
            $result[] = array_intersect_key($position, array_flip(['quantity', 'amount_netto', 'tax', 'taxID', 'articleTaxID', 'modus', 'articleordernumber', 'name', 'shipping', 'voucher_type']));
        }

        return $result;
    }

    /**
     * Positions as they were stored with the document.
     *
     * @return list<array<mixed>>
     */
    private static function storedPositions(DocumentContent $content): array
    {
        return array_map(static fn (DocumentPosition $position): array => [
            'position' => $position->position,
            'invoicePosition' => $position->invoicePosition,
            'quantity' => $position->quantity,
            'amount_netto' => $position->netCents / 100,
            'amount' => $position->grossCents / 100,
            'tax' => $position->taxRate,
            'taxID' => $position->taxId,
            'articleTaxID' => $position->taxId,
            'modus' => $position->modus,
            'voucher_type' => $position->voucherType,
            'articleordernumber' => $position->number,
            'name' => $position->name,
            'shipping' => $position->kind === DocumentPosition::SHIPPING,
        ], $content->positions);
    }

    private static function date(string $value): DateTimeImmutable
    {
        $date = date_create_immutable($value);

        return $date === false ? new DateTimeImmutable('@0') : $date->setTime(0, 0);
    }
}
