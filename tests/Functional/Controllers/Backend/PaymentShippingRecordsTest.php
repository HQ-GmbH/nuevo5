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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Events;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Requests of the payment and shipping modules that name records which do not exist: the answer says so, and nothing
 * changes. Requests as the modules send them keep working.
 */
class PaymentShippingRecordsTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const UNKNOWN = 999999;

    private const TABLES = [
        's_core_paymentmeans', 's_core_paymentmeans_countries', 's_core_paymentmeans_subshops', 's_premium_dispatch', 's_premium_dispatch_countries',
        's_premium_dispatch_paymentmeans', 's_premium_dispatch_categories', 's_premium_dispatch_holidays', 's_premium_shippingcosts',
    ];

    /**
     * @return array<string, array{mixed}>
     */
    public static function unusableIds(): array
    {
        return ['negative' => [-1], 'text' => ['abc'], 'number with text' => ['5abc'], 'list' => [[5]], 'unknown' => [self::UNKNOWN]];
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missingOrUnusableIds(): array
    {
        return ['missing' => [null], 'empty' => [''], 'zero' => [0]] + self::unusableIds();
    }

    #[DataProvider('missingOrUnusableIds')]
    public function testRecordsThatMustExist(mixed $id): void
    {
        $this->assertRefused('Payment/updatePayments', ['id' => $id, 'name' => 'n5', 'countries' => [['id' => 2]], 'shops' => [['id' => 1]]]);
        $this->assertRefused('Payment/deletePayment', ['id' => $id]);
        $this->assertRefused('Shipping/delete', ['id' => $id], 'message');
        $this->assertRefused('Shipping/delete', ['dispatches' => [['id' => $id]]], 'message');
        $this->assertRefused('Shipping/deleteCostsMatrixEntry', ['id' => $id]);
        $this->assertRefused('Shipping/deleteCostsMatrixEntry', ['costMatrix' => [['id' => $id]]]);
        $this->assertRefused('Shipping/createCostsMatrix', ['dispatchId' => $id, 'costMatrix' => [['from' => 0, 'value' => 1, 'factor' => 0]]]);
        $this->assertRefused('Shipping/updateCostsMatrix', ['dispatchId' => $id, 'from' => 0, 'value' => 1, 'factor' => 0]);

        $payment = $this->payment(['countries' => [['id' => 2]], 'shops' => [['id' => 1]]]);
        foreach (['countries', 'shops'] as $field) {
            $this->assertRefused('Payment/updatePayments', [$field => [['id' => 3], ['id' => $id]]] + $payment);
            $this->assertRefused('Payment/createPayments', [$field => [['id' => $id]], 'name' => 'n5_other'] + $payment);
        }
    }

    #[DataProvider('unusableIds')]
    public function testUnusableIds(mixed $id): void
    {
        $dispatch = $this->dispatchMethod();
        $this->assertRefused('Shipping/updateDispatch', ['id' => $id] + $dispatch);
        $this->assertRefused('Shipping/createDispatch', ['id' => $id] + $dispatch);
        foreach (['payments', 'countries', 'categories', 'holidays'] as $field) {
            $this->assertRefused('Shipping/updateDispatch', [$field => [['id' => $id]]] + $dispatch);
        }
        foreach (['multiShopId', 'customerGroupId'] as $field) {
            $this->assertRefused('Shipping/updateDispatch', [$field => $id] + $dispatch);
        }
        // Text stands for the automatic tax rate
        if (!\is_string($id)) {
            $this->assertRefused('Shipping/updateDispatch', ['taxCalculation' => $id] + $dispatch);
        }
        $this->assertRefused('Shipping/getCostsMatrix', ['dispatchId' => $id]);
        if ($id !== self::UNKNOWN) {
            $this->assertRefused('Shipping/getShippingCosts', ['id' => $id]);
            $this->assertRefused('Shipping/getShippingCosts', ['dispatchID' => $id]);
        } else {
            static::assertSame([], $this->assertAccepted('Shipping/getShippingCosts', ['id' => $id])['data']);
        }
        $this->assertRefused('Payment/updatePayments', ['pluginId' => $id] + $this->payment());
    }

    public function testValuesOfTheWrongKind(): void
    {
        $dispatch = $this->dispatchMethod();
        $payment = $this->payment();
        foreach (['payments', 'countries', 'categories', 'holidays'] as $field) {
            $this->assertRefused('Shipping/updateDispatch', [$field => 'abc'] + $dispatch);
            $this->assertRefused('Shipping/updateDispatch', [$field => [2]] + $dispatch);
        }
        $this->assertRefused('Shipping/updateDispatch', ['name' => ['n5']] + $dispatch);
        $this->assertRefused('Shipping/updateDispatch', ['bindTimeFrom' => 'abc'] + $dispatch);
        foreach (['countries', 'shops'] as $field) {
            $this->assertRefused('Payment/updatePayments', [$field => 'abc'] + $payment);
            $this->assertRefused('Payment/createPayments', [$field => [2], 'name' => 'n5_other'] + $payment);
        }
        foreach ([null, '', ' ', ['n5'], $payment['name']] as $name) {
            $this->assertRefused('Payment/createPayments', ['name' => $name] + $payment);
        }
        $this->assertRefused('Payment/updatePayments', ['name' => 'invoice'] + $payment);
        $this->assertRefused('Shipping/getCostsMatrix', []);
        foreach ([null, 0] as $id) {
            $this->assertRefused('Shipping/updateDispatch', ['id' => $id] + $dispatch);
        }
        foreach (['getPayments', 'getCountries'] as $action) {
            $this->assertRefused('Shipping/' . $action, ['filter' => json_encode([['property' => 'usedIds', 'value' => 'abc']], JSON_THROW_ON_ERROR)]);
            $this->assertRefused('Shipping/' . $action, ['filter' => json_encode([['property' => 'usedIds', 'value' => [[1]]]], JSON_THROW_ON_ERROR)]);
        }
        $this->assertAccepted('Shipping/createCostsMatrix', ['dispatchId' => $dispatch['id'], 'from' => 0, 'value' => 5, 'factor' => '']);
        foreach ([['abc'], [['from' => [1], 'value' => 1, 'factor' => 0]], [['from' => 0, 'value' => 'abc', 'factor' => 0]], [['value' => 1, 'factor' => 0]], [[]], 'abc', null] as $rows) {
            $this->assertRefused('Shipping/createCostsMatrix', ['dispatchId' => $dispatch['id'], 'costMatrix' => $rows]);
            $this->assertRefused('Shipping/updateCostsMatrix', ['dispatchId' => $dispatch['id'], 'costMatrix' => $rows]);
        }
    }

    public function testPaymentAsTheModuleSendsIt(): void
    {
        $payment = $this->payment(['countries' => [['id' => 2, 'name' => 'Deutschland', 'surcharge' => 5], ['id' => 3]], 'shops' => [['id' => 1]]]);
        static::assertSame([[2, 3], [1]], $this->assignments($payment['id']));

        $answer = $this->assertAccepted('Payment/updatePayments', ['countries' => [['id' => 2]], 'surchargeString' => 'DE:5;AT:3', 'surcharge' => '1,5', 'active' => true, 'action' => 'n5'] + $payment);
        static::assertSame(['sprite-tick', 'DE:5'], [$answer['data']['iconCls'], $answer['data']['surchargeString']]);
        static::assertSame([[2], [1]], $this->assignments($payment['id']));
        $stored = $this->connection()->fetchAssociative('SELECT surcharge, surchargestring, source, pluginID, `action` FROM s_core_paymentmeans WHERE id = ?', [$payment['id']]);
        static::assertEquals(['surcharge' => 1.5, 'surchargestring' => 'DE:5', 'source' => 1, 'pluginID' => null, 'action' => ''], $stored);

        // Without the lists the assignments stay, an empty list removes them
        $this->assertAccepted('Payment/updatePayments', array_diff_key($payment, ['countries' => 1, 'shops' => 1]));
        static::assertSame([[2], [1]], $this->assignments($payment['id']));
        $this->assertAccepted('Payment/updatePayments', ['countries' => [], 'shops' => []] + $payment);
        static::assertSame([[], []], $this->assignments($payment['id']));

        $this->assertAccepted('Payment/deletePayment', ['id' => $payment['id']]);
        $this->assertRefused('Payment/deletePayment', ['id' => $payment['id']]);
        $this->assertRefused('Payment/deletePayment', ['id' => $this->connection()->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'invoice'")]);
    }

    public function testDispatchAsTheModuleSendsIt(): void
    {
        $dispatch = $this->dispatchMethod(['payments' => [['id' => 5]], 'countries' => [['id' => 2], ['id' => 3]], 'categories' => [['id' => 3]], 'holidays' => [['id' => 1], ['id' => 0]]]);
        $count = fn (string $table, mixed $id): int => (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE dispatchID = ?', [$id]);
        $counts = fn (mixed $id): array => array_map(
            static fn (string $table): int => $count('s_premium_dispatch_' . $table, $id),
            ['paymentmeans', 'countries', 'categories', 'holidays']
        );
        static::assertSame([1, 2, 1, 1], $counts($dispatch['id']));

        // The copy of a shipping method is saved with an empty id
        $copy = $this->assertAccepted('Shipping/updateDispatch', ['id' => ''] + $dispatch)['data']['id'];
        static::assertGreaterThan($dispatch['id'], $copy);
        static::assertSame([1, 2, 1, 1], $counts($copy));

        $this->assertAccepted('Shipping/updateDispatch', ['id' => $copy, 'payments' => [], 'countries' => [], 'categories' => [], 'holidays' => []] + $dispatch);
        static::assertSame([0, 0, 0, 0], $counts($copy));

        // The customer group was deleted after it had been chosen
        $this->connection()->update('s_premium_dispatch', ['customergroupID' => self::UNKNOWN], ['id' => (int) $copy]);
        $this->assertAccepted('Shipping/updateDispatch', ['id' => $copy, 'customerGroupId' => self::UNKNOWN] + $dispatch);

        foreach (['', 0] as $id) {
            static::assertSame([], $this->assertAccepted('Shipping/getCostsMatrix', ['dispatchId' => $id])['data']);
        }
        static::assertNotSame([], $this->assertAccepted('Shipping/getCountries', ['filter' => json_encode([['property' => 'usedIds', 'value' => [2]]], JSON_THROW_ON_ERROR)])['data']);

        // One of them is already gone; an invalid id stops everything
        $this->assertRefused('Shipping/delete', ['dispatches' => [['id' => $copy], ['id' => 'abc']]], 'message');
        $this->assertAccepted('Shipping/delete', ['dispatches' => [['id' => $copy], ['id' => self::UNKNOWN]]]);
        static::assertFalse($this->connection()->fetchOne('SELECT 1 FROM s_premium_dispatch WHERE id = ?', [$copy]));
    }

    public function testCostsAsTheModuleSendsThem(): void
    {
        $id = $this->dispatchMethod()['id'];
        $row = static fn (int $from, int $value): array => ['from' => $from, 'value' => $value, 'factor' => 0, 'to' => 0, 'dispatchId' => $id];

        $this->assertAccepted('Shipping/createCostsMatrix', ['dispatchId' => $id, 'costMatrix' => [$row(0, 5), $row(10, 3)]]);
        static::assertEquals([0 => 5, 10 => 3], $this->costs($id));
        // A single entry comes without the list
        $this->assertAccepted('Shipping/createCostsMatrix', $row(0, 7));
        static::assertEquals([0 => 7], $this->costs($id));

        $this->assertAccepted('Shipping/createCostsMatrix', ['dispatchId' => $id, 'costMatrix' => [$row(0, 5), $row(10, 3), $row(20, 1)]]);
        $ids = $this->connection()->fetchFirstColumn('SELECT id FROM s_premium_shippingcosts WHERE dispatchID = ? ORDER BY `from`', [$id]);
        $this->assertRefused('Shipping/deleteCostsMatrixEntry', ['costMatrix' => [['id' => $ids[1]], ['id' => 'abc']]]);
        $this->assertAccepted('Shipping/deleteCostsMatrixEntry', ['costMatrix' => [['id' => $ids[1]], ['id' => $ids[2]]]]);
        $this->assertAccepted('Shipping/deleteCostsMatrixEntry', ['id' => $ids[0]]);
        static::assertSame([], $this->costs($id));
    }

    public function testNothingIsLostIfSavingFails(): void
    {
        $dispatch = $this->dispatchMethod(['countries' => [['id' => 2]]]);
        $payment = $this->payment(['countries' => [['id' => 2]]]);
        $this->assertAccepted('Shipping/createCostsMatrix', ['dispatchId' => $dispatch['id'], 'from' => 0, 'value' => 5, 'factor' => 0]);
        $costId = $this->connection()->fetchOne('SELECT id FROM s_premium_shippingcosts WHERE dispatchID = ?', [$dispatch['id']]);

        $models = $this->getContainer()->get(ModelManager::class);
        $listener = new class() {
            public function onFlush(): void
            {
                throw new RuntimeException('SQLSTATE n5 internal text');
            }
        };
        foreach ([
            ['Shipping/createCostsMatrix', ['dispatchId' => $dispatch['id'], 'costMatrix' => [['from' => 0, 'value' => 9, 'factor' => 0], ['from' => 5, 'value' => 8, 'factor' => 0]]], 'errorMsg'],
            ['Shipping/deleteCostsMatrixEntry', ['id' => $costId], 'errorMsg'],
            ['Shipping/updateDispatch', ['name' => 'n5 changed', 'countries' => [['id' => 3]]] + $dispatch, 'errorMsg'],
            ['Shipping/createDispatch', ['id' => ''] + $dispatch, 'errorMsg'],
            ['Shipping/delete', ['id' => $dispatch['id']], 'message'],
            ['Payment/updatePayments', ['description' => 'n5 changed', 'countries' => [['id' => 3]]] + $payment, 'errorMsg'],
            ['Payment/createPayments', ['name' => 'n5_other'] + $payment, 'errorMsg'],
            ['Payment/deletePayment', ['id' => $payment['id']], 'errorMsg'],
        ] as [$path, $params, $key]) {
            $models->getEventManager()->addEventListener(Events::onFlush, $listener);
            try {
                $this->assertRefused($path, $params, $key);
            } finally {
                $models->getEventManager()->removeEventListener(Events::onFlush, $listener);
            }
        }
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function assertAccepted(string $path, array $params): array
    {
        $answer = $this->call($path, $params);
        static::assertTrue($answer['success'], $path . ': ' . ($answer['errorMsg'] ?? $answer['message'] ?? ''));

        return $answer;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function assertRefused(string $path, array $params, string $key = 'errorMsg'): void
    {
        $before = $this->stored();
        $case = $path . ' ' . json_encode($params, JSON_THROW_ON_ERROR);
        $answer = $this->call($path, $params);

        static::assertFalse($answer['success'], $case);
        static::assertSame(200, $this->Response()->getHttpResponseCode(), $case);
        static::assertIsString($answer[$key] ?? null, $case);
        static::assertNotSame('', $answer[$key], $case);
        static::assertDoesNotMatchRegularExpression('/SQLSTATE|Doctrine|Shopware\\\\|must be of type/', $answer[$key], $case);
        static::assertSame($before, $this->stored(), $case);

        // Nothing is left that a later part of the request would save
        $unitOfWork = $this->getContainer()->get(ModelManager::class)->getUnitOfWork();
        $unitOfWork->computeChangeSets();
        static::assertSame([[], [], [], []], [$unitOfWork->getScheduledEntityInsertions(), $unitOfWork->getScheduledEntityUpdates(), $unitOfWork->getScheduledEntityDeletions(), $unitOfWork->getScheduledCollectionUpdates()], $case);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function call(string $path, array $params): array
    {
        $this->reset();
        // Other tests may have taken the controller from the container and left it initialized
        $service = 'shopware_controllers_backend_' . strtolower(explode('/', $path)[0]);
        if ($this->getContainer()->initialized($service)) {
            $this->getContainer()->reset($service);
        }
        $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
        $auth->setNoAuth();
        $auth->setNoAcl();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(array_filter($params, static fn (mixed $value): bool => $value !== null));
        $this->dispatch('backend/' . $path);

        return $this->View()->getAssign();
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function stored(): array
    {
        $rows = [];
        foreach (self::TABLES as $table) {
            $rows[$table] = $this->connection()->fetchAllAssociative('SELECT * FROM ' . $table . ' ORDER BY 1, 2');
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed> the request that has created the payment method, with its id
     */
    private function payment(array $values = []): array
    {
        $params = $values + [
            'name' => 'n5_' . bin2hex(random_bytes(4)), 'description' => 'n5', 'template' => '', 'class' => '', 'table' => '', 'hide' => 0,
            'additionalDescription' => '', 'debitPercent' => '0', 'surcharge' => 0, 'surchargeString' => '', 'position' => 0, 'active' => false,
            'esdActive' => false, 'mobileInactive' => false, 'embedIFrame' => '', 'hideProspect' => false, 'pluginId' => 0, 'source' => 1,
            'countries' => [], 'shops' => [],
        ];

        return ['id' => $this->assertAccepted('Payment/createPayments', ['id' => 0] + $params)['data']['id']] + $params;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed> the request that has created the shipping method, with its id
     */
    private function dispatchMethod(array $values = []): array
    {
        $params = $values + [
            'name' => 'n5', 'type' => 0, 'description' => '', 'comment' => '', 'active' => 0, 'position' => 1, 'calculation' => 1, 'surchargeCalculation' => 0,
            'taxCalculation' => 0, 'bindLastStock' => 0, 'bindShippingFree' => 0, 'payments' => [], 'countries' => [], 'categories' => [], 'holidays' => [],
        ];

        return ['id' => $this->assertAccepted('Shipping/createDispatch', $params)['data']['id']] + $params;
    }

    /**
     * @return array{list<int>, list<int>} ids of the countries and shops
     */
    private function assignments(mixed $paymentId): array
    {
        return [
            array_map(\intval(...), $this->connection()->fetchFirstColumn('SELECT countryID FROM s_core_paymentmeans_countries WHERE paymentID = ? ORDER BY countryID', [$paymentId])),
            array_map(\intval(...), $this->connection()->fetchFirstColumn('SELECT subshopID FROM s_core_paymentmeans_subshops WHERE paymentID = ? ORDER BY subshopID', [$paymentId])),
        ];
    }

    /**
     * @return array<int, float> price by lower limit
     */
    private function costs(mixed $dispatchId): array
    {
        $costs = [];
        foreach ($this->connection()->fetchAllNumeric('SELECT `from`, value FROM s_premium_shippingcosts WHERE dispatchID = ? ORDER BY `from`', [$dispatchId]) as [$from, $value]) {
            $costs[(int) $from] = (float) $value;
        }

        return $costs;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
