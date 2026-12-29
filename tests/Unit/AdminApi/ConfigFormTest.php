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

use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\AdminApi\Form\FieldValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Plugin\XmlReader\XmlConfigReader;

/**
 * Field descriptions from configuration elements and the server-side check of values (C2a).
 */
class ConfigFormTest extends TestCase
{
    public function testTextPasswordAndNumbers(): void
    {
        $text = self::map(['type' => 'text', 'options' => ['maxLength' => 20], 'description' => '<b>Adresse</b> der&nbsp;API<br>zweite Zeile']);
        static::assertSame('text', $text['type']);
        static::assertSame(20, $text['maxLength']);
        static::assertSame("Adresse der\u{a0}API\nzweite Zeile", $text['help']);
        static::assertSame('shop', $text['scope']);

        $password = self::map(['type' => 'text', 'value' => 'geheim', 'options' => ['inputType' => 'password']]);
        static::assertSame('password', $password['type']);
        static::assertNull($password['default'], 'the default of a password is not sent either');

        static::assertSame('float', self::map(['type' => 'number', 'options' => ['minValue' => 1, 'maxValue' => '10']])['type']);
        $integer = self::map(['type' => 'number', 'options' => ['allowDecimals' => false, 'minValue' => 1]]);
        static::assertSame('integer', $integer['type']);
        static::assertSame(1.0, $integer['min']);

        static::assertSame('global', self::map(['type' => 'boolean', 'scope' => 0])['scope']);
    }

    public function testSelectWithTranslatedOptions(): void
    {
        $store = [['a', ['de' => 'Erste', 'en' => 'First']], ['b', ['en' => 'Second']], [3, 'Third <i>x</i>']];
        $field = self::map(['type' => 'select', 'options' => ['store' => $store, 'multiSelect' => true]], 'de_DE');
        static::assertTrue($field['multiple']);
        static::assertSame([
            ['value' => 'a', 'label' => 'Erste'],
            ['value' => 'b', 'label' => 'Second'],
            ['value' => 3, 'label' => 'Third x'],
        ], $field['options']);

        static::assertSame('First', ConfigFieldMapper::choices($store, 'en_GB')[0]['label'] ?? null);
    }

    public function testDateTimeAndIntervalElements(): void
    {
        static::assertSame('date', self::map(['type' => 'date'])['type']);
        static::assertSame('datetime', self::map(['type' => 'datetime'])['type']);
        static::assertSame('time', self::map(['type' => 'time'])['type']);
        $interval = self::map(['type' => 'interval', 'value' => '3600']);
        static::assertSame('interval', $interval['type']);
        static::assertSame(3600, $interval['default']);
        static::assertSame('2026-12-17', self::map(['type' => 'date', 'value' => '2026-12-17'])['default']);
        static::assertSame('10:30:00', self::map(['type' => 'time', 'value' => '10:30'])['default']);
    }

    /**
     * Values as the Ext JS backend stores them (Ext.JSON.encodeDate, time fields on 1 January 2008).
     *
     * @return iterable<string, array{0: string, 1: mixed, 2: mixed, 3: mixed}>
     */
    public static function storedValues(): iterable
    {
        yield 'date' => ['date', '2026-12-17T00:00:00', '2026-12-17', '2026-12-17T00:00:00'];
        yield 'date from config.xml' => ['date', '2026-12-17', '2026-12-17', '2026-12-17T00:00:00'];
        yield 'datetime' => ['datetime', '2026-12-17T10:30:05', '2026-12-17 10:30:05', '2026-12-17T10:30:05'];
        yield 'time' => ['time', '2008-01-01T07:05:00', '07:05:00', '2008-01-01T07:05:00'];
        yield 'interval' => ['interval', 86400, 86400, 86400];
        yield 'interval as text' => ['interval', '600', 600, 600];
    }

