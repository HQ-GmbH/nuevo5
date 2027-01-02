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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Voucher\VoucherType;

/**
 * Reads a voucher in the form of the API. Lists are stored as text: articles as ";SW1;SW2;", customer streams as
 * "|1|2|".
 */
class VoucherDetails
{
    public const ATTRIBUTES = 's_emarketing_vouchers_attributes';

    /**
     * How often a voucher "v" was redeemed, counted as the shop does it: a general code by the positions of the
     * finished orders, individual codes by their state.
     */
    public const REDEEMED = "(CASE WHEN v.modus = 1
        THEN (SELECT COUNT(*) FROM s_emarketing_voucher_codes rc WHERE rc.voucherID = v.id AND rc.cashed = 1)
        ELSE (SELECT COUNT(*) FROM s_order_details rd WHERE rd.articleordernumber = v.ordercode AND rd.ordernumber <> '0') END)";

    /**
     * What a customer notices: "exhausted" if a general code was used as often as allowed or all individual codes are
     * redeemed, "no_codes" if there are no individual codes yet.
     */
    public const STATUS = "(CASE WHEN v.valid_to < CURDATE() THEN 'expired'
        WHEN v.valid_from > CURDATE() THEN 'planned'
        WHEN v.modus = 1 AND NOT EXISTS (SELECT 1 FROM s_emarketing_voucher_codes nc WHERE nc.voucherID = v.id) THEN 'no_codes'
        WHEN v.modus = 1 AND NOT EXISTS (SELECT 1 FROM s_emarketing_voucher_codes sc WHERE sc.voucherID = v.id AND sc.cashed <> 1) THEN 'exhausted'
        WHEN v.modus <> 1 AND v.numberofunits <= (SELECT COUNT(*) FROM s_order_details sd WHERE sd.articleordernumber = v.ordercode AND sd.ordernumber <> '0') THEN 'exhausted'
        ELSE 'active' END)";

    /**
     * Amounts of vouchers are in the currency of the default shop, other shops convert them.
     */
    public const CURRENCY = '(SELECT cu.currency FROM s_core_shops cs INNER JOIN s_core_currencies cu ON cu.id = cs.currency_id WHERE cs.`default` = 1 LIMIT 1)';

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributes,
        private readonly VoucherCodeRuns $runs,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT v.*, ' . self::REDEEMED . ' AS redeemed, ' . self::STATUS . ' AS status, ' . self::CURRENCY . ' AS currency
             FROM s_emarketing_vouchers v WHERE v.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown voucher.');
        }
        $individual = (int) $row['modus'] === 1;

        return ['id' => $id] + self::fields($row) + [
            'currency' => $row['currency'] !== null ? (string) $row['currency'] : null,
            'redeemed' => (int) $row['redeemed'],
            'status' => (string) $row['status'],
            'codes' => $individual ? $this->codeCounts($id) : null,
            'run' => $individual ? $this->runs->openRun($id) : null,
            'attributes' => (object) $this->attributes->values(self::ATTRIBUTES, $id, $this->attributeFields($context)),
            'changed' => $this->fingerprint($row),
        ];
    }

    /**
     * Editable fields of a stored row.
     *
     * @param array<string, mixed> $row
     *
     * @return array{description: string, type: string, mode: string, voucherCode: string|null, orderCode: string, numberOfUnits: int, perCustomer: int, percental: bool, value: float, minimumCharge: float, shippingFree: bool, validFrom: string|null, validTo: string|null, tax: string, manufacturerId: int|null, strict: bool, articleNumbers: list<string>, shopId: int|null, customerGroupId: int|null, customerStreamIds: list<int>}
     */
    public static function fields(array $row): array
    {
        $individual = (int) $row['modus'] === 1;
        $tax = (string) $row['taxconfig'];

        return [
            'description' => (string) $row['description'],
            'type' => VoucherType::ofStored($row['voucher_type'])->value ?? VoucherInput::NO_TYPE,
            'mode' => $individual ? VoucherInput::INDIVIDUAL : VoucherInput::GENERAL,
            'voucherCode' => !$individual && (string) $row['vouchercode'] !== '' ? (string) $row['vouchercode'] : null,
            'orderCode' => (string) $row['ordercode'],
            'numberOfUnits' => (int) $row['numberofunits'],
            'perCustomer' => (int) $row['numorder'],
            'percental' => (int) $row['percental'] === 1,
            'value' => (float) $row['value'],
            'minimumCharge' => (float) $row['minimumcharge'],
            'shippingFree' => (int) $row['shippingfree'] === 1,
            'validFrom' => self::day($row['valid_from']),
            'validTo' => self::day($row['valid_to']),
            // The shop treats an empty value like "default"
            'tax' => $tax !== '' ? $tax : 'default',
            'manufacturerId' => self::id($row['bindtosupplier']),
            'strict' => (int) $row['strict'] === 1,
            'articleNumbers' => self::split(';', $row['restrictarticles']),
            'shopId' => self::id($row['subshopID']),
            'customerGroupId' => self::id($row['customergroup']),
            'customerStreamIds' => array_map(intval(...), self::split('|', $row['customer_stream_ids'])),
        ];
    }

    /**
     * Value of "changed": the editable fields with the free text fields, but without the number of individual codes,
     * which changes while codes are created.
     *
     * @param array<string, mixed> $row
     */
    public function fingerprint(array $row): string
    {
        $fields = self::fields($row);
        if ($fields['mode'] === VoucherInput::INDIVIDUAL) {
            unset($fields['numberOfUnits']);
        }
        $attributes = $this->connection->fetchAssociative('SELECT * FROM ' . self::ATTRIBUTES . ' WHERE voucherID = ?', [(int) $row['id']]) ?: [];
        unset($attributes['id'], $attributes['voucherID']);

        // A missing row is the same as one without values
        return ChangeGuard::fingerprint($fields + ['attributes' => array_filter($attributes, static fn (mixed $value): bool => $value !== null)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
    }

    public static function day(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? substr($value, 0, 10) : null;
    }

    /**
     * Codes of a voucher by state. "inCart" are free ones a customer has in the cart at the moment.
     *
     * @return array{total: int, free: int, reserved: int, redeemed: int, inCart: int}
     */
    private function codeCounts(int $id): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS total, SUM(cashed = 1) AS redeemed, SUM(cashed = 0 AND userID IS NULL) AS free FROM s_emarketing_voucher_codes WHERE voucherID = ?',
            [$id]
        );
        $total = (int) ($row['total'] ?? 0);
        $redeemed = (int) ($row['redeemed'] ?? 0);
        $free = (int) ($row['free'] ?? 0);

        return [
            'total' => $total,
            'free' => $free,
            'reserved' => $total - $free - $redeemed,
            'redeemed' => $redeemed,
            'inCart' => $free > 0 ? VoucherCodeRuns::countInCart($this->connection, $id) : 0,
        ];
    }

    /**
     * @param non-empty-string $separator
     *
     * @return list<string>
     */
    private static function split(string $separator, mixed $value): array
    {
        return array_values(array_filter(array_map(trim(...), explode($separator, \is_string($value) ? $value : '')), static fn (string $part): bool => $part !== ''));
    }

    private static function id(mixed $value): ?int
    {
        return (int) $value > 0 ? (int) $value : null;
    }
}
