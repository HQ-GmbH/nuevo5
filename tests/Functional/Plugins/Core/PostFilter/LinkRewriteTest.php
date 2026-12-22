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

namespace Shopware\Tests\Functional\Plugins\Core\PostFilter;

use Enlight_Components_Test_Controller_TestCase;
use Enlight_Event_EventArgs;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware_Plugins_Core_PostFilter_Bootstrap;

/**
 * Links in the finished page, as the templates write them
 */
class LinkRewriteTest extends Enlight_Components_Test_Controller_TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: non-empty-string}> link, end of the rewritten address
     */
    public static function links(): iterable
    {
        yield 'masked ampersand' => ['shopware.php?sViewport=search&amp;sSearch=a', '/sSearch/a'];
        yield 'plain ampersand' => ['shopware.php?sViewport=search&sSearch=a', '/sSearch/a'];
        yield 'masked apostrophe' => ['shopware.php?sViewport=search&amp;sSearch=it&#039;s', '/sSearch/it%27s'];
        yield 'anchor' => ['shopware.php?sViewport=search&amp;sSearch=a#part', '/sSearch/a#part'];
    }

    /**
     * @param non-empty-string $expected
     */
    #[DataProvider('links')]
    public function testLinkKeepsItsParametersAndAnchor(string $link, string $expected): void
    {
        $this->dispatch('/');
        $plugin = Shopware()->Plugins()->Core()->PostFilter();
        static::assertInstanceOf(Shopware_Plugins_Core_PostFilter_Bootstrap::class, $plugin);

        $view = $this->Front()->Plugins()->ViewRenderer();
        $arguments = new Enlight_Event_EventArgs(['subject' => $view]);
        $arguments->setReturn('<a href="' . $link . '">x</a>');
        $html = (string) $plugin->onFilterRender($arguments);

        static::assertSame(1, preg_match('/href="([^"]*)"/', $html, $matches), $html);
        $address = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
        static::assertStringEndsWith($expected, $address);
    }
}
