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

use Migrations_Migration3231;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class Migrations_Migration3231Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testAddsTheDailyCronJobOnlyOnce(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3231-emotion-preview-cleanup.php';
        $connection = $this->getContainer()->get('dbal_connection');
        $jobs = "SELECT `interval`, active, pluginID FROM s_crontab WHERE action = 'Nuevo5EmotionPreviewCleanup'";
        static::assertEquals([['interval' => 86400, 'active' => 1, 'pluginID' => null]], $connection->fetchAllAssociative($jobs));

        $migration = new Migrations_Migration3231(static::createStub(PDO::class));
        $migration->up('update');
        static::assertCount(1, $migration->getSql());
        $connection->executeStatement($migration->getSql()[0]);
        static::assertCount(1, $connection->fetchAllAssociative($jobs));
        $connection->executeStatement("DELETE FROM s_crontab WHERE action = 'Nuevo5EmotionPreviewCleanup'");
        $connection->executeStatement($migration->getSql()[0]);
        static::assertCount(1, $connection->fetchAllAssociative($jobs));
    }

    public function testTheCronJobHasAListener(): void
    {
        static::assertTrue($this->getContainer()->get('events')->hasListeners('Shopware_CronJob_Nuevo5EmotionPreviewCleanup'));
    }
}
