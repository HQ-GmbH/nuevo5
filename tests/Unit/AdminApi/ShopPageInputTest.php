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

use Nuevo5\AdminApi\ShopPage\GroupInput;
use Nuevo5\AdminApi\ShopPage\PageGroups;
use Nuevo5\AdminApi\ShopPage\PageInput;
use Nuevo5\AdminApi\ShopPage\PageLinkUsages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fields of shop pages and page groups (docs/backend/shop-pages.md).
 */
class ShopPageInputTest extends TestCase
{
    private const GROUPS = [1 => 'left', 2 => 'bottom', 3 => 'bottom2', 4 => 'disabled'];

    private const STORED = [
        'id' => 7, 'description' => ' Old ', 'html' => '<p>x</p>', 'link' => 'javascript:old()', 'target' => 'my frame', 'grouping' => 'left|gone|bottom2',
        'shop_ids' => '|1|9|', 'tpl1variable' => 'my-var', 'tpl1path' => 'string:x', 'tpl2variable' => '', 'tpl2path' => '', 'tpl3variable' => '', 'tpl3path' => '',
        'page_title' => '', 'meta_keywords' => '', 'meta_description' => '',
    ];

    public function testANewPageNeedsNameAndGroup(): void
    {
        static::assertSame([['name', 'required'], ['groupIds', 'required']], $this->errors(PageInput::check([], null, self::GROUPS, [1])));
        $checked = PageInput::check(['name' => ' Imprint ', 'groupIds' => [3, 1, 3], 'shopIds' => [], 'parentId' => null, 'active' => false, 'position' => 0], null, self::GROUPS, [1]);
        static::assertSame([], $checked['errors']);
        static::assertSame(['description' => 'Imprint', 'grouping' => 'bottom2|left', 'shop_ids' => null, 'parentID' => 0, 'active' => false, 'position' => 0], $checked['values']);
    }

    public function testContentIsStoredExactlyAsSent(): void
    {
        $html = " <h2 class=\"x\">{s name=\"a\"}b{/s}</h2>\r\n<img src=\"{media path='media/image/a.png'}\"><script>var a = {b: 1};</script>\n ";
        static::assertSame($html, PageInput::check(['html' => $html], self::STORED, self::GROUPS, [1])['values']['html']);
    }

    /**
     * Fields nobody touched must not keep an old page from being saved.
     */
    public function testStoredValuesAreAccepted(): void
    {
        $checked = PageInput::check([
            'name' => ' Old ', 'link' => 'javascript:old()', 'target' => 'my frame', 'groupIds' => [1, 3], 'shopIds' => [1, 9],
            'templates' => [['variable' => 'my-var', 'path' => 'string:x'], ['variable' => '', 'path' => ''], ['variable' => null, 'path' => null]],
        ], self::STORED, self::GROUPS, [1, 2]);
        static::assertSame([], $checked['errors']);
        static::assertSame('left|gone|bottom2', $checked['values']['grouping']);
        static::assertSame('|1|9|', $checked['values']['shop_ids']);
        static::assertSame('string:x', $checked['values']['tpl1path']);
    }

    public function testKeysWithoutAGroupStay(): void
    {
        static::assertSame('gone|bottom2|bottom', PageInput::check(['groupIds' => [2, 3]], self::STORED, self::GROUPS, [1])['values']['grouping']);
    }

    /**
     * @param array<string, mixed>              $body
     * @param list<array{0: string, 1: string}> $errors
     */
    #[DataProvider('invalidFields')]
    public function testInvalidFields(array $body, array $errors): void
    {
        static::assertSame($errors, $this->errors(PageInput::check($body, self::STORED, self::GROUPS, [1, 2])));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: list<array{0: string, 1: string}>}>
     */
    public static function invalidFields(): iterable
    {
        $empty = ['variable' => '', 'path' => ''];
        yield 'empty name' => [['name' => '  '], [['name', 'required']]];
        yield 'long name' => [['name' => str_repeat('ä', 256)], [['name', 'length']]];
        yield 'types' => [['html' => 1, 'active' => 1, 'position' => '1', 'parentId' => 'x', 'groupIds' => 'left', 'shopIds' => [0]], [['html', 'type'], ['active', 'type'], ['position', 'type'], ['parentId', 'type'], ['groupIds', 'type'], ['shopIds', 'type']]];
        yield 'position' => [['position' => -1], [['position', 'invalid']]];
        yield 'script as link' => [['link' => 'JavaScript:alert(1)'], [['link', 'invalid']]];
        yield 'link ends the attribute' => [['link' => '/a"onclick="b'], [['link', 'invalid']]];
        yield 'target' => [['target' => '"x'], [['target', 'invalid']]];
        yield 'no group' => [['groupIds' => []], [['groupIds', 'required']]];
        yield 'unknown group' => [['groupIds' => [99]], [['groupIds', 'not_found']]];
        yield 'unknown shop' => [['shopIds' => [1, 3]], [['shopIds', 'not_found']]];
        yield 'unknown field' => [['grouping' => 'left'], [['grouping', 'unknown']]];
        yield 'number of templates' => [['templates' => [$empty]], [['templates', 'type']]];
        yield 'template' => [
            ['templates' => [['variable' => 'my var', 'path' => '../config.tpl'], ['variable' => 'a', 'path' => ''], ['variable' => 'b', 'path' => 'eval:{$x}']]],
            [['templates.0.variable', 'invalid'], ['templates.0.path', 'invalid'], ['templates.1.path', 'required'], ['templates.2.path', 'invalid']],
        ];
    }

