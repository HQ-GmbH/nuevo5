<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Unit\Components\Newsletter;

use Nuevo5\Components\Newsletter\NewsletterHeadline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NewsletterHeadlineTest extends TestCase
{
    #[DataProvider('headlines')]
    public function testOnlyMarkupStays(string $headline, string $html): void
    {
        static::assertSame($html, NewsletterHeadline::html($headline));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function headlines(): iterable
    {
        yield ['', ''];
        yield ['Alles <50 Euro & mehr', 'Alles &lt;50 Euro &amp; mehr'];
        yield ['Größe <M> "neu"', 'Größe &lt;M&gt; &quot;neu&quot;'];
        yield ['<b>Top</b><br/>A &amp; B', '<b>Top</b><br/>A &amp; B'];
        yield ['<span style="color:red">Neu</span> <5', '<span style="color:red">Neu</span> &lt;5'];
        yield ['<blockquote>Neu</blockquote>', '<blockquote>Neu</blockquote>'];
        yield ['<style>p > b {color: red}</style>A > B', '<style>p > b {color: red}</style>A &gt; B'];
        yield ['<script>x</script>', '&lt;script&gt;x&lt;/script&gt;'];
        yield ['Für {$sUser.firstname|default:"dich"} {if $a->b && $c > 1}<1{/if}', 'Für {$sUser.firstname|default:"dich"} {if $a->b && $c > 1}&lt;1{/if}'];
    }
}
