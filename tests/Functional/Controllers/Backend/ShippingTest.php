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
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\AdminApi\Shipping\OwnSql;
use Shopware\Models\Dispatch\Dispatch;
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Unit\AdminApi\SqlGuardTest;

class ShippingTest extends ControllerTestCase
{
    use ClassicBackendTrait;
    use BackendRoleTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    protected function setUp(): void
    {
        parent::setUp();

        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    public function testCreateDispatch(): void
    {
        $this->Request()->setParams([
            'name' => 'TestShipping',
            'type' => 0,
            'description' => '',
            'comment' => '',
            'active' => 1,
            'position' => '1',
            'calculation' => 1,
            'surchargeCalculation' => 3,
            'taxCalculation' => 'Auto-Ermittlung',
            'bindLastStock' => 0,
            // Values which are cleaned-up
            'multiShopId' => 0,
            'customerGroupId' => 0,
            'bindTimeFrom' => '00:00',
            'bindTimeTo' => '',
            'bindInStock' => null,
            'bindWeekdayFrom' => '1',
            'bindWeekdayTo' => '5',
            'bindWeightFrom' => 0.0,
            'bindWeightTo' => 1.2,
            'bindPriceFrom' => 0.1,
            'bindPriceTo' => null,
            'bindSql' => 'b.weight > 1',
            'calculationSql' => 'SUM(b.quantity)',
        ]);

        $this->dispatch('backend/shipping/createDispatch');
        $assignedVariables = $this->View()->getAssign();

        static::assertTrue($assignedVariables['success']);
        $shippingCost = $assignedVariables['data'];
        static::assertNotEmpty($shippingCost);
        static::assertSame('TestShipping', $shippingCost['name']);

        static::assertNull($shippingCost['multiShopId']);
        static::assertNull($shippingCost['customerGroupId']);
        static::assertSame(0, $shippingCost['bindTimeFrom']);
        static::assertNull($shippingCost['bindTimeTo']);
        static::assertNull($shippingCost['bindInStock']);
        static::assertSame('1', $shippingCost['bindWeekdayFrom']);
        static::assertSame('5', $shippingCost['bindWeekdayTo']);
        static::assertNull($shippingCost['bindWeightFrom']);
        static::assertSame(1.2, $shippingCost['bindWeightTo']);
        static::assertSame(0.1, $shippingCost['bindPriceFrom']);
        static::assertNull($shippingCost['bindPriceTo']);
        static::assertSame('b.weight > 1', $shippingCost['bindSql']);
        static::assertSame('SUM(b.quantity)', $shippingCost['calculationSql']);
    }

    /**
     * The same check as in the new backend, {@see OwnSql}. SQL stored before it does not block the other fields.
     */
    public function testOwnSqlIsTriedBeforeItIsSaved(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $data = ['name' => 'n5 own SQL', 'type' => 0, 'description' => '', 'comment' => '', 'active' => 0, 'position' => 1, 'calculation' => 1, 'surchargeCalculation' => 3, 'taxCalculation' => 0, 'bindLastStock' => 0];
        $create = fn (array $values): array => $this->callBackend('shipping/createDispatch', $values + $data);
        foreach ([['bindSql' => 'b.n5_unknown = 1'], ['bindSql' => 'b.weight > 1; SELECT 1'], ['bindSql' => 'LENGTH(u.password) > 1'], ['calculationSql' => 'b.n5_unknown'], ['calculationSql' => "MAX('abc')"]] as $values) {
            $answer = $create($values);
            static::assertFalse($answer['success'], implode($values));
            static::assertStringContainsString((string) key($values), $answer['errorMsg']);
        }
        static::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_premium_dispatch WHERE name = ?', [$data['name']]));

        $answer = $create(['bindSql' => 'b.weight > 1']);
        static::assertTrue($answer['success']);
        $id = (int) $answer['data']['id'];
        $update = fn (array $values): array => $this->callBackend('shipping/updateDispatch', ['id' => $id] + $values + $data);
        $stored = static fn (string $column): string => (string) $connection->fetchOne('SELECT ' . $column . ' FROM s_premium_dispatch WHERE id = ?', [$id]);
        static::assertFalse($update(['bindSql' => 'b.n5_unknown = 1'])['success']);
        static::assertSame('b.weight > 1', $stored('bind_sql'));

        $connection->update('s_premium_dispatch', ['bind_sql' => "b.n5_old = 1\r\nOR 1"], ['id' => $id]);
        $old = ['bindSql' => "b.n5_old = 1\nOR 1"];
        static::assertTrue($update(['name' => 'n5 renamed'] + $old)['success'], 'unchanged and not in use');
        static::assertFalse($update(['active' => 1] + $old)['success'], 'in use from now on');
        static::assertSame(['n5 renamed', '0'], [$stored('name'), $stored('active')]);

        // Without the privilege the SQL stays, and the message tells nothing about it
        $this->signInWithRole($this->createRole(['shipping' => ['read', 'update']]));
        foreach ([[0, true], [1, false]] as [$active, $isSaved]) {
            $this->resetWithRights();
            $this->Request()->setMethod('POST');
            $this->Request()->setPost(['id' => $id, 'active' => $active, 'bindSql' => '1'] + $data);
            $this->dispatch('backend/Shipping/updateDispatch');
            static::assertSame($isSaved, $this->View()->getAssign('success'));
            static::assertStringNotContainsString('n5_old', (string) $this->View()->getAssign('errorMsg'));
            static::assertStringContainsString('n5_old', $stored('bind_sql'));
        }
    }

    public function testUsualConditionsWork(): void
    {
        $ownSql = $this->getContainer()->get(OwnSql::class);
        foreach (SqlGuardTest::usual() as [$sql]) {
            static::assertSame([], $ownSql->problems(null, ['bindSql' => $sql], []), $sql);
        }
    }

    public function testShowsOwnSqlOnlyWithItsPrivilege(): void
    {
        $this->getContainer()->get(Connection::class)->executeStatement('UPDATE s_premium_dispatch SET bind_sql = ?, calculation_sql = ? WHERE id = 9', ['b.weight > 1', 'SUM(b.quantity)']);
        foreach ([[['read'], [null, null]], [['read', 'sql_rule'], ['b.weight > 1', 'SUM(b.quantity)']]] as [$privileges, $expected]) {
            $this->signInWithRole($this->createRole(['shipping' => $privileges]));
            foreach (['getList', 'getShippingCosts'] as $action) {
                $this->resetWithRights();
                $this->dispatch('backend/Shipping/' . $action);
                $method = array_column($this->View()->getAssign('data'), null, 'id')[9];
                static::assertSame($expected, [$method['bindSql'], $method['calculationSql']], $action);
            }
        }
    }

    /**
     * Other modules offer the shipping methods for selection, also to users without rights in the shipping module.
     */
    public function testOtherModulesDoNotShowOwnSql(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->executeStatement('UPDATE s_premium_dispatch SET bind_sql = ?, calculation_sql = ? WHERE id = 9', ['b.n5_hidden > 1', 'SUM(b.n5_hidden)']);
        $connection->executeStatement('UPDATE s_order SET dispatchID = 9 WHERE status <> -1');
        $this->signInWithRole($this->createRole(['order' => ['read', 'update'], 'customer' => ['read', 'detail']]));
        $paths = ['Base/getDispatches', 'Order/loadStores?orderId=15', 'Order/getList', 'Order/createDocument?orderId=15', 'Customer/loadStores', 'EntitySearch/search?model=' . rawurlencode(Dispatch::class)];
        foreach ($paths as $path) {
            $this->resetWithRights();
            // Other tests may have taken the controller from the container and left it initialized; dispatch a fresh one.
            $serviceId = 'shopware_controllers_backend_' . strtolower(explode('/', $path)[0]);
            if ($this->getContainer()->initialized($serviceId)) {
                $this->getContainer()->reset($serviceId);
            }
            $this->dispatch('backend/' . $path);
            static::assertTrue($this->View()->getAssign('success'), $path . ': ' . $this->View()->getAssign('message'));
            $answer = json_encode($this->View()->getAssign('data'), JSON_THROW_ON_ERROR);
            // The shipping method is there; its name depends on the language
            static::assertStringContainsString('"bindWeightTo":"1.000"', $answer, $path);
            static::assertStringNotContainsString('n5_hidden', $answer, $path);
        }

        // A filter by the SQL has no effect: otherwise the answer would be empty
        foreach (['Base/getDispatches' => 'bindSql', 'Order/getList' => 'dispatch.bindSql'] as $path => $property) {
            $this->resetWithRights();
            $this->getContainer()->reset('shopware_controllers_backend_' . strtolower(explode('/', $path)[0]));
            $this->Request()->setQuery('filter', json_encode([['property' => $property, 'value' => 'no such text']], JSON_THROW_ON_ERROR));
            $this->dispatch('backend/' . $path);
            static::assertNotEmpty($this->View()->getAssign('data'), $path);
        }
    }

    public function testReadingTheListChangesNothing(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        /** @var array<string, mixed> $row */
        $row = $connection->fetchAssociative('SELECT * FROM s_premium_dispatch LIMIT 1');
        unset($row['id']);
        $connection->insert('s_premium_dispatch', ['name' => 'Alter Shop', 'multishopID' => 999999] + $row);
        $id = (int) $connection->lastInsertId();

        foreach (['getShippingCosts', 'getList'] as $action) {
            $list = $this->callBackend('shipping/' . $action, ['limit' => 500]);
            static::assertTrue($list['success']);
            static::assertNotEmpty($list['data']);
            static::assertNotContains($id, array_column($list['data'], 'id'));
        }
        static::assertSame('Alter Shop', $connection->fetchOne('SELECT name FROM s_premium_dispatch WHERE id = ?', [$id]));
    }
}
