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

use Nuevo5\AdminApi\Form\ArticleVariantInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Input of the configurator and of the variant steps (C3c6).
 */
class ArticleVariantInputTest extends TestCase
{
    /**
     * Group 1 with options 11, 12, 13; group 2 with options 21, 22.
     */
    private const KNOWN = [1 => [11, 12, 13], 2 => [21, 22]];

    public function testValidConfigurator(): void
    {
        $result = ArticleVariantInput::configurator([
            'type' => 2,
            'name' => ' Shirt ',
            'public' => true,
            'groups' => [['id' => 2, 'options' => [22, 21]], ['id' => 1, 'options' => [11]]],
            'dependencies' => [['parentId' => 11, 'childId' => 22]],
            'priceVariations' => [['options' => [21, 11], 'variation' => 5, 'isGross' => true]],
        ], self::KNOWN, []);

        static::assertSame([], $result['errors']);
        static::assertSame([
            'type' => 2,
            'name' => 'Shirt',
            'public' => true,
            'groups' => [['id' => 2, 'options' => [22, 21]], ['id' => 1, 'options' => [11]]],
            'dependencies' => [['parentId' => 11, 'childId' => 22]],
            'priceVariations' => [['options' => [21, 11], 'variation' => 5.0, 'isGross' => true]],
        ], $result['values']);
    }

    public function testRulesWithoutGroupsUseTheStoredOptions(): void
    {
        $result = ArticleVariantInput::configurator(['dependencies' => [['parentId' => 11, 'childId' => 21]]], self::KNOWN, [11, 21]);
        static::assertSame([], $result['errors']);

        $result = ArticleVariantInput::configurator(['dependencies' => [['parentId' => 11, 'childId' => 22]]], self::KNOWN, [11, 21]);
        static::assertContains(['field' => 'dependencies.0.childId', 'code' => 'option'], $result['errors']);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidConfigurators')]
    public function testInvalidConfigurator(array $body, string $field, string $code): void
    {
        $result = ArticleVariantInput::configurator($body, self::KNOWN, [11, 12, 21]);

        static::assertContains(['field' => $field, 'code' => $code], $result['errors']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidConfigurators(): iterable
    {
        yield 'unknown field' => [['colour' => 1], 'colour', 'unknown'];
        yield 'type' => [['type' => 3], 'type', 'option'];
        yield 'empty name' => [['name' => ' '], 'name', 'required'];
        yield 'public' => [['public' => 1], 'public', 'type'];
        yield 'groups not a list' => [['groups' => ['id' => 1]], 'groups', 'type'];
        yield 'unknown group' => [['groups' => [['id' => 9, 'options' => [11]]]], 'groups.0.id', 'option'];
        yield 'group twice' => [['groups' => [['id' => 1, 'options' => [11]], ['id' => 1, 'options' => [12]]]], 'groups.1.id', 'duplicate'];
        yield 'no options' => [['groups' => [['id' => 1, 'options' => []]]], 'groups.0.options', 'empty'];
        yield 'option of another group' => [['groups' => [['id' => 1, 'options' => [21]]]], 'groups.0.options.0', 'option'];
        yield 'option twice' => [['groups' => [['id' => 1, 'options' => [11, 11]]]], 'groups.0.options.1', 'duplicate'];
        yield 'dependency on itself' => [['dependencies' => [['parentId' => 11, 'childId' => 11]]], 'dependencies.0.childId', 'same'];
        yield 'dependency twice' => [['dependencies' => [['parentId' => 11, 'childId' => 21], ['parentId' => 21, 'childId' => 11]]], 'dependencies.1', 'duplicate'];
        yield 'dependency without child' => [['dependencies' => [['parentId' => 11]]], 'dependencies.0.childId', 'required'];
        yield 'variation without options' => [['priceVariations' => [['options' => [], 'variation' => 1]]], 'priceVariations.0.options', 'required'];
        yield 'variation not selected' => [['priceVariations' => [['options' => [13], 'variation' => 1]]], 'priceVariations.0.options.0', 'option'];
        yield 'variation amount' => [['priceVariations' => [['options' => [11], 'variation' => '1']]], 'priceVariations.0.variation', 'type'];
        yield 'variation too large' => [['priceVariations' => [['options' => [11], 'variation' => 1.0E8]]], 'priceVariations.0.variation', 'max'];
    }

    public function testGenerationDefaults(): void
    {
        $result = ArticleVariantInput::generation(['mode' => 'merge']);

        static::assertSame([], $result['errors']);
        static::assertSame('merge', $result['values']['mode']);
        static::assertSame(0, $result['values']['offset']);
        static::assertSame(ArticleVariantInput::DEFAULT_STEP, $result['values']['limit']);
        static::assertFalse($result['values']['confirmed']);
        static::assertSame(['mainDetail.number', 'n'], $result['values']['commands']);
        static::assertSame(['stock' => true, 'settings' => true, 'basePrice' => true, 'purchasePrice' => true, 'attributes' => true], $result['values']['copy']);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidGenerations')]
    public function testInvalidGeneration(array $body, string $field, string $code): void
    {
        static::assertContains(['field' => $field, 'code' => $code], ArticleVariantInput::generation($body)['errors']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidGenerations(): iterable
    {
        yield 'mode missing' => [[], 'mode', 'required'];
        yield 'mode unknown' => [['mode' => 'append'], 'mode', 'option'];
        yield 'limit too large' => [['mode' => 'merge', 'limit' => 101], 'limit', 'max'];
        yield 'negative offset' => [['mode' => 'merge', 'offset' => -1], 'offset', 'min'];
        yield 'pattern without counter' => [['mode' => 'merge', 'numberPattern' => '{mainDetail.number}.{options.name}'], 'numberPattern', 'pattern'];
        yield 'unknown copy' => [['mode' => 'merge', 'copy' => ['images' => true]], 'copy.images', 'unknown'];
    }

    public function testNumbersAcceptOptionNamesWithoutCounter(): void
    {
        $result = ArticleVariantInput::numbers(['pattern' => '{mainDetail.number}.{options.name}']);

        static::assertSame([], $result['errors']);
        static::assertSame(['mainDetail.number', 'options.name'], $result['values']['commands']);
        static::assertContains(['field' => 'pattern', 'code' => 'required'], ArticleVariantInput::numbers([])['errors']);
        static::assertContains(['field' => 'pattern', 'code' => 'pattern'], ArticleVariantInput::numbers(['pattern' => '{mainDetail.number}'])['errors']);
    }

    public function testMapping(): void
    {
        $result = ArticleVariantInput::mapping(['fields' => ['prices', 'settings'], 'translations' => true, 'variantIds' => [3, 4]]);

        static::assertSame([], $result['errors']);
        static::assertSame(['prices', 'settings'], $result['values']['fields']);
        static::assertTrue($result['values']['translations']);
        static::assertSame([3, 4], $result['values']['variantIds']);

        static::assertContains(['field' => 'fields.0', 'code' => 'option'], ArticleVariantInput::mapping(['fields' => ['images']])['errors']);
        static::assertContains(['field' => 'fields', 'code' => 'required'], ArticleVariantInput::mapping([])['errors']);
    }

    public function testIds(): void
    {
        $errors = [];
        static::assertSame([5, 7], ArticleVariantInput::ids([5, 7, 5], 'variantIds', $errors));
        static::assertSame([], $errors);

        ArticleVariantInput::ids('5', 'variantIds', $errors);
        static::assertSame([['field' => 'variantIds', 'code' => 'type']], $errors);
    }
}
