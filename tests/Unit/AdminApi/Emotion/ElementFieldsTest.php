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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use LogicException;
use Nuevo5\AdminApi\Emotion\ElementFields;
use Nuevo5\AdminApi\Emotion\EmotionFieldMapper;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\AdminApi\Entity\EntityType;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;

/**
 * What a plugin may change in the fields of its element, and what is refused (docs/plugins/einkaufswelt-elemente.md).
 */
class ElementFieldsTest extends TestCase
{
    private const FIELD = [
        'valueType' => '', 'label' => 'Label', 'supportText' => 'Support', 'helpTitle' => '', 'helpText' => '', 'defaultValue' => '', 'required' => false,
        'translatable' => false, 'position' => null, 'store' => '', 'displayField' => '', 'valueField' => '',
    ];

    public function testChangesReplaceOnlyWhatWasNamed(): void
    {
        $fields = $this->fields();
        $changed = $this->change([
            'table' => ['type' => 'select', 'options' => [['value' => 1, 'label' => 'One'], ['value' => '01', 'label' => 'Zero one']], 'label' => 'Table', 'required' => true],
            'text' => ['type' => 'textarea', 'visibleWhen' => [['field' => 'table', 'op' => 'eq', 'value' => '01']]] + $fields[1]['form'],
            'records' => ['type' => 'entity', 'entity' => ['type' => 'n5-table', 'key' => 'id'], 'multiple' => true],
            'list' => ['type' => 'json'],
            'hidden' => ['readOnly' => false] + $fields[4]['form'],
        ]);
        static::assertSame([null, 'unknown_store'], [$fields[0]['form'], $fields[0]['reason']]);
        static::assertSame(
            ['type' => 'select', 'options' => [['value' => '1', 'label' => 'One'], ['value' => '01', 'label' => 'Zero one']], 'multiple' => false, 'name' => 'table', 'label' => 'Table', 'help' => 'Support', 'required' => true, 'scope' => 'record', 'default' => '01', 'readOnly' => false, 'translatable' => false],
            $changed['table']['form']
        );
        static::assertNull($changed['table']['reason']);
        static::assertSame(['textarea', 'Label', 65535], [$changed['text']['form']['type'], $changed['text']['form']['label'], $changed['text']['form']['maxLength']]);
        static::assertSame([true, 100, 'n5-table'], [$changed['records']['form']['multiple'], $changed['records']['form']['maxItems'], $changed['records']['form']['entity']['type']]);
        static::assertSame([], $changed['list']['form']['default']);
        static::assertSame([false, true, 'text', 'Use <b>'], [$changed['hidden']['form']['readOnly'], $changed['hidden']['form']['hidden'], $changed['hidden']['form']['type'], $changed['hidden']['form']['label']]);
        static::assertSame($fields, array_values($this->change([])), 'nothing changed');
    }

    /**
     * @param array<string, mixed> $changes form by field name
     */
    #[DataProvider('mistakes')]
    public function testMistakesAreRefused(array $changes): void
    {
        $this->expectException(LogicException::class);
        $this->change($changes);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function mistakes(): iterable
    {
        yield 'no type' => [['table' => ['label' => 'x']]];
        yield 'unknown type' => [['table' => ['type' => 'password']]];
        yield 'select without options' => [['table' => ['type' => 'select']]];
        yield 'the same value twice' => [['table' => ['type' => 'select', 'options' => [['value' => 1, 'label' => 'a'], ['value' => '1', 'label' => 'b']]]]];
        yield 'unknown records' => [['table' => ['type' => 'entity', 'entity' => ['type' => 'n5-other', 'key' => 'id']]]];
        yield 'unknown key' => [['table' => ['type' => 'entity', 'entity' => ['type' => 'n5-table', 'key' => 'number']]]];
        yield 'list that is stored as text' => [['table' => ['type' => 'json']]];
        yield 'text that is stored as a list' => [['list' => ['type' => 'text']]];
        yield 'several values of a text' => [['text' => ['type' => 'text', 'multiple' => true]]];
        yield 'other settings' => [['table' => ['type' => 'text', 'maxLength' => 5]]];
        yield 'another name' => [['text' => ['name' => 'other']]];
        yield 'condition with an unknown field' => [['text' => ['visibleWhen' => [['field' => 'nothing', 'op' => 'notEmpty']]]]];
        yield 'condition that is no list' => [['text' => ['visibleWhen' => ['field' => 'text', 'op' => 'notEmpty']]]];
        yield 'conditions in a circle' => [['text' => ['visibleWhen' => [['field' => 'text', 'op' => 'notEmpty']]]]];
        yield 'choice of a radio group' => [['radio' => ['label' => 'x']]];
        yield 'no array' => [['text' => 'text']];
    }

    public function testFieldsCannotBeAddedOrRemoved(): void
    {
        $fields = $this->fields();
        $this->expectException(LogicException::class);
        $this->elementFields()->change($fields, \array_slice($fields, 1));
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, array<string, mixed>> by name
     */
    private function change(array $changes): array
    {
        $fields = $this->fields();
        $sent = array_map(static fn (array $field): array => \array_key_exists($field['name'], $changes) ? ['form' => $changes[$field['name']]] + $field : $field, $fields);

        return array_column($this->elementFields()->change($fields, $sent), null, 'name');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fields(): array
    {
        $mapper = new EmotionFieldMapper(new ContentTypes(static::createStub(TypeProvider::class)));

        return $mapper->describe([
            'id' => 1, 'xType' => 'n5-size', 'name' => 'Size', 'cls' => '', 'plugin' => null,
            'fields' => [
                ['id' => 1, 'name' => 'table', 'xType' => 'combobox', 'store' => 'Shopware.apps.N5.store.Table', 'defaultValue' => '01'] + self::FIELD,
                ['id' => 2, 'name' => 'text', 'xType' => 'textfield'] + self::FIELD,
                ['id' => 3, 'name' => 'records', 'xType' => 'n5-records'] + self::FIELD,
                ['id' => 4, 'name' => 'list', 'xType' => 'hiddenfield', 'valueType' => 'json'] + self::FIELD,
                ['id' => 5, 'name' => 'hidden', 'xType' => 'hiddenfield', 'label' => 'Use &lt;b&gt;'] + self::FIELD,
                ['id' => 6, 'name' => 'radio', 'xType' => 'radiofield', 'defaultValue' => 'a'] + self::FIELD,
            ],
        ], static fn (string $namespace, string $name, string $default): string => $default)['fields'];
    }

    private function elementFields(): ElementFields
    {
        $type = static::createStub(EntityType::class);
        $type->method('name')->willReturn('n5-table');
        $type->method('keys')->willReturn(['id']);
        $type->method('rights')->willReturn(null);

        return new ElementFields(new EntityTypeRegistry([$type], []));
    }
}
