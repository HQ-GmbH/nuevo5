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

namespace Shopware\Tests\Functional\_sql\migrations;

use Migrations_Migration3398;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class Migrations_Migration3398Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testAddsTheColumnsOnlyOnce(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3398-document-countries.php';
        $connection = $this->getContainer()->get('dbal_connection');
        static::assertSame([], array_diff(['billing_country', 'shipping_country', 'tax_country', 'vat_id'], $connection->fetchFirstColumn('SHOW COLUMNS FROM s_nuevo5_document_contents')));
        static::assertContains('message', $connection->fetchFirstColumn('SHOW COLUMNS FROM s_nuevo5_datev_log'));
        $pdo = $connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $pdo);
        $migration = new Migrations_Migration3398($pdo);
        $migration->up('update');
        static::assertSame([], $migration->getSql());
    }
}
