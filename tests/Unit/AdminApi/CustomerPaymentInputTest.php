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

use Nuevo5\AdminApi\Form\CustomerPaymentInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * IBAN check of the bank data of a customer (C3a7).
 */
class CustomerPaymentInputTest extends TestCase
{
    #[DataProvider('ibans')]
    public function testIban(string $iban, bool $valid): void
    {
        static::assertSame($valid, CustomerPaymentInput::validIban($iban));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function ibans(): iterable
    {
        yield 'Germany' => ['DE89370400440532013000', true];
        yield 'with spaces and lower case' => ['de89 3704 0044 0532 0130 00', true];
        yield 'United Kingdom' => ['GB82WEST12345698765432', true];
        yield 'Austria' => ['AT611904300234573201', true];
        yield 'wrong check digits' => ['DE89370400440532013001', false];
        yield 'too short' => ['DE89 3704', false];
        yield 'no country' => ['8937040044053201300000', false];
        yield 'empty' => ['', false];
        yield 'other characters' => ['DE89-3704-0044-0532-0130-00', false];
    }
}
