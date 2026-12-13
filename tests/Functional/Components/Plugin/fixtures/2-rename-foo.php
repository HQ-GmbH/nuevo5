<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace SwagTest\Migrations;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Schema;
use Shopware\Components\Migrations\AbstractPluginMigration;

class Migration2 extends AbstractPluginMigration
{
    public function up($modus): void
    {
        $this->addSql(implode(';', $this->getDiffSql($this->getOldSchema(), $this->getSchema())));
    }

    public function down(bool $keepUserData): void
    {
        if ($keepUserData) {
            return;
        }

        $this->addSql(implode(';', $this->getDiffSql($this->getSchema(), $this->getOldSchema())));
    }

    /**
     * @return list<string>
     */
    private function getDiffSql(Schema $from, Schema $to): array
    {
        $platform = new MySQLPlatform();

        return $platform->getAlterSchemaSQL((new Comparator($platform))->compareSchemas($from, $to));
    }

    private function getOldSchema(): Schema
    {
        $schema = new Schema();
        $migration = $schema->createTable('s_test_table');
        $migration->addColumn('name', 'string', ['length' => 255]);

        return $schema;
    }

    private function getSchema(): Schema
    {
        $schema = new Schema();
        $migration = $schema->createTable('s_test_table');
        $migration->addColumn('name', 'string', ['length' => 255]);
        $migration->addColumn('newcolumn', 'string', ['length' => 255]);

        return $schema;
    }
}
