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

use Doctrine\Deprecations\Deprecation;
use Enlight_Components_Table;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Shopware\Tests\Functional\Helper\CoreBridgeGuard;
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
     * zf1-future 1.27.2 no longer turns strings that look like SQL function calls into expressions in order()
     * and group(). The nuevo5 bridge for plugins accepts the simple calls that Zend Framework 1.12 accepted,
     * with a deprecation; Zend_Db_Expr needs no bridge.
     */
    public function testSelectOrderWithExpressionNeedsNoBridge(): void
    {
        $db = $this->getContainer()->get('db');
        $before = $this->bridgeUses();

        static::assertFalse(Zend_Db_Select::getStringExpressionsAllowed());

        $select = $db->select()->from('s_core_shops', ['id'])->order(new Zend_Db_Expr('RAND()'))->group(new Zend_Db_Expr('COALESCE(id, 0)'));
        static::assertStringContainsString('ORDER BY RAND()', (string) $select);
        static::assertStringContainsString('GROUP BY COALESCE(id, 0)', (string) $select);

        $select = $db->select()->from('s_core_shops', ['id'])->order('id DESC');
        static::assertStringContainsString('ORDER BY `id` DESC', (string) $select);
        static::assertNotEmpty($db->fetchCol($select));

        static::assertSame($before, $this->bridgeUses());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function legacyExpressionProvider(): array
    {
        return [
            'RAND()' => ['RAND()', 'ORDER BY RAND() ASC'],
            'FIELD() with direction' => ['FIELD(id, 2, 1) DESC', 'ORDER BY FIELD(id, 2, 1) DESC'],
            'COALESCE() with two columns' => ['COALESCE(main_id, id) DESC', 'ORDER BY COALESCE(main_id, id) DESC'],
            'nested calls' => ['IF(ISNULL(main_id), 0, 1)', 'ORDER BY IF(ISNULL(main_id), 0, 1) ASC'],
            'reserved word and quote in a text' => ["FIELD(name, 'with', 'a''b') DESC", "ORDER BY FIELD(name, 'with', 'a''b') DESC"],
            'quoted column names' => ['COALESCE(`main_id`, `s_core_shops`.`id`)', 'ORDER BY COALESCE(`main_id`, `s_core_shops`.`id`) ASC'],
        ];
    }

    #[DataProvider('legacyExpressionProvider')]
    public function testSelectOrderBridgeAcceptsLegacyFunctionCalls(string $spec, string $expected): void
    {
        $db = $this->getContainer()->get('db');
        $before = $this->bridgeUses();

        // The functional tests forbid the bridge for the core (CoreBridgeGuard); here it is tested on purpose.
        $select = CoreBridgeGuard::allow(static fn () => $db->select()->from('s_core_shops', ['id'])->order($spec));

        static::assertStringContainsString($expected, (string) $select);
        static::assertNotEmpty($db->fetchCol($select));
        static::assertSame($before + 1, $this->bridgeUses());
    }

    public function testSelectGroupAndTableFetchUseTheBridge(): void
    {
        $db = $this->getContainer()->get('db');
        $before = $this->bridgeUses();

        $select = CoreBridgeGuard::allow(static fn () => $db->select()->from('s_core_shops', ['COUNT(*)'])->group('COALESCE(main_id, 0)'));
        static::assertStringContainsString('GROUP BY COALESCE(main_id, 0)', (string) $select);
        static::assertNotEmpty($db->fetchCol($select));

        $table = new Enlight_Components_Table(['name' => 's_core_shops', 'db' => $db]);
        $rows = CoreBridgeGuard::allow(static fn () => $table->fetchAll(null, 'RAND()'));
        static::assertGreaterThan(0, \count($rows));

        static::assertSame($before + 2, $this->bridgeUses());
    }

    public function testSelectOrderBridgeIsForbiddenForTheCore(): void
    {
        $db = $this->getContainer()->get('db');

        $line = __LINE__ + 2;
        try {
            $db->select()->from('s_core_shops', ['id'])->order('RAND()');
            static::fail('CoreBridgeGuard should reject the bridge outside allow()');
        } catch (LogicException $e) {
            static::assertStringContainsString('Zend_Db_Expr', $e->getMessage());
        }
        static::assertSame([__FILE__ . ':' . $line => 1], CoreBridgeGuard::takeViolations(__FILE__));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function dangerousExpressionProvider(): array
    {
        return [
            'two statements' => ['IF(1, id, 2; DROP TABLE s_core_shops)'],
            'semicolon inside the call' => ['IF(1, id, ";")'],
            'line comment' => ["IF(1, id -- comment\n, 2)"],
            'hash comment' => ["IF(1, id # comment\n, 2)"],
            'block comment' => ['IF(1, /* x */ id, 2)'],
            'subquery' => ['IF(EXISTS(SELECT 1 FROM s_core_auth), id, 2)'],
            'union' => ['IF(1, id, 2 UNION ALL)'],
            'delay' => ['IF(id = 1, SLEEP(5), 0)'],
            'benchmark' => ['IF(id = 1, BENCHMARK(100000, MD5(1)), 0)'],
            'file access' => ["IF(LOAD_FILE('/etc/hosts') IS NULL, 0, 1)"],
            'server variable' => ['IF(@@version LIKE 8, id, 0)'],
            'backslash' => ["FIELD(id, '\\\\')"],
            'function not in the list' => ['EXTRACTVALUE(1, CONCAT(0x7e, id))'],
            'nested function not in the list' => ['IF(MD5(id) = 1, 0, 1)'],
            'unbalanced quote' => ["FIELD(id, 'a', ')"],
            'function with a quoted schema name' => ['IF(`shop`.ABS(id) = 1, 0, 1)'],
            'function with a schema name' => ['IF(shop.ABS(id) = 1, 0, 1)'],
            'table as a query' => ['COALESCE(TABLE s_core_shops)'],
            'more than one call' => ["FIELD(id, 'a('), FIELD(id, 'b)')"],
        ];
    }

    #[DataProvider('dangerousExpressionProvider')]
    public function testSelectOrderBridgeRejectsDangerousPatterns(string $spec): void
    {
        $db = $this->getContainer()->get('db');
        $before = $this->bridgeUses();

        try {
            CoreBridgeGuard::allow(static fn () => $db->select()->from('s_core_shops', ['id'])->order($spec));
            static::fail('Zend_Db_Select_Exception expected');
        } catch (Zend_Db_Select_Exception $e) {
            static::assertStringContainsString('Zend_Db_Expr', $e->getMessage());
        }

        try {
            CoreBridgeGuard::allow(static fn () => $db->select()->from('s_core_shops', ['id'])->group($spec));
            static::fail('Zend_Db_Select_Exception expected');
        } catch (Zend_Db_Select_Exception $e) {
            static::assertStringContainsString('Zend_Db_Expr', $e->getMessage());
        }
        static::assertSame($before, $this->bridgeUses());
    }

    public function testSelectOrderBridgeAcceptsAddedFunctions(): void
    {
        $db = $this->getContainer()->get('db');
        $property = new ReflectionProperty(Zend_Db_Select::class, '_bridgeFunctions');
        $before = $property->getValue();

        try {
            Zend_Db_Select::allowBridgeFunctions(['md5', 'not a name', 'SLEEP']);
            static::assertContains('MD5', Zend_Db_Select::getBridgeFunctions());
            static::assertNotContains('SLEEP', Zend_Db_Select::getBridgeFunctions());

            $select = CoreBridgeGuard::allow(static fn () => $db->select()->from('s_core_shops', ['id'])->order('IF(MD5(id) = 1, 0, 1)'));
            static::assertStringContainsString('ORDER BY IF(MD5(id) = 1, 0, 1) ASC', (string) $select);
            static::assertNotEmpty($db->fetchCol($select));
        } finally {
            $property->setValue(null, $before);
        }
    }

    /**
     * Strings that are not a single function call (e.g. with text after the call) were never expressions,
     * neither in Zend Framework 1.12 nor in zf1-future: they are quoted as one column name.
     */
    public function testSelectOrderQuotesStringsThatAreNoFunctionCall(): void
    {
        $db = $this->getContainer()->get('db');
        $before = $this->bridgeUses();

        $select = $db->select()->from('s_core_shops', ['id'])->order('IF(1, id, 2); DROP TABLE s_core_shops');
        static::assertStringContainsString('ORDER BY `IF(1, id, 2); DROP TABLE s_core_shops` ASC', (string) $select);
        static::assertSame($before, $this->bridgeUses());
    }

    public function testSelectColumnsAcceptOnlyOneCompleteCall(): void
    {
        $db = $this->getContainer()->get('db');

        $select = $db->select()->from('s_core_shops', [
            'number' => 'COUNT(*)',
            "CONCAT('(', MAX(name), ')', '; # --') as label",
            '(SELECT 1) as one',
        ]);
        static::assertStringContainsString('COUNT(*) AS `number`', (string) $select);
        static::assertStringContainsString("CONCAT('(', MAX(name), ')', '; # --') AS `label`", (string) $select);
        static::assertStringContainsString('(SELECT 1) AS `one`', (string) $select);
        static::assertIsArray($db->fetchRow($select));

        foreach (['MAX(id /* x */)', 'MAX(id; id)', "CONCAT(name, '('), CONCAT(name, ')')"] as $column) {
            $select = $db->select()->from('s_core_shops', [$column]);
            static::assertStringContainsString('`' . $column . '`', (string) $select);
        }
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

    private function bridgeUses(): int
    {
        return Deprecation::getTriggeredDeprecations()[CoreBridgeGuard::LINK_ZEND_SELECT_EXPRESSION] ?? 0;
    }
}
