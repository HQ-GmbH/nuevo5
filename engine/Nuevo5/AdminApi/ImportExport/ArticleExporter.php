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

namespace Nuevo5\AdminApi\ImportExport;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Form\ArticlePriceRows;
use Nuevo5\AdminApi\Form\AttributeForm;

/**
 * Values of variants for the article export (docs/ROADMAP.md, "Import und Export von Artikeln"): the same fields as
 * the import ({@see ArticleTableFields}), in the same form, so that an export can be edited in a spreadsheet and
 * imported again. Prices as the customer group enters them (gross or net), like the article page.
 */
final class ArticleExporter
{
    /**
     * Fixed fields => column of the query below and kind.
     */
    private const COLUMNS = [
        'number' => ['ordernumber', 'text'],
        'mainNumber' => ['main_number', 'text'],
        'name' => ['name', 'text'],
        'active' => ['article_active', 'bool'],
        'highlight' => ['topseller', 'bool'],
        'supplier' => ['supplier', 'text'],
        'tax' => ['tax', 'float'],
        'description' => ['description', 'text'],
        'descriptionLong' => ['description_long', 'text'],
        'keywords' => ['keywords', 'text'],
        'metaTitle' => ['metaTitle', 'text'],
        'additionalText' => ['additionaltext', 'text'],
        'variantActive' => ['active', 'bool'],
        'inStock' => ['instock', 'int'],
        'stockMin' => ['stockmin', 'int'],
        'lastStock' => ['laststock', 'bool'],
        'shippingFree' => ['shippingfree', 'bool'],
        'shippingTime' => ['shippingtime', 'text'],
        'releaseDate' => ['releasedate', 'date'],
        'weight' => ['weight', 'float'],
        'width' => ['width', 'float'],
        'height' => ['height', 'float'],
        'length' => ['length', 'float'],
        'purchasePrice' => ['purchaseprice', 'float'],
        'purchaseUnit' => ['purchaseunit', 'float'],
        'referenceUnit' => ['referenceunit', 'float'],
        'ean' => ['ean', 'text'],
        'supplierNumber' => ['suppliernumber', 'text'],
        'packUnit' => ['packunit', 'text'],
        'minPurchase' => ['minpurchase', 'int'],
        'purchaseSteps' => ['purchasesteps', 'int'],
        'maxPurchase' => ['maxpurchase', 'int'],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * Rows of the variants in the given order (variants deleted in the meantime are left out).
     *
     * @param list<int>                           $variantIds
     * @param list<string>                        $names      fields to write
     * @param array<string, array<string, mixed>> $fields     of {@see ArticleTableFields::all()}
     *
     * @return list<list<string|int|float|null>>
     */
    public function rows(array $variantIds, array $names, array $fields, string $decimal): array
    {
        if ($variantIds === []) {
            return [];
        }
        $records = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT d.id, d.articleID, d.ordernumber, d.active, d.instock, d.stockmin, d.laststock, d.shippingfree, d.shippingtime,
                    d.releasedate, d.weight, d.purchaseprice, d.ean, d.suppliernumber, d.packunit, d.minpurchase, d.purchasesteps,
                    d.maxpurchase, d.additionaltext, d.width, d.height, d.length, d.unitID, d.purchaseunit, d.referenceunit, a.name, a.active AS article_active, a.topseller, a.description, a.description_long, a.keywords,
                    a.metaTitle, s.name AS supplier, COALESCE(t.tax, 0) AS tax, m.ordernumber AS main_number
             FROM s_articles_details d
             INNER JOIN s_articles a ON a.id = d.articleID
             LEFT JOIN s_articles_details m ON m.id = a.main_detail_id
             LEFT JOIN s_articles_supplier s ON s.id = a.supplierID
             LEFT JOIN s_core_tax t ON t.id = a.taxID
             WHERE d.id IN (?)',
            [$variantIds],
            [ArrayParameterType::INTEGER]
        ) as $record) {
            $records[(int) $record['id']] = $record;
        }

