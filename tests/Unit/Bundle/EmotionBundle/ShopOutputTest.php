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

namespace Shopware\Tests\Unit\Bundle\EmotionBundle;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Enlight_Components_Snippet_Manager;
use Enlight_Components_Snippet_Namespace;
use Enlight_Components_Snippet_Resource;
use Enlight_Template_Manager;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Bundle\EmotionBundle\ComponentHandler\BannerComponentHandler;
use Shopware\Bundle\EmotionBundle\Struct\Collection\PrepareDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\ElementConfig;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use SplFileInfo;

/**
 * What the shop makes of the places, areas and links of a shopping world. The designer of the backend calculates with
 * the same file (admin-app/tests/emotion-theme.test.ts), so both sides cannot drift apart unnoticed.
 *
 * @phpstan-type Place array{startRow: int, startCol: int, endRow: int, endCol: int}
 * @phpstan-type World array{name: string, mode: string, cols: int, rows: int, elements: list<array{key: string, position: Place, viewports: array<string, array{startRow: int, startCol: int, endRow: int, endCol: int, visible: bool}>}>, output: array{classes: list<string>, rows: array<string, int>}}
 * @phpstan-type Banner array{name: string, image: array{width: int, height: int}, areas: list<array<string, int|string>>, output: list<string>, newWindow: list<bool>}
 */
class ShopOutputTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private string $compileDir;

    protected function setUp(): void
    {
        $this->compileDir = sys_get_temp_dir() . '/nuevo5-emotion-' . bin2hex(random_bytes(6));
        mkdir($this->compileDir, 0777, true);
    }

    protected function tearDown(): void
    {
        /** @var iterable<SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->compileDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->compileDir);
    }

    /**
     * @param World $world
     */
    #[DataProvider('worlds')]
    public function testPlacesOfTheElements(array $world): void
    {
        $elements = [];
        foreach ($world['elements'] as $element) {
            $viewports = [];
            foreach ($element['viewports'] as $alias => $viewport) {
                $viewports[] = ['alias' => $alias] + $viewport;
            }
            $elements[] = $this->element('component_unknown', [], $element['position'], $viewports);
        }
        $page = $this->render($world['mode'], $world['cols'], $elements);

        $classes = [];
        foreach ($this->find($page, '//div[contains(@class, "emotion--element")]') as $node) {
            $classes[] = $node->getAttribute('class');
        }
        static::assertSame($world['output']['classes'], $classes);

        $rows = [];
        foreach ($this->find($page, '//div[@data-rows]') as $node) {
            static::assertSame(1, preg_match('/^emotion--sizer(?:-(\w+))? /', $node->getAttribute('class'), $match));
            $rows[$match[1] ?? 'base'] = (int) $node->getAttribute('data-rows');
        }
        static::assertSame($world['output']['rows'], $rows);
    }

    /**
     * @return iterable<string, array{World}>
     */
    public static function worlds(): iterable
    {
        /** @var list<World> $worlds */
        $worlds = self::fixture()['worlds'];
        foreach ($worlds as $world) {
            yield $world['name'] => [$world];
        }
    }

    /**
     * @param Banner $banner
     */
    #[DataProvider('banners')]
    public function testAreasOfABanner(array $banner): void
    {
        $data = ['file' => 'media/image/banner.jpg', 'fileInfo' => $banner['image'], 'bannerMapping' => $banner['areas'], 'title' => '', 'link' => '/unused'];
        $page = $this->render('fluid', 4, [$this->element('component_banner', $data, ['startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4], [])]);

        $styles = [];
        $newWindow = [];
        foreach ($this->find($page, '//a[@class="banner--mapping-link"]') as $node) {
            $styles[] = trim((string) preg_replace('/\s+/', ' ', $node->getAttribute('style')));
            $newWindow[] = $node->getAttribute('target') === '_blank';
        }
        static::assertSame($banner['output'], $styles);
        static::assertSame($banner['newWindow'], $newWindow);
        static::assertCount(0, $this->find($page, '//a[@class="banner--link"]'), 'areas replace the link of the banner');
    }

    /**
     * The picture is an empty text if the category has no article with one, or if the chosen medium was deleted.
     *
     * @param array<string, mixed> $data
     */
    #[DataProvider('teasers')]
    public function testCategoryTeaser(array $data, string $picture): void
    {
        $data += ['objectId' => 'n5', 'category_selection' => 3, 'categoryName' => 'Winter', 'blog_category' => false];
        $page = $this->render('fluid', 4, [$this->element('component_category_teaser', $data, ['startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4], [])]);

        $links = $this->find($page, '//a[@class="category-teaser--link"]');
        static::assertCount(1, $links);
        static::assertSame(['/url', 'Winter'], [$links[0]->getAttribute('href'), trim($links[0]->textContent)]);
        static::assertStringContainsString("background-image: url('" . $picture . "')", $this->find($page, '//style')[0]->textContent);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function teasers(): iterable
    {
        $image = ['thumbnails' => [['source' => 'a.jpg'], ['source' => 'b.jpg'], ['source' => 'c.jpg']]];
        yield 'picture of an article' => [['image' => $image], 'a.jpg'];
        yield 'chosen picture' => [['media' => $image, 'image' => ''], 'a.jpg'];
        yield 'no picture' => [['image' => ''], ''];
        yield 'nothing' => [[], ''];
        yield 'address of a deleted medium' => [['image' => 'media/image/gone.jpg'], ''];
    }

    /**
     * @return iterable<string, array{Banner}>
     */
    public static function banners(): iterable
    {
        /** @var list<Banner> $banners */
        $banners = self::fixture()['banners'];
        foreach ($banners as $banner) {
            yield $banner['name'] => [$banner];
        }
    }

    #[DataProvider('links')]
    public function testLinkOfAnArea(string $link, string $expected): void
    {
        $element = new Element();
        $element->setId(7);
        $element->setConfig(new ElementConfig());
        $element->getConfig()->set('bannerMapping', [['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10, 'link' => $link]]);

        $shop = new Shop();
        $shop->setUrl('https://shop.example');
        $context = static::createStub(ShopContextInterface::class);
        $context->method('getShop')->willReturn($shop);

        $collection = new PrepareDataCollection();
        (new BannerComponentHandler())->prepare($collection, $element, $context);

        $numbers = array_merge([], ...array_values($collection->getBatchRequest()->getProductNumbers()));
        static::assertSame($expected === 'number' ? [$link] : [], $numbers);
        static::assertSame(($expected === 'shopUrl' ? 'https://shop.example' : '') . $link, $element->getConfig()->get('bannerMapping')[0]['link']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function links(): iterable
    {
        /** @var list<array{link: string, shop: string, kind: string}> $links */
        $links = self::fixture()['links'];
        foreach ($links as $link) {
            yield '"' . $link['link'] . '"' => [$link['link'], $link['shop']];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function fixture(): array
    {
        $json = (string) file_get_contents(self::ROOT . '/admin-app/tests/fixtures/shared/emotion-theme.json');

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed>       $data
     * @param Place                      $position
     * @param list<array<string, mixed>> $viewports
     *
     * @return array<string, mixed>
     */
    private function element(string $template, array $data, array $position, array $viewports): array
    {
        return ['component' => ['template' => $template], 'data' => $data, 'cssClass' => null, 'viewports' => $viewports] + $position;
    }

    /**
     * @param list<array<string, mixed>> $elements
     */
    private function render(string $mode, int $cols, array $elements): DOMXPath
    {
        $manager = new Enlight_Template_Manager();
        $manager->setCompileDir($this->compileDir);
        $manager->setTemplateDir([self::ROOT . '/themes/Frontend/Bare']);
        $manager->registerPhpFunctionsAsModifiers(['count', 'round', 'implode']);
        // Snippets of the templates; their texts do not matter here
        $snippets = static::createStub(Enlight_Components_Snippet_Manager::class);
        $snippets->method('getNamespace')->willReturn(static::createStub(Enlight_Components_Snippet_Namespace::class));
        (new Enlight_Components_Snippet_Resource($snippets))->registerOn($manager);
        $manager->registerPlugin('function', 'url', static fn (): string => '/url');
        // The templates read variables that are not set, as in the shop
        $manager->muteUndefinedOrNullWarnings();
        $manager->assign([
            'Controller' => 'index',
            'theme' => ['displaySidebar' => false],
            'sEmotions' => [['cols' => $cols, 'mode' => $mode, 'cellHeight' => 185, 'cellSpacing' => 10, 'fullscreen' => false, 'elements' => $elements]],
        ]);

        $document = new DOMDocument();
        // libxml does not know the elements of HTML 5
        $errors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $manager->fetch('widgets/emotion/index.tpl'));
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        return new DOMXPath($document);
    }

    /**
     * @return list<DOMElement>
     */
    private function find(DOMXPath $page, string $query): array
    {
        $found = [];
        foreach ($page->query($query) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }
}
