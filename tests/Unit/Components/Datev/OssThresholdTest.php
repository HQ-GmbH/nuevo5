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

use Nuevo5\Components\Datev\ChartOfAccounts;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DatevStatus;
use Nuevo5\Components\Datev\OssThreshold;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OssThresholdTest extends TestCase
{
    /**
     * @return iterable<string, array{0: int, 1: int, 2: bool, 3: string}>
     */
    public static function totals(): iterable
    {
        yield 'below the warning level' => [0, 700000, false, OssThreshold::STATUS_OK];
        yield 'warning level reached' => [0, 800000, false, OssThreshold::STATUS_WARNING];
        yield 'threshold reached but not exceeded' => [0, 1000000, false, OssThreshold::STATUS_WARNING];
        yield 'threshold exceeded this year' => [0, 1000001, false, OssThreshold::STATUS_REACHED];
        yield 'threshold exceeded last year' => [1000001, 0, false, OssThreshold::STATUS_PREVIOUS_YEAR];
        yield 'last year exactly the threshold' => [1000000, 100, false, OssThreshold::STATUS_OK];
        yield 'voluntary' => [0, 0, true, OssThreshold::STATUS_VOLUNTARY];
    }

    #[DataProvider('totals')]
    public function testEvaluate(int $previous, int $current, bool $voluntary, string $status): void
    {
        $result = OssThreshold::evaluate($previous, $current, 10000, 80, $voluntary);

        static::assertSame($status, $result['status']);
        static::assertSame(1000000, $result['thresholdCents']);
        static::assertSame(800000, $result['warnCents']);
    }

    public function testPercentAndOwnThreshold(): void
    {
        $result = OssThreshold::evaluate(0, 450000, 5000, 90, false);

        static::assertSame(90.0, $result['percent']);
        static::assertSame(OssThreshold::STATUS_WARNING, $result['status']);
        static::assertSame(0.0, OssThreshold::evaluate(0, 450000, 0, 80, false)['percent']);
    }

    public function testMissingSettingsAndAccounts(): void
    {
        $empty = new DatevSettings();
        static::assertSame(['consultantNumber', 'clientNumber', 'chart', 'collectiveDebtor'], DatevStatus::missingSettings($empty));
        static::assertSame([], DatevStatus::missingAccounts($empty));

        $settings = (new DatevSettings(consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000'))->withChart(ChartOfAccounts::SKR03, true);
        static::assertSame([], DatevStatus::missingSettings($settings));
        static::assertSame([], DatevStatus::missingAccounts($settings));

        $accounts = $settings->accounts;
        $accounts['revenue.domestic.19']['account'] = '';
        [$changed] = DatevSettings::validate(['accounts' => $accounts], $settings);
        static::assertSame(['revenue.domestic.19'], DatevStatus::missingAccounts($changed));
    }
}
