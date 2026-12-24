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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Relative change of the stock through the Admin API (docs/admin-api/article-variants.md).
 */
class ArticleStockApiTest extends TestCase
{
    use AdminApiBehaviour;

    public function testStock(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $row = $connection->fetchAssociative('SELECT id, ordernumber FROM s_articles_details ORDER BY id LIMIT 1');
        static::assertIsArray($row);
        $id = (int) $row['id'];
        $number = (string) $row['ordernumber'];
        $connection->update('s_articles_details', ['instock' => 10], ['id' => $id]);

        $this->signInWithPrivileges(['article' => ['read']]);
        $this->requestJson(401, 'POST', '/v1/articles/stock', ['variantId' => $id, 'quantity' => 1], signedIn: false);
        $this->requestJson(403, 'POST', '/v1/articles/stock', ['variantId' => $id, 'quantity' => 1]);

        $this->signInWithPrivileges(['article' => ['save']]);
        $this->requestJson(403, 'POST', '/v1/articles/stock', ['variantId' => $id, 'quantity' => 1], csrf: false);
        static::assertSame(
            ['variantId' => $id, 'number' => $number, 'before' => 10, 'after' => 7],
            $this->requestJson(200, 'POST', '/v1/articles/stock', ['number' => $number, 'quantity' => -3, 'minimum' => 0])
        );
        static::assertSame(9, $this->requestJson(200, 'POST', '/v1/articles/stock', ['variantId' => $id, 'quantity' => 2])['after']);
        $problem = $this->requestJson(409, 'POST', '/v1/articles/stock', ['variantId' => $id, 'quantity' => -10, 'minimum' => 0]);
        static::assertSame(['stock_limit', 9], [$problem['code'], $problem['stock']]);
        $this->requestJson(404, 'POST', '/v1/articles/stock', ['number' => 'n5 missing', 'quantity' => 1]);

        foreach ([
            [[], [['number', 'required'], ['quantity', 'required']]],
            [['number' => $number, 'variantId' => $id, 'quantity' => 0], [['variantId', 'option'], ['quantity', 'range']]],
            [['number' => 5, 'quantity' => '1', 'minimum' => 1.5, 'stock' => 1], [['stock', 'unknown'], ['number', 'type'], ['quantity', 'type'], ['minimum', 'type']]],
            [['variantId' => 0, 'quantity' => 1000000001], [['variantId', 'type'], ['quantity', 'range']]],
        ] as [$body, $errors]) {
            $answer = $this->requestJson(422, 'POST', '/v1/articles/stock', $body);
            static::assertSame($errors, array_map(static fn (array $error): array => [$error['field'], $error['code']], $answer['errors']));
        }
        static::assertSame(9, (int) $connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$id]));
    }
}
