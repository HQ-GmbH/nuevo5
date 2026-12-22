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

use Nuevo5\AdminApi\FreeText\FieldInput;
use Nuevo5\AdminApi\FreeText\FieldUsages;
use Nuevo5\AdminApi\Http\JsonBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Models\Article\Article;
use Symfony\Component\HttpFoundation\Request;

/**
 * @phpstan-import-type Field from FieldInput
 */
class FreeTextFieldInputTest extends TestCase
{
    private const STORED = [
        'name' => 'material',
        'type' => 'string',
        'entity' => null,
        'options' => [],
        'label' => 'Material',
        'helpText' => '',
        'supportText' => '',
        'position' => 3,
        'displayInBackend' => true,
        'translatable' => false,
        'readOnly' => false,
        'defaultValue' => null,
    ];

    public function testNewFieldGetsDefaults(): void
    {
        $result = self::read(['name' => 'material', 'label' => ' Material '], null);

        static::assertSame([], $result['errors']);
        static::assertSame(['position' => 7] + self::STORED, ['position' => 7] + $result['field']);
        static::assertSame(7, $result['field']['position']);
        static::assertNull($result['translations']);
    }

    public function testNewFieldNeedsNameAndLabel(): void
    {
        static::assertSame([['field' => 'name', 'code' => 'required'], ['field' => 'label', 'code' => 'required']], self::read([], null)['errors']);
    }

    public function testMissingSettingsKeepTheirValue(): void
    {
        $result = self::read(['position' => 5], self::STORED);

        static::assertSame([], $result['errors']);
        static::assertSame(['position' => 5] + self::STORED, ['position' => 5] + $result['field']);
        static::assertSame('material', $result['field']['name']);
    }

    /**
     * Fields of older shops have no label; changing something else must stay possible.
     */
    public function testMissingLabelOfAStoredFieldIsNoError(): void
    {
        static::assertSame([], self::read(['position' => 5, 'label' => ''], ['label' => ''] + self::STORED)['errors']);
        static::assertSame([['field' => 'label', 'code' => 'required']], self::read(['label' => ' '], self::STORED)['errors']);
    }

    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function names(): array
    {
        return [
            'letters, digits, underscore' => ['colour_2', null],
            'upper case' => ['Colour', 'invalid'],
            'one letter' => ['c', 'invalid'],
            'digit first' => ['2colour', 'invalid'],
            'hyphen' => ['my-colour', 'invalid'],
            'umlaut' => ['größe', 'invalid'],
            'line break' => ["colour\n", 'invalid'],
            'SQL' => ['a` TEXT, DROP `attr1', 'invalid'],
            'number' => [5, 'type'],
            'longest' => ['a' . str_repeat('b', 63), null],
            'too long' => ['a' . str_repeat('b', 64), 'too_long'],
            'reserved word' => ['select', 'reserved'],
            'reserved word of the list in mixed case' => ['articletaxid', 'reserved'],
            'variable of PHP' => ['this', 'reserved'],
            'method of the models' => ['one_to_one', 'reserved'],
            'other field' => ['attr1', 'taken'],
            'same property in the model' => ['attr_1', 'similar'],
            'same as an id in mixed case' => ['documentid', 'taken'],
        ];
    }

    #[DataProvider('names')]
    public function testName(mixed $name, ?string $code): void
    {
        static::assertSame($code !== null ? [['field' => 'name', 'code' => $code]] : [], self::read(['name' => $name, 'label' => 'x'], null)['errors']);
    }

    public function testStoredNameStaysValid(): void
    {
        static::assertSame([], self::read(['name' => 'user'], ['name' => 'user'] + self::STORED)['errors']);
    }

    public function testUnknownAndWrongSettings(): void
    {
        static::assertSame([
            ['field' => 'table', 'code' => 'unknown'],
            ['field' => 'type', 'code' => 'option'],
            ['field' => 'helpText', 'code' => 'type'],
            ['field' => 'supportText', 'code' => 'too_long'],
            ['field' => 'translatable', 'code' => 'type'],
            ['field' => 'position', 'code' => 'min'],
        ], self::read(['table' => 'x', 'type' => 'blob', 'helpText' => 5, 'supportText' => str_repeat('a', 501), 'translatable' => 1, 'position' => -1], self::STORED)['errors']);
    }

