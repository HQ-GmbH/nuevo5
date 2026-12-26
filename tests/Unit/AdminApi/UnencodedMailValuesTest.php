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

use Nuevo5\AdminApi\MailTemplate\UnencodedMailValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UnencodedMailValuesTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('templates')]
    public function testFindsValuesOfCustomers(string $html, array $expected): void
    {
        static::assertSame($expected, UnencodedMailValues::in($html));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function templates(): iterable
    {
        yield 'plain' => ['Hallo {$firstname} {$lastname}', ['$firstname', '$lastname']];
        yield 'named once' => ['{$sUser.billing_lastname} {$sUser.billing_lastname}', ['$sUser.billing_lastname']];
        yield 'other modifier' => ['{$sUser.salutation|salutation} {$billingaddress.city|upper}', ['$sUser.salutation', '$billingaddress.city']];
        yield 'encoded' => ['{$firstname|escape} {$sComment|strip_tags} {$user.lastname|escape:"html"} {$sUser.salutation|salutation|escape}', []];
        yield 'spaces' => ['{$sComment | escape } {$sName | truncate:20 }', ['$sName']];
        yield 'values of the shop' => ['{$sShop} {$sOrder.ordernumber} {$sAmount|currency} {$additional.payment.description}', []];
        yield 'only compared' => ['{if $firstname}x{/if}', []];
    }
}
