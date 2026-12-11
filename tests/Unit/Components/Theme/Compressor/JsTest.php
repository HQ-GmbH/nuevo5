<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Licensed under the GNU Affero General Public License, version 3, including
 * the additional permission under section 7 stated in license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Shopware\Tests\Unit\Components\Theme\Compressor;

use JSMin;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Theme\Compressor\Js;

class JsTest extends TestCase
{
    private const SOURCE = <<<'JS'
/*! Preserved license comment */
// line comment
(function (window) {
    /* block comment */
    var message = "keep  //  this string";
    var pattern = /a\/b/g;
    window.result = message + ' ' + String(pattern.test('a/b'));
})(window);
JS;

    public function testCompressRemovesCommentsAndWhitespace(): void
    {
        $result = (new Js())->compress(self::SOURCE);

        static::assertLessThan(\strlen(self::SOURCE), \strlen($result));
        static::assertStringNotContainsString('line comment', $result);
        static::assertStringNotContainsString('block comment', $result);
    }

    public function testCompressKeepsStringsRegexAndImportantComments(): void
    {
        $result = (new Js())->compress(self::SOURCE);

        static::assertStringContainsString('"keep  //  this string"', $result);
        static::assertStringContainsString('/a\/b/g', $result);
        static::assertStringContainsString('Preserved license comment', $result);
    }

    public function testCompressHandlesEmptyInput(): void
    {
        static::assertSame('', (new Js())->compress(''));
    }

    public function testJsMinWrapperStaysCompatible(): void
    {
        static::assertSame((new Js())->compress(self::SOURCE), JSMin::minify(self::SOURCE));
    }
}
