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

use LogicException;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\AdminApi\Form\FieldCondition;
use Nuevo5\AdminApi\Settings\CoreFormExtension;
use Nuevo5\AdminApi\Settings\CoreFormTexts;
use Nuevo5\AdminApi\Settings\FormDescription;
use Nuevo5\AdminApi\Settings\SettingsFieldFactory;
use Nuevo5\AdminApi\Settings\SettingsOptionSource;
use Nuevo5\AdminApi\Settings\SettingsPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware_Components_Snippet_Manager;

/**
 * Fields, texts and pages of the settings (docs/backend/settings.md).
 *
 * @phpstan-import-type Element from SettingsFieldFactory
 */
class SettingsTest extends TestCase
{
    public function testTextsAreCompleteAndConsistent(): void
    {
        $extension = new CoreFormExtension();
        foreach (CoreFormTexts::forms() as $form => $texts) {
            foreach (['de_DE', 'en_GB'] as $language) {
                $description = $extension->describe($form, $language);
                static::assertNotNull($description);
                $groups = array_column($description->groups, 'name');
                foreach ($description->fields as $name => $field) {
                    $where = $form . '.' . $name . ' ' . $language;
                    foreach (['label', 'help', 'confirm'] as $key) {
                        static::assertTrue(!isset($field[$key]) || (\is_string($field[$key]) && trim($field[$key]) !== ''), $where . ' ' . $key);
                    }
                    static::assertTrue(!isset($field['group']) || \in_array($field['group'], $groups, true), $where . ': unknown group');
                    static::assertTrue(!\array_key_exists('confirmValue', $field) || isset($field['confirm']), $where . ': confirmValue without confirm');
                    if (isset($field['pattern'])) {
                        static::assertNotFalse(preg_match((string) $field['pattern'], ''), $where . ': pattern');
                    }
                }
                $fields = [];
                foreach ($description->fields as $name => $field) {
                    $fields[] = ['name' => $name] + $field;
                }
                FieldCondition::assertValid($fields, $description->groups);
            }
            static::assertSame([], array_diff_key($texts, ['intro' => 1, 'groups' => 1, 'fields' => 1]));
        }
        static::assertNull($extension->describe('UnknownForm', 'de_DE'));
    }

    public function testOtherLanguagesGetTheEnglishTexts(): void
    {
        $extension = new CoreFormExtension();
        static::assertSame('Sending method', $extension->describe('Mail', 'fr_FR')?->fields['mailer_mailer']['label']);
        static::assertSame('Versandart', $extension->describe('Mail', 'de_AT')?->fields['mailer_mailer']['label']);
    }

    public function testMergeKeepsTheTextsOfOthers(): void
    {
        $merged = (new FormDescription('A', [self::group('a', 'A')], ['x' => ['label' => 'X', 'group' => 'a']]))
            ->merge(new FormDescription(null, [self::group('b', 'B')], ['x' => ['help' => 'Help'], 'y' => ['group' => 'b']]));

        static::assertSame('A', $merged->intro);
        static::assertSame(['a', 'b'], array_column($merged->groups, 'name'));
        static::assertSame(['x' => ['label' => 'X', 'group' => 'a', 'help' => 'Help'], 'y' => ['group' => 'b']], $merged->fields);
    }

    /**
     * @param array{type: string, options?: array<string, mixed>} $element
     * @param array<string, mixed>                                $description
     */
    #[DataProvider('storedValues')]
    public function testValuesKeepTheirStoredFormat(array $element, array $description, mixed $stored, mixed $api, mixed $written): void
    {
        $element = self::element($element);
        $created = $this->factory()->create($element, $description, 'en_GB');
        static::assertArrayHasKey('field', $created ?? []);
        $field = $created['field'] ?? [];

        static::assertSame($api, SettingsFieldFactory::toApi($field, $stored));
        static::assertSame($written, SettingsFieldFactory::toStorage($field, $element['type'], $api));
    }

