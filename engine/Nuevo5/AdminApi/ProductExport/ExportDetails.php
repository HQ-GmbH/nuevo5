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

namespace Nuevo5\AdminApi\ProductExport;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads product exports (s_export) in the form of the API.
 *
 * @phpstan-type Stored array{name: string, active: bool, fileName: string, formatId: int, encodingId: int, interval: int, shopId: int|null, categoryId: int|null, customerGroupId: int|null, currencyId: int|null, partnerId: string, allVariants: bool, activeOnly: bool, withImageOnly: bool, aboveMinStock: bool, minStock: int|null, minPrice: float|null, limit: int|null, ownFilter: string|null, header: string, body: string, footer: string, blockedCategoryIds: list<int>, blockedManufacturerIds: list<int>, blockedArticleIds: list<int>}
 */
class ExportDetails
{
    public const ATTRIBUTES = 's_export_attributes';

    public const RESOURCE = 'productfeed';

    public const TEMPLATES = ['header', 'body', 'footer'];

    /**
     * Column and property of the model by field
     */
    public const FIELDS = [
        'name' => ['name', 'name'],
        'active' => ['active', 'active'],
        'fileName' => ['filename', 'fileName'],
        'formatId' => ['formatID', 'formatId'],
        'encodingId' => ['encodingID', 'encodingId'],
        'interval' => ['interval', 'interval'],
        // "multishopID" is not used by the export
        'shopId' => ['languageID', 'languageId'],
        'categoryId' => ['categoryID', 'categoryId'],
        'customerGroupId' => ['customergroupID', 'customerGroupId'],
        'currencyId' => ['currencyID', 'currencyId'],
        'partnerId' => ['partnerID', 'partnerId'],
        'allVariants' => ['variant_export', 'variantExport'],
        'activeOnly' => ['active_filter', 'activeFilter'],
        'withImageOnly' => ['image_filter', 'imageFilter'],
        'aboveMinStock' => ['stockmin_filter', 'stockMinFilter'],
        'minStock' => ['instock_filter', 'instockFilter'],
        'minPrice' => ['price_filter', 'priceFilter'],
        'limit' => ['count_filter', 'countFilter'],
        'ownFilter' => ['own_filter', 'ownFilter'],
        'header' => ['header', 'header'],
        'body' => ['body', 'body'],
        'footer' => ['footer', 'footer'],
    ];

    /**
     * Records that are left out: table, column and table of the records by field
     */
    public const LISTS = [
        'blockedCategoryIds' => ['s_export_categories', 'categoryID', 's_categories'],
        'blockedManufacturerIds' => ['s_export_suppliers', 'supplierID', 's_articles_supplier'],
        'blockedArticleIds' => ['s_export_articles', 'articleID', 's_articles'],
    ];

    /**
     * A new export: inactive, main articles that are active, as UTF-8, a new file once a day
     */
    public const DEFAULTS = [
        'name' => '', 'active' => false, 'fileName' => '', 'formatId' => 1, 'encodingId' => 2, 'interval' => 86400,
        'shopId' => null, 'categoryId' => null, 'customerGroupId' => null, 'currencyId' => null, 'partnerId' => '',
        'allVariants' => false, 'activeOnly' => true, 'withImageOnly' => false, 'aboveMinStock' => false,
        'minStock' => null, 'minPrice' => null, 'limit' => null, 'ownFilter' => null, 'header' => '', 'body' => '', 'footer' => '',
    ];

    public function __construct(private readonly Connection $connection, private readonly AttributeForm $attributes)
    {
    }

