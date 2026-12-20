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

use Nuevo5\AdminApi\Form\ArticleTranslationInput;
use Nuevo5\Components\ArticlePreview\ArticlePreviewScope;
use Nuevo5\Components\ArticlePreview\ArticlePreviewService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Translations of an article (C3c10): checks, merge with the stored translation, value shown by the shop; preview
 * tokens and scope.
 */
class ArticleTranslationInputTest extends TestCase
{
    public function testTextsAreCheckedAndEmptyValuesRemoveTheTranslation(): void
    {
        $result = ArticleTranslationInput::texts([
            'name' => 'Sun hat',
            'metaTitle' => '  ',
            'keywords' => null,
            'packUnit' => 12,
            'price' => '3',
            'shippingTime' => str_repeat('x', 256),
        ], ArticleTranslationInput::ARTICLE_FIELDS, 'values.');

        static::assertSame(['name' => 'Sun hat', 'metaTitle' => null, 'keywords' => null], $result['values']);
        static::assertSame([
            ['field' => 'values.packUnit', 'code' => 'type'],
            ['field' => 'values.price', 'code' => 'unknown'],
            ['field' => 'values.shippingTime', 'code' => 'too_long'],
        ], $result['errors']);
    }

    /**
     * @param array<mixed>|string $input
     */
    #[DataProvider('provideInvalidMaps')]
    public function testTextsMustBeAnObject(array|string $input): void
    {
        $result = ArticleTranslationInput::texts($input, ArticleTranslationInput::VARIANT_FIELDS, 'values.');
        static::assertSame([['field' => 'values', 'code' => 'type']], $result['errors']);
    }

    /**
     * @return iterable<string, array{0: array<mixed>|string}>
     */
    public static function provideInvalidMaps(): iterable
    {
        yield 'string' => ['name'];
        yield 'list' => [['a', 'b']];
    }

    public function testNothingSentChangesNothing(): void
    {
        static::assertSame(['values' => [], 'errors' => []], ArticleTranslationInput::texts(null, ArticleTranslationInput::ARTICLE_FIELDS, 'values.'));
        static::assertSame(['values' => [], 'errors' => []], ArticleTranslationInput::texts([], ArticleTranslationInput::ARTICLE_FIELDS, 'values.'));
        static::assertSame(['values' => [], 'errors' => []], ArticleTranslationInput::names(null, [1], 'links'));
    }

    public function testNamesOfLinksAndDownloadsBelongToTheArticle(): void
    {
        $result = ArticleTranslationInput::names([
            ['id' => 4, 'value' => 'Manual'],
            ['id' => 5, 'value' => ''],
            ['id' => 9, 'value' => 'Other'],
            ['id' => '4', 'value' => 'x'],
            ['id' => 4, 'value' => str_repeat('x', 256)],
            ['id' => 4],
        ], [4, 5], 'links');

        static::assertSame([4 => 'Manual', 5 => null], $result['values']);
        static::assertSame([
            ['field' => 'links.2.id', 'code' => 'not_found'],
            ['field' => 'links.3', 'code' => 'type'],
            ['field' => 'links.4.value', 'code' => 'too_long'],
            ['field' => 'links.5', 'code' => 'type'],
        ], $result['errors']);
        static::assertSame([['field' => 'downloads', 'code' => 'type']], ArticleTranslationInput::names(['id' => 4], [4], 'downloads')['errors']);
    }

