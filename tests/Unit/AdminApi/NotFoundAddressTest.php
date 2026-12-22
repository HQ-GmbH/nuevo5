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

use Nuevo5\AdminApi\NotFound\NotFoundAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What is kept of an address that was not found (docs/backend/not-found-pages.md).
 */
class NotFoundAddressTest extends TestCase
{
    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('addresses')]
    public function testKeepsNothingAboutPersons(?string $expected, string $path, array $query = []): void
    {
        $address = NotFoundAddress::of($path, $query);
        static::assertSame($expected, $address === null ? null : $address->path . ($address->parameters !== '' ? '?' . $address->parameters : ''));
    }

    /**
     * @return iterable<string, array{0: string|null, 1: string, 2?: array<string, mixed>}>
     */
    public static function addresses(): iterable
    {
        yield 'plain' => ['genusswelten/alter-artikel', '/genusswelten//alter-artikel'];
        yield 'number of an article' => ['artikel/10023-blau', '/artikel/10023-blau'];
        yield 'unknown parameters' => ['alt', '/alt', ['email' => 'a@example.org', 'utm_source' => 'x', 'q' => 'Suchwort']];
        yield 'old address of the shop' => ['?sViewport=detail&sArticle=5', '/', ['sViewport' => 'detail', 'sArticle' => '5', 'sSearch' => 'x']];
        yield 'invented values' => ['?sViewport=detail', '/', ['sViewport' => 'detail', 'sArticle' => 'max@example.org', 'sCategory' => ['1']]];
        yield 'mail address' => ['bestaetigen/***', '/bestaetigen/max@example.org'];
        yield 'encoded mail address' => ['a/***', '/a/max%40example.org'];
        yield 'mail address encoded twice' => ['a/***', '/a/max%2540example.org'];
        yield 'mail address behind an encoded slash' => ['***', '/a%2Fmax%40example.org'];
        yield 'token' => ['reset/***', '/reset/9f86d081884c7d659a2feaa0c55ad015'];
        yield 'value behind a name' => ['seite/token/***/weiter', '/seite/token/abc/weiter'];
        yield 'search term' => ['search/***', '/search/geheim/mehr'];
        yield 'part of the account' => ['account/orders/***', '/account/orders/20001'];
        yield 'return from a payment' => ['zahlung/payerid/***', '/zahlung/payerid/AB12CD34EF56G'];
        yield 'IPv4' => ['von/***', '/von/192.168.0.1'];
        yield 'phone number' => ['ruf/***', '/ruf/01701234567'];
        yield 'scanner' => [null, '/wp-login.php'];
        yield 'hidden file' => [null, '/.env'];
        yield 'directory' => [null, '/a/../b'];
        yield 'code' => [null, '/%3Cscript%3E'];
        yield 'not UTF-8' => [null, '/%ff%fe'];
        yield 'homepage' => [null, '/'];
        yield 'too long' => [null, '/' . str_repeat('a-', 200)];
    }

    #[DataProvider('referers')]
    public function testReferer(?string $expected, mixed $referer): void
    {
        static::assertSame($expected, NotFoundAddress::referer($referer, 'shop.example.org', '/shop'));
    }

    /**
     * @return iterable<string, array{0: string|null, 1: mixed}>
     */
    public static function referers(): iterable
    {
        yield 'none' => [null, null];
        yield 'own page' => ['/kategorie/alt', 'https://shop.example.org/shop/kategorie/alt?q=geheim#x'];
        yield 'other site' => ['https://blog.example.com/artikel', 'https://user:pass@blog.example.com:8080/artikel?mail=a@example.org'];
        yield 'mail address in the path' => ['https://blog.example.com/***', 'https://blog.example.com/a@example.org'];
        yield 'IP address' => [null, 'http://192.168.0.1/x'];
        yield 'script' => [null, 'javascript:alert(1)'];
        yield 'line break' => [null, "https://blog.example.com/a\nb"];
    }

    public function testCapitalLettersAreTheSameAddress(): void
    {
        $a = NotFoundAddress::of('/Alt');
        $b = NotFoundAddress::of('/alt');
        static::assertNotNull($a);
        static::assertNotNull($b);
        static::assertSame($a->hash(1), $b->hash(1));
        static::assertNotSame($a->hash(1), $a->hash(2));
        static::assertSame(40, \strlen($a->hash(1)));
    }
}
