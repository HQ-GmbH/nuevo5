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

use Nuevo5\AdminApi\ContentType\FieldTypes;
use Nuevo5\AdminApi\ContentType\ReservedNames;
use Nuevo5\AdminApi\ContentType\TypeDefinition;
use Nuevo5\AdminApi\ContentType\TypeInput;
use Nuevo5\AdminApi\ContentType\ValueConversion;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Field\CheckboxField;
use Shopware\Bundle\ContentTypeBundle\Field\ComboboxField;
use Shopware\Bundle\ContentTypeBundle\Field\DateField;
use Shopware\Bundle\ContentTypeBundle\Field\IntegerField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaGrid;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ProductField;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ProductGrid;
use Shopware\Bundle\ContentTypeBundle\Field\TextAreaField;
use Shopware\Bundle\ContentTypeBundle\Field\TextField;

/**
 * Settings of the content types: what is accepted, how the definition is written and what a change does to values.
 */
class ContentTypeInputTest extends TestCase
{
    public function testNewTypeStartsWithTheUsualSettings(): void
    {
        $result = $this->read(['name' => 'faq', 'label' => 'Fragen', 'fields' => [['name' => 'question', 'label' => 'Frage', 'type' => 'text']]]);

        static::assertSame([], $result['errors']);
        static::assertSame(TypeDefinition::DEFAULT_ICON, $result['type']['menuIcon']);
        static::assertSame('Content', $result['type']['menuParent']);
        static::assertSame(200, $result['type']['menuPosition']);
        static::assertSame('index,follow', $result['type']['robots']);
        static::assertFalse($result['type']['showInFrontend']);
    }

    public function testNames(): void
    {
        $field = [['name' => 'question', 'label' => 'Frage', 'type' => 'text']];
        $codes = ['' => 'required', 'FAQ' => 'invalid', 'my-faq' => 'invalid', '1faq' => 'invalid', 'ergroup' => 'reserved', 'product' => 'reserved', 'media' => 'reserved', 'news' => 'taken', str_repeat('a', 51) => 'too_long'];
        foreach ($codes as $name => $code) {
            static::assertSame([['field' => 'name', 'code' => $code]], $this->read(['name' => (string) $name, 'label' => 'x', 'fields' => $field])['errors'], (string) $name);
        }

        $codes = ['id' => 'reserved', 'created_at' => 'reserved', 'rank' => 'reserved', 'select' => 'reserved', 'nuevo5_new_1' => 'reserved', '2024' => 'invalid', 'x` INT' => 'invalid'];
        foreach ($codes as $name => $code) {
            $errors = $this->read(['name' => 'faq', 'label' => 'x', 'fields' => [['name' => (string) $name, 'label' => 'Frage', 'type' => 'text']]])['errors'];
            static::assertSame([['field' => 'fields.0.name', 'code' => $code]], $errors, (string) $name);
        }
    }

    public function testFieldsAreChecked(): void
    {
        static::assertSame([['field' => 'fields', 'code' => 'required']], $this->read(['name' => 'faq', 'label' => 'x', 'fields' => []])['errors']);

        $errors = $this->read(['name' => 'faq', 'label' => 'x', 'fields' => [
            ['name' => 'question', 'label' => 'Frage', 'type' => 'text'],
            ['name' => 'question', 'label' => 'frage', 'type' => 'unknown'],
            ['name' => 'number', 'label' => 'Zahl', 'type' => 'integer', 'min' => 5, 'max' => 1],
            ['name' => 'choice', 'label' => 'Auswahl', 'type' => 'combobox', 'options' => []],
        ]])['errors'];
        static::assertContains(['field' => 'fields.1.name', 'code' => 'duplicate'], $errors);
        static::assertContains(['field' => 'fields.1.label', 'code' => 'duplicate'], $errors);
        static::assertContains(['field' => 'fields.1.type', 'code' => 'option'], $errors);
        static::assertContains('order', array_column($errors, 'code'));
        static::assertContains(['field' => 'fields.3.options', 'code' => 'required'], $errors);
    }

