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

use Nuevo5\AdminApi\Form\AttributeFieldMapper;
use PHPUnit\Framework\TestCase;

/**
 * Field descriptions of free text fields (C2c).
 */
class AttributeFieldMapperTest extends TestCase
{
    public function testStringField(): void
    {
        $field = self::field(['helpText' => '<b>Hilfe</b>', 'supportText' => 'Unterstützung']);
        static::assertSame('text', $field['type']);
        static::assertSame('Bezeichnung', $field['label']);
        static::assertSame("Hilfe\nUnterstützung", $field['help']);
        static::assertSame('record', $field['scope']);
        static::assertFalse($field['required']);
        static::assertSame(AttributeFieldMapper::STRING_LENGTH, $field['maxLength']);
        static::assertFalse($field['readOnly']);
        static::assertTrue($field['translatable']);
        static::assertSame('Vorgabe', $field['default']);
    }

    public function testTypes(): void
    {
        $expected = [
            'text' => 'textarea',
            'html' => 'html',
            'integer' => 'integer',
            'float' => 'float',
            'boolean' => 'boolean',
            'date' => 'date',
            'datetime' => 'datetime',
        ];
        foreach ($expected as $type => $fieldType) {
            static::assertSame($fieldType, self::field(['type' => $type])['type'], $type);
        }
        static::assertArrayNotHasKey('maxLength', self::field(['type' => 'integer']));
    }

    public function testLabelFallsBackToColumnName(): void
    {
        static::assertSame('attr7', self::field(['label' => null])['label']);
        static::assertSame('attr7', self::field(['label' => ''])['label']);
    }

    public function testCombobox(): void
    {
        $options = AttributeFieldMapper::options('[{"key":"red","value":"Rot"},{"key":2,"value":"<i>Zwei</i>"},{"key":"x"},{"value":"ohne key"},"kaputt"]');
        static::assertSame([
            ['value' => 'red', 'label' => 'Rot'],
            ['value' => '2', 'label' => '<i>Zwei</i>'],
            ['value' => 'x', 'label' => 'x'],
        ], $options);

        $field = self::field(['type' => 'combobox', 'options' => $options, 'readonly' => true]);
        static::assertSame('select', $field['type']);
        static::assertFalse($field['multiple']);
        static::assertTrue($field['readOnly']);
        static::assertSame('Zwei', $field['options'][1]['label']);

        static::assertSame([], AttributeFieldMapper::options(null));
        static::assertSame([], AttributeFieldMapper::options('kein json'));
    }

    public function testRecordSelectionsAreUnsupported(): void
    {
        foreach (['single_selection', 'multi_selection', 'unbekannt'] as $type) {
            static::assertSame(
                ['unsupported' => ['name' => 'attr7', 'label' => 'Bezeichnung', 'reason' => 'type']],
                AttributeFieldMapper::map(self::attribute(['type' => $type]))
            );
        }
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function field(array $overrides): array
    {
        $result = AttributeFieldMapper::map(self::attribute($overrides));
        static::assertArrayHasKey('field', $result);

        return $result['field'];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array{name: string, type: string, label: string|null, helpText: string|null, supportText: string|null, readonly: bool, translatable: bool, defaultValue: mixed, options: list<array{value: string, label: string}>}
     */
    private static function attribute(array $overrides): array
    {
        /** @var array{name: string, type: string, label: string|null, helpText: string|null, supportText: string|null, readonly: bool, translatable: bool, defaultValue: mixed, options: list<array{value: string, label: string}>} $attribute */
        $attribute = $overrides + ['name' => 'attr7', 'type' => 'string', 'label' => 'Bezeichnung', 'helpText' => null, 'supportText' => null, 'readonly' => false, 'translatable' => true, 'defaultValue' => 'Vorgabe', 'options' => []];

        return $attribute;
    }
}
