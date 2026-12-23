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

namespace Shopware\Tests\Functional\Bundle\ESIndexingBundle\Product;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ESIndexingBundle\Product\ProductSortingLoader;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * The search server sorts the keys byte by byte: this has to be the order of the database.
 */
class ProductSortingLoaderTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const NAMES = ['Zebra', 'zeta', 'Über', 'uber 2', 'Alpha', 'Straßer', 'Strasser 2', 'adidas', 'Élan', '1.5 Tau', 'a-1', 'A_1', 'a 1', '(x)', '"y"', 'ab.3', 'AB-20'];

    public function testOrderOfTheDatabase(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $rows = $connection->fetchAllAssociative('SELECT variant.id, variant.articleID FROM s_articles_details variant WHERE variant.kind = 1 ORDER BY variant.id LIMIT ' . \count(self::NAMES));
        $rows = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'articleID' => (int) $row['articleID']], $rows);
        static::assertCount(\count(self::NAMES), $rows);
        foreach ($rows as $index => $row) {
            $connection->update('s_articles', ['name' => self::NAMES[$index]], ['id' => $row['articleID']]);
            $connection->update('s_articles_details', ['ordernumber' => self::NAMES[$index]], ['id' => $row['id']]);
        }
        foreach ($rows as $row) {
            $connection->delete('s_articles_translations', ['articleID' => $row['articleID']]);
        }
        $connection->insert('s_articles_translations', ['articleID' => $rows[0]['articleID'], 'languageID' => 2, 'name' => 'aardvark']);

        $ids = array_column($rows, 'id');
        $loader = $this->getContainer()->get(ProductSortingLoader::class);
        foreach (['name' => 'product.name', 'number' => 'variant.ordernumber'] as $key => $column) {
            $expected = array_map(intval(...), $connection->fetchFirstColumn(
                'SELECT variant.id FROM s_articles_details variant INNER JOIN s_articles product ON product.id = variant.articleID WHERE variant.id IN (' . implode(',', $ids) . ') ORDER BY ' . $column . ', variant.id'
            ));
            $keys = array_column($loader->getSortKeys($ids, 1), $key);
            static::assertSame($expected, $this->sort($ids, $keys), $key);
        }
        static::assertSame($ids[0], $this->sort($ids, array_column($loader->getSortKeys($ids, 2), 'name'))[6], 'Only names with punctuation or digits come before the translated name');
        static::assertSame([], $loader->getSortKeys([], 1));
    }

    /**
     * @param list<int>         $ids
     * @param list<string|null> $keys
     *
     * @return list<int>
     */
    private function sort(array $ids, array $keys): array
    {
        array_multisort($keys, SORT_ASC, SORT_STRING, $ids, SORT_ASC);

        return $ids;
    }
}
