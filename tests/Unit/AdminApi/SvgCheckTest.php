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

use Nuevo5\AdminApi\Media\SvgCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SvgCheckTest extends TestCase
{
    #[DataProvider('files')]
    public function testActiveContent(bool $safe, string $content): void
    {
        static::assertSame($safe, SvgCheck::isSafe($content));
    }

    /**
     * @return iterable<string, array{0: bool, 1: string}>
     */
    public static function files(): iterable
    {
        $svg = static fn (string $content, string $attributes = ''): string => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" ' . $attributes . '>' . $content . '</svg>';

        yield 'drawing' => [true, '<?xml version="1.0"?>' . $svg('<style>.a{fill:red}</style><path class="a" d="M0 0h9v9z"/>')];
        yield 'doctype' => [true, '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">' . $svg('<path d="M0 0"/>')];
        yield 'reference inside' => [true, $svg('<use xlink:href="#a"/>')];
        yield 'embedded picture' => [true, $svg('<image href="data:image/png;base64,AAAA"/>')];
        yield 'link' => [true, $svg('<a href="https://shop.example/">x</a>')];
        yield 'script' => [false, $svg('<script>alert(1)</script>')];
        yield 'script with prefix' => [false, '<s:svg xmlns:s="http://www.w3.org/2000/svg"><s:script>alert(1)</s:script></s:svg>'];
        yield 'event handler' => [false, $svg('', 'onload="alert(1)"')];
        yield 'javascript link' => [false, $svg('<a xlink:href="java&#10;script:alert(1)">x</a>')];
        yield 'data link' => [false, $svg('<use href="data:image/svg+xml;base64,AAAA"/>')];
        yield 'embedded HTML' => [false, $svg('<foreignObject><p>x</p></foreignObject>')];
        yield 'animated handler' => [false, $svg('<set attributeName="onclick" to="alert(1)"/>')];
        yield 'animated link with a prefix of its own' => [false, $svg('<a><set xmlns:l="http://www.w3.org/1999/xlink" attributeName="l:href" to="x"/></a>')];
        yield 'stylesheet' => [false, '<?xml-stylesheet type="text/xsl" href="#x"?>' . $svg('')];
        yield 'stylesheet in UTF-16' => [false, "\xFF\xFE" . mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><?xml-stylesheet type="text/xsl" href="#x"?>' . $svg(''), 'UTF-16LE', 'UTF-8')];
        yield 'external entity' => [false, '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/hosts">]>' . $svg('<text>&x;</text>')];
        yield 'internal entity' => [false, '<!DOCTYPE svg [<!ENTITY x "<script>alert(1)</script>">]>' . $svg('&x;')];
        yield 'not well-formed' => [false, '<svg><path></svg>'];
        yield 'HTML' => [false, '<html><body>x</body></html>'];
        yield 'empty' => [false, ''];
    }
}
