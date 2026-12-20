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

namespace Shopware\Tests\Unit\Components\Datev;

use Nuevo5\Components\Datev\AccountSlots;
use Nuevo5\Components\Datev\ChartOfAccounts;
use Nuevo5\Components\Datev\DatevSettings;
use PHPUnit\Framework\TestCase;

class DatevSettingsTest extends TestCase
{
    public function testDefaultsOfBothChartsCoverTheSameSlots(): void
    {
        $skr03 = ChartOfAccounts::defaults(ChartOfAccounts::SKR03);
        $skr04 = ChartOfAccounts::defaults(ChartOfAccounts::SKR04);

        static::assertSame(array_keys($skr03), array_keys($skr04));
        foreach ($skr03 as $slot => $default) {
            static::assertTrue(AccountSlots::isValid($slot), $slot);
            static::assertSame($default['account'] === '', $skr04[$slot]['account'] === '', $slot);
            static::assertSame($default['taxKey'], $skr04[$slot]['taxKey'], $slot);
            if ($default['account'] !== '') {
                static::assertMatchesRegularExpression('/^[1-9][0-9]{3}$/', $default['account'], $slot);
                static::assertNotSame('', $default['label'], $slot);
            } else {
                static::assertNotSame('', $default['note'], $slot . ' without a standard account must say so');
            }
            static::assertStringContainsString('Art.-Nr. 11174', $default['source']);
            static::assertStringContainsString('Art.-Nr. 11175', $skr04[$slot]['source']);
        }
        static::assertSame(['account' => '8400', 'taxKey' => ''], ChartOfAccounts::accounts('SKR03')['revenue.domestic.19']);
        static::assertSame(['account' => '4400', 'taxKey' => ''], ChartOfAccounts::accounts('SKR04')['revenue.domestic.19']);
        static::assertSame(['account' => '4320', 'taxKey' => '10'], ChartOfAccounts::accounts('SKR04')['revenue.oss']);
        static::assertArrayNotHasKey('voucher.singlePurpose', ChartOfAccounts::accounts('SKR04'));
        static::assertNull(ChartOfAccounts::default('SKR05', 'revenue.domestic.19'));
    }

    public function testChoosingAChartKeepsOwnAccountsUnlessReplaced(): void
    {
        $own = new DatevSettings(accounts: ['revenue.domestic.19' => ['account' => '4401', 'taxKey' => '']]);

        static::assertSame('4401', $own->withChart('SKR04', false)->accounts['revenue.domestic.19']['account']);
        static::assertSame('4300', $own->withChart('SKR04', false)->accounts['revenue.domestic.7']['account']);
        static::assertSame('4400', $own->withChart('SKR04', true)->accounts['revenue.domestic.19']['account']);
        static::assertSame('8400', $own->withChart('SKR03', true)->accounts['revenue.domestic.19']['account']);
        static::assertSame('SKR03', $own->withChart('SKR03', true)->chart);

        // Longer account length: default accounts filled up with zeros
        $five = (new DatevSettings(accountLength: 5))->withChart('SKR04', true);
        static::assertSame('44000', $five->accounts['revenue.domestic.19']['account']);
    }

    public function testValidation(): void
    {
        [$settings, $errors] = DatevSettings::validate([
            'active' => true,
            'consultantNumber' => '1234567',
            'clientNumber' => '10001',
            'fiscalYearStart' => '07-01',
            'chart' => 'SKR03',
            'collectiveDebtor' => '10000',
            'debtorsByCountry' => ['AT' => '12000'],
            'accounts' => ['revenue.domestic.19' => ['account' => '8400', 'taxKey' => ''], 'revenue.oss.FR' => ['account' => '8321', 'taxKey' => '10']],
            'multiPurposeVouchers' => ['GESCHENK', 'GESCHENK', ' X '],
            'ossWarnPercent' => 75,
        ], new DatevSettings());

        static::assertSame([], $errors);
        static::assertTrue($settings->active);
        static::assertSame([7, 1], $settings->fiscalYearStartParts());
        static::assertSame(['GESCHENK', 'X'], $settings->multiPurposeVouchers);
        static::assertSame(['slot' => 'revenue.oss.FR', 'account' => '8321', 'taxKey' => '10'], $settings->account(AccountSlots::chain('revenue', 'oss', 20.0, 'FR')));
        static::assertSame(['slot' => 'revenue.domestic.19', 'account' => '8400', 'taxKey' => ''], $settings->account(AccountSlots::chain('shipping', 'domestic', 19.0)));

        [, $errors] = DatevSettings::validate([
            'consultantNumber' => '12',
            'clientNumber' => 'abc',
            'fiscalYearStart' => '02-30',
            'accountLength' => 9,
            'chart' => 'SKR05',
            'collectiveDebtor' => '4400',
            'accounts' => ['revenue.domestic.19' => ['account' => '84000', 'taxKey' => 'x'], 'revenue.oss.CH' => ['account' => '8320', 'taxKey' => ''], 'other' => []],
            'active' => 'yes',
            'debtorsByCountry' => ['Deutschland' => '10000'],
            'unknown' => 1,
        ], new DatevSettings());
        $fields = array_map(static fn (array $error): string => $error['field'] . ':' . $error['code'], $errors);
        foreach ([
            'unknown:unknown', 'active:type', 'accountLength:range', 'consultantNumber:format', 'clientNumber:format',
            'fiscalYearStart:format', 'chart:format', 'debtorsByCountry:type', 'accounts.revenue.domestic.19.taxKey:format',
            'accounts.revenue.oss.CH:unknown', 'accounts.other:unknown', 'collectiveDebtor:debtor_range',
        ] as $expected) {
            static::assertContains($expected, $fields);
        }

        [, $errors] = DatevSettings::validate(['accounts' => ['revenue.domestic.19' => ['account' => '84000', 'taxKey' => '']]], new DatevSettings());
        static::assertSame([['field' => 'accounts.revenue.domestic.19', 'code' => 'ledger_length']], $errors);
    }

    public function testStoredSettingsNeverFail(): void
    {
        $settings = DatevSettings::fromStored(['chart' => 'SKR04', 'accountLength' => 'x', 'accounts' => 'broken', 'debtorsByCustomerGroup' => ['1' => '11000']]);

        static::assertSame('SKR04', $settings->chart);
        static::assertSame(4, $settings->accountLength);
        static::assertSame([], $settings->accounts);
        static::assertSame(['1' => '11000'], $settings->debtorsByCustomerGroup);
        static::assertEquals($settings, DatevSettings::fromStored($settings->toArray()));
    }
}
