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

use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3000Test extends TestCase
{
    use ContainerTrait;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3000;

    public function testInstalledShopUsesProjectMenuLinks(): void
    {
        static::assertSame(
            "window.open('https://github.com/HQ-GmbH/nuevo5/issues')",
            $this->getFeedbackOnclick()
        );
        static::assertSame(0, $this->countSupportEntries());
    }

    public function testMigrationIsRepeatable(): void
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        $migration->up('update');

        foreach ($migration->getSql() as $sql) {
            $this->getContainer()->get('dbal_connection')->executeStatement($sql);
        }

        static::assertSame(
            "window.open('https://github.com/HQ-GmbH/nuevo5/issues')",
            $this->getFeedbackOnclick()
        );
        static::assertSame(0, $this->countSupportEntries());
    }

    private function getFeedbackOnclick(): string
    {
        $onclick = $this->getContainer()->get('dbal_connection')
            ->fetchOne("SELECT onclick FROM s_core_menu WHERE `name` = 'Feedback senden'");

        static::assertIsString($onclick);

        return $onclick;
    }

    private function countSupportEntries(): int
    {
        return (int) $this->getContainer()->get('dbal_connection')
            ->fetchOne("SELECT COUNT(*) FROM s_core_menu WHERE onclick LIKE '%account.shopware.com/shops/support%'");
    }
}
