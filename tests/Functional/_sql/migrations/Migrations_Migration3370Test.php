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

use Doctrine\DBAL\Connection;
use Migrations_Migration3370;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3370Test extends TestCase
{
    use ContainerTrait;

    public function testAddsTheIndexOnlyOnce(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3370-notification-index.php';
        $connection = $this->getContainer()->get(Connection::class);
        $rows = $connection->fetchAllAssociative('SHOW INDEX FROM s_articles_notification WHERE Key_name = ?', [Migrations_Migration3370::INDEX]);
        static::assertSame(['send', 'ordernumber'], array_column($rows, 'Column_name'));

        $pdo = $connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $pdo);
        $migration = new Migrations_Migration3370($pdo);
        $migration->up(AbstractMigration::MODUS_UPDATE);
        static::assertSame([], $migration->getSql());
    }
}
