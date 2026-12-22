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
use Transliterator;

/**
 * Values of the index that only exist for the sortings by delivery time, manufacturer and number.
 */
class ProductSortingLoader
{
    private ?Transliterator $transliterator = null;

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
     * Name without upper case and accents, to sort like the collation of the database; null without a name.
     */
    public function getManufacturerSortName(?string $name): ?string
    {
        return $this->getSortName($name);
    }

    /**
     * As getManufacturerSortName(): the database does not distinguish "sw-1" and "SW-1" either.
     */
    public function getNumberSortName(?string $number): ?string
    {
        return $this->getSortName($number);
    }

    private function getSortName(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $this->transliterator ??= Transliterator::create('NFC; Latin-ASCII; Lower()');
        $sortName = $this->transliterator?->transliterate($name);

        return \is_string($sortName) ? $sortName : mb_strtolower($name);
    }
}
