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

namespace Shopware\Bundle\ESIndexingBundle\Product;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\DeliveryTime\DeliveryTimeKey;

/**
 * Values of the index that only exist for the sortings by delivery time, manufacturer and number.
 */
class ProductSortingLoader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<int> $variantIds
     *
     * @return array<int, array{sortKey: int, releaseDay: int|null}> by variant
     */
    public function getDeliveryTimes(array $variantIds): array
    {
        $rows = $this->connection->executeQuery(
            'SELECT variant.id, ' . DeliveryTimeKey::forIndex() . ' AS sortKey, ' . DeliveryTimeKey::releaseDay() . ' AS releaseDay
               FROM s_articles_details variant
               INNER JOIN s_articles product ON product.id = variant.articleID
              WHERE variant.id IN (:ids)',
            ['ids' => $variantIds],
            ['ids' => ArrayParameterType::INTEGER]
        )->fetchAllAssociative();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['id']] = [
                'sortKey' => (int) $row['sortKey'],
                'releaseDay' => $row['releaseDay'] === null ? null : (int) $row['releaseDay'],
            ];
        }

        return $result;
    }

    /**
     * Names and numbers as the database compares them, so that the index has the same order: without upper case and
     * accents, special characters in the order of the collation.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, array{name: string|null, number: string|null, manufacturer: string|null, changeTime: int|null}> by variant
     */
    public function getSortKeys(array $variantIds, int $shopId): array
    {
        $rows = $this->connection->executeQuery(
            "SELECT variant.id,
                    HEX(WEIGHT_STRING(RTRIM(IFNULL(translation.name, product.name)))) AS name,
                    HEX(WEIGHT_STRING(RTRIM(variant.ordernumber))) AS number,
                    HEX(WEIGHT_STRING(RTRIM(manufacturer.name))) AS manufacturer,
                    TIMESTAMPDIFF(SECOND, '1970-01-01', product.changetime) AS changeTime
               FROM s_articles_details variant
               INNER JOIN s_articles product ON product.id = variant.articleID
               LEFT JOIN s_articles_supplier manufacturer ON manufacturer.id = product.supplierID
               LEFT JOIN s_articles_translations translation
                      ON translation.articleID = product.id AND translation.languageID = :shopId AND translation.name != ''
              WHERE variant.id IN (:ids)",
            ['ids' => $variantIds, 'shopId' => $shopId],
            ['ids' => ArrayParameterType::INTEGER]
        )->fetchAllAssociative();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['id']] = [
                'name' => $row['name'] === null ? null : (string) $row['name'],
                'number' => $row['number'] === null ? null : (string) $row['number'],
                'manufacturer' => $row['manufacturer'] === null ? null : (string) $row['manufacturer'],
                'changeTime' => $row['changeTime'] === null ? null : (int) $row['changeTime'],
            ];
        }

        return $result;
    }
}