    #[DataProvider('storedValues')]
    public function testStoredValuesAsInExtJs(string $type, mixed $stored, mixed $api, mixed $written): void
    {
        static::assertSame($api, ConfigValueFormat::toApi($type, $stored));
        static::assertSame($written, ConfigValueFormat::toStorage($type, $api));
    }

    /**
     * What forms of old plugins, config.xml and the Ext JS backend leave in the database, and what the API answers.
     *
     * @return iterable<string, array{0: array<string, mixed>, 1: mixed, 2: mixed}>
     */
    public static function looselyStoredValues(): iterable
    {
        $boolean = ['type' => 'boolean'];
        foreach ([[true, true], [1, true], ['1', true], [false, false], [0, false], ['0', false], ['', false]] as [$stored, $api]) {
            yield 'boolean ' . var_export($stored, true) => [$boolean, $stored, $api];
            yield 'checkbox ' . var_export($stored, true) => [['type' => 'checkbox'], $stored, $api];
        }
        $integer = ['type' => 'number', 'options' => ['allowDecimals' => false]];
        yield 'integer as text' => [$integer, '30', 30];
        yield 'number as text' => [['type' => 'number'], '7.5', 7.5];
        yield 'number with comma' => [['type' => 'number'], '7,5', 7.5];
        yield 'text that looks like a number' => [['type' => 'text'], 12345, '12345'];
        $select = ['type' => 'select', 'options' => ['store' => [['100', 'Small'], ['200', 'Large']]]];
        yield 'option as number' => [$select, 200, '200'];
        yield 'option as text' => [$select, '200', '200'];
        foreach ([[1.5, ['1.00', '1.50'], '1.50'], [true, ['true', 'false'], 'true'], [false, ['true', 'false'], 'false']] as [$default, $options, $api]) {
            yield 'option ' . $api . ' of a config.xml' => [['type' => 'select', 'options' => ['store' => array_map(static fn (string $option): array => [$option, $option], $options)]], $default, $api];
        }
        yield 'option that is a number' => [['type' => 'select', 'options' => ['store' => [[0, 'No'], [1, 'Yes']]]], '1', 1];
        yield 'options as numbers' => [['options' => ['multiSelect' => true] + $select['options']] + $select, [200, '100'], ['200', '100']];
        yield 'no options' => [['options' => ['multiSelect' => true] + $select['options']] + $select, '', []];
    }

    /**
     * @param array<string, mixed> $element
     */
    #[DataProvider('looselyStoredValues')]
    public function testTheApiAcceptsWhatItAnswers(array $element, mixed $stored, mixed $api): void
    {
        $field = self::map(['value' => $stored] + $element);

        static::assertSame($api, $field['default']);
        static::assertSame($api, ConfigValueFormat::toApi($field['type'], $stored, $field));
        static::assertSame(['value' => $api], FieldValidator::validate($field, $api, true));
    }

    public function testNoValueStaysNoValue(): void
    {
        foreach (['boolean', 'number', 'text', 'select'] as $type) {
            static::assertNull(self::map(['type' => $type, 'options' => ['store' => [['a', 'A']]]])['default'], $type);
        }
    }

    public function testDefaultOfASelectionInConfigXmlIsOneOfItsOptions(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'n5-config');
        file_put_contents($file, '<?xml version="1.0" encoding="utf-8"?><config><elements><element type="select"><name>size</name><label>Size</label><value>200</value>'
            . '<store><option><value>100</value><label>Small</label></option><option><value>200</value><label>Large</label></option></store></element></elements></config>');
        try {
            $element = (new XmlConfigReader())->read($file)['elements'][0];
        } finally {
            unlink($file);
        }
        static::assertSame(200, $element['value']);