    public function testShownTypeNeedsTitleTextAndPicture(): void
    {
        $body = ['name' => 'faq', 'label' => 'x', 'showInFrontend' => true, 'fields' => [
            ['name' => 'question', 'label' => 'Frage', 'type' => 'text'],
            ['name' => 'picture', 'label' => 'Bild', 'type' => 'media'],
        ]];
        static::assertSame(['titleField', 'descriptionField', 'imageField'], array_column($this->read($body)['errors'], 'field'));

        $views = ['titleField' => 'question', 'descriptionField' => 'question', 'imageField' => 'picture'];
        static::assertSame([], $this->read($body + $views)['errors']);
        static::assertSame([['field' => 'imageField', 'code' => 'unsuitable']], $this->read($body + ['imageField' => 'question'] + $views)['errors']);
        static::assertSame([['field' => 'titleField', 'code' => 'option']], $this->read($body + ['titleField' => 'gone'] + $views)['errors']);
    }

    public function testSearchingAndListingIsNotPossibleForLinks(): void
    {
        $type = $this->read(['name' => 'faq', 'label' => 'x', 'fields' => [
            ['name' => 'product', 'label' => 'Artikel', 'type' => 'product-field', 'searchable' => true, 'showListing' => true],
        ]])['type'];

        static::assertFalse($type['fields'][0]['searchable']);
        static::assertFalse($type['fields'][0]['showListing']);
    }

    /**
     * What the form does not know must survive: settings of plugins, groups of fields, positions.
     */
    public function testDefinitionKeepsUnknownSettingsAndGroups(): void
    {
        $config = [
            'name' => 'Rezepte', 'internalName' => 'recipe', 'custom' => ['a' => 1], 'menuIcon' => 'my-icon', 'viewTitleFieldName' => 'title',
            'fieldSets' => [
                ['label' => 'Allgemein', 'options' => ['x' => 1], 'fields' => [['name' => 'title', 'label' => 'Titel', 'type' => 'text', 'custom' => ['b' => 2]]]],
                ['label' => 'Weitere', 'options' => [], 'fields' => [['name' => 'time', 'label' => 'Zeit', 'type' => 'integer'], ['name' => 'old', 'label' => 'Alt', 'type' => 'text']]],
            ],
        ];
        $config['fields'] = array_merge(...array_column($config['fieldSets'], 'fields'));
        $type = TypeDefinition::read('recipe', $config);
        static::assertSame(['title', 'time', 'old'], array_column($type['fields'], 'name'));

        [$title, $time] = $type['fields'];
        $title['label'] = 'Name';
        $type['fields'] = [$title, $time];
        $written = TypeDefinition::write($type, $config);

        static::assertSame(['a' => 1], $written['custom']);
        static::assertSame('my-icon', $written['menuIcon']);
        static::assertCount(2, $written['fieldSets']);
        static::assertSame('Allgemein', $written['fieldSets'][0]['label']);
        static::assertSame('Name', $written['fieldSets'][0]['fields'][0]['label']);
        static::assertSame(['b' => 2], $written['fieldSets'][0]['fields'][0]['custom']);
        static::assertSame(['time'], array_column($written['fieldSets'][1]['fields'], 'name'));
        static::assertSame($type, TypeDefinition::read('recipe', $written));
    }