    public function testConfiguratorRowsBelongToTheArticle(): void
    {
        $result = ArticleTranslationInput::rows([
            ['id' => 3, 'values' => ['name' => 'Colour', 'description' => '']],
            ['id' => 4, 'values' => []],
            ['id' => 9, 'values' => ['name' => 'Other']],
            ['id' => '3', 'values' => ['name' => 'x']],
            ['id' => 3, 'values' => ['position' => 1], 'sort' => 1],
            ['id' => 3, 'values' => ['name' => str_repeat('x', 256)]],
        ], [3, 4], ArticleTranslationInput::GROUP_FIELDS, 'groups');

        static::assertSame([3 => ['name' => 'Colour', 'description' => null]], $result['values'], 'rows without changes are left out');
        static::assertSame([
            ['field' => 'groups.2.id', 'code' => 'not_found'],
            ['field' => 'groups.3', 'code' => 'type'],
            ['field' => 'groups.4.sort', 'code' => 'unknown'],
            ['field' => 'groups.4.values.position', 'code' => 'unknown'],
            ['field' => 'groups.5.values.name', 'code' => 'too_long'],
        ], $result['errors']);

        static::assertSame([['field' => 'options.0.values.description', 'code' => 'unknown']], ArticleTranslationInput::rows([['id' => 1, 'values' => ['description' => 'x']]], [1], ArticleTranslationInput::OPTION_FIELDS, 'options')['errors']);
        static::assertSame([['field' => 'options', 'code' => 'type']], ArticleTranslationInput::rows(['id' => 1], [1], ArticleTranslationInput::OPTION_FIELDS, 'options')['errors']);
        static::assertSame(['values' => [], 'errors' => []], ArticleTranslationInput::rows(null, [1], ArticleTranslationInput::OPTION_FIELDS, 'options'));
        $tooMany = array_fill(0, ArticleTranslationInput::MAX_CONFIGURATOR_ROWS + 1, ['id' => 1, 'values' => ['name' => 'x']]);
        static::assertSame([['field' => 'options', 'code' => 'too_many']], ArticleTranslationInput::rows($tooMany, [1], ArticleTranslationInput::OPTION_FIELDS, 'options')['errors']);
    }

    public function testMergeKeepsWhatThePageDoesNotShow(): void
    {
        $stored = ['name' => 'Hat', 'metaTitle' => 'Old', '__attribute_plugin_field' => 'kept', 'txtzusatztxt' => 'kept too'];

        static::assertSame(
            ['name' => 'Sun hat', '__attribute_plugin_field' => 'kept', 'txtzusatztxt' => 'kept too', 'keywords' => 'sun'],
            ArticleTranslationInput::merge($stored, ['name' => 'Sun hat', 'metaTitle' => null, 'keywords' => 'sun'])
        );
    }

    public function testTheShopShowsTheTranslationThenTheFallbackThenTheOriginal(): void
    {
        $own = ['name' => 'Sun hat', 'metaTitle' => ' '];
        $fallback = ['metaTitle' => 'Hat (EN)', 'keywords' => 7];

        static::assertSame(['value' => 'Sun hat', 'source' => 'translation'], ArticleTranslationInput::effective($own, $fallback, 'Hut', 'name'));
        static::assertSame(['value' => 'Hat (EN)', 'source' => 'fallback'], ArticleTranslationInput::effective($own, $fallback, 'Hut', 'metaTitle'));
        static::assertSame(['value' => '7', 'source' => 'fallback'], ArticleTranslationInput::effective($own, $fallback, null, 'keywords'));
        static::assertSame(['value' => null, 'source' => 'original'], ArticleTranslationInput::effective($own, $fallback, null, 'description'));
    }

    public function testPreviewTokensHaveAFixedForm(): void
    {
        static::assertTrue(ArticlePreviewService::looksLikeToken(ArticlePreviewService::TOKEN_PREFIX . str_repeat('a', 43)));
        static::assertFalse(ArticlePreviewService::looksLikeToken('nv5cl_' . str_repeat('a', 43)), 'a token of "log in as customer"');
        static::assertFalse(ArticlePreviewService::looksLikeToken(ArticlePreviewService::TOKEN_PREFIX . str_repeat('a', 42)));
        static::assertSame(64, \strlen(ArticlePreviewService::hash('x')));
    }

    public function testThePreviewScopeHoldsOneArticle(): void
    {
        $scope = new ArticlePreviewScope();
        static::assertNull($scope->articleId());
        $scope->allow(12);
        static::assertSame(12, $scope->articleId());
        $scope->allow(0);
        static::assertNull($scope->articleId());
        $scope->allow(12);
        $scope->clear();
        static::assertNull($scope->articleId());
    }

    public function testThePreviewScopeAllowsOnlyTheMainVariantOfItsArticle(): void
    {
        $scope = new ArticlePreviewScope();
        static::assertSame('variant.active = 1', $scope->activeVariantCondition('variant'), 'without a preview as in Shopware');
        $scope->allow(12);
        static::assertSame(
            '(priceVariant.active = 1 OR priceVariant.id = (SELECT nuevo5Preview.main_detail_id FROM s_articles nuevo5Preview WHERE nuevo5Preview.id = 12))',
            $scope->activeVariantCondition('priceVariant')
        );
        $scope->clear();
        static::assertSame('variant.active = 1', $scope->activeVariantCondition('variant'));
    }
}
