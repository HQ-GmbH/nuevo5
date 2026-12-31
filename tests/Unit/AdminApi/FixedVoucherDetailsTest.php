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

use Nuevo5\AdminApi\Order\FixedVoucherDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FixedVoucherDetailsTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('texts')]
    public function testFindsWhatDoesNotFollowTheVoucher(string $text, array $expected): void
    {
        static::assertSame($expected, FixedVoucherDetails::find([$text]));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function texts(): iterable
    {
        yield 'delivered German text' => ['einen {if $sVoucherpercental == "1"}{$sVouchervalue} %{else}{$sVouchervalue|currency}{/if} Gutschein. Ihr Gutschein ist 2 Monate gültig', ['2 Monate']];
        yield 'delivered English text' => ['Your voucher is valid for two months and can be redeemed', ['two months']];
        yield 'delivered question' => ['mit einem 5,00 € Gutschein.', ['5,00 €']];
        yield 'new text' => ['Ihr Gutschein {if $sVouchervalidto}ist bis einschließlich {$sVouchervalidto|date_format:"%d.%m.%Y"} gültig und {/if}kann mit dem Code "{$sVouchercode}" eingelöst werden.', []];
        yield 'HTML' => ['<table width="100%" style="width: 50 %"><style>a { width: 10%; }</style><b>10</b>&nbsp;&euro; f&uuml;r drei&nbsp;Wochen, 1.234,50 EUR</table>', ['10 €', '1.234,50 EUR', 'drei Wochen']];
        yield 'nested command and comment' => ['{include file="string:{config name=emailheaderplain}"}{* 5 € *} $20 bis 31.12.2027', ['$20', '31.12.2027']];
        yield 'numbers without a meaning' => ['Artikel 4711, 24 Stunden erreichbar, 5 Eurovision, Telefon 0251 123', []];
        yield 'invalid characters' => ["5 \xE4", []];
    }

    public function testNamesEveryDetailOnceAndNotTooMany(): void
    {
        static::assertSame(['2 Monate'], FixedVoucherDetails::find(['2 Monate', '<p>2 monate</p>']));
        static::assertCount(5, FixedVoucherDetails::find(['1 €, 2 €, 3 €, 4 €, 5 €, 6 €']));
    }
}
