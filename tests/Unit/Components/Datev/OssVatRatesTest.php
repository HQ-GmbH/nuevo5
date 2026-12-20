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

use Migrations_Migration3192;
use Nuevo5\Components\Datev\OssVatRates;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;
use PHPUnit\Framework\TestCase;

/**
 * Shipped VAT rates of the EU member states and the literals of migration 3192.
 */
class OssVatRatesTest extends TestCase
{
    public function testAllMemberStatesWithPlausibleRates(): void
    {
        $countries = array_keys(OssVatRates::RATES);
        sort($countries);
        $eu = OrderInvoiceMapper::EU_COUNTRIES;
        sort($eu);
        static::assertSame($eu, $countries);
        foreach (OssVatRates::RATES as $country => [$standard, $reduced, $superReduced, $parking]) {
            foreach (array_merge($reduced, array_filter([$superReduced, $parking], static fn (?float $rate): bool => $rate !== null)) as $rate) {
                static::assertLessThan($standard, $rate, $country);
            }
        }
        static::assertSame(19.0, OssVatRates::standard('DE'));
        static::assertSame(24.0, OssVatRates::standard('GR'), 'Greece is GR in the shop (EL in the source)');
        static::assertSame([13.0, 10.0], OssVatRates::lowerRates('AT'), 'Parking rate 13 only once');
        static::assertSame([10.0, 5.5, 2.1], OssVatRates::lowerRates('FR'));
        static::assertNull(OssVatRates::standard('CH'));
    }

    public function testMigrationUsesTheSameStandardRates(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3192-datev-oss-tax-rules.php';
        $expected = [];
        foreach (OssVatRates::RATES as $country => $entry) {
            if ($country !== 'DE') {
                $expected[$country] = number_format($entry[0], 2, '.', '');
            }
        }
        ksort($expected);
        $literals = Migrations_Migration3192::STANDARD_RATES;
        ksort($literals);
        static::assertSame($expected, $literals);
    }
}
