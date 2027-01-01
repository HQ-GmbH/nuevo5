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

use Migrations_Migration3395;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class Migrations_Migration3395Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testAddsTheColumnsOnlyOnce(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3395-datev-export-checksums.php';
        $connection = $this->getContainer()->get('dbal_connection');
        $columns = $connection->fetchFirstColumn('SHOW COLUMNS FROM s_nuevo5_datev_run_items');
        foreach (['type_key', 'type_name', 'order_number', 'currency', 'reference_number', 'booked_cents', 'created_pdf_sha256', 'created_xml_sha256', 'printed_date', 'previous_exports', 'files'] as $column) {
            static::assertContains($column, $columns);
        }
        $pdo = $connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $pdo);
        $migration = new Migrations_Migration3395($pdo);
        $migration->up('update');
        static::assertSame([], $migration->getSql());
    }
}