    /**
     * The own filter is only part of the answer with the privilege "sqli"; without it the client learns that there is one.
     *
     * @return array<string, mixed>
     */
    public function load(int $id, AdminApiContext $context, Request $request): array
    {
        $row = $this->row($id);
        $fields = $this->fields($row);
        $attributes = $this->attributeValues($id, $context);
        $mayUseSql = self::mayUseSql($context);
        $missing = fn (string $table, ?int $record): bool => $record !== null && $this->connection->fetchOne('SELECT 1 FROM ' . $table . ' WHERE id = ?', [$record]) === false;
        $runId = $this->connection->fetchOne('SELECT id FROM ' . ExportRuns::TABLE . " WHERE export_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$id]);

        return ['id' => $id] + ($mayUseSql ? [] : ['ownFilter' => null]) + $fields + [
            'hasOwnFilter' => $fields['ownFilter'] !== null,
            'ownFilterEditable' => $mayUseSql,
            'url' => self::address($row, $request),
            'lastExport' => self::date($row['last_export']),
            'articleCount' => (int) $row['count_articles'],
            'shopInactive' => $fields['shopId'] !== null && $this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ? AND active = 1', [$fields['shopId']]) === false,
            'categoryMissing' => $missing('s_categories', $fields['categoryId']),
            'customerGroupMissing' => $missing('s_core_customergroups', $fields['customerGroupId']),
            'currencyMissing' => $missing('s_core_currencies', $fields['currencyId']),
            'runId' => $runId !== false ? (int) $runId : null,
            'attributes' => (object) $attributes,
            'changed' => self::fingerprint($fields, $attributes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_export WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? $row : throw ProblemException::notFound('Unknown product export.');
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Stored
     */
    public function fields(array $row): array
    {
        $id = static fn (mixed $value): ?int => (int) $value > 0 ? (int) $value : null;
        $lists = ['blockedCategoryIds' => [], 'blockedManufacturerIds' => [], 'blockedArticleIds' => []];
        foreach (self::LISTS as $field => [$table, $column, $records]) {
            // Without records that no longer exist: they block nothing
            $lists[$field] = array_map(intval(...), $this->connection->fetchFirstColumn(
                'SELECT l.' . $column . ' FROM ' . $table . ' l JOIN ' . $records . ' r ON r.id = l.' . $column . ' WHERE l.feedID = ? ORDER BY l.' . $column,
                [$row['id']]
            ));
        }

        return [
            'name' => (string) $row['name'],
            'active' => (int) $row['active'] === 1,
            'fileName' => (string) $row['filename'],
            'formatId' => (int) $row['formatID'],
            'encodingId' => (int) $row['encodingID'],
            'interval' => (int) $row['interval'],
            'shopId' => $id($row['languageID']),
            'categoryId' => $id($row['categoryID']),
            'customerGroupId' => $id($row['customergroupID']),
            'currencyId' => $id($row['currencyID']),
            'partnerId' => (string) $row['partnerID'],
            'allVariants' => (int) $row['variant_export'] === 2,
            'activeOnly' => (int) $row['active_filter'] !== 0,
            'withImageOnly' => (int) $row['image_filter'] !== 0,
            'aboveMinStock' => (int) $row['stockmin_filter'] !== 0,
            'minStock' => (int) $row['instock_filter'] ?: null,
            'minPrice' => (float) $row['price_filter'] ?: null,
            'limit' => (int) $row['count_filter'] ?: null,
            'ownFilter' => trim((string) $row['own_filter']) !== '' ? (string) $row['own_filter'] : null,
            'header' => (string) $row['header'],
            'body' => (string) $row['body'],
            'footer' => (string) $row['footer'],
        ] + $lists;
    }

    /**
     * Value as the table and the model store it.
     */
    public static function toDatabase(string $field, mixed $value): mixed
    {
        return match ($field) {
            'allVariants' => $value === true ? 2 : 1,
            'active', 'activeOnly', 'withImageOnly', 'aboveMinStock' => (int) $value,
            'minStock', 'minPrice', 'limit' => $value ?? 0,
            'ownFilter' => (string) $value,
            default => $value,
        };
    }

    /**
     * Address for the portals. Only number and key count, the shop does not read the file name.
     *
     * @param array<string, mixed> $row
     */
    public static function address(array $row, Request $request): string
    {
        return $request->getSchemeAndHttpHost() . $request->getBasePath() . '/backend/export/index/' . rawurlencode((string) $row['filename'])
            . '?' . http_build_query(['feedID' => (int) $row['id'], 'hash' => (string) $row['hash']]);
    }

    /**
     * Null for the dates that stand for "never".
     */
    public static function date(mixed $value): ?string
    {
        return \is_string($value) && $value > '2000-01-02' ? $value : null;
    }

    public static function mayUseSql(AdminApiContext $context): bool
    {
        return $context->isAllowed(self::RESOURCE, 'sqli');
    }

    /**
     * @param Stored               $fields
     * @param array<string, mixed> $attributes
     */
    public static function fingerprint(array $fields, array $attributes): string
    {
        return ChangeGuard::fingerprint($fields + ['attributes' => $attributes]);
    }

    /**
     * @return array<string, mixed>
     */
    public function attributeValues(int $id, AdminApiContext $context): array
    {
        return $this->attributes->values(self::ATTRIBUTES, $id, $this->attributeFields($context));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
    }
}
