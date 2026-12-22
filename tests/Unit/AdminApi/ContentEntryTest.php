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

use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\ContentEntry\EntryCells;
use Nuevo5\AdminApi\ContentEntry\EntryField;
use Nuevo5\AdminApi\ContentEntry\EntryList;
use Nuevo5\AdminApi\ContentEntry\EntryType;
use Nuevo5\AdminApi\ContentType\FieldTypes;
use Nuevo5\AdminApi\ContentType\TypeDefinition;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ListExport\ExportableList;
use Nuevo5\AdminApi\Security\AdminApiContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Field\AceEditor;
use Shopware\Bundle\ContentTypeBundle\Field\CheckboxField;
use Shopware\Bundle\ContentTypeBundle\Field\ComboboxField;
use Shopware\Bundle\ContentTypeBundle\Field\DateField;
use Shopware\Bundle\ContentTypeBundle\Field\IntegerField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaGrid;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ProductField;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ProductGrid;
use Shopware\Bundle\ContentTypeBundle\Field\Shopware\ShopGrid;
use Shopware\Bundle\ContentTypeBundle\Field\TextField;
use Shopware\Bundle\ContentTypeBundle\Field\TinymceField;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

class ContentEntryTest extends TestCase
{
    /**
     * What the table contains must be exactly what the classic backend writes: the shop and plugins read it.
     */
    #[DataProvider('values')]
    public function testStoredFormat(string $type, mixed $api, string|int|null $stored): void
    {
        $field = $this->field($type);
        static::assertSame(['value' => $api], $field->validate($api));
        static::assertSame($stored, $field->toStored($api));
        static::assertSame($api, $field->toApi($stored));
        // PDO gives text or numbers
        static::assertSame($api, $field->toApi($stored === null ? null : (string) $stored));
    }

    /**
     * @return iterable<string, array{string, mixed, string|int|null}>
     */
    public static function values(): iterable
    {
        yield 'text' => ['text', 'Wie?', 'Wie?'];
        yield 'empty text' => ['text', '', ''];
        yield 'number' => ['integer', 0, 0];
        yield 'no number' => ['integer', null, null];
        yield 'yes' => ['checkbox', true, 1];
        yield 'no' => ['checkbox', false, 0];
        yield 'date' => ['date', '2026-12-22', '2026-12-22'];
        yield 'no date' => ['date', null, null];
        yield 'choice' => ['combobox', '10', '10'];
        yield 'no choice' => ['combobox', null, null];
        yield 'medium' => ['media', 7, 7];
        yield 'media' => ['media-grid', [7, 3], '|7|3|'];
        yield 'no media' => ['media-grid', [], null];
        yield 'product by its number' => ['product-field', 'SW-1.2', 'SW-1.2'];
        yield 'products by their numbers' => ['product-grid', ['SW2', '10001'], '|SW2|10001|'];
        yield 'shops' => ['shop-grid', [2], '|2|'];
        yield 'entry' => ['faq-field', 5, '5'];
        yield 'entries' => ['faq-grid', [5, 9], '|5|9|'];
    }

    #[DataProvider('refused')]
    public function testRefusedValues(string $type, mixed $value, string $code, bool $required = false): void
    {
        static::assertSame(['error' => $code], $this->field($type, $required)->validate($value));
    }

    /**
     * @return iterable<string, array{0: string, 1: mixed, 2: string, 3?: bool}>
     */
    public static function refused(): iterable
    {
        yield 'text too long' => ['text', str_repeat('ä', 256), 'length'];
        yield 'text missing' => ['text', ' ', 'required', true];
        yield 'number missing' => ['integer', null, 'required', true];
        yield 'below the minimum' => ['integer', -1, 'min'];
        yield 'number as text' => ['integer', '5', 'type'];
        yield 'yes/no missing' => ['checkbox', null, 'type'];
        yield 'date that does not exist' => ['date', '2026-02-30', 'type'];
        yield 'unknown choice' => ['combobox', '99', 'option'];
        yield 'list missing' => ['media-grid', [], 'required', true];
        yield 'list for one record' => ['media', [1], 'type'];
        yield 'separator in a number' => ['product-grid', ['SW|1'], 'type'];
        // 255 characters are full before the 100 records are reached: never cut off
        yield 'list longer than the column' => ['faq-grid', range(10000, 10060), 'too_many'];
        yield 'emoji in a table without utf8mb4' => ['text', "Hallo \u{1F600}", 'characters'];
        yield 'kind of a plugin' => ['unknown-kind', 'x', 'readOnly'];
    }

