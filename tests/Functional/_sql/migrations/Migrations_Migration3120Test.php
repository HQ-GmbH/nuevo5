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

class Migrations_Migration3120Test extends TestCase
{
    use ContainerTrait;

    public function testTablesOfFilterTemplatesAndMassEditingExist(): void
    {
        $connection = $this->getContainer()->get('dbal_connection');
        $columns = $connection->fetchFirstColumn(
            "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('s_nuevo5_article_filter_templates', 's_nuevo5_article_mass_edit_runs', 's_nuevo5_article_mass_edit_items')"
        );

        foreach ([
            's_nuevo5_article_filter_templates.conditions',
            's_nuevo5_article_filter_templates.public',
            's_nuevo5_article_mass_edit_runs.operations',
            's_nuevo5_article_mass_edit_runs.status',
            's_nuevo5_article_mass_edit_items.backup',
            's_nuevo5_article_mass_edit_items.state',
        ] as $column) {
            static::assertContains($column, $columns);
        }

        // Rows of a run go with the run
        static::assertSame(1, (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_article_mass_edit_items' AND DELETE_RULE = 'CASCADE'"
        ));
    }
}
