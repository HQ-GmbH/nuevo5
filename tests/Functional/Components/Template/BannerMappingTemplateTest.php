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

namespace Shopware\Tests\Functional\Components\Template;

use DOMDocument;
use DOMElement;
use Enlight_Template_Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Smarty_Internal_Template;

/**
 * Links in the areas of a banner (component_banner.tpl) and in the banner slider (component_banner_slider.tpl)
 */
class BannerMappingTemplateTest extends TestCase
{
    use ContainerTrait;

    private const THEME_DIR = __DIR__ . '/../../../../themes/Frontend/Bare/';

    /**
     * @return iterable<string, array{0: string, 1?: string}> saved link, address the browser opens if it differs
     */
    public static function links(): iterable
    {
        yield 'address' => ['https://example.org/path/?a=1&b=2#part'];
        yield 'address saved with entities' => ['https://example.org/?a=1&amp;b=2', 'https://example.org/?a=1&b=2'];
        yield 'parameter named like an entity' => ['https://example.org/?a=1&copy=2'];
        yield 'article' => ['shopware.php?sViewport=detail&sArticle=3&number=SW10003'];
        yield 'umlauts and encoded characters' => ['/küche/?q=a%20b+c'];
        yield 'mail' => ['mailto:info@example.org?subject=Hallo&body=Text'];
        yield 'quotes and angle brackets' => ['/search?q="a"<b>\'c\''];
    }

    #[DataProvider('links')]
    public function testAddressStaysTheSame(string $link, ?string $expected = null): void
    {
        $document = new DOMDocument();
        static::assertTrue($document->loadHTML('<?xml encoding="utf-8" ?>' . $this->render($link), LIBXML_NOERROR));

        $anchors = $document->getElementsByTagName('a');
        static::assertCount(1, $anchors);
        $anchor = $anchors->item(0);
        static::assertInstanceOf(DOMElement::class, $anchor);
        static::assertSame($expected ?? $link, $anchor->getAttribute('href'));
        static::assertSame('banner--mapping-link', $anchor->getAttribute('class'));

        $names = array_map(static fn ($attribute): string => $attribute->nodeName, iterator_to_array($anchor->attributes, false));
        static::assertSame(['href', 'class', 'aria-label', 'style'], $names);
    }

    public function testLinkIsMasked(): void
    {
        static::assertStringContainsString('<a href="/search?q=&quot;a&quot;&amp;b=&lt;c&gt;"', $this->render('/search?q="a"&b=<c>'));
        static::assertStringContainsString('<a href="/?a=1&amp;b=2"', $this->render('/?a=1&amp;b=2'));
    }

    /**
     * A copy of a shopping world empties links that are no longer allowed; href="" would load the page again.
     */
    public function testAreaWithoutLinkIsNoLink(): void
    {
        $html = $this->render('');
        static::assertStringNotContainsString('<a ', $html);
        static::assertStringContainsString('banner--image-src', $html);
    }

    #[DataProvider('links')]
    public function testAddressInSliderStaysTheSame(string $link, ?string $expected = null): void
    {
        $html = $this->fetch('component_banner_slider.tpl', ['Data' => ['values' => [
            ['link' => $link, 'title' => 'Banner', 'altText' => 'Banner', 'source' => 'media/image/test.jpg', 'thumbnails' => [], 'fileInfo' => ['width' => 100, 'height' => 100]],
        ]]]);
        $document = new DOMDocument();
        static::assertTrue($document->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR));

        $anchors = $document->getElementsByTagName('a');
        static::assertCount(1, $anchors);
        $anchor = $anchors->item(0);
        static::assertInstanceOf(DOMElement::class, $anchor);
        static::assertSame($expected ?? $link, $anchor->getAttribute('href'));
        static::assertSame('Banner', $anchor->getAttribute('title'));
    }

    private function render(string $link): string
    {
        return $this->fetch('component_banner.tpl', [
            'Data' => [
                'fileInfo' => ['width' => 100, 'height' => 100], 'bannerPosition' => 'center', 'thumbnails' => [],
                'source' => 'media/image/test.jpg', 'file' => 'media/image/test.jpg', 'title' => 'Banner', 'link' => '',
                'bannerMapping' => [['link' => $link, 'title' => '', 'x' => 0, 'y' => 0, 'width' => 50, 'height' => 50, 'as_tooltip' => 0, 'linkLocation' => 'internal']],
            ],
            'itemSize' => '', 'srcSet' => '', 'retinaSrcSet' => '', 'retinaBaseSource' => '',
        ]);
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function fetch(string $file, array $variables): string
    {
        $template = $this->getContainer()->get('template');
        static::assertInstanceOf(Enlight_Template_Manager::class, $template);
        $directories = $template->getTemplateDir();
        $template->setTemplateDir([self::THEME_DIR]);

        try {
            $tpl = $template->createTemplate('widgets/emotion/components/' . $file, null, null, $template);
            static::assertInstanceOf(Smarty_Internal_Template::class, $tpl);
            $tpl->assign($variables);

            return $tpl->fetch();
        } finally {
            $template->setTemplateDir($directories);
        }
    }
}
