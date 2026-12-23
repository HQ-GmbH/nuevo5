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

use Migrations_Migration3232;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3232Test extends TestCase
{
    use ContainerTrait;

    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__ . '/../../../../_sql/migrations/3232-emotion-import-runs.php';
    }

    public function testAddsTableAndCronJobOnlyOnce(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $migration = new Migrations_Migration3232(static::createStub(PDO::class));
        $migration->up('update');
        static::assertCount(2, $migration->getSql());
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        static::assertSame(1, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_crontab WHERE action = 'Nuevo5EmotionImportCleanup'"));
        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_emotion_import_runs'"
        ));
    }
}
