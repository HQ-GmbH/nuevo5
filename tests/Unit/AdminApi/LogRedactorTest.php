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

use Nuevo5\AdminApi\SystemLog\LogRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Personal data, credentials and keys never reach the page of the system logs.
 */
class LogRedactorTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: list<string>}>
     */
    public static function secrets(): iterable
    {
        yield 'e-mail' => ['Mail an max.muster+x@example.com fehlgeschlagen', ['max.muster', 'example.com']];
        yield 'encoded e-mail' => ['/account?mail and max%40example.com', ['max%40']];
        yield 'umlaut e-mail' => ['Empfänger jürgen@müller.de', ['jürgen', 'müller']];
        yield 'IPv4' => ['Zugriff von 203.0.113.77 abgelehnt', ['203.0.113.77']];
        yield 'IPv6' => ['Zugriff von 2001:db8::ff00:42:8329 abgelehnt', ['2001:db8']];
        yield 'IBAN' => ['Konto DE89 3704 0044 0532 0130 00 ungültig', ['3704', '0130']];
        yield 'compact IBAN' => ['Konto DE89370400440532013000 ungültig', ['370400']];
        yield 'card number' => ['Karte 4111 1111 1111 1111 abgelehnt', ['4111']];
        yield 'phone' => ['Rückruf unter +49 170 1234567 gewünscht', ['170', '1234567']];
        yield 'JSON password' => ['{"user":"admin","password":"geheim, 12\"3","x":1}', ['geheim', '12', 'admin']];
        yield 'escaped JSON' => ['{"body":"{\"api_key\":\"geheim-1\",\"n\":1}"}', ['geheim']];
        yield 'cut off JSON' => ['{"password":"geheim und noch mehr', ['geheim', 'mehr']];
        yield 'nested value' => ['{"cookies":{"a":"geheim1","b":["geheim2"]},"ok":true}', ['geheim']];
        yield 'array dump' => ["'db' => array('password' => 'geheim', 'port' => 3306)", ['geheim']];
        yield 'print_r' => ['[clientSecret] => geheim', ['geheim']];
        yield 'ini' => ['smtp_password=geheim;port=25', ['geheim']];
        yield 'bearer' => ['Authorization: Bearer abcdefgh12345', ['abcdefgh']];
        yield 'basic' => ['header Basic dXNlcjpwYXNz found', ['dXNlc']];
        yield 'JWT' => ['got eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.abc-def', ['eyJ', 'abc-def']];
        yield 'address with password' => ['mysql://shop:geheim@localhost/db', ['geheim', 'shop:']];
        yield 'address with @ in the password' => ['mysql://shop:ge@heim@localhost/db', ['heim', 'shop:']];
        yield 'query string' => ['GET https://shop.example/account?name=Muster&hash=1 404', ['Muster', 'hash=1']];
        yield 'relative query string' => ['Not found: /search?sSearch=muster', ['muster']];
        yield 'SQL duplicate' => ["Duplicate entry 'Max Muster' for key 'x'", ['Muster']];
        yield 'SQL value' => ["Incorrect string value: 'Muster' for column 'a'", ['Muster']];
        yield 'SQL condition' => ["SELECT * FROM t WHERE a = 'Muster' AND b LIKE 'Max%'", ['Muster', 'Max']];
        yield 'SQL values' => ["INSERT INTO t (a, b) VALUES ('Max', 'Musterstr. (1)')", ['Max', 'Muster']];
        yield 'SQL parameters' => ['with params ["Muster", 5]', ['Muster']];
        yield 'stack trace' => ["#0 engine/X.php(12): Shop->login('Muster', 'geheim')\n#1 {main}", ['Muster', 'geheim']];
        yield 'stack trace with # and quotes' => ["#0 X.php(12): Shop->login('ge#heim', 5, 'O'Neil')\n#1 Y.php(3): f('Muster...')\n#2 {main}", ['heim', 'Neil', 'Muster']];
        yield 'stack trace within JSON' => ['{"trace":"#0 X.php(1): login(\'ge#heim\')\n#1 Y.php(2): g(\'Muster', ['heim', 'Muster']];
        yield 'fields of an address' => ['{"billing_street":"Weg 1","shippingFirstname":"Max","customerName":"Muster"}', ['Weg', 'Max', 'Muster']];
        yield 'long hex' => ['id d41d8cd98f00b204e9800998ecf8427e used', ['d41d8']];
        yield 'random key' => ['uses AbCdEfGhIjKlMnOpQrStUvWxYz0123456789AbCdEf now', ['AbCdEf']];
        yield 'personal fields' => ['{"firstname":"Max","lastname":"Muster","street":"Weg 1","zipcode":"12345","city":"Köln","birthday":"1980-01-01"}', ['Max', 'Muster', 'Weg', '12345', 'Köln', '1980']];
    }

    /**
     * @param list<string> $secrets
     */
    #[DataProvider('secrets')]
    public function testMasksSecrets(string $text, array $secrets): void
    {
        $result = (new LogRedactor('/srv/shop'))->text($text);

        static::assertStringContainsString(LogRedactor::MASK, $result);
        foreach ($secrets as $secret) {
            static::assertStringNotContainsString($secret, $result);
        }
    }

    /**
     * @return iterable<array{0: string}>
     */
    public static function harmless(): iterable
    {
        yield ['Article 1234567890123 imported at 2026-12-22 10:38:26, 12 of 40 rows'];
        yield ['Class Shopware_Plugins_Core_MarketingAggregate_Bootstrap not found in engine/Shopware/Plugins/Default/Core/MarketingAggregate/Bootstrap.php'];
        yield ['Allowed memory size of 268435456 bytes exhausted (tried to allocate 20480 bytes)'];
        yield ['Table s_order has no column named attr1 (code: 42S22)'];
        yield ["#0 engine/X.php(12): Shop->run(5, Object(Foo))\n#1 {main}"];
        yield ['Template „frontend/index/index.tpl“ fehlt'];
    }

    #[DataProvider('harmless')]
    public function testKeepsTechnicalText(string $text): void
    {
        static::assertSame($text, (new LogRedactor('/srv/shop'))->text($text));
    }

    public function testRemovesTheDirectoryOfTheShop(): void
    {
        $redactor = new LogRedactor('/srv/shop/');

        static::assertSame('in engine/X.php:3 and engine\/Y.php', $redactor->text('in /srv/shop/engine/X.php:3 and \/srv\/shop\/engine\/Y.php'));
    }

    public function testMasksDecodedValuesByName(): void
    {
        $value = ['errorCode' => 5, 'customer' => ['email' => 'x@example.com', 'id' => 7, 'note' => 'Mail an y@example.com'], 'accessToken' => ['a', 'b'], 'password' => ''];

        static::assertSame(
            ['errorCode' => 5, 'customer' => ['email' => '***', 'id' => 7, 'note' => 'Mail an ***'], 'accessToken' => '***', 'password' => ''],
            (new LogRedactor(''))->value($value)
        );
    }

    /**
     * Long and damaged lines end quickly and never come back unchanged because a pattern gave up.
     */
    public function testLongTexts(): void
    {
        $redactor = new LogRedactor('');
        $start = microtime(true);
        foreach (['{"password":"' . str_repeat('geheim', 50000), str_repeat('{"token":[', 20000) . 'geheim', str_repeat('/a', 60000), str_repeat('a.b-', 40000), 'x@' . str_repeat('geheim', 30000)] as $text) {
            static::assertStringNotContainsString('geheimgeheim', str_starts_with($text, 'x@') ? '' : $redactor->text($text));
            $redactor->text($text);
        }
        static::assertLessThan(20.0, microtime(true) - $start);
    }

    public function testInvalidUtf8(): void
    {
        static::assertStringNotContainsString('geheim', (new LogRedactor(''))->text("\xff\xfe password=geheim"));
    }
}