    public function testCharactersTheTableCannotStore(): void
    {
        static::assertSame([['field' => 'label', 'code' => 'characters']], self::read(['label' => "Farbe \u{1F3A8}"], self::STORED)['errors']);
    }

    public function testOptions(): void
    {
        $result = self::read(['type' => 'combobox', 'options' => [['value' => ' S ', 'label' => 'Klein'], ['value' => 'M', 'label' => 'Mittel']]], self::STORED);
        static::assertSame([], $result['errors']);
        static::assertSame([['value' => 'S', 'label' => 'Klein'], ['value' => 'M', 'label' => 'Mittel']], $result['field']['options']);

        static::assertSame([['field' => 'options', 'code' => 'required']], self::read(['type' => 'combobox'], self::STORED)['errors']);
        static::assertSame([
            ['field' => 'options.1.value', 'code' => 'duplicate'],
            ['field' => 'options.2.label', 'code' => 'required'],
            ['field' => 'options.3', 'code' => 'type'],
        ], self::read(['type' => 'combobox', 'options' => [['value' => 's', 'label' => 'a'], ['value' => 'S', 'label' => 'b'], ['value' => 'L', 'label' => ''], 'x']], self::STORED)['errors']);
        static::assertSame([['field' => 'options', 'code' => 'unsupported']], self::read(['options' => [['value' => 'S', 'label' => 'a']]], self::STORED)['errors']);
    }

    /**
     * The table of the texts takes them for the same name.
     */
    public function testChoicesThatDifferOnlyInAccents(): void
    {
        $options = [['value' => 'Mass', 'label' => 'a'], ['value' => 'Maß', 'label' => 'b'], ['value' => 'Mäss', 'label' => 'c'], ['value' => 'Moss', 'label' => 'd']];
        static::assertSame([
            ['field' => 'options.1.value', 'code' => 'duplicate'],
            ['field' => 'options.2.value', 'code' => 'duplicate'],
        ], self::read(['type' => 'combobox', 'options' => $options], self::STORED)['errors']);

        // A list of the classic module can be saved again, but not with the same value twice
        $stored = ['type' => 'combobox', 'options' => $options] + self::STORED;
        static::assertSame([], self::read(['label' => 'x', 'options' => $options], $stored)['errors']);
        static::assertSame([['field' => 'options.4.value', 'code' => 'duplicate']], self::read(['options' => [...$options, ['value' => 'Moss', 'label' => 'e']]], $stored)['errors']);
    }

