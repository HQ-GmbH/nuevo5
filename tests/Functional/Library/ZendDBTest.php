<?php

declare(strict_types=1);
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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Library;

use Enlight_Components_Table;
use PDOException;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Zend_Db_Adapter_Exception;
use Zend_Db_Expr;
use Zend_Db_Select;
use Zend_Db_Select_Exception;

class ZendDBTest extends TestCase
{
    use ContainerTrait;

    public function testAdapterException(): void
    {
        $dbConnection = $this->getContainer()->get('db');

        try {
            $dbConnection->exec('SELECT * FROM foobar');
            static::fail('Zend_Db_Adapter_Exception expected');
        } catch (Zend_Db_Adapter_Exception $e) {
            static::assertMatchesRegularExpression("/SQLSTATE\[42S02\]: Base table or view not found: 1146 Table '.*\.foobar' doesn't exist/", $e->getMessage());
            // zf1-future casts the SQLSTATE to int (Shopware 5.7.20: 0 for a non-numeric SQLSTATE); the SQLSTATE stays available.
            static::assertSame(42, $e->getCode());
            static::assertInstanceOf(PDOException::class, $e->getPrevious());
            static::assertSame('42S02', $e->getPrevious()->getCode());
        }
    }

    /**
     * zf1-future 1.27.2: strings that look like SQL function calls are no longer turned
     * into expressions by order() and group() (SQL injection through sort parameters).
     */
    public function testSelectOrderWithFunctionCallNeedsAnExpression(): void
    {
        $db = $this->getContainer()->get('db');

        static::assertFalse(Zend_Db_Select::getStringExpressionsAllowed());

        $select = $db->select()->from('s_core_shops', ['id'])->order(new Zend_Db_Expr('RAND()'));
        static::assertStringContainsString('ORDER BY RAND()', (string) $select);

        $select = $db->select()->from('s_core_shops', ['id'])->order('id DESC');
        static::assertStringContainsString('ORDER BY `id` DESC', (string) $select);
        static::assertNotEmpty($db->fetchCol($select));

        $this->expectException(Zend_Db_Select_Exception::class);
        $db->select()->from('s_core_shops', ['id'])->order('RAND()');
    }

    /**
     * Shopware patch, now in Enlight_Components_Table: a table (or view) without
     * primary key uses the column "id".
     */
    public function testTableWithoutPrimaryKeyUsesIdColumn(): void
    {
        $db = $this->getContainer()->get('db');
        $db->exec('DROP VIEW IF EXISTS `nuevo5_test_zend_table_view`');
        $db->exec('CREATE VIEW `nuevo5_test_zend_table_view` AS SELECT `id`, `name` FROM `s_core_shops`');

        try {
            $table = new Enlight_Components_Table(['name' => 'nuevo5_test_zend_table_view', 'db' => $db]);

            static::assertSame([1 => 'id'], $table->info(Enlight_Components_Table::PRIMARY));
            $row = $table->find(1)->current();
            static::assertNotNull($row);
            static::assertSame(1, (int) $row->offsetGet('id'));
        } finally {
            $db->exec('DROP VIEW IF EXISTS `nuevo5_test_zend_table_view`');
        }
    }
}