    /**
     * @return iterable<string, array{array{type: string, options?: array<string, mixed>}, array<string, mixed>, mixed, mixed, mixed}>
     */
    public static function storedValues(): iterable
    {
        yield 'text' => [['type' => 'text'], [], 'abc', 'abc', 'abc'];
        yield 'number in a text element' => [['type' => 'text'], ['type' => 'number', 'options' => ['allowDecimals' => false]], '12', 12, '12'];
        yield 'number with comma in a text element' => [['type' => 'text'], ['type' => 'number'], '7,5', 7.5, '7.5'];
        yield 'yes/no as 1' => [['type' => 'boolean'], [], 1, true, true];
        yield 'yes/no as text' => [['type' => 'checkbox'], [], '0', false, false];
        yield 'list with bars' => [['type' => 'custom-sorting-grid'], [], '|3|1|', [3, 1], '|3|1|'];
        yield 'empty list with bars' => [['type' => 'custom-facet-grid'], [], '', [], ''];
        yield 'option with other upper case' => [['type' => 'select', 'options' => ['store' => [['WARNING', 'Warning'], ['ERROR', 'Error']]]], [], 'Warning', 'WARNING', 'WARNING'];
        yield 'named store' => [['type' => 'select', 'options' => ['store' => 'base.TestStore', 'valueField' => 'id', 'displayField' => 'name']], [], 'b', 'b', 'b'];
    }

    public function testUnknownStoresAndWidgetsStayWithTheClassicBackend(): void
    {
        $factory = $this->factory();
        $store = $factory->create(self::element(['type' => 'select', 'options' => ['store' => 'Shopware.apps.Example.store.Thing']]), [], 'en_GB');
        $widget = $factory->create(self::element(['type' => 'example-widget']), [], 'en_GB');

        static::assertSame('extjs', $store['unsupported']['reason'] ?? null);
        static::assertSame('type', $widget['unsupported']['reason'] ?? null);
        static::assertNull($factory->create(self::element(['options' => ['hidden' => true]]), [], 'en_GB'));
    }

    public function testStoredValueStaysSelectable(): void
    {
        $field = ConfigValueFormat::keepStoredOption(['type' => 'select', 'value' => 'old', 'options' => [['value' => 'new', 'label' => 'New']]]);

        static::assertSame(['new', 'old'], array_column($field['options'], 'value'));
    }

    public function testDefaultOfASecretIsNotDelivered(): void
    {
        $created = $this->factory()->create(self::element(['value' => 'secret-default']), ['type' => 'password'], 'en_GB');

        static::assertStringNotContainsString('secret-default', (string) json_encode($created));
        static::assertTrue($created['field']['isSet'] ?? null, 'a default in use is not reported');
        static::assertFalse($this->factory()->create(self::element(['value' => '']), ['type' => 'password'], 'en_GB')['field']['isSet'] ?? null);
    }

    public function testSalutationsNeedAtLeastOneName(): void
    {
        $pattern = (string) (CoreFormTexts::forms()['Frontend33']['fields']['shopsalutations']['pattern'] ?? '');

        foreach (['mr' => 1, 'mr, ms,' => 1, 'mr,müller' => 1, ',' => 0, ' , ,' => 0, 'mr,<b>' => 0] as $value => $expected) {
            static::assertSame($expected, preg_match($pattern, $value), $value);
        }
    }

    public function testPageNeedsAValidName(): void
    {
        $texts = ['de' => 'Beispiel', 'en' => 'Example'];
        static::assertSame('Tax', (new SettingsPage('Tax', $texts, $texts, rights: [['config', 'read']]))->name);

        $this->expectException(LogicException::class);
        new SettingsPage('no/slash', $texts, $texts);
    }

    private function factory(): SettingsFieldFactory
    {
        $source = new class() implements SettingsOptionSource {
            public function choices(string $store, string $language): ?array
            {
                return $store === 'teststore' ? [['a', 'A'], ['b', 'B']] : null;
            }
        };

        return new SettingsFieldFactory([$source], static::createStub(Shopware_Components_Snippet_Manager::class));
    }

    /**
     * @param array{type?: string, value?: mixed, options?: array<string, mixed>} $element
     *
     * @return Element
     */
    private static function element(array $element): array
    {
        return [
            'name' => 'example',
            'type' => $element['type'] ?? 'text',
            'label' => 'Example',
            'description' => '',
            'required' => false,
            'scope' => 1,
            'value' => $element['value'] ?? null,
            'options' => $element['options'] ?? [],
        ];
    }

    /**
     * @return array{name: string, label: string, help: null, collapsed: bool}
     */
    private static function group(string $name, string $label): array
    {
        return ['name' => $name, 'label' => $label, 'help' => null, 'collapsed' => false];
    }
}
