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

use Migrations_Migration3396;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class Migrations_Migration3396Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testAddsTheEvidenceOnlyOnce(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3396-datev-export-evidence.php';
        $connection = $this->getContainer()->get('dbal_connection');
        static::assertContains('evidence', $connection->fetchFirstColumn('SHOW COLUMNS FROM s_nuevo5_datev_exports'));
        static::assertContains('sum_cents', $connection->fetchFirstColumn('SHOW COLUMNS FROM s_nuevo5_datev_export_confirmations'));
        $pdo = $connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $pdo);
        $migration = new Migrations_Migration3396($pdo);
        $migration->up('update');
        // Only the table, which is created if it does not exist
        static::assertCount(1, $migration->getSql());
    }
}