    public function testZeroIsAValueOfARequiredNumber(): void
    {
        static::assertSame(['value' => 0], $this->field('integer', true)->validate(0));
        static::assertFalse(EntryField::isEmpty(0));
        static::assertFalse($this->field('checkbox', true)->input()['required'] ?? null, 'The classic backend accepts "no" too');
    }

    public function testColumnsThatCannotBeNull(): void
    {
        $column = ['nullable' => false, 'unicode' => true, 'characters' => 255, 'bytes' => null];
        static::assertSame('', $this->field('product-grid', false, $column)->toStored([]));
        static::assertSame(0, $this->field('media', false, $column)->toStored(null));
        static::assertSame(['error' => 'required'], $this->field('date', false, $column)->validate(null));
    }

    /**
     * Products are stored by their order number, not by the id of the article.
     */
    public function testInputs(): void
    {
        $product = $this->field('product-grid')->input();
        static::assertSame(['entity', 'variant', 'number', true], [$product['type'] ?? null, $product['entity']['type'] ?? null, $product['entity']['key'] ?? null, $product['multiple'] ?? null]);
        static::assertSame('content-type-faq', $this->field('faq-field')->input()['entity']['type'] ?? null);
        static::assertTrue($this->field('aceeditor')->input()['code'] ?? null);
        static::assertSame(0.0, $this->field('integer')->input()['min'] ?? null);
        static::assertNull($this->field('unknown-kind')->input());
        // The choices are a store of Ext JS
        static::assertNull($this->field('combobox', options: [])->input());
    }

    public function testCells(): void
    {
        $context = new AdminApiContext(null, null, static::createStub(Shopware_Components_Acl::class));
        $cells = new EntryCells(new EntityTypeRegistry([], []));
        $type = $this->type([$this->field('text', name: 'title'), $this->field('tinymce', name: 'body'), $this->field('combobox', name: 'topic'), $this->field('faq-grid', name: 'more'), $this->field('checkbox', name: 'top')]);
        $rows = [['title' => '', 'body' => '<p>Eins</p><p>' . str_repeat('x', 300) . '</p>', 'topic' => '10', 'more' => '|3|4|', 'top' => '1']];
        $short = $cells->of($type, $rows, false, $context)[0];
        static::assertStringStartsWith('Eins xxx', (string) $short['body']);
        static::assertSame(200, mb_strlen((string) $short['body']));
        static::assertSame(['Zehn', '3, 4', true], [$short['topic'], $short['more'], $short['top']]);
        static::assertSame("Eins\n" . str_repeat('x', 300), $cells->of($type, $rows, true, $context)[0]['body']);
        static::assertSame('#8', EntryCells::label($type, 8, $short));
    }

    public function testListColumns(): void
    {
        $definition = EntryList::definition($this->type([
            $this->field('text', name: 'my_title'), $this->field('tinymce', name: 'body'), $this->field('faq-grid', name: 'more'), $this->field('product-field', name: 'product'), $this->field('integer', name: 'id`x'),
        ]));
        $columns = array_column($definition->describe()['columns'], null, 'name');
        static::assertSame(['id', 'field.my_title', 'field.body', 'field.more', 'field.product', 'createdAt', 'updatedAt'], array_keys($columns));
        static::assertSame([true, false, false], [$columns['field.my_title']['sortable'], $columns['field.body']['sortable'], $columns['field.more']['sortable']]);
        static::assertSame([true, true, false, true], [$columns['field.my_title']['searchable'], $columns['field.body']['searchable'], $columns['field.more']['searchable'], $columns['field.product']['searchable']]);
        static::assertSame('-id', $definition->describe()['defaultSort']);
        foreach (['sort=field.body', 'sort=password', 'filter[field.unknown]=1', 'filter[field.more]=1'] as $query) {
            $request = Request::create('/?' . $query);
            try {
                $definition->parse($request);
                static::fail($query);
            } catch (ProblemException $exception) {
                static::assertSame(400, $exception->getCode());
            }
        }
    }

