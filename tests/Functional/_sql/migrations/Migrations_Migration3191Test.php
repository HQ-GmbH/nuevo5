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

use Nuevo5\Components\Datev\DatevRuns;
use Nuevo5\Components\Datev\OssTaxRules;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3191Test extends TestCase
{
    use ContainerTrait;

    public function testTablesExist(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        foreach ([DatevRuns::GUIDS, DatevRuns::RUN_FILES, DatevRuns::RUN_DEBTORS, DatevRuns::DEBTORS, OssTaxRules::TABLE] as $table) {
            static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM `' . $table . '` WHERE 1 = 0'), $table);
        }
    }
}
