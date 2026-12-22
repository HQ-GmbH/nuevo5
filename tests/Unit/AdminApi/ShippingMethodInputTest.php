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

namespace Shopware\Tests\Unit\AdminApi;

use DateTimeImmutable;
use Nuevo5\AdminApi\Payment\ProductExports;
use Nuevo5\AdminApi\Shipping\Coverage;
use Nuevo5\AdminApi\Shipping\HolidayRule;
use Nuevo5\AdminApi\Shipping\ShippingMethodInput;
use Nuevo5\AdminApi\Shipping\SqlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShippingMethodInputTest extends TestCase
{
    private const STORED = [
        'name' => 'Old 😀', 'description' => '', 'active' => true, 'type' => 0, 'calculation' => 0, 'shippingFreeFrom' => 0.0, 'countryIds' => [2], 'paymentIds' => [5],
        'weightFrom' => null, 'weightTo' => 5.0, 'priceFrom' => 10.0, 'priceTo' => null, 'timeFrom' => null, 'timeTo' => null,
        // A table of the Ext JS backend that starts late
        'costs' => [['from' => 1.0, 'to' => null, 'value' => 3.9, 'factor' => 0.0]], 'bindSql' => 'b.weight > 1', 'calculationSql' => null,
    ];

    public function testKeepsWhatDidNotChange(): void
    {
        static::assertSame(['values' => [], 'errors' => []], ShippingMethodInput::check(self::STORED, self::STORED, true));
        static::assertSame(['active' => false], ShippingMethodInput::check(['active' => false], self::STORED, false)['values']);
    }

    public function testAcceptsTheFields(): void
    {
        $body = [
            'name' => ' DHL ', 'type' => 0, 'active' => true, 'calculation' => 1, 'surchargeCalculation' => 3, 'taxId' => null, 'shippingFreeFrom' => 50, 'shopId' => 1, 'countryIds' => [3, 2, 3],
            'bindShippingFree' => 2, 'timeFrom' => '18:00', 'timeTo' => '24:00', 'weekdayFrom' => 5, 'weekdayTo' => 1, 'bindSql' => '  ',
            'costs' => [['from' => 0, 'to' => 49.99, 'value' => 4.9, 'factor' => 0], ['from' => 50, 'value' => 0, 'factor' => -1.5]],
        ];
        $checked = ShippingMethodInput::check($body, null, true);
        static::assertSame([], $checked['errors']);
        $values = $checked['values'];
        static::assertSame(['DHL', 50.0, [2, 3], '18:00', null, null], [$values['name'] ?? '', $values['shippingFreeFrom'] ?? '', $values['countryIds'] ?? '', $values['timeFrom'] ?? '', $values['timeTo'] ?? null, $values['bindSql'] ?? null]);
        static::assertSame([['from' => 0.0, 'to' => 49.99, 'value' => 4.9, 'factor' => 0.0], ['from' => 50.0, 'to' => null, 'value' => 0.0, 'factor' => -1.5]], $values['costs'] ?? []);
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidInput')]
    public function testRefusesInvalidInput(array $body, array $errors, bool $creating = false, bool $sql = true): void
    {
        static::assertSame($errors, array_column(ShippingMethodInput::check($body, $creating ? null : self::STORED, $sql)['errors'], 'code', 'field'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: array<string, string>, 2?: bool, 3?: bool}>
     */
    public static function invalidInput(): iterable
    {
        $row = static fn (float|int $from, float|int|null $to = null): array => ['from' => $from, 'to' => $to, 'value' => 1, 'factor' => 0];
        yield 'new without a name' => [[], ['name' => 'required'], true];
        yield 'types' => [
            ['id' => 1, 'type' => 5, 'calculation' => '1', 'active' => 1, 'countryIds' => null, 'timeFrom' => '7:00', 'weekdayTo' => 8, 'costs' => 'x'],
            ['id' => 'unknown', 'type' => 'option', 'calculation' => 'option', 'active' => 'type', 'countryIds' => 'required', 'timeFrom' => 'time', 'weekdayTo' => 'max', 'costs' => 'type'],
        ];
        yield 'free from 0 would never charge' => [['shippingFreeFrom' => 0], ['shippingFreeFrom' => 'min']];
        yield 'to below the stored from' => [['priceTo' => 9.99, 'weightFrom' => 6], ['weightFrom' => 'below_from', 'priceTo' => 'below_from']];
        yield 'characters the database cannot store' => [['name' => 'Fast 🚚'], ['name' => 'characters']];
        yield 'other unit without costs' => [['calculation' => 1], ['costs' => 'required']];
        yield 'own calculation without SQL' => [['calculation' => 3, 'costs' => [$row(0)]], ['calculationSql' => 'required']];
        yield 'own calculation without the privilege' => [['calculation' => 3, 'costs' => [$row(0)]], ['calculation' => 'sql_privilege'], false, false];
        // Also the stored value, or the answer would tell whether a guess is right
        yield 'SQL without the privilege' => [['bindSql' => 'b.weight > 1', 'calculationSql' => null], ['bindSql' => 'sql_privilege', 'calculationSql' => 'sql_privilege'], false, false];
        yield 'no costs' => [['costs' => []], ['costs' => 'required']];
        yield 'costs start late' => [['costs' => [$row(0.001)]], ['costs.0.from' => 'starts_late']];
        yield 'costs with a gap, an overlap and an end' => [['costs' => [$row(0, 1), $row(2, 3), $row(3, 9)]], ['costs.0.to' => 'gap', 'costs.1.to' => 'overlap', 'costs.2.to' => 'open_end']];
        yield 'costs not ascending' => [['costs' => [$row(0), $row(5), $row(5), $row(4)]], ['costs.2.from' => 'order', 'costs.3.from' => 'order']];
        yield 'half an article' => [['calculation' => 2, 'costs' => [$row(1), $row(2.5)]], ['costs.1.from' => 'decimals']];
    }

    #[DataProvider('ownSql')]
    public function testReadsOwnSqlBeforeTheDatabase(string $sql, ?string $code, ?string $term = null): void
    {
        static::assertSame($code !== null ? ['code' => $code, 'term' => $term] : null, SqlGuard::check($sql));
    }

    /**
     * @return iterable<array{0: string, 1: string|null, 2?: string|null}>
     */
    public static function ownSql(): iterable
    {
        yield ["b.countryID IN (2, 3) AND us.zipcode NOT LIKE '27%'", null];
        yield ["u.email = 'a;b -- c # sleep(1)' /* note; */", null];
        yield ["ub.city = 'It''s' OR ub.city = 'It\\'s'", null];
        yield ['EXISTS (SELECT 1 FROM s_order o WHERE o.userID = u.id)', null];
        yield ['b.amount--1 > 0', null];
        yield ['1; DELETE FROM s_user', 'not_allowed', ';'];
        yield ['1) OR (1', 'parentheses', ')'];
        yield ['(b.weight > 1', 'parentheses', '('];
        yield ["ub.city = 'Berlin", 'quotes', "'"];
        yield ['1 -- comment', 'not_allowed', '--'];
        yield ['1 # comment', 'not_allowed', '#'];
        yield ['1 /*! , sleep(1) */', 'not_allowed', '/*'];
        yield ['1 /* open', 'not_allowed', '/*'];
        yield ['b.userID = :userId', 'not_allowed', ':'];
        yield ['@@version', 'not_allowed', '@'];
        yield ['SLEEP(5)', 'not_allowed', 'SLEEP'];
        yield ['`sleep`(5)', 'not_allowed', 'sleep'];
        yield ['GET_LOCK ("x", 1)', 'not_allowed', 'GET_LOCK'];
        yield ["(SELECT 1 FROM s_user INTO OUTFILE '/tmp/x')", 'not_allowed', 'INTO'];
        yield ['(SELECT id FROM s_user LIMIT 1 FOR  UPDATE)', 'not_allowed', 'FOR UPDATE'];
        yield ['EXISTS (SELECT 1 FROM s_core_auth)', 'not_allowed', 's_core_auth'];
        yield ['/* nothing */', 'syntax'];
    }

    public function testFindsWhatIsLeftWithoutAShippingMethod(): void
    {
        $names = ['countries' => [2 => 'DE', 23 => 'AT'], 'payments' => [5 => 'Prepayment', 4 => 'Invoice'], 'shops' => [1 => 'B2C', 3 => 'B2B'], 'groups' => [1 => 'EK', 2 => 'H']];
        $method = static fn (array $values = []): array => $values + ['type' => 0, 'active' => true, 'shopId' => null, 'customerGroupId' => null, 'countryIds' => [2, 23], 'paymentIds' => [5, 4]];
        static::assertSame([], Coverage::countryGaps([1 => $method()], $names));
        static::assertSame([], Coverage::paymentGaps([1 => $method()], $names));
        static::assertCount(8, Coverage::countryGaps([1 => $method(['active' => false]), 2 => $method(['type' => 1]), 3 => $method(['type' => 2])], $names));
        // Without an active payment method nobody can choose it
        static::assertCount(8, Coverage::countryGaps([1 => $method(['paymentIds' => [99]])], $names));
        static::assertSame(['23-1-1', '23-1-2'], array_keys(Coverage::countryGaps([1 => $method(['countryIds' => [2]]), 2 => $method(['shopId' => 3])], $names)));
        // Both groups together cover the country
        static::assertSame([], Coverage::countryGaps([1 => $method(['customerGroupId' => 1]), 2 => $method(['customerGroupId' => 2])], $names));
        static::assertSame([4], Coverage::paymentGaps([1 => $method(['paymentIds' => [5]]), 2 => $method(['countryIds' => []])], $names));
        static::assertSame([false, true], [Coverage::hasFallback([$method(), $method(['type' => 1, 'active' => false])]), Coverage::hasFallback([$method(['type' => 1])])]);
    }

    public function testFindsShippingMethodsInExports(): void
    {
        foreach (['{$a|@shippingcost:"prepayment":"de":"DHL Paket"}', "{\$a|@shippingcost:'prepayment':'de':'dhl paket'|escape}", '{$a|@shippingcost:$p:"de" : "DHL Paket" }'] as $template) {
            static::assertTrue(ProductExports::namesShippingMethod($template, 'DHL Paket'), $template);
        }
        foreach (['{$a|@shippingcost:"DHL Paket":"de"}', '{$a|@shippingcost:"prepayment":"de":"DHL"}', 'DHL Paket'] as $template) {
            static::assertFalse(ProductExports::namesShippingMethod($template, 'DHL Paket'), $template);
        }
    }

    /**
     * @param array<string, int|string> $rule
     */
    #[DataProvider('holidays')]
    public function testReadsHolidays(string $sql, array $rule, string $today, ?string $next): void
    {
        $parsed = HolidayRule::parse($sql);
        static::assertSame($rule, $parsed);
        static::assertSame($next, HolidayRule::next($parsed, new DateTimeImmutable($today))?->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, int|string>, 2: string, 3: string|null}>
     */
    public static function holidays(): iterable
    {
        yield 'today' => ["DATE('12/8')", ['type' => 'fixed', 'month' => 12, 'day' => 8], '2026-12-08 23:00', '2026-12-08'];
        yield 'next year' => ["DATE('12-08')", ['type' => 'fixed', 'month' => 12, 'day' => 8], '2026-12-09', '2027-12-08'];
        yield 'Good Friday' => ['DATE_SUB(EASTERDATE(), INTERVAL 2 DAY)', ['type' => 'easter', 'offset' => -2], '2026-12-21', '2027-03-26'];
        yield 'Easter Sunday' => ['EASTERDATE()', ['type' => 'easter', 'offset' => 0], '2038-01-01', '2038-04-25'];
        yield 'Corpus Christi' => ['DATE_ADD(EASTERDATE(), INTERVAL 60 DAY)', ['type' => 'easter', 'offset' => 60], '2026-06-05', '2027-05-27'];
        yield 'leap day' => ["DATE('02-29')", ['type' => 'other'], '2026-01-01', null];
        yield 'other SQL' => ["SUBDATE(DATE('11-23'), 1)", ['type' => 'other'], '2026-01-01', null];
    }

    public function testWritesHolidaysTheWayTheShopReadsThem(): void
    {
        static::assertSame("DATE('01-06')", HolidayRule::sql('fixed', 1, 6));
        static::assertSame('DATE_SUB(EASTERDATE(), INTERVAL 48 DAY)', HolidayRule::sql('easter', -48));
        static::assertSame('DATE_ADD(EASTERDATE(), INTERVAL 0 DAY)', HolidayRule::sql('easter', 0));
    }
}