        $categories = [];
        if (\in_array('categories', $names, true) && $records !== []) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT articleID, categoryID FROM s_articles_categories WHERE articleID IN (?) ORDER BY categoryID',
                [array_values(array_unique(array_map(static fn (array $record): int => (int) $record['articleID'], $records)))],
                [ArrayParameterType::INTEGER]
            ) as $row) {
                $categories[(int) $row['articleID']][] = (int) $row['categoryID'];
            }
        }
        $attributes = [];
        foreach ($names as $name) {
            if (\is_array($fields[$name]['attribute'] ?? null)) {
                $attributes[$name] = $fields[$name]['attribute'];
            }
        }
        $configurator = \in_array('configurator', $names, true) ? (new ImportConfigurator($this->connection))->variantOptions(array_keys($records)) : [];
        $properties = array_intersect(['propertyGroup', 'properties'], $names) !== []
            ? (new ImportProperties($this->connection))->current(array_values(array_unique(array_map(static fn (array $record): int => (int) $record['articleID'], $records))))
            : [];
        $images = \in_array('images', $names, true)
            ? ImportImages::current($this->connection, array_values(array_unique(array_map(static fn (array $record): int => (int) $record['articleID'], $records))))
            : [];
        $withPrices = array_filter($names, static fn (string $name): bool => ($fields[$name]['group'] ?? null) === ArticleTableFields::GROUP_PRICE) !== [];

        $units = new ImportUnits($this->connection);
        $rows = [];
        foreach ($variantIds as $variantId) {
            $record = $records[$variantId] ?? null;
            if ($record === null) {
                continue;
            }
            $prices = $withPrices ? $this->prices($variantId, (float) $record['tax']) : [];
            $values = $attributes !== [] ? $this->attributeForm->values(ArticleFilterFields::ATTRIBUTE_TABLE, $variantId, array_values($attributes)) : [];
            $row = [];
            foreach ($names as $name) {
                $field = $fields[$name];
                $value = match (true) {
                    isset(self::COLUMNS[$name]) => self::typed($record[self::COLUMNS[$name][0]], self::COLUMNS[$name][1]),
                    $name === 'unit' => $units->text((int) $record['unitID']),
                    $name === 'categories' => $categories[(int) $record['articleID']] ?? null,
                    $name === 'configurator' => ImportConfigurator::format($configurator[$variantId] ?? []),
                    $name === 'images' => ($images[(int) $record['articleID']] ?? []) !== [] ? implode('|', array_column($images[(int) $record['articleID']], 'path')) : null,
                    $name === 'propertyGroup' => $properties[(int) $record['articleID']]['group'] ?? null,
                    $name === 'properties' => ImportProperties::format(array_map(static fn (array $value): array => ['option' => $value['option'], 'value' => $value['value']], $properties[(int) $record['articleID']]['values'] ?? [])),
                    str_starts_with($name, ArticleTableFields::PRICE_PREFIX) => $prices[(string) $field['customerGroup']] ?? null,
                    str_starts_with($name, ArticleTableFields::PSEUDO_PRICE_PREFIX) => $prices[(string) $field['customerGroup']][0]['pseudoPrice'] ?? null,
                    isset($attributes[$name]) => $values[(string) $attributes[$name]['name']] ?? null,
                    default => null,
                };
                $row[] = TableValues::format((string) $field['type'], $value === '' ? null : $value, $decimal);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Price rows per customer group, as the group enters them, rounded to two decimals.
     *
     * @return array<string, list<array{from: int, price: float, pseudoPrice: float|null}>>
     */
    private function prices(int $variantId, float $taxRate): array
    {
        $prices = [];
        foreach (ArticlePriceRows::shown($this->connection, $variantId, $taxRate) as $row) {
            $prices[$row['customerGroupKey']][] = [
                'from' => $row['from'],
                'price' => round($row['price'], 2),
                'pseudoPrice' => $row['pseudoPrice'] !== null ? round($row['pseudoPrice'], 2) : null,
            ];
        }

        return $prices;
    }

    private static function typed(mixed $value, string $kind): bool|int|float|string|null
    {
        if ($kind === 'bool') {
            return (int) $value === 1;
        }
        if ($value === null || $value === '') {
            return null;
        }

        return match ($kind) {
            'int' => (int) $value,
            'float' => round((float) $value, 4),
            'date' => \is_string($value) && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 10) : null,
            default => \is_scalar($value) ? (string) $value : null,
        };
    }
}
