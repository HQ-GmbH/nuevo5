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

use Nuevo5\AdminApi\Form\PremiumInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PremiumInputTest extends TestCase
{
    public function testAcceptsTheFields(): void
    {
        $checked = PremiumInput::check(['number' => ' SW1 ', 'exportNumber' => ' ', 'shopId' => 0, 'startPrice' => 49.999], true);

        static::assertSame([], $checked['errors']);
        static::assertSame(['number' => 'SW1', 'exportNumber' => null, 'shopId' => 0, 'startPrice' => 50.0], $checked['values']);
        static::assertSame(['values' => ['startPrice' => 10.0], 'errors' => []], PremiumInput::check(['startPrice' => 10], false));
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidInput')]
    public function testRefusesInvalidInput(array $body, bool $creating, array $errors): void
    {
        static::assertSame($errors, array_column(PremiumInput::check($body, $creating)['errors'], 'code', 'field'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool, 2: array<string, string>}>
     */
    public static function invalidInput(): iterable
    {
        yield 'new without fields' => [[], true, ['number' => 'required', 'shopId' => 'required', 'startPrice' => 'required']];
        yield 'types' => [['number' => 5, 'exportNumber' => [], 'shopId' => '1', 'startPrice' => '5,00'], false, ['number' => 'type', 'exportNumber' => 'type', 'shopId' => 'type', 'startPrice' => 'type']];
        yield 'limits' => [['number' => str_repeat('a', 256), 'shopId' => -1, 'startPrice' => -0.01], false, ['number' => 'length', 'shopId' => 'type', 'startPrice' => 'min']];
        yield 'too expensive' => [['startPrice' => 10000000], false, ['startPrice' => 'max']];
        yield 'unknown' => [['price' => 1], false, ['price' => 'unknown']];
    }
}