    /**
     * The classic backend makes the name from the label, "2026" too; PHP turns such keys into numbers.
     */
    public function testNameOfDigitsAndColumnInAnotherSpelling(): void
    {
        $type = $this->type([$this->field('text', name: '2026'), $this->field('text', name: 'title')]);
        static::assertContains('field.2026', array_column(EntryList::definition($type)->describe()['columns'], 'name'));
        static::assertSame('Alt', $type->row(['id' => 1, '2026' => 'x', 'Title' => 'Alt'])['title']);
        static::assertSame('Neu', $type->row(['title' => 'Neu'])['title']);
    }

    public function testGroupsOfTheDefinition(): void
    {
        static::assertSame(
            [['label' => 'Inhalt', 'fields' => ['a', 'b']], ['label' => '', 'fields' => []]],
            TypeDefinition::sections(['fieldSets' => [['label' => 'Inhalt', 'fields' => [['name' => 'a'], ['name' => 'b']]], ['fields' => 'x'], 'y']])
        );
    }

    /**
     * The right of an export belongs to the content type in its path.
     */
    public function testExportNeedsTheRightOfTheType(): void
    {
        $acl = static::createStub(Shopware_Components_Acl::class);
        $acl->method('hasRole')->willReturn(true);
        $acl->method('has')->willReturn(true);
        $acl->method('isAllowed')->willReturnCallback(static fn (mixed $role, string $resource, string $privilege): bool => $resource === 'customfaq' && $privilege === 'read');
        $identity = new stdClass();
        $identity->role = new Role();
        $context = new AdminApiContext($identity, null, $acl);
        $list = static fn (string $name): ExportableList => new ExportableList('/content-entries/' . $name, 'content_entries.list', new ListExport('eintraege', true, 'custom{name}:read'), new stdClass(), 'list', 'authenticated', ['name' => $name], []);
        static::assertTrue($list('Faq')->isAllowed($context));
        static::assertFalse($list('team')->isAllowed($context));
    }

    /**
     * @param array{nullable: bool, unicode: bool, characters: int|null, bytes: int|null}|null $column
     * @param list<array{value: string, label: string}>|null                                   $options
     */
    private function field(string $type, bool $required = false, ?array $column = null, ?array $options = null, string $name = 'field'): EntryField
    {
        $types = new FieldTypes([
            'text' => TextField::class, 'tinymce' => TinymceField::class, 'aceeditor' => AceEditor::class, 'integer' => IntegerField::class,
            'checkbox' => CheckboxField::class, 'date' => DateField::class, 'combobox' => ComboboxField::class, 'media' => MediaField::class,
            'media-grid' => MediaGrid::class, 'product-field' => ProductField::class, 'product-grid' => ProductGrid::class, 'shop-grid' => ShopGrid::class,
        ]);

        return new EntryField(
            $name,
            'Feld',
            '',
            $types->get($type, ['faq']),
            $required,
            true,
            true,
            false,
            ['min' => 0, 'max' => 20, 'options' => $options ?? [['value' => '', 'label' => '-'], ['value' => '10', 'label' => 'Zehn']]],
            $column ?? ['nullable' => true, 'unicode' => false, 'characters' => \in_array($type, ['tinymce', 'aceeditor'], true) ? null : 255, 'bytes' => \in_array($type, ['tinymce', 'aceeditor'], true) ? 65535 : null]
        );
    }

    /**
     * @param list<EntryField> $fields
     */
    private function type(array $fields): EntryType
    {
        return new EntryType('faq', 'FAQ', true, null, array_column($fields, null, 'name'), [], []);
    }
}
