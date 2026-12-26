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

namespace Shopware\Tests\Unit\Components\Payment;

use Nuevo5\Components\Payment\EmbeddedPaymentPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmbeddedPaymentPageTest extends TestCase
{
    #[DataProvider('pages')]
    public function testAddress(string $page, string $expected): void
    {
        static::assertSame($expected, EmbeddedPaymentPage::address($page, 'abc', 'sig', ['shop.example', 'www.shop.example:8080']));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        $own = '?sCoreId=abc&sAGB=1&__basket_signature=sig';
        yield 'page of the shop' => ['engine/connectors/pay/form.php', 'engine/connectors/pay/form.php' . $own];
        yield 'leading dots' => ['../../pay/form.php', 'pay/form.php' . $own];
        yield 'host of a shop' => ['https://SHOP.example/pay', 'https://SHOP.example/pay' . $own];
        yield 'alias with another port' => ['http://www.shop.example/pay', 'http://www.shop.example/pay' . $own];
        yield 'other host' => ['https://pay.example/form', 'https://pay.example/form?sAGB=1&__basket_signature=sig'];
        yield 'host with the name of the shop in it' => ['https://shop.example.pay.example/', 'https://shop.example.pay.example/?sAGB=1&__basket_signature=sig'];
        yield 'address with a backslash' => ['\\\\pay.example/form', '\\\\pay.example/form?sAGB=1&__basket_signature=sig'];
        yield 'no host' => ['https:///pay', 'https:///pay?sAGB=1&__basket_signature=sig'];
    }
}
