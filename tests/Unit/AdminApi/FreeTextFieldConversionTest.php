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

use Nuevo5\AdminApi\FreeText\FieldConversion;
use Nuevo5\AdminApi\FreeText\FieldInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The conditions run against a database in tests/Functional/AdminApi/FreeTextFieldApiTest.php.
 */
class FreeTextFieldConversionTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function withoutLoss(): array
    {
        return [
            'number to text' => ['integer', 'string'],
            'integer to decimal' => ['integer', 'float'],
            'text to large text' => ['string', 'html'],
            'date to text' => ['date', 'text'],
            'date to date with time' => ['date', 'datetime'],
            'text to choice list' => ['string', 'combobox'],
        ];
    }

    #[DataProvider('withoutLoss')]
    public function testNothingGetsLost(string $from, string $to): void
    {
        $conversion = FieldConversion::between($from, $to);
        static::assertSame('0', $conversion->lost());
        static::assertSame('0', $conversion->partlyLost());
        static::assertNull($conversion->preparation());
    }

    /**
     * @return array<string, array{string, string, bool, bool}> from, to, values can be lost, values can be shortened
     */
    public static function withLoss(): array
    {
        return [
            'text to number' => ['string', 'integer', true, false],
            'decimal to integer' => ['float', 'integer', true, true],
            'text to checkbox' => ['string', 'boolean', true, false],
            'text to date' => ['string', 'date', true, true],
            'number to date' => ['integer', 'date', true, false],
            'date to number' => ['date', 'integer', true, false],
            'date with time to date' => ['datetime', 'date', false, true],
            'large text to text' => ['html', 'string', false, true],
        ];
    }

    #[DataProvider('withLoss')]
    public function testLossIsNamed(string $from, string $to, bool $lost, bool $shortened): void
    {
        $conversion = FieldConversion::between($from, $to);
        static::assertSame($lost, $conversion->lost() !== '0');
        static::assertSame($shortened, $conversion->partlyLost() !== '0');
        static::assertSame($lost, $conversion->preparation() !== null, 'Values that get lost are emptied before');
    }

    public function testSelections(): void
    {
        $same = FieldConversion::between('single_selection', 'multi_selection', true);
        static::assertNull($same->unfit);
        static::assertSame('0', $same->partlyLost());
        static::assertStringContainsString("CONCAT('|'", $same->preparation()['value'] ?? '');

        static::assertNotSame('0', FieldConversion::between('multi_selection', 'single_selection', true)->partlyLost());

        // Other records: the ids stay stored, but mean something else
        $other = FieldConversion::between('single_selection', 'single_selection');
        static::assertNotNull($other->unfit);
        static::assertNull($other->preparation());
        static::assertNull(FieldConversion::between('string', 'string')->unfit);
    }

    public function testEveryPairIsComplete(): void
    {
        foreach (FieldInput::TYPES as $from) {
            foreach (FieldInput::TYPES as $to) {
                $conversion = FieldConversion::between($from, $to);
                $preparation = $conversion->preparation();
                $sql = FieldConversion::on(implode(' ', [$conversion->lost(), $conversion->partlyLost(), $conversion->unfit, $preparation['condition'] ?? '', $preparation['value'] ?? '']), '`c`');
                static::assertDoesNotMatchRegularExpression('/%[^|\']/', $sql, $from . ' to ' . $to);
                static::assertSame(substr_count($sql, '('), substr_count($sql, ')'), $from . ' to ' . $to);
            }
        }
    }
}