    #[DataProvider('links')]
    public function testLinks(string $link, bool $valid): void
    {
        static::assertSame($valid, PageInput::isLink($link));
    }

    /**
     * @return iterable<array{0: string, 1: bool}>
     */
    public static function links(): iterable
    {
        yield ['', true];
        yield ['https://example.org/a?b=1&c=2#d', true];
        yield ['/impressum', true];
        yield ['shopware.php?sViewport=ticket&sFid=5', true];
        yield ['mailto:info@example.org', true];
        yield ['tel:+49123', true];
        yield ['https://', false];
        yield ['mailto:', false];
        yield ['data:text/html,x', false];
        yield ['vbscript:x', false];
        yield ["java\nscript:x", false];
        yield ['{url controller=custom}', false];
    }

    public function testGroups(): void
    {
        $groups = [
            ['id' => 1, 'name' => 'Left', 'key' => 'left', 'active' => true, 'mappingId' => null, 'shopIds' => [], 'protected' => false],
            ['id' => 2, 'name' => 'English', 'key' => 'eLeft', 'active' => true, 'mappingId' => 1, 'shopIds' => [2], 'protected' => false],
            ['id' => 4, 'name' => 'Draft', 'key' => 'disabled', 'active' => false, 'mappingId' => null, 'shopIds' => [], 'protected' => true],
        ];
        static::assertSame([['name', 'required'], ['key', 'required']], $this->errors(GroupInput::check([], null, $groups, [1])));
        static::assertSame(
            ['name' => 'Footer', 'key' => 'footer', 'active' => true, 'mappingId' => 1, 'shopIds' => [2, 1]],
            GroupInput::check(['name' => ' Footer ', 'key' => 'footer', 'active' => true, 'mappingId' => 1, 'shopIds' => [2, 1, 2]], null, $groups, [1, 2])['values']
        );
        static::assertSame([['name', 'taken'], ['key', 'taken']], $this->errors(GroupInput::check(['name' => 'left', 'key' => 'ELEFT'], null, $groups, [1])));
        foreach (['a|b', 'a,b', 'a b', 'ä'] as $key) {
            static::assertSame([['key', 'invalid']], $this->errors(GroupInput::check(['key' => $key], $groups[0], $groups, [1])), $key);
        }
        static::assertSame([['key', 'readOnly']], $this->errors(GroupInput::check(['key' => 'other'], $groups[2], $groups, [1])));
        static::assertSame([], $this->errors(GroupInput::check(['key' => 'disabled', 'name' => 'Work'], $groups[2], $groups, [1])));
        // Itself, a group that is replaced itself, and a group others point to
        static::assertSame([['mappingId', 'invalid']], $this->errors(GroupInput::check(['mappingId' => 1], $groups[0], $groups, [1])));
        static::assertSame([['mappingId', 'invalid']], $this->errors(GroupInput::check(['mappingId' => 2], $groups[2], $groups, [1])));
        static::assertSame([['mappingId', 'invalid']], $this->errors(GroupInput::check(['mappingId' => 4], $groups[0], $groups, [1])));
        static::assertSame([['id', 'readOnly'], ['shopIds', 'not_found'], ['x', 'unknown']], $this->errors(GroupInput::check(['id' => 1, 'shopIds' => [8], 'x' => 1], $groups[0], $groups, [1])));
    }

    public function testKeysAreReplacedAsAWhole(): void
    {
        static::assertSame('bottom2|left', PageGroups::replaceInGrouping('bottom2|bottom|left', 'bottom', null));
        static::assertSame('bottom2|footer', PageGroups::replaceInGrouping('bottom2|bottom', 'bottom', 'footer'));
        static::assertSame('left', PageGroups::replaceInGrouping('left|bottom', 'bottom', 'left'));
        static::assertSame('disabled', PageGroups::replaceInGrouping('bottom', 'bottom', null));
    }

    public function testFindsLinksToPages(): void
    {
        static::assertSame([4, 28, 8, 45, 12, 13], PageLinkUsages::linkedPages(
            '{url controller=custom sCustom=4} shopware.php?sViewport=custom&sCustom=28" {url controller=\'custom\' sCustom=8} /custom/index/sCustom/45 sCustom=4 sCustom=$id {url controller=custom sCustom="12"} {url sCustom=\'13\'}'
        ));
    }

    /**
     * @param array{errors: list<array{field: string, code: string}>, ...} $checked
     *
     * @return list<array{0: string, 1: string}>
     */
    private function errors(array $checked): array
    {
        return array_map(static fn (array $error): array => [$error['field'], $error['code']], $checked['errors']);
    }
}
