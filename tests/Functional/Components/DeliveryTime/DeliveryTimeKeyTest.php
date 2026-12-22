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

namespace Shopware\Tests\Functional\Components\DeliveryTime;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\DeliveryTime\DeliveryTimeKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * The expressions run in the database, so that differences between MySQL and MariaDB show up.
 */
class DeliveryTimeKeyTest extends TestCase
{
    use ContainerTrait;

    #[DataProvider('texts')]
    public function testText(?string $text, int $expected): void
    {
        static::assertSame($expected, $this->key(DeliveryTimeKey::forIndex(), ['shippingtime' => $text]));
        static::assertSame($expected, $this->key(DeliveryTimeKey::forSorting(false, new DateTimeImmutable('2026-12-22')), ['shippingtime' => $text]));
        $descending = $expected > DeliveryTimeKey::MAX_DAYS ? $expected : -$expected;
        static::assertSame($descending, $this->key(DeliveryTimeKey::forSorting(true, new DateTimeImmutable('2026-12-22')), ['shippingtime' => $text]));
    }

    /**
     * @return iterable<string, array{string|null, int}>
     */
    public static function texts(): iterable
    {
        $days = [
            '3' => 3, '2-3' => 2, '10' => 10, ' 4 ' => 4, 'ca. 5' => 5, '5-7 Werktage' => 5, '3 Tage' => 3, '0-1' => 0, '1,5' => 1, '-3' => 3,
            '2 Wochen' => 14, '2-3 Wochen' => 14, '2 bis 3 Wo' => 14, '2 - 3 weeks' => 14, '1 Woche' => 7, '4W' => 28, '2 WOCHEN' => 14, '2–3 Wochen' => 14,
            '3 Werktage' => 3, '1 Tag/2 Wo' => 1,
            '1 Monat' => 30, '2-3 Monate' => 60, '1 month' => 30, '2. Montag' => 2,
            '2-3 Mon.' => 60, '10-14 Monat' => 300, '1 Jahr' => 365, '2 years' => 730,
            '3-5 working' => 3, '5 workdays' => 5, '2 weekdays' => 2, '3 Wochentage' => 3, '3 Wkt.' => 3, '2 wks' => 14, '2 bis 3 Woc' => 14, '2-wöchig' => 14,
            '24-48 Stund' => 1, '24h' => 1, '24 h' => 1, '24 Std.' => 1, '48 Stunden' => 2, '12-24 hours' => 1, '72h' => 3, '3 Hefte' => 3,
            '99999999999' => 99999, '99999999999 Monate' => 99999, '00000000005' => 0, "5' OR 1=1" => 5, '5 € ß' => 5,
        ];
        foreach ($days as $text => $expected) {
            yield '"' . $text . '"' => [(string) $text, $expected];
        }
        foreach (['auf Anfrage', 'sofort', '-', '15.01.2027', 'ab 15.01.', '2027-01-15', 'KW 12', 'KW12', 'ab KW. 3', '12. KW', '12.KW', 'Kalenderwoche 12', 'Woche 12', 'week 12', 'Mai 2027', '01/2027', 'Q1/2027', 'ab 15.01', '五日'] as $text) {
            yield '"' . $text . '"' => [$text, DeliveryTimeKey::TEXT];
        }
        foreach ([null, '', ' ', '0'] as $text) {
            yield var_export($text, true) => [$text, DeliveryTimeKey::NONE];
        }
    }

    public function testVariantBeforeProduct(): void
    {
        static::assertSame(9, $this->key(DeliveryTimeKey::forIndex(), ['shippingtime' => ''], ['shippingtime' => '9']));
        static::assertSame(9, $this->key(DeliveryTimeKey::forIndex(), ['shippingtime' => '0'], ['shippingtime' => '9']));
        static::assertSame(2, $this->key(DeliveryTimeKey::forIndex(), ['shippingtime' => '2'], ['shippingtime' => '9']));
    }

    public function testStock(): void
    {
        $key = DeliveryTimeKey::forIndex();
        static::assertSame(0, $this->key($key, ['instock' => 1, 'shippingtime' => '5']));
        static::assertSame(5, $this->key($key, ['instock' => 1, 'minpurchase' => 2, 'shippingtime' => '5']));
        static::assertSame(5, $this->key($key, ['instock' => 0, 'minpurchase' => 0, 'shippingtime' => '5']));
        static::assertSame(5, $this->key($key, ['instock' => -3, 'shippingtime' => '5']));
        static::assertSame(0, $this->key($key, ['instock' => 1, 'laststock' => 1, 'shippingtime' => '5']));
        static::assertSame(DeliveryTimeKey::NONE, $this->key($key, ['laststock' => 1, 'shippingtime' => '5']));
    }

    public function testReleaseDate(): void
    {
        $today = new DateTimeImmutable('2026-12-22 23:59:59');
        $ascending = DeliveryTimeKey::forSorting(false, $today);
        static::assertSame(10, $this->key($ascending, ['instock' => 5, 'releasedate' => '2027-01-01', 'shippingtime' => '3']));
        static::assertSame(-10, $this->key(DeliveryTimeKey::forSorting(true, $today), ['instock' => 5, 'releasedate' => '2027-01-01']));
        static::assertSame(0, $this->key($ascending, ['instock' => 5, 'releasedate' => '2026-12-22']));
        static::assertSame(3, $this->key($ascending, ['releasedate' => '2020-01-01', 'shippingtime' => '3']));
        static::assertSame(DeliveryTimeKey::NONE, $this->key($ascending, ['laststock' => 1, 'releasedate' => '2027-01-01']));

        static::assertSame(20819, $this->key(DeliveryTimeKey::releaseDay(), ['releasedate' => '2027-01-01']));
        static::assertNull($this->key(DeliveryTimeKey::releaseDay(), []));
        static::assertNull($this->key(DeliveryTimeKey::releaseDay(), ['laststock' => 1, 'releasedate' => '2027-01-01']));
    }

    /**
     * @param array<string, int|string|null> $variant
     * @param array<string, string>          $product
     */
    private function key(string $expression, array $variant, array $product = []): ?int
    {
        $value = $this->getContainer()->get(Connection::class)->fetchOne(
            'SELECT ' . $expression . '
               FROM (SELECT -1 AS id, CAST(:productText AS CHAR(50)) AS shippingtime) product,
                    (SELECT CAST(:instock AS SIGNED) AS instock, CAST(:minpurchase AS UNSIGNED) AS minpurchase, CAST(:laststock AS SIGNED) AS laststock,
                            CAST(:releasedate AS DATE) AS releasedate, CAST(:variantText AS CHAR(50)) AS shippingtime) variant',
            [
                'productText' => $product['shippingtime'] ?? null,
                'instock' => $variant['instock'] ?? 0,
                'minpurchase' => $variant['minpurchase'] ?? 1,
                'laststock' => $variant['laststock'] ?? 0,
                'releasedate' => $variant['releasedate'] ?? null,
                'variantText' => $variant['shippingtime'] ?? null,
            ]
        );

        return $value === null ? null : (int) $value;
    }
}
