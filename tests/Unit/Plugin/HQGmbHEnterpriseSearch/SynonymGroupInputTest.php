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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

use Closure;
use HQGmbHEnterpriseSearch\AdminApi\Input\SynonymGroupInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Input checks of the synonym groups: references, validity period, redirect URLs and the characters a synonym may
 * contain (they end up in the synonym filter of the index).
 */
class SynonymGroupInputTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testCompleteGroup(): void
    {
        $result = SynonymGroupInput::validate([
            'id' => 7,
            'shopName' => 'Deutsch',
            'shopId' => 1,
            'groupName' => '  Hosen ',
            'active' => true,
            'normalSearchValidFrom' => '2026-01-01 00:00:00',
            'normalSearchValidTo' => '2026-12-31 23:59:59',
            'normalSearchRedirectUrl' => '/hosen/',
            'normalSearchEmotionId' => 3,
            'normalSearchProductStreamId' => null,
            'normalSearchBanner' => 'media/image/banner.jpg',
            'normalSearchLink' => 'https://example.com/aktion?x=1',
            'normalSearchHeader' => '<h2>Hosen</h2>',
            'synonyms' => ['Jeans', ['id' => 4, 'name' => 'Chino'], ' Stoffhose '],
        ], self::exists());

        static::assertSame([], $result['errors']);
        static::assertSame(['Jeans', 'Chino', 'Stoffhose'], $result['synonyms']);
        static::assertSame(1, $result['row']['shopId']);
        static::assertSame('Hosen', $result['row']['groupName']);
        static::assertSame(1, $result['row']['active']);
        static::assertSame('2026-12-31 23:59:59', $result['row']['normalSearchValidTo']);
        static::assertSame('/hosen/', $result['row']['normalSearchRedirectUrl']);
        static::assertSame(3, $result['row']['normalSearchEmotionId']);
        static::assertNull($result['row']['normalSearchProductStreamId']);
        static::assertSame('', $result['row']['ajaxSearchLink']);
        static::assertSame(SynonymGroupInput::COLUMNS, array_values(array_intersect(SynonymGroupInput::COLUMNS, array_keys($result['row']))));
        static::assertCount(\count(SynonymGroupInput::COLUMNS), $result['row']);
    }

    public function testMinimalGroupGetsEmptyValues(): void
    {
        $result = SynonymGroupInput::validate(['shopId' => 2, 'groupName' => 'Schuhe'], self::exists());

        static::assertSame([], $result['errors']);
        static::assertSame([], $result['synonyms']);
        static::assertSame(0, $result['row']['active']);
        static::assertNull($result['row']['normalSearchValidFrom']);
        static::assertNull($result['row']['normalSearchEmotionId']);
        static::assertSame('', $result['row']['normalSearchDescription']);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidInput(array $body, string $field, string $code): void
    {
        $result = SynonymGroupInput::validate($body + ['shopId' => 1, 'groupName' => 'Gruppe'], self::exists());

        static::assertContains(['field' => $field, 'code' => $code], $result['errors']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidBodies(): iterable
    {
        // Data providers run before setUpBeforeClass().
        PluginAutoloader::register();

        yield 'unknown field' => [['groupname' => 'x'], 'groupname', 'unknown'];
        yield 'unknown shop' => [['shopId' => 99], 'shopId', 'option'];
        yield 'shop as text' => [['shopId' => '1'], 'shopId', 'type'];
        yield 'empty name' => [['groupName' => '   '], 'groupName', 'required'];
        yield 'long name' => [['groupName' => str_repeat('a', 256)], 'groupName', 'length'];
        yield 'active as number' => [['active' => 1], 'active', 'type'];
        yield 'date without time' => [['normalSearchValidFrom' => '2026-01-01'], 'normalSearchValidFrom', 'type'];
        yield 'impossible date' => [['normalSearchValidFrom' => '2026-02-30 00:00:00'], 'normalSearchValidFrom', 'type'];
        yield 'end before start' => [['normalSearchValidFrom' => '2026-05-01 00:00:00', 'normalSearchValidTo' => '2026-04-01 00:00:00'], 'normalSearchValidTo', 'min'];
        yield 'javascript redirect' => [['normalSearchRedirectUrl' => 'javascript:alert(1)'], 'normalSearchRedirectUrl', 'url'];
        yield 'protocol-relative redirect' => [['normalSearchRedirectUrl' => '//evil.example/'], 'normalSearchRedirectUrl', 'url'];
        yield 'redirect with quote' => [['normalSearchLink' => '/a"onmouseover=x'], 'normalSearchLink', 'url'];
        yield 'banner with markup' => [['ajaxSearchBanner' => 'a.jpg" onerror="x'], 'ajaxSearchBanner', 'type'];
        yield 'unknown emotion' => [['normalSearchEmotionId' => 42], 'normalSearchEmotionId', 'option'];
        yield 'synonyms not a list' => [['synonyms' => ['a' => 'b']], 'synonyms', 'type'];
        yield 'synonym with comma' => [['synonyms' => ['a, b']], 'synonyms.0', 'characters'];
        yield 'synonym with rule arrow' => [['synonyms' => ['ok', 'a => b']], 'synonyms.1', 'characters'];
        yield 'synonym with line break' => [['synonyms' => ["a\nb"]], 'synonyms.0', 'characters'];
        yield 'empty synonym' => [['synonyms' => ['']], 'synonyms.0', 'required'];
        yield 'synonym as number' => [['synonyms' => [5]], 'synonyms.0', 'type'];
        yield 'duplicate synonym' => [['synonyms' => ['Jeans', 'jeans']], 'synonyms.1', 'duplicate'];
        yield 'too many synonyms' => [['synonyms' => array_map('strval', range(1, SynonymGroupInput::MAX_SYNONYMS + 1))], 'synonyms', 'max'];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function urls(): iterable
    {
        // Data providers run before setUpBeforeClass().
        PluginAutoloader::register();

        yield 'empty' => ['', true];
        yield 'path' => ['/hosen/?p=2', true];
        yield 'https' => ['https://example.com/a', true];
        yield 'http' => ['http://example.com', true];
        yield 'protocol-relative' => ['//example.com', false];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'data' => ['data:text/html,x', false];
        yield 'relative' => ['hosen', false];
        yield 'space' => ['/a b', false];
        yield 'backslash' => ['/\\evil.example', false];
        yield 'ftp' => ['ftp://example.com', false];
    }

    #[DataProvider('urls')]
    public function testAllowedUrls(string $url, bool $allowed): void
    {
        static::assertSame($allowed, SynonymGroupInput::isAllowedUrl($url));
    }

    /**
     * @return Closure(string, int): bool
     */
    private static function exists(): Closure
    {
        return static fn (string $type, int $id): bool => match ($type) {
            'shop' => \in_array($id, [1, 2], true),
            'emotion' => $id === 3,
            'productStream' => $id === 5,
            default => false,
        };
    }
}
