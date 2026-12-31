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

namespace Shopware\Tests\Unit\Components\Document;

use Nuevo5\Components\Document\LogoText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LogoTextTest extends TestCase
{
    #[DataProvider('logos')]
    public function testOnlyLogosWithoutATextGetOne(string $html, string $expected): void
    {
        static::assertSame($expected, LogoText::apply($html, 'Müller & "Söhne"'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function logos(): iterable
    {
        $alt = 'alt="Müller &amp; &quot;Söhne&quot;"';
        yield 'as the backend saves it' => ['<p><img src="a.png" alt="" style="height: 15mm;" /></p>', '<p><img src="a.png" ' . $alt . ' style="height: 15mm;" /></p>'];
        yield 'without alt' => ["<IMG src='a>b.png'>", '<IMG ' . $alt . " src='a>b.png'>"];
        yield 'alt without a value' => ['<img alt src="a.png"/>', '<img ' . $alt . ' src="a.png"/>'];
        yield 'other attributes with the same letters' => ['<img data-alt="x" title="alt=\'y\'" alt=\'\'>', '<img data-alt="x" title="alt=\'y\'" ' . $alt . '>'];
        yield 'first of two, with spaces' => ['<p>&nbsp;<img src="1"> <!-- Logo --><img src="2" alt=""></p>', '<p>&nbsp;<img ' . $alt . ' src="1"> <!-- Logo --><img src="2" alt=""></p>'];
        foreach ([
            'own text' => '<img src="a.png" alt="Eigener Text">',
            'own text of the second picture' => '<img src="1" alt=""><img src="2" alt="Eigener Text">',
            'text beside it' => '<img src="a.png" alt=""> <strong>Muster GmbH</strong>',
            'name for screen readers' => '<img src="a.png" aria-label="Muster GmbH">',
            'decoration' => '<img src="a.png" role="presentation" alt="">',
            'hidden' => '<div aria-hidden="true"><img src="a.png" alt=""></div>',
            'no picture' => '<h1>Muster GmbH</h1>',
            'empty' => '',
        ] as $name => $html) {
            yield $name => [$html, $html];
        }
    }

    public function testNothingWithoutAText(): void
    {
        static::assertSame('<img src="a.png">', LogoText::apply('<img src="a.png">', ''));
    }
}
