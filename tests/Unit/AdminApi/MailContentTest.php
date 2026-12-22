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

use Nuevo5\AdminApi\Http\FrameResponse;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\MailLog\MailContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Display of logged mails (docs/backend/mail-log.md): no scripts, no links that work, no secrets.
 */
class MailContentTest extends TestCase
{
    private const HASH = 'k3J9xQ2mP7vL5tR8wZ1cN6bY4hD0fGsA';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        $hash = self::HASH;
        yield 'password' => ['https://shop.example/account/resetPassword/hash/' . $hash, 'https://shop.example/account/resetPassword/hash/•••'];
        yield 'opt-in with further parts' => ['https://shop.example/a/sNotificationConfirmation/' . $hash . '/sNotify/1', 'https://shop.example/a/sNotificationConfirmation/•••/sNotify/1'];
        yield 'query' => ['https://shop.example/?sConfirmation=abc12345&x=1', 'https://shop.example/?sConfirmation=•••&x=1'];
        yield 'unknown name' => ['https://shop.example/x?foo=' . $hash . '#top', 'https://shop.example/x?foo=•••#top'];
        yield 'signed review token' => ['https://shop.example/detail/x?t=12.34.1800000000.abcdefghijABCDEFGHIJ0123456789-_abcdefghijk', 'https://shop.example/detail/x?t=•••'];
        yield 'base64url' => ['https://shop.example/r/aB3dE5fG7hJ9-kLmNoPqRsTuVwXyZ_0123', 'https://shop.example/r/•••'];
        yield 'address in an address' => ['https://track.example/?u=https%3A%2F%2Fshop.example%2Fx%2F' . $hash, 'https://track.example/?u=https%3A%2F%2Fshop.example%2Fx%2F•••'];
        yield 'article' => ['https://shop.example/garten/detail/index/sArticle/12/number/SW10001', 'https://shop.example/garten/detail/index/sArticle/12/number/SW10001'];
        yield 'long name' => ['https://shop.example/Samsung-Galaxy-S24-Ultra-256GB-Schwarz-Titan-Neu', 'https://shop.example/Samsung-Galaxy-S24-Ultra-256GB-Schwarz-Titan-Neu'];
        yield 'picture' => ['https://shop.example/media/image/ab/cd/ef/logo_600x600.jpg', 'https://shop.example/media/image/ab/cd/ef/logo_600x600.jpg'];
    }

    #[DataProvider('addresses')]
    public function testMasksSecretsInAddresses(string $url, string $expected): void
    {
        static::assertSame($expected, MailContent::maskUrl($url));
        static::assertSame('Bitte ' . $expected . ' öffnen', MailContent::text('Bitte ' . $url . ' öffnen'));
        static::assertSame($url !== $expected, MailContent::hasSecret('<p><a href="' . $url . '">hier</a></p>', null));
        static::assertSame($url !== $expected, MailContent::hasSecret(null, $url));
    }

    public function testRemovesEverythingActive(): void
    {
        $url = 'https://shop.example/account/resetPassword/hash/' . self::HASH;
        $html = MailContent::html(<<<HTML
<html><head><meta http-equiv="refresh" content="0;url=https://evil.example"><meta charset="iso-8859-1"><base href="https://evil.example"><style>p{color:red}</style><script>alert(1)</script></head>
<body onload="alert(2)"><!-- $url --><p title="$url">Grüße für Ömer</p><a href="$url" onclick="x()" class="btn">Passwort ändern</a> $url
<form action="https://evil.example"><input name="a"></form><iframe src="https://evil.example"></iframe><svg><a xlink:href="$url"><text>x</text></a></svg><img src="https://cdn.example/logo.png" onerror="x()"></body></html>
HTML);
        foreach (['<script', 'alert', 'evil.example', self::HASH, 'href', 'onclick', 'onerror', 'onload', '<iframe', '<base', '<?xml', '<!--'] as $forbidden) {
            static::assertStringNotContainsString($forbidden, $html);
        }
        foreach (['Grüße für Ömer', 'class="btn"', 'p{color:red}', 'src="https://cdn.example/logo.png"', 'resetPassword/hash/•••'] as $kept) {
            static::assertStringContainsString($kept, $html);
        }
        static::assertSame('', MailContent::html('  '));
        static::assertStringContainsString('nur Text', MailContent::html('nur Text'));
    }

    public function testNamesTheLinks(): void
    {
        $url = 'https://shop.example/newsletter/sConfirmation/' . self::HASH;
        static::assertSame([
            ['text' => 'Bestätigen', 'url' => 'https://shop.example/newsletter/sConfirmation/•••', 'secret' => true],
            ['text' => '', 'url' => 'https://shop.example/', 'secret' => false],
        ], MailContent::links('<a href="' . $url . '"> Bestätigen </a><a href="' . $url . '">nochmal</a><a href="https://shop.example/"><img src="x.png"></a><a href="mailto:a@example.org">Mail</a>', $url));
        static::assertSame([['text' => '', 'url' => 'https://shop.example/newsletter/sConfirmation/•••', 'secret' => true]], MailContent::links(null, 'Hier: ' . $url));
        static::assertSame([], MailContent::links(null, null));
    }

    public function testOnlyTheFrameMayBeFramed(): void
    {
        $frame = ResponseFactory::secure(new FrameResponse('<p>x</p>'));
        static::assertSame('SAMEORIGIN', $frame->headers->get('X-Frame-Options'));
        $policy = (string) $frame->headers->get('Content-Security-Policy');
        static::assertStringStartsWith("sandbox; default-src 'none';", $policy);
        static::assertStringNotContainsString('script-src', $policy);
        static::assertSame('DENY', ResponseFactory::noContent()->headers->get('X-Frame-Options'));
    }
}
