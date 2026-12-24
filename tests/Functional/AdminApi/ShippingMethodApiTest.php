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

namespace Shopware\Tests\Functional\AdminApi;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Shipping\SqlProbe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use sAdmin;
use Shopware\Components\HolidayTableUpdater;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Shipping methods and holidays through the Admin API.
 */
class ShippingMethodApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const COSTS = [['from' => 0, 'value' => 4.9, 'factor' => 0], ['from' => 5, 'value' => 9.9, 'factor' => 0]];

    private ?string $databaseTimeZone = null;

    #[After]
    public function restoreDatabaseTimeZone(): void
    {
        if ($this->databaseTimeZone !== null) {
            $this->connection()->executeStatement('SET time_zone = ?', [$this->databaseTimeZone]);
        }
    }

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('shipping-methods');
    }

    public function testCreatesChangesAndDeletes(): void
    {
        $this->signIn();
        $created = $this->create();
        $path = '/v1/shipping-methods/' . $created['id'];
        static::assertSame([false, 0, [], [], null, null], [$created['active'], $created['type'], $created['countryIds'], $created['paymentIds'], $created['shopId'], $created['bindSql']]);
        static::assertEquals([['from' => 0, 'to' => 4.999, 'value' => 4.9, 'factor' => 0], ['from' => 5, 'to' => null, 'value' => 9.9, 'factor' => 0]], $created['costs']);

        $category = (int) $this->connection()->fetchOne('SELECT MAX(id) FROM s_categories');
        $changes = [
            'active' => true, 'description' => '<p>n5</p>', 'statusLink' => 'https://example.org/{$offerPosition.trackingcode}', 'countryIds' => [2, 3], 'paymentIds' => [5], 'categoryIds' => [$category], 'holidayIds' => [1],
            'calculation' => 1, 'costs' => [['from' => 0, 'value' => 5, 'factor' => 0], ['from' => 5, 'value' => 3, 'factor' => 1.5], ['from' => 100, 'value' => 0, 'factor' => 0]],
            'shippingFreeFrom' => 150, 'taxId' => 1, 'shopId' => 1, 'customerGroupId' => 1, 'timeFrom' => '08:30', 'weekdayFrom' => 1, 'weekdayTo' => 5, 'weightTo' => 31.5, 'bindSql' => 'b.amount > 1',
        ];
        $changed = $this->requestJson(200, 'PUT', $path, $changes + ['changed' => $created['changed']]);
        foreach (['active', 'statusLink', 'countryIds', 'paymentIds', 'categoryIds', 'holidayIds', 'calculation', 'taxId', 'shopId', 'timeFrom', 'timeTo', 'weekdayTo', 'weightTo', 'bindSql'] as $field) {
            static::assertSame($changes[$field] ?? null, $changed[$field], $field);
        }
        static::assertSame(['0.000', '5.000', '100.000'], $this->connection()->fetchFirstColumn('SELECT `from` FROM s_premium_shippingcosts WHERE dispatchID = ? ORDER BY `from`', [$created['id']]));
        static::assertSame('30600', (string) $this->connection()->fetchOne('SELECT bind_time_from FROM s_premium_dispatch WHERE id = ?', [$created['id']]));
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['active' => false, 'changed' => $created['changed']])['code']);

        $this->connection()->insert('s_core_shops', ['main_id' => 1, 'name' => 'n5 language', 'position' => 0, 'category_id' => 3, 'locale_id' => 2, 'currency_id' => 1, 'customer_group_id' => 1, 'customer_scope' => 0, '`default`' => 0, 'active' => 0, 'hosts' => '', 'secure' => 0]);
        $language = (int) $this->connection()->lastInsertId();
        static::assertSame(
            ['countryIds' => 'not_found', 'holidayIds' => 'not_found', 'taxId' => 'not_found', 'shopId' => 'language_shop'],
            $this->codes('PUT', $path, ['countryIds' => [2, 99999], 'holidayIds' => [99999], 'taxId' => 99999, 'shopId' => $language, 'changed' => $changed['changed']])
        );

        $list = $this->requestJson(200, 'GET', '/v1/shipping-methods?filter[countryId][eq]=3&filter[shopId][eq]=1&sort=-id');
        static::assertSame([$created['id'], 2, 1, 3, true], [$list['data'][0]['id'], $list['data'][0]['countryCount'], $list['data'][0]['paymentCount'], $list['data'][0]['costCount'], $list['data'][0]['ownSql']]);

        static::assertSame('', $this->request('DELETE', $path)->getContent());
        foreach (['s_premium_shippingcosts', 's_premium_dispatch_countries', 's_premium_dispatch_paymentmeans', 's_premium_dispatch_categories', 's_premium_dispatch_holidays'] as $table) {
            static::assertSame(0, $this->countRows($table, 'dispatchID', $created['id']), $table);
        }
        $this->requestJson(404, 'GET', $path);
    }

    public function testUnknownAndInvalidIds(): void
    {
        $this->signIn();
        foreach (['999999', '9999999999', '0', '-1', 'abc'] as $id) {
            $path = '/v1/shipping-methods/' . $id;
            $this->requestJson(404, 'GET', $path);
            $this->requestJson(404, 'PUT', $path, ['name' => 'x', 'changed' => '']);
            $this->requestJson(404, 'DELETE', $path);
            $this->requestJson(404, 'POST', $path . '/duplicate', ['name' => 'x']);
        }

        $method = $this->create();
        $path = '/v1/shipping-methods/' . $method['id'];
        foreach (['countryIds', 'paymentIds', 'categoryIds', 'holidayIds'] as $field) {
            foreach ([[[999999], 'not_found'], [[0], 'type'], [[-1], 'type'], [['2'], 'type'], [[[2]], 'type'], ['abc', 'type'], [null, 'required']] as [$value, $code]) {
                static::assertSame([$field => $code], $this->codes('PUT', $path, [$field => $value, 'changed' => $method['changed']]));
                static::assertSame([$field => $code], $this->codes('POST', '/v1/shipping-methods', ['name' => 'n5 other', $field => $value]));
            }
        }
        foreach (['shopId', 'customerGroupId', 'taxId'] as $field) {
            foreach ([999999, 0, -1, 'abc', [1]] as $value) {
                static::assertSame([$field], array_keys($this->codes('PUT', $path, [$field => $value, 'changed' => $method['changed']])));
            }
        }
        foreach ([[null, 'required'], [[], 'required'], ['abc', 'type'], [[0], 'type'], [['abc'], 'type']] as [$ids, $code]) {
            static::assertSame(['ids' => $code], $this->codes('POST', '/v1/shipping-methods/batch-delete', ['ids' => $ids]));
        }
        foreach ([[null, 'required'], ['abc', 'type'], [[0], 'type'], [['abc'], 'type']] as [$ids, $code]) {
            static::assertSame(['ids' => $code], $this->codes('PUT', '/v1/shipping-methods/order', ['ids' => $ids]));
        }
        $this->requestJson(404, 'POST', '/v1/shipping-methods/batch-delete', ['ids' => [$method['id'], 999999], 'confirmed' => true]);
        static::assertSame($method, $this->requestJson(200, 'GET', $path));
    }

    public function testDuplicatesEverythingButInactive(): void
    {
        $this->signIn();
        $source = $this->create(['active' => true, 'countryIds' => [2], 'paymentIds' => [5], 'holidayIds' => [1], 'calculation' => 3, 'calculationSql' => 'SUM(b.quantity)', 'bindSql' => 'b.weight < 30']);
        $this->requestJson(200, 'PUT', '/v1/translations/shipping-method/' . $source['id'] . '/2', ['values' => ['name' => 'n5 English'], 'changed' => null]);

        $this->signInWithPrivileges(['shipping' => ['read', 'create']]);
        static::assertSame(['name' => 'required'], $this->codes('POST', '/v1/shipping-methods/' . $source['id'] . '/duplicate', []));
        $copy = $this->requestJson(201, 'POST', '/v1/shipping-methods/' . $source['id'] . '/duplicate', ['name' => 'n5 copy']);
        static::assertSame(['n5 copy', false, [2], [5], [1], $source['costs']], [$copy['name'], $copy['active'], $copy['countryIds'], $copy['paymentIds'], $copy['holidayIds'], $copy['costs']]);
        static::assertSame([null, null, true, true, false], [$copy['bindSql'], $copy['calculationSql'], $copy['hasBindSql'], $copy['hasCalculationSql'], $copy['sqlEditable']]);
        static::assertSame('SUM(b.quantity)', $this->connection()->fetchOne('SELECT calculation_sql FROM s_premium_dispatch WHERE id = ?', [$copy['id']]));
        $this->signIn();
        static::assertSame('n5 English', $this->requestJson(200, 'GET', '/v1/translations/shipping-method/' . $copy['id'] . '/2')['values']['name']['value']);
    }

    /**
     * Faulty SQL never gets into use, and without the privilege nobody sees or changes it.
     */
    public function testOwnSql(): void
    {
        $this->signIn();
        static::assertSame(['bindSql' => 'sql_unknown_column'], $this->codes('POST', '/v1/shipping-methods', ['name' => 'n5', 'bindSql' => 'b.n5_unknown = 1']));
        $method = $this->create(['bindSql' => 'b.weight > 1']);
        $path = '/v1/shipping-methods/' . $method['id'];
        static::assertSame(['calculationSql' => 'sql_not_numeric'], $this->codes('PUT', $path, ['calculation' => 3, 'costs' => self::COSTS, 'calculationSql' => "'abc'", 'changed' => $method['changed']]));
        static::assertSame('b.weight > 1', $this->requestJson(200, 'GET', $path)['bindSql']);

        $this->signInWithPrivileges(['shipping' => ['read', 'update']]);
        $this->requestJson(403, 'POST', '/v1/shipping-methods/test-sql', ['kind' => 'condition', 'sql' => '1']);
        $method = $this->requestJson(200, 'GET', $path);
        static::assertSame([null, true, false], [$method['bindSql'], $method['hasBindSql'], $method['sqlEditable']]);
        static::assertSame(['bindSql' => 'sql_privilege'], $this->codes('PUT', $path, ['bindSql' => 'b.weight > 1', 'changed' => $method['changed']]));
        $method = $this->requestJson(200, 'PUT', $path, ['comment' => 'n5', 'active' => true, 'changed' => $method['changed']]);
        static::assertSame('b.weight > 1', $this->connection()->fetchOne('SELECT bind_sql FROM s_premium_dispatch WHERE id = ?', [$method['id']]));

        // Saved by the Ext JS backend or a plugin: it can be switched off, but not on again
        $this->connection()->update('s_premium_dispatch', ['bind_sql' => 'faulty('], ['id' => (int) $method['id']]);
        $method = $this->requestJson(200, 'GET', $path);
        $method = $this->requestJson(200, 'PUT', $path, ['active' => false, 'changed' => $method['changed']]);
        static::assertSame(['active' => 'sql_faulty'], $this->codes('PUT', $path, ['active' => true, 'changed' => $method['changed']]));
        // The shop does not run the condition of the fallback method, but that of the standard method again
        $method = $this->requestJson(200, 'PUT', $path, ['active' => true, 'type' => 1, 'changed' => $method['changed']]);
        static::assertSame(['type' => 'sql_faulty'], $this->codes('PUT', $path, ['type' => 0, 'changed' => $method['changed']]));
    }

    #[DataProvider('trials')]
    public function testTriesSql(string $kind, string $sql, ?string $code, ?string $term = null): void
    {
        $this->signIn();
        $result = $this->requestJson(200, 'POST', '/v1/shipping-methods/test-sql', ['kind' => $kind, 'sql' => $sql]);
        static::assertSame($code !== null ? ['code' => $code, 'term' => $term] : null, $result['problem'], json_encode($result, JSON_THROW_ON_ERROR));
        static::assertSame($code === null, $result['samples'] !== []);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string|null, 3?: string|null}>
     */
    public static function trials(): iterable
    {
        yield 'basket' => ['condition', 'b.weight < 31.5 AND b.amount_net > 0 AND b.max_tax = 19', null];
        yield 'customer and address' => ['condition', "(us.zipcode IS NULL OR us.zipcode NOT LIKE '27%') AND (u.id IS NULL OR ub.country_id = 2)", null];
        yield 'names of the shop' => ['condition', 'd.id IS NULL OR dc.countryID = dp.paymentID OR h.id = dh.holidayID OR dk.dispatchID = 1', null];
        yield 'subselect' => ['condition', 'EXISTS (SELECT 1 FROM s_order o WHERE o.userID = u.id)', null];
        yield 'syntax' => ['condition', 'b.weight >', 'syntax'];
        yield 'unknown column' => ['condition', 'b.wait > 1', 'unknown_column', 'b.wait'];
        yield 'unknown table' => ['condition', 'EXISTS (SELECT 1 FROM s_n5_unknown)', 'unknown_table', 's_n5_unknown'];
        yield 'unknown function' => ['condition', 'n5_unknown(1) = 1', 'unknown_function', 'n5_unknown'];
        yield 'aggregate in a condition' => ['condition', 'SUM(b.weight) > 1', 'aggregate'];
        yield 'several rows' => ['condition', 'b.countryID = (SELECT id FROM s_core_countries)', 'several_rows'];
        yield 'too slow' => ['condition', '(SELECT COUNT(*) FROM s_articles_details a1, s_articles_details a2, s_articles_details a3, s_articles_details a4 WHERE a1.id + a2.id + a3.id + a4.id > 5 AND a1.ordernumber LIKE CONCAT("%", a4.ordernumber)) > 0', 'timeout'];
        yield 'calculation' => ['calculation', 'SUM(b.quantity) * MAX(d.weight)', null];
        yield 'calculation without a value' => ['calculation', 'MAX(ub.id)', null];
        yield 'text' => ['calculation', "MAX('abc')", 'not_numeric'];
        yield 'nested calculation' => ['calculation', 'SUM(SUM(b.quantity))', 'aggregate'];
    }

    /**
     * The trial must use the same query as the checkout.
     */
    public function testTrialMatchesTheCheckout(): void
    {
        $method = new ReflectionMethod(sAdmin::class, 'getBasketQueryBuilder');
        $amounts = ['b.quantity*CAST(b.price as DECIMAL(10,2))', 'b.quantity*ROUND(CAST(b.price as DECIMAL(10,2))/(100+t.tax)*100,2)'];
        $shop = $method->invoke(Shopware()->Modules()->Admin(), ...$amounts);
        static::assertSame($shop->getSQL(), SqlProbe::basketQuery($this->connection()->createQueryBuilder())->getSQL());
    }

    public function testWarnsAboutCountriesWithoutAShippingMethod(): void
    {
        $this->signIn();
        $this->connection()->executeStatement('UPDATE s_premium_dispatch SET active = 0');
        $overview = $this->requestJson(200, 'GET', '/v1/shipping-methods/coverage');
        static::assertContains(2, array_column($overview['countries'], 'id'));
        static::assertNull($overview['fallback']);

        $method = $this->create(['active' => true, 'countryIds' => [2], 'paymentIds' => [5]]);
        $path = '/v1/shipping-methods/' . $method['id'];
        static::assertNotContains(2, array_column($this->requestJson(200, 'GET', '/v1/shipping-methods/coverage')['countries'], 'id'));
        $body = ['countryIds' => [], 'changed' => $method['changed']];
        $problem = $this->requestJson(409, 'PUT', $path, $body);
        static::assertSame('confirm_changes', $problem['code']);
        static::assertSame([['type' => 'countries_without_shipping', 'effect' => 'check', 'count' => 1, 'examples' => ['Deutschland']]], \array_slice($problem['consequences'], 0, 1));

        // Only for one customer group: the others cannot order any more
        $partly = $this->requestJson(409, 'PUT', $path, ['customerGroupId' => 1, 'changed' => $method['changed']]);
        static::assertSame([['type' => 'countries_partly_without_shipping', 'effect' => 'check', 'count' => 1, 'examples' => ['Deutschland']]], $partly['consequences']);

        // With a fallback the customer gets that one
        $fallback = $this->create(['active' => true, 'type' => 1]);
        static::assertSame($fallback['id'], $this->requestJson(200, 'GET', '/v1/shipping-methods/coverage')['fallback']['id']);
        static::assertSame('countries_only_fallback', $this->requestJson(409, 'DELETE', $path)['consequences'][0]['type']);
        static::assertSame('countries_without_shipping', $this->requestJson(409, 'POST', '/v1/shipping-methods/batch-delete', ['ids' => [$method['id'], $fallback['id']]])['consequences'][0]['type']);
        static::assertSame(1, $this->countRows('s_premium_dispatch', 'id', $method['id']));
        static::assertSame(204, $this->request('POST', '/v1/shipping-methods/batch-delete', ['ids' => [$method['id'], $fallback['id']], 'confirmed' => true])->getStatusCode());
        static::assertSame(0, $this->countRows('s_premium_dispatch', 'id', $method['id']));
    }

    public function testUsagesPreventDeleting(): void
    {
        $this->signIn();
        $method = $this->create();
        $path = '/v1/shipping-methods/' . $method['id'];
        $this->connection()->insert('s_customer_streams', ['name' => 'n5', 'description' => '', '`static`' => 0, 'conditions' => json_encode(['Shopware\\Bundle\\CustomerSearchBundle\\Condition\\OrderedWithDeliveryCondition' => ['dispatchIds' => [$method['id']]]], JSON_THROW_ON_ERROR)]);
        $export = (int) $this->connection()->fetchOne('SELECT MIN(id) FROM s_export');
        $this->connection()->update('s_export', ['active' => 1, 'body' => '{$sArticle|@shippingcost:"prepayment":"de":"' . $method['name'] . '"}'], ['id' => $export]);
        $problem = $this->requestJson(409, 'DELETE', $path . '?force=1&confirmed=1');
        static::assertSame('in_use', $problem['code']);
        static::assertEqualsCanonicalizing(['customer-stream', 'product-export'], array_column($problem['usages'], 'type'));
        static::assertSame('product_exports', $this->requestJson(409, 'PUT', $path, ['name' => 'n5 renamed', 'changed' => $method['changed']])['consequences'][0]['type']);
    }

    public function testOrder(): void
    {
        $this->signIn();
        $this->create();
        $ids = array_map(intval(...), $this->connection()->fetchFirstColumn('SELECT id FROM s_premium_dispatch ORDER BY id DESC'));
        static::assertSame(204, $this->request('PUT', '/v1/shipping-methods/order', ['ids' => $ids])->getStatusCode());
        static::assertEquals($ids, $this->connection()->fetchFirstColumn('SELECT id FROM s_premium_dispatch ORDER BY position'));
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/shipping-methods/order', ['ids' => \array_slice($ids, 1)])['code']);
    }

    public function testHolidays(): void
    {
        // Around midnight, a database in another time zone has another date than PHP
        $this->databaseTimeZone = (string) $this->connection()->fetchOne('SELECT @@session.time_zone');
        $this->connection()->executeStatement('SET time_zone = ?', [date('P')]);
        $this->signIn();
        $holidays = array_column($this->requestJson(200, 'GET', '/v1/holidays')['data'], null, 'id');
        static::assertSame(['type' => 'easter', 'offset' => -2], $holidays[6]['rule']);
        static::assertSame(['type' => 'other'], $holidays[18]['rule']);
        // Day of Repentance and Prayer: the Wednesday before 23 November, also while the stored date has passed
        $this->connection()->update('s_premium_holidays', ['date' => '2010-11-17'], ['id' => 18]);
        $repentance = new DateTimeImmutable($this->requestJson(200, 'GET', '/v1/holidays/18')['date']);
        static::assertGreaterThanOrEqual(date('Y-m-d'), $repentance->format('Y-m-d'));
        static::assertSame('3', $repentance->format('N'));
        static::assertContains((int) $repentance->format('md'), range(1116, 1122));
        static::assertSame('2010-11-17', $this->connection()->fetchOne('SELECT date FROM s_premium_holidays WHERE id = 18'), 'reading changes nothing');
        (new HolidayTableUpdater($this->connection()))->update();
        static::assertSame($repentance->format('Y-m-d'), $this->connection()->fetchOne('SELECT date FROM s_premium_holidays WHERE id = 18'), 'the same day as in the checkout');
        foreach ($holidays as $id => $holiday) {
            static::assertGreaterThanOrEqual(date('Y-m-d'), $holiday['date'], $holiday['name']);
            static::assertSame($holiday['date'], $this->connection()->fetchOne('SELECT date FROM s_premium_holidays WHERE id = ?', [$id]), $holiday['name']);
        }
        static::assertNull((new HolidayTableUpdater($this->connection()))->getNextDate('NO_SUCH_FUNCTION()'));

        static::assertSame(['name' => 'required', 'rule.day' => 'leap_day'], $this->codes('POST', '/v1/holidays', ['name' => ' ', 'rule' => ['type' => 'fixed', 'month' => 2, 'day' => 29]]));
        static::assertSame(['name' => 'characters'], $this->codes('POST', '/v1/holidays', ['name' => 'Party 🎉 day', 'rule' => ['type' => 'fixed', 'month' => 1, 'day' => 2]]));
        static::assertSame(['rule.type' => 'option'], $this->codes('POST', '/v1/holidays', ['name' => 'x', 'rule' => ['type' => 'other']]));
        $holiday = $this->requestJson(201, 'POST', '/v1/holidays', ['name' => 'n5 day', 'rule' => ['type' => 'fixed', 'month' => 9, 'day' => 20]]);
        static::assertSame("DATE('09-20')", $this->connection()->fetchOne('SELECT calculation FROM s_premium_holidays WHERE id = ?', [$holiday['id']]));
        $path = '/v1/holidays/' . $holiday['id'];
        $moved = $this->requestJson(200, 'PUT', $path, ['rule' => ['type' => 'easter', 'offset' => 49], 'changed' => $holiday['changed']]);
        static::assertSame(['type' => 'easter', 'offset' => 49], $moved['rule']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['name' => 'x', 'changed' => $holiday['changed']])['code']);

        // The shop understands what the API has written
        $this->connection()->update('s_premium_holidays', ['date' => '2020-01-01'], ['id' => (int) $holiday['id']]);
        (new HolidayTableUpdater($this->connection()))->update();
        static::assertSame($moved['date'], $this->connection()->fetchOne('SELECT date FROM s_premium_holidays WHERE id = ?', [$holiday['id']]));

        // The stored SQL of other holidays stays when the name changes
        $sql = $this->connection()->fetchOne('SELECT calculation FROM s_premium_holidays WHERE id = 18');
        $this->requestJson(200, 'PUT', '/v1/holidays/18', ['name' => 'n5 other', 'rule' => ['type' => 'other'], 'changed' => $holidays[18]['changed']]);
        static::assertSame([$sql, 'n5 other'], array_values((array) $this->connection()->fetchAssociative('SELECT calculation, name FROM s_premium_holidays WHERE id = 18')));

        $method = $this->create(['holidayIds' => [$holiday['id']]]);
        static::assertSame(['shipping-method'], array_column($this->requestJson(409, 'DELETE', $path)['usages'], 'type'));
        static::assertSame(204, $this->request('DELETE', $path . '?force=1')->getStatusCode());
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/shipping-methods/' . $method['id'])['holidayIds']);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function create(array $values = []): array
    {
        return $this->requestJson(201, 'POST', '/v1/shipping-methods', $values + ['name' => 'n5 ' . bin2hex(random_bytes(4)), 'costs' => self::COSTS]);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, string> code by field
     */
    private function codes(string $method, string $path, array $body): array
    {
        return array_column($this->requestJson(422, $method, $path, $body)['errors'], 'code', 'field');
    }

    private function countRows(string $table, string $column, int $id): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = ?', [$id]);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
