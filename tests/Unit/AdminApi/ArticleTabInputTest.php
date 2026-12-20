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

use Nuevo5\AdminApi\Form\ArticleCrossSellingInput;
use Nuevo5\AdminApi\Form\ArticleLegalInput;
use Nuevo5\AdminApi\Form\ArticlePropertyInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks of the article tabs properties (C3c7), cross-selling, links and downloads (C3c8) and legal information
 * (C3c9).
 */
class ArticleTabInputTest extends TestCase
{
    public function testPropertiesAreCheckedAndDeduplicated(): void
    {
        $result = ArticlePropertyInput::check([
            'groupId' => 3,
            'values' => [
                ['optionId' => 4, 'id' => 12],
                ['optionId' => 4, 'id' => 12],
                ['optionId' => '5', 'value' => ' Baumwolle '],
                ['optionId' => 5, 'value' => 'baumwolle'],
            ],
        ]);

        static::assertSame([], $result['errors']);
        static::assertSame(3, $result['groupId']);
        static::assertSame([
            ['optionId' => 4, 'id' => 12, 'value' => null],
            ['optionId' => 5, 'id' => null, 'value' => 'Baumwolle'],
        ], $result['values']);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidProperties')]
    public function testInvalidProperties(array $body, string $field, string $code): void
    {
        static::assertContains(['field' => $field, 'code' => $code], ArticlePropertyInput::check($body)['errors']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidProperties(): iterable
    {
        yield 'group missing' => [['values' => []], 'groupId', 'required'];
        yield 'group not a number' => [['groupId' => 'a'], 'groupId', 'type'];
        yield 'values without group' => [['groupId' => null, 'values' => [['optionId' => 1, 'id' => 2]]], 'values', 'no_group'];
        yield 'values not a list' => [['groupId' => 1, 'values' => ['a' => 1]], 'values', 'type'];
        yield 'option missing' => [['groupId' => 1, 'values' => [['id' => 2]]], 'values.0.optionId', 'required'];
        yield 'empty new value' => [['groupId' => 1, 'values' => [['optionId' => 1, 'value' => '  ']]], 'values.0.value', 'required'];
        yield 'long new value' => [['groupId' => 1, 'values' => [['optionId' => 1, 'value' => str_repeat('x', 256)]]], 'values.0.value', 'too_long'];
        yield 'unknown field' => [['groupId' => 1, 'filterGroupId' => 1], 'filterGroupId', 'unknown'];
    }

    public function testValuesAreSortedAsInTheShop(): void
    {
        $values = [
            ['id' => 1, 'value' => '10', 'position' => 2],
            ['id' => 2, 'value' => '9,5', 'position' => 1],
            ['id' => 3, 'value' => 'a2', 'position' => 3],
        ];

        static::assertSame([2, 1, 3], array_column(ArticlePropertyInput::sort($values, ArticlePropertyInput::SORT_POSITION), 'id'), 'by position');
        static::assertSame([3, 2, 1], array_column(ArticlePropertyInput::sort($values, ArticlePropertyInput::SORT_NUMERIC), 'id'), '"a2" counts as 0');
        static::assertSame([2, 1, 3], array_column(ArticlePropertyInput::sort($values, ArticlePropertyInput::SORT_ALPHANUMERIC), 'id'), 'natural order');
    }

    #[DataProvider('links')]
    public function testOnlyWebLinks(string $link, bool $valid): void
    {
        static::assertSame($valid, ArticleCrossSellingInput::isWebLink($link));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function links(): iterable
    {
        yield 'https' => ['https://example.org/manual?x=1', true];
        yield 'http' => ['http://example.org', true];
        yield 'upper case scheme' => ['HTTPS://example.org', true];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'javascript with slashes' => ['javascript://example.org/%0Aalert(1)', false];
        yield 'data' => ['data:text/html,<script>alert(1)</script>', false];
        yield 'relative' => ['/manual.pdf', false];
        yield 'protocol relative' => ['//example.org', false];
        yield 'mailto' => ['mailto:info@example.org', false];
        yield 'without host' => ['https:///path', false];
        yield 'with space' => ['https://example.org/a b', false];
        yield 'with line break' => ["https://example.org/\nx", false];
        yield 'empty' => ['', false];
    }

    public function testCrossSellingParts(): void
    {
        $result = ArticleCrossSellingInput::check([
            'accessories' => [['id' => 7, 'mutual' => true], ['id' => '7'], ['id' => 8]],
            'streams' => [['id' => 3], 4, ['id' => 3]],
            'links' => [['name' => ' Hersteller ', 'link' => 'https://example.org', 'newWindow' => false], ['id' => 2, 'link' => 'http://example.org/b']],
            'downloads' => [['id' => 5, 'name' => 'Anleitung', 'file' => 'media/pdf/a.pdf'], ['file' => 'media/pdf/b.pdf']],
        ]);

        static::assertSame([], $result['errors']);
        static::assertSame([['id' => 7, 'mutual' => true], ['id' => 8, 'mutual' => false]], $result['accessories']);
        static::assertNull($result['similar'], 'parts not sent stay unchanged');
        static::assertSame([3, 4], $result['streams']);
        static::assertSame([
            ['id' => null, 'name' => 'Hersteller', 'link' => 'https://example.org', 'newWindow' => false],
            ['id' => 2, 'name' => '', 'link' => 'http://example.org/b', 'newWindow' => true],
        ], $result['links']);
        static::assertSame([
            ['id' => 5, 'name' => 'Anleitung', 'file' => 'media/pdf/a.pdf'],
            ['id' => null, 'name' => '', 'file' => 'media/pdf/b.pdf'],
        ], $result['downloads']);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidCrossSelling')]
    public function testInvalidCrossSelling(array $body, string $field, string $code): void
    {
        static::assertContains(['field' => $field, 'code' => $code], ArticleCrossSellingInput::check($body)['errors']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidCrossSelling(): iterable
    {
        yield 'unknown part' => [['related' => []], 'related', 'unknown'];
        yield 'not a list' => [['similar' => ['a' => 1]], 'similar', 'type'];
        yield 'reference without id' => [['similar' => [['mutual' => true]]], 'similar.0.id', 'required'];
        yield 'mutual not boolean' => [['accessories' => [['id' => 1, 'mutual' => 'yes']]], 'accessories.0.mutual', 'type'];
        yield 'stream without id' => [['streams' => [['name' => 'x']]], 'streams.0.id', 'required'];
        yield 'link scheme' => [['links' => [['link' => 'javascript:alert(1)']]], 'links.0.link', 'web_link'];
        yield 'link missing' => [['links' => [['name' => 'x']]], 'links.0.link', 'required'];
        yield 'link too long' => [['links' => [['link' => 'https://example.org/' . str_repeat('a', 250)]]], 'links.0.link', 'too_long'];
        yield 'link id' => [['links' => [['id' => 'x', 'link' => 'https://example.org']]], 'links.0.id', 'type'];
        yield 'new window not boolean' => [['links' => [['link' => 'https://example.org', 'newWindow' => 1]]], 'links.0.newWindow', 'type'];
        yield 'download without file' => [['downloads' => [['name' => 'x']]], 'downloads.0.file', 'required'];
        yield 'too many' => [['streams' => range(1, 501)], 'streams', 'too_many'];
    }

    public function testLegalFields(): void
    {
        $result = ArticleLegalInput::check([
            'identifier' => ' Typ A-1 ',
            'warnings' => "Nicht für Kinder.\r\nNur im Freien.",
            'guaranteeYears' => '3,5',
            'guaranteeLabel' => '',
            'perishableNotice' => ' Reduziert wegen kurzer Haltbarkeit ',
        ]);

        static::assertSame([], $result['errors']);
        static::assertSame([
            'identifier' => 'Typ A-1',
            'warnings' => "Nicht für Kinder.\nNur im Freien.",
            'guaranteeYears' => '3,5',
            'guaranteeLabel' => null,
            'perishableNotice' => 'Reduziert wegen kurzer Haltbarkeit',
        ], $result['values']);
        static::assertSame(3.5, ArticleLegalInput::years('3.5'));
        static::assertNull(ArticleLegalInput::years('drei'));
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidLegal')]
    public function testInvalidLegal(array $body, string $field, string $code): void
    {
        static::assertContains(['field' => $field, 'code' => $code], ArticleLegalInput::check($body)['errors']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidLegal(): iterable
    {
        yield 'unknown' => [['nuevo5_gpsr_warnings' => 'x'], 'nuevo5_gpsr_warnings', 'unknown'];
        yield 'not text' => [['identifier' => 5], 'identifier', 'type'];
        yield 'years format' => [['guaranteeYears' => '5 Jahre'], 'guaranteeYears', 'years_format'];
        yield 'identifier too long' => [['identifier' => str_repeat('x', 256)], 'identifier', 'too_long'];
        yield 'perishable notice too long' => [['perishableNotice' => str_repeat('x', 256)], 'perishableNotice', 'too_long'];
    }

    public function testGuaranteeOfTwoYearsIsOnlyAWarning(): void
    {
        $checked = ArticleLegalInput::check(['guaranteeYears' => '2']);
        static::assertSame([], $checked['errors'], 'decided 19.12.2026: saved with a warning');
        static::assertSame(['guaranteeYears' => '2'], $checked['values']);

        $empty = ['identifier' => null, 'warnings' => null, 'guaranteeYears' => null, 'guaranteeLabel' => null];
        static::assertSame([['field' => 'guaranteeYears', 'code' => 'years_min']], ArticleLegalInput::warnings(['guaranteeYears' => '2'] + $empty));
        static::assertSame([['field' => 'guaranteeYears', 'code' => 'years_min']], ArticleLegalInput::warnings(['guaranteeYears' => '1,5'] + $empty));
        static::assertSame([], ArticleLegalInput::warnings(['guaranteeYears' => '2,5'] + $empty));
        static::assertSame([], ArticleLegalInput::warnings($empty));
    }

    public function testLegalHints(): void
    {
        $empty = ['identifier' => null, 'warnings' => null, 'guaranteeYears' => null, 'guaranteeLabel' => null];

        static::assertSame([], ArticleLegalInput::hints($empty));
        static::assertSame(['label_without_years'], ArticleLegalInput::hints(['guaranteeLabel' => 'media/image/l.png'] + $empty));
        static::assertSame(['years_without_label'], ArticleLegalInput::hints(['guaranteeYears' => '5'] + $empty));
        static::assertSame([], ArticleLegalInput::hints(['guaranteeYears' => '5', 'guaranteeLabel' => 'media/image/l.png'] + $empty));
    }
}