    public function testNumberAsNameOfASetting(): void
    {
        $body = JsonBody::decode(Request::create('/', 'PUT', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"5": 1}'));
        static::assertSame([['field' => '5', 'code' => 'unknown']], self::read($body, self::STORED)['errors']);
    }

    public function testFieldInAClassicFilter(): void
    {
        static::assertTrue(FieldUsages::namedInClassicFilter('ismain and ATTRIBUTE.DRESSSIZE = "5"', 'dress_size'));
        static::assertTrue(FieldUsages::namedInClassicFilter('attribute.attr1 ISNULL', 'attr1'));
        static::assertFalse(FieldUsages::namedInClassicFilter('ATTRIBUTE.ATTR10 ISNULL', 'attr1'));
        static::assertFalse(FieldUsages::namedInClassicFilter('ARTICLE.NAME = "attr1"', 'attr1'));
    }

    public function testSettingsOfTheOldTypeAreDropped(): void
    {
        $combobox = ['type' => 'combobox', 'options' => [['value' => 'S', 'label' => 'Klein']]] + self::STORED;
        static::assertSame([], self::read(['type' => 'string'], $combobox)['field']['options']);
        static::assertNull(self::read(['type' => 'float'], ['type' => 'integer', 'defaultValue' => 5] + self::STORED)['field']['defaultValue']);
        static::assertNull(self::read(['type' => 'string'], ['type' => 'single_selection', 'entity' => Article::class] + self::STORED)['field']['entity']);
    }

    public function testEntity(): void
    {
        static::assertSame([['field' => 'entity', 'code' => 'required']], self::read(['type' => 'single_selection'], self::STORED)['errors']);
        static::assertSame([['field' => 'entity', 'code' => 'option']], self::read(['type' => 'multi_selection', 'entity' => 'stdClass'], self::STORED)['errors']);
        static::assertSame([['field' => 'entity', 'code' => 'unsupported']], self::read(['entity' => Article::class], self::STORED)['errors']);
        static::assertSame(Article::class, self::read(['type' => 'single_selection', 'entity' => Article::class], self::STORED)['field']['entity']);
        // A model of a plugin that is no longer offered stays
        static::assertSame([], self::read(['entity' => 'Plugin\Model'], ['type' => 'single_selection', 'entity' => 'Plugin\Model'] + self::STORED)['errors']);
    }

    /**
     * @return array<string, array{string, mixed, mixed, string|null}>
     */
    public static function defaults(): array
    {
        return [
            'integer' => ['integer', 5, 5, null],
            'integer as text' => ['integer', '5', null, 'type'],
            'integer too large' => ['integer', 2147483648, null, 'max'],
            'integer empty' => ['integer', '', null, null],
            'float' => ['float', 5, 5.0, null],
            'boolean' => ['boolean', true, true, null],
            'boolean empty' => ['boolean', null, false, null],
            'date' => ['date', '2026-12-24', '2026-12-24', null],
            'date that does not exist' => ['date', '2026-02-30', null, 'invalid'],
            'german date' => ['date', '24.12.2026', null, 'invalid'],
            'date with time' => ['datetime', '2026-12-24 18:00:00', '2026-12-24 18:00:00', null],
            'text' => ['string', 'x', null, 'unsupported'],
        ];
    }

    #[DataProvider('defaults')]
    public function testDefaultValue(string $type, mixed $value, mixed $expected, ?string $code): void
    {
        $result = self::read(['type' => $type, 'defaultValue' => $value], self::STORED);
        static::assertSame($code !== null ? [['field' => 'defaultValue', 'code' => $code]] : [], $result['errors']);
        static::assertSame($expected, $result['field']['defaultValue']);
    }

    public function testStoredDefaults(): void
    {
        static::assertSame(5, FieldInput::storedDefault('integer', '5'));
        static::assertSame(1.5, FieldInput::storedDefault('float', '1.5'));
        static::assertTrue(FieldInput::storedDefault('boolean', '1'));
        static::assertFalse(FieldInput::storedDefault('boolean', null));
        static::assertSame('2026-12-24', FieldInput::storedDefault('date', "'2026-12-24'"));
        static::assertNull(FieldInput::storedDefault('integer', 'NULL'));
        static::assertNull(FieldInput::storedDefault('string', 'x'));
    }

    public function testTranslations(): void
    {
        $stored = ['type' => 'combobox', 'options' => [['value' => '1', 'label' => 'Rot']]] + self::STORED;
        $result = self::read(['translations' => [
            ['localeId' => 2, 'label' => 'Fabric', 'helpText' => '', 'options' => [['value' => '1', 'label' => 'Red'], ['value' => 'gone', 'label' => 'Gone']]],
        ]], $stored);
        static::assertSame([], $result['errors']);
        static::assertSame([2 => ['label' => 'Fabric', 'helpText' => null, 'supportText' => null, 'options' => [1 => 'Red']]], $result['translations']);

        static::assertSame([
            ['field' => 'translations.0.localeId', 'code' => 'option'],
            ['field' => 'translations.1.label', 'code' => 'too_long'],
            ['field' => 'translations.2.localeId', 'code' => 'duplicate'],
        ], self::read(['translations' => [['localeId' => 99], ['localeId' => 1, 'label' => str_repeat('a', 256)], ['localeId' => 1]]], $stored)['errors']);
    }

    /**
     * @param array<string, mixed> $body
     * @param Field|null           $stored
     *
     * @return array{field: Field, translations: array<int, array{label: string|null, helpText: string|null, supportText: string|null, options: array<string, string>}>|null, errors: list<array{field: string, code: string}>}
     */
    private static function read(array $body, ?array $stored): array
    {
        return FieldInput::read($body, $stored, 7, ['id', 'documentID', 'attr1'], ['select', 'user', 'articleTaxID'], [Article::class], [1, 2]);
    }
}