    public function testConversions(): void
    {
        $types = $this->types();
        $between = static fn (string $from, string $to): ValueConversion => ValueConversion::between($types->get($from, ['faq', 'news']), $types->get($to, ['faq', 'news']));

        static::assertTrue($between('text', 'combobox')->keepsColumn());
        static::assertTrue($between('product-field', 'product-field')->keepsColumn());
        // Another kind of record: the numbers would point to something else
        static::assertSame($between('product-field', 'media')->filled, $between('product-field', 'media')->lost);
        static::assertSame($between('faq-field', 'news-field')->filled, $between('faq-field', 'news-field')->lost);
        static::assertSame($between('text', 'media')->filled, $between('text', 'media')->lost);
        // One of many
        static::assertSame('0', $between('product-field', 'product-grid')->lost);
        static::assertSame('0', $between('product-grid', 'product-field')->lost);
        static::assertNotSame('0', $between('product-grid', 'product-field')->shortened);
        static::assertNotSame('0', $between('textarea', 'text')->shortened);
        static::assertNotSame('0', $between('text', 'integer')->lost);
        static::assertSame('0', $between('integer', 'text')->lost);
    }

    /**
     * Translated values are not in the column, so a longer or shorter column does not matter to them.
     */
    public function testTranslationsSurviveAChangeToAnotherText(): void
    {
        $types = $this->types();
        $keeps = static fn (string $from, string $to): bool => ValueConversion::between($types->get($from, []), $types->get($to, []))->keepsTranslations();

        static::assertTrue($keeps('text', 'textarea'));
        static::assertTrue($keeps('textarea', 'text'));
        static::assertTrue($keeps('integer', 'text'));
        static::assertFalse($keeps('text', 'integer'));
        static::assertFalse($keeps('text', 'media'));
        static::assertFalse($keeps('product-grid', 'product-field'));
    }

    /**
     * The form sends no limits for a kind of input only a plugin knows.
     */
    public function testSettingsOfAnUnknownKindStay(): void
    {
        $config = ['name' => 'Rezepte', 'fieldSets' => [['fields' => [['name' => 'stars', 'label' => 'Sterne', 'type' => 'plugin-stars', 'options' => ['minValue' => 0.5, 'maxValue' => 5, 'step' => 0.5]]]]]];
        $stored = TypeDefinition::read('recipe', $config);
        $field = ['name' => 'stars', 'label' => 'Bewertung', 'type' => 'plugin-stars', 'min' => null, 'max' => null, 'options' => []];
        $result = TypeInput::read(['fields' => [$field]], $stored, $this->types(), ['recipe'], ['Content']);
        static::assertSame([], $result['errors']);

        $written = TypeDefinition::write($result['type'], $config)['fieldSets'][0]['fields'][0];
        static::assertSame('Bewertung', $written['label']);
        static::assertSame(['minValue' => 0.5, 'maxValue' => 5, 'step' => 0.5], $written['options']);

        // Another kind of input does not take them over
        $result = TypeInput::read(['fields' => [['type' => 'text'] + $field]], $stored, $this->types(), ['recipe'], ['Content']);
        static::assertSame(['step' => 0.5], TypeDefinition::write($result['type'], $config)['fieldSets'][0]['fields'][0]['options']);
    }

    /**
     * A type named like an existing page of the shop would replace it: "Custom" + "erGroup".
     */
    public function testControllersOfTheCoreAreReserved(): void
    {
        $files = glob(__DIR__ . '/../../../engine/Shopware/Controllers/*/Custom*.php');
        static::assertNotEmpty($files);
        foreach ($files as $file) {
            $name = strtolower(substr(basename($file, '.php'), 6));
            static::assertTrue($name === '' || ReservedNames::isType($name), $name);
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{type: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    private function read(array $body): array
    {
        return TypeInput::read($body, null, $this->types(), ['news'], ['Content', 'Marketing']);
    }

    private function types(): FieldTypes
    {
        return new FieldTypes([
            'text' => TextField::class,
            'textarea' => TextAreaField::class,
            'integer' => IntegerField::class,
            'checkbox' => CheckboxField::class,
            'date' => DateField::class,
            'combobox' => ComboboxField::class,
            'media' => MediaField::class,
            'media-grid' => MediaGrid::class,
            'product-field' => ProductField::class,
            'product-grid' => ProductGrid::class,
        ]);
    }
}