        $field = self::map(['type' => 'select', 'value' => $element['value'], 'options' => ['store' => $element['store']]]);
        static::assertContains($field['default'], array_column($field['options'], 'value'));
        static::assertSame('Large', array_column($field['options'], 'label', 'value')[$field['default']]);
    }

    public function testUnreadableStoredValues(): void
    {
        static::assertNull(ConfigValueFormat::toApi('date', 'gestern'));
        static::assertNull(ConfigValueFormat::toApi('time', '2008-01-01T25:00:00'));
        static::assertNull(ConfigValueFormat::toApi('interval', 'oft'));
        static::assertNull(ConfigValueFormat::toApi('interval', -5));
        static::assertNull(ConfigValueFormat::toStorage('date', null));
        static::assertSame('Text', ConfigValueFormat::toApi('text', 'Text'));
    }

    public function testSelectionsOfMediaAndRecords(): void
    {
        $media = self::map(['type' => 'mediaselection', 'value' => 'media/image/a.png']);
        static::assertSame(['media', false, 'media/image/a.png'], [$media['type'], $media['multiple'], $media['default']]);
        static::assertSame(['accept' => 'any', 'albumId' => null, 'store' => 'path', 'allowExternal' => false], $media['media']);

        $category = self::map(['type' => 'combo', 'value' => '3', 'options' => ['store' => 'Shopware.apps.Base.store.Category']]);
        static::assertSame(['entity', false, 3], [$category['type'], $category['multiple'], $category['default']]);
        static::assertSame('{"type":"category","key":"id","sortable":false,"filter":{}}', json_encode($category['entity']));

        $categories = self::map(['type' => 'select', 'value' => [3, '5'], 'options' => ['store' => 'base.Category', 'multiSelect' => true]]);
        static::assertSame([true, 100, [3, 5]], [$categories['multiple'], $categories['maxItems'], $categories['default']]);
        static::assertSame([], self::map(['type' => 'select', 'options' => ['store' => 'base.Category', 'multiSelect' => true]])['default']);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string|null}>
     */
    public static function headings(): iterable
    {
        yield 'with a line' => ['button', '--- Zugangsdaten: Allgemein ---', 'Zugangsdaten: Allgemein'];
        yield 'long line' => ['button', str_repeat('-', 87) . ' E-Mails ' . str_repeat('-', 87), 'E-Mails'];
        yield 'other characters' => ['Button', ' == <b>Apple Pay</b> == ', 'Apple Pay'];
        yield 'dash' => ['button', '—— Größe & Farbe ——', 'Größe & Farbe'];
        yield 'only a line' => ['button', '----------', ''];
        yield 'button with a function' => ['button', '>> Benutzeranleitung öffnen', null];
        yield 'line on one side' => ['button', '-- Test', null];
        yield 'no text' => ['button', '', null];
        yield 'other element' => ['text', '--- Text ---', null];
    }

    #[DataProvider('headings')]
    public function testHeadings(string $type, string $label, ?string $expected): void
    {
        static::assertSame($expected, ConfigFieldMapper::heading(['type' => $type, 'label' => $label]));
        static::assertNull(ConfigFieldMapper::heading(['type' => $type, 'label' => $label, 'options' => ['handler' => 'function () {}']]), 'a button that does something');
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function unsupportedElements(): iterable
    {
        yield 'media with another value' => [['type' => 'mediaselection', 'options' => ['valueField' => 'virtualPath']], 'extjs'];
        yield 'tree' => [['type' => 'selecttree'], 'type'];
        yield 'button' => [['type' => 'button'], 'type'];
        yield 'unknown' => [['type' => 'something'], 'type'];
        yield 'store in Ext JS' => [['type' => 'combo', 'options' => ['store' => 'Shopware.apps.Base.store.Unknown']], 'extjs'];
        yield 'store with another value' => [['type' => 'combo', 'options' => ['store' => 'base.Category', 'valueField' => 'name']], 'extjs'];
        yield 'store of a plugin' => [['type' => 'combo', 'options' => ['store' => 'Shopware.apps.Example.store.Category']], 'extjs'];
        yield 'labels from snippets' => [['type' => 'select', 'options' => ['store' => [[1, 'a']], 'translateUsingSnippets' => true]], 'extjs'];
        yield 'own xtype' => [['type' => 'text', 'options' => ['xtype' => 'my-field']], 'extjs'];
        yield 'handler' => [['type' => 'boolean', 'options' => ['handler' => 'function () {}']], 'extjs'];
    }

    /**
     * @param array<string, mixed> $element
     */
    #[DataProvider('unsupportedElements')]
    public function testUnsupportedElements(array $element, string $reason): void
    {
        $result = ConfigFieldMapper::map(self::element($element), 'de_DE');
        static::assertArrayHasKey('unsupported', $result);
        static::assertSame($reason, $result['unsupported']['reason']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: mixed, 2: bool, 3: array<string, mixed>}>
     */
    public static function values(): iterable
    {
        $text = ['type' => 'text', 'required' => true, 'maxLength' => 5];
        yield 'text ok' => [$text, 'abc', true, ['value' => 'abc']];
        yield 'text too long' => [$text, 'abcdef', true, ['error' => 'length']];
        yield 'text required' => [$text, '  ', true, ['error' => 'required']];
        yield 'text required only for shop 1' => [$text, '', false, ['value' => '']];
        yield 'text not a string' => [$text, 5, true, ['error' => 'type']];
        yield 'boolean' => [['type' => 'boolean'], false, true, ['value' => false]];
        yield 'boolean as text' => [['type' => 'boolean'], 'true', true, ['error' => 'type']];
        $integer = ['type' => 'integer', 'min' => 1.0, 'max' => 10.0];
        yield 'integer ok' => [$integer, 10, true, ['value' => 10]];
        yield 'integer as float' => [$integer, 2.5, true, ['error' => 'type']];
        yield 'integer below min' => [$integer, 0, true, ['error' => 'min']];
        yield 'integer above max' => [$integer, 11, true, ['error' => 'max']];
        yield 'float accepts integer' => [['type' => 'float'], 3, true, ['value' => 3]];
        yield 'float as text' => [['type' => 'float'], '3', true, ['error' => 'type']];
        $select = ['type' => 'select', 'required' => true, 'multiple' => false, 'options' => [['value' => '1', 'label' => 'a'], ['value' => 'b', 'label' => 'b']]];
        yield 'select keeps stored type' => [$select, 1, true, ['value' => '1']];
        yield 'select unknown option' => [$select, 'c', true, ['error' => 'option']];
        yield 'select required' => [$select, '', true, ['error' => 'required']];
        $multi = ['multiple' => true] + $select;
        yield 'multi ok' => [$multi, ['b', '1'], true, ['value' => ['b', '1']]];
        yield 'multi unknown option' => [$multi, ['b', 'x'], true, ['error' => 'option']];
        yield 'multi not a list' => [$multi, 'b', true, ['error' => 'type']];
        yield 'multi required' => [$multi, [], true, ['error' => 'required']];
        yield 'date' => [['type' => 'date'], '2026-02-28', true, ['value' => '2026-02-28']];
        yield 'date empty' => [['type' => 'date'], '', true, ['value' => null]];
        yield 'date required' => [['type' => 'date', 'required' => true], '', true, ['error' => 'required']];
        yield 'date not existing' => [['type' => 'date'], '2026-02-30', true, ['error' => 'type']];
        yield 'date other format' => [['type' => 'date'], '28.02.2026', true, ['error' => 'type']];
        yield 'date with time' => [['type' => 'date'], '2026-02-28 10:00:00', true, ['error' => 'type']];
        yield 'date not a string' => [['type' => 'date'], 20260228, true, ['error' => 'type']];
        yield 'datetime' => [['type' => 'datetime'], '2026-02-28 23:59:00', true, ['value' => '2026-02-28 23:59:00']];
        yield 'datetime without seconds' => [['type' => 'datetime'], '2026-02-28 23:59', true, ['error' => 'type']];
        yield 'datetime invalid hour' => [['type' => 'datetime'], '2026-02-28 24:10:00', true, ['error' => 'type']];
        yield 'time' => [['type' => 'time'], '07:05:00', true, ['value' => '07:05:00']];
        yield 'time without seconds' => [['type' => 'time'], '07:05', true, ['error' => 'type']];
        yield 'time invalid' => [['type' => 'time'], '25:00:00', true, ['error' => 'type']];
        yield 'interval' => [['type' => 'interval'], 3600, true, ['value' => 3600]];
        yield 'interval as text' => [['type' => 'interval'], '3600', true, ['error' => 'type']];
        yield 'interval negative' => [['type' => 'interval'], -1, true, ['error' => 'min']];
        $media = ['type' => 'media'] + ConfigFieldMapper::media('any', 'path', false);
        yield 'media path' => [$media, 'media/image/a.png', true, ['value' => 'media/image/a.png']];
        yield 'media external url' => [$media, 'https://example.com/a.png', true, ['value' => 'https://example.com/a.png']];
        yield 'media script' => [$media, 'javascript:alert(1)', true, ['error' => 'invalid']];
        yield 'media data url' => [$media, 'data:image/png;base64,AAAA', true, ['error' => 'invalid']];
        yield 'media id instead of path' => [$media, 5, true, ['error' => 'type']];
        yield 'media empty' => [$media, '', true, ['value' => null]];
        yield 'media required' => [['required' => true] + $media, null, true, ['error' => 'required']];
        $entity = ['type' => 'entity'] + ConfigFieldMapper::entity('category', 'id', false);
        yield 'entity id' => [$entity, 3, true, ['value' => 3]];
        yield 'entity id as text' => [$entity, '3', true, ['error' => 'type']];
        yield 'entity id 0' => [$entity, 0, true, ['error' => 'type']];
        yield 'entity empty' => [$entity, null, true, ['value' => null]];
        $entities = ['type' => 'entity'] + ConfigFieldMapper::entity('article', 'number', true);
        yield 'entities' => [$entities, ['SW1', 'SW2'], true, ['value' => ['SW1', 'SW2']]];
        yield 'entities empty' => [$entities, [], true, ['value' => []]];
        yield 'entities required' => [['required' => true] + $entities, [], true, ['error' => 'required']];
        yield 'entities twice' => [$entities, ['SW1', 'SW1'], true, ['error' => 'duplicate']];
        yield 'entities with separator' => [$entities, ['SW1|SW2'], true, ['error' => 'type']];
        yield 'entities as text' => [$entities, 'SW1', true, ['error' => 'type']];
        yield 'too many entities' => [$entities, array_map(static fn (int $i): string => 'SW' . $i, range(1, 101)), true, ['error' => 'too_many']];
        yield 'unknown type' => [['type' => 'mediaselection'], 60, true, ['error' => 'type']];
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $expected
     */
    #[DataProvider('values')]
    public function testValidation(array $field, mixed $value, bool $requiredApplies, array $expected): void
    {
        static::assertSame($expected, FieldValidator::validate($field, $value, $requiredApplies));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function map(array $overrides, string $language = 'de_DE'): array
    {
        $result = ConfigFieldMapper::map(self::element($overrides), $language);
        static::assertArrayHasKey('field', $result);

        return $result['field'];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array{name: string, type: string, label: string, description: string, required: bool, scope: int, value: mixed, options: array<string, mixed>}
     */
    private static function element(array $overrides): array
    {
        /** @var array{name: string, type: string, label: string, description: string, required: bool, scope: int, value: mixed, options: array<string, mixed>} $element */
        $element = $overrides + ['name' => 'field', 'type' => 'text', 'label' => 'Feld', 'description' => '', 'required' => false, 'scope' => 1, 'value' => null, 'options' => []];

        return $element;
    }
}
