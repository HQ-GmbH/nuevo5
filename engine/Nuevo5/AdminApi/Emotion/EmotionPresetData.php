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

namespace Nuevo5\AdminApi\Emotion;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\FieldCondition;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\Components\Emotion\AutofillConfig;
use Nuevo5\Components\Emotion\AutofillTransfer;
use UnexpectedValueException;

/**
 * Reads the data of a preset or file (format of EmotionToPresetDataTransformer) for this shop: names of elements and
 * fields instead of ids, and nothing that belongs to another shop. Writes nothing, also not into the preset.
 *
 * Presets the Ext JS module has used contain ids of this shop and the description of the element; the names are taken
 * from that description.
 *
 * @phpstan-import-type Plan from EmotionInput
 * @phpstan-import-type Rect from EmotionGrid
 * @phpstan-import-type View from EmotionGrid
 *
 * @phpstan-type Warning array{code: string, element?: int, key?: string, component?: string, fields?: list<string>, names?: list<string>}
 * @phpstan-type Value array{fieldId: int, json: bool, text: string, field: array<string, mixed>, form: array<string, mixed>|null}
 * @phpstan-type Element array{key: string, component: array<string, mixed>, cssClass: string|null, position: Rect, viewports: array<string, View>, values: array<string, Value>}
 * @phpstan-type Content array{name: string, settings: array<string, mixed>, autofill: AutofillConfig|null, elements: list<Element>, missing: list<string>, warnings: list<Warning>}
 */
final class EmotionPresetData
{
    /**
     * Customer streams or replacements were left out: their ids mean something else in another shop
     */
    public const REFERENCE_REMOVED = 'reference_removed';

    /**
     * Settings with a value that is not possible (any more) got the preset
     */
    public const SETTING_REPLACED = 'setting_replaced';

    /**
     * The element has no such field in this shop
     */
    public const FIELD_MISSING = 'field_missing';

    /**
     * Values only the plugin of the element can set; new elements of the designer cannot have them
     */
    public const FIELD_UNSUPPORTED = 'field_unsupported';

    /**
     * The picture or video is not there; the field is empty
     */
    public const ASSET_MISSING = 'asset_missing';

    /**
     * An article, a category etc. does not exist in this shop; the element shows nothing for it
     */
    public const REFERENCE_MISSING = 'reference_missing';

    /**
     * Characters the shop cannot store (e.g. emojis) were left out
     */
    public const CHARACTERS_REMOVED = 'characters_removed';

    /**
     * A list that cannot be read; the field is empty
     */
    public const VALUE_INVALID = 'value_invalid';

    /**
     * Columns of the lists of the core whose value is a single one: the shop fails with anything else
     */
    private const LIST_COLUMNS = [
        'banner-areas' => ['link', 'as', 'title', 'linkLocation', 'resizerIndex'],
        'banner-slides' => ['path', 'mediaId', 'link', 'title', 'altText'],
        'manufacturers' => ['supplierId', 'name', 'path', 'link'],
    ];

    private const MAX_VALUE_BYTES = 65535;
    private const MAX_NAME = 255;
    private const MAX_CELL = 1000000;

    /**
     * Settings by their name in the data
     */
    private const SETTINGS = [
        'position' => 'position',
        'isLandingPage' => 'landingPage',
        'showListing' => 'showListing',
        'listingVisibility' => 'listingVisibility',
        'seoTitle' => 'seoTitle',
        'seoKeywords' => 'seoKeywords',
        'seoDescription' => 'seoDescription',
        'mode' => 'mode',
        'templateId' => 'templateId',
        'fullscreen' => 'fullscreen',
        'cols' => 'cols',
        'rows' => 'rows',
        'cellSpacing' => 'cellSpacing',
        'cellHeight' => 'cellHeight',
        'articleHeight' => 'articleHeight',
    ];

    private const FLAGS = ['landingPage', 'showListing', 'fullscreen'];
    private const TEXTS = ['listingVisibility', 'seoTitle', 'seoKeywords', 'seoDescription', 'mode'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ComponentLibrary $library,
        private readonly EmotionReader $reader,
        private readonly EmotionInput $input,
        private readonly RecordFieldChecker $records,
        private readonly AutofillTransfer $autofill,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>|null       $media       null: every medium of this shop is accepted, else only these values
     * @param bool                    $keepOldMode for a shopping world that is stored as it was
     *
     * @throws UnexpectedValueException if the data is no shopping world
     *
     * @return Content
     */
    public function read(array $data, mixed $locale, ?array $media = null, bool $keepOldMode = false): array
    {
        $rows = $data['elements'] ?? null;
        if (!\is_array($rows) || \count($rows) > EmotionInput::MAX_ELEMENTS) {
            throw new UnexpectedValueException('elements');
        }
        $warnings = [];
        $settings = $this->settings($data, $keepOldMode, $warnings);
        ['config' => $autofill, 'warnings' => $found] = $this->autofill->resolve($data['autofill'] ?? null);
        $warnings = [...$warnings, ...$found];

        $components = array_column($this->library->all($locale), null, 'xType');
        $mediaTypes = $this->reader->mediaTypes();
        $elements = [];
        $missing = [];
        foreach (array_values($rows) as $index => $row) {
            if (!\is_array($row)) {
                throw new UnexpectedValueException('elements.' . $index);
            }
            $xType = self::xType($row);
            $component = $components[$xType] ?? null;
            if ($component === null || !EmotionInput::isActive($component)) {
                $missing[$xType] = $component !== null ? (string) $component['name'] : $xType;
                continue;
            }
            $elements[$index] = $this->element($row, $index, $component, $warnings);
        }
        $elements = $this->withMedia($elements, $media, $mediaTypes, $warnings);
        $this->findMissingRecords($elements, $warnings);
        $name = \is_string($data['name'] ?? null) ? self::storable($data['name']) : '';

        return [
            'name' => mb_substr(trim($name), 0, self::MAX_NAME),
            'settings' => $settings,
            'autofill' => $autofill,
            'elements' => array_values($elements),
            'missing' => array_values(array_unique($missing)),
            'warnings' => $warnings,
        ];
    }

    /**
     * The content as a client would send it for a new shopping world.
     *
     * @param Content $content
     *
     * @return array{settings: array<string, mixed>, autofill: array<string, mixed>|null, elements: list<array<string, mixed>>, media: object, warnings: list<Warning>}
     */
    public function draft(array $content): array
    {
        $warnings = $content['warnings'];
        $paths = [];
        $elements = [];
        foreach ($content['elements'] as $index => $element) {
            $values = [];
            $unsupported = [];
            foreach ($element['values'] as $name => $value) {
                $api = EmotionValues::present($value['text'], $value['json']);
                $form = $value['form'];
                if ($form === null || ($form['readOnly'] ?? false) === true || isset($api['invalid'])) {
                    if (!EmotionValues::isEmpty($value['text'], $value['json']) && $api['value'] !== ($value['field']['defaultValue'] ?? null)) {
                        $unsupported[] = self::label($value, $name);
                    }
                    continue;
                }
                $values[] = ['fieldId' => $value['fieldId'], 'name' => $name, 'value' => $api['value']];
                $paths = [...$paths, ...EmotionValues::mediaPaths($api['value'], $form['type'] === ConfigFieldMapper::TYPE_MEDIA)];
            }
            if ($unsupported !== []) {
                $warnings[] = self::warning(self::FIELD_UNSUPPORTED, $index, $element['component']) + ['fields' => $unsupported];
            }
            $elements[] = [
                'id' => null,
                'key' => $element['key'],
                'componentId' => $element['component']['id'],
                'xType' => $element['component']['xType'],
                'cssClass' => $element['cssClass'],
                'position' => $element['position'],
                'viewports' => (object) array_intersect_key($element['viewports'], EmotionFormat::DEVICES),
                'values' => $values,
            ];
        }

        return [
            'settings' => $content['settings'],
            'autofill' => $content['autofill']?->toArray(),
            'elements' => $elements,
            'media' => (object) $this->reader->media(array_values(array_unique($paths))),
            'warnings' => $warnings,
        ];
    }

    /**
     * The content as it is stored, value by value. New elements have the keys "e0", "e1" …, their place in the file.
     *
     * @param Content              $content
     * @param array<string, mixed> $settings chosen for the new shopping world
     *
     * @return Plan
     */
    public static function plan(array $content, array $settings): array
    {
        $elements = [];
        foreach ($content['elements'] as $element) {
            $elements[] = [
                'id' => null,
                'key' => $element['key'],
                'copyOf' => null,
                'componentId' => (int) $element['component']['id'],
                'cssClass' => $element['cssClass'] !== null ? [$element['cssClass']] : null,
                'position' => $element['position'],
                'viewports' => $element['viewports'],
                'values' => array_values(array_map(static fn (array $value): array => ['rowId' => null, 'fieldId' => $value['fieldId'], 'text' => $value['text']], $element['values'])),
            ];
        }

        return [
            'settings' => $settings + $content['settings'],
            'autofill' => $content['autofill'] !== null ? [$content['autofill']->toJson()] : null,
            'attributes' => [],
            'elements' => $elements,
            'removed' => [],
        ];
    }

    /**
     * Characters the tables cannot store (e.g. emojis) are left out; they would cut the text.
     */
    public static function storable(string $text): string
    {
        return TranslationStore::isStorable($text) ? $text : (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $text);
    }

    /**
     * Whether a field of an element contains the path of a medium.
     *
     * @param array<string, mixed> $field
     * @param list<string>         $mediaTypes
     */
    public static function isMedia(array $field, array $mediaTypes): bool
    {
        return ($field['form']['type'] ?? null) === ConfigFieldMapper::TYPE_MEDIA || \in_array($field['xType'], $mediaTypes, true);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function xType(array $row): string
    {
        $type = $row['componentId'] ?? null;
        if (!\is_string($type) || ctype_digit($type)) {
            $component = $row['component'] ?? null;
            $type = \is_array($component) ? $component['xType'] ?? null : null;
        }

        return \is_string($type) && $type !== '' ? mb_substr($type, 0, self::MAX_NAME) : '?';
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<Warning>           $warnings
     *
     * @return array<string, mixed>
     */
    private function settings(array $data, bool $keepOldMode, array &$warnings): array
    {
        $sent = ['devices' => EmotionFormat::numbers($data['device'] ?? null) ?: EmotionFormOptions::DEFAULTS['devices']];
        $cleaned = [];
        foreach (self::SETTINGS as $name => $setting) {
            $value = $data[$name] ?? null;
            if (\is_scalar($value)) {
                if (\in_array($setting, self::TEXTS, true) && self::storable((string) $value) !== (string) $value) {
                    $cleaned[] = $setting;
                }
                $sent[$setting] = match (true) {
                    \in_array($setting, self::FLAGS, true) => (bool) $value,
                    \in_array($setting, self::TEXTS, true) => self::storable((string) $value),
                    default => (int) $value,
                };
            }
        }
        if ($cleaned !== []) {
            $warnings[] = ['code' => self::CHARACTERS_REMOVED, 'names' => $cleaned];
        }
        $defaults = ['name' => '', 'seoTitle' => '', 'seoKeywords' => '', 'seoDescription' => '', 'categoryIds' => [], 'shopIds' => [], 'parentId' => null] + EmotionFormOptions::DEFAULTS;
        // What is the same as the stored value is not checked
        $stored = ($keepOldMode && ($sent['mode'] ?? null) === 'masonry' ? ['mode' => 'masonry'] : []) + $defaults;
        ['values' => $values, 'errors' => $errors] = $this->input->settings($sent, $stored);
        $replaced = array_map(static fn (array $error): string => substr($error['field'], \strlen('settings.')), $errors);
        // The numbers of templates mean something else in another shop as well; the first one is always there
        $replaced = array_values(array_diff($replaced, ['templateId']));
        if ($replaced !== []) {
            $warnings[] = ['code' => self::SETTING_REPLACED, 'names' => $replaced];
        }
        $removed = array_keys(array_filter([
            'customerStreamIds' => EmotionFormat::ids($data['customerStreamIds'] ?? null) !== [],
            'replacementIds' => EmotionFormat::ids($data['replacement'] ?? null) !== [],
        ]));
        if ($removed !== []) {
            $warnings[] = ['code' => self::REFERENCE_REMOVED, 'names' => $removed];
        }

        return array_diff_key($values + $stored, ['name' => true, 'active' => true, 'categoryIds' => true, 'shopIds' => true, 'parentId' => true])
            + ['customerStreamIds' => [], 'replacementIds' => []];
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<string, mixed>    $component
     * @param list<Warning>           $warnings
     *
     * @return Element
     */
    private function element(array $row, int $index, array $component, array &$warnings): array
    {
        $path = 'elements.' . $index;
        $viewports = [];
        foreach (\is_array($row['viewports'] ?? null) ? $row['viewports'] : [] as $view) {
            $alias = \is_array($view) ? $view['alias'] ?? null : null;
            if (!\is_array($view) || !\is_string($alias) || preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $alias) !== 1) {
                throw new UnexpectedValueException($path . '.viewports');
            }
            $viewports[$alias] ??= self::rect($view, $path) + ['visible' => (bool) ($view['visible'] ?? true)];
        }
        $cssClass = $row['cssClass'] ?? null;
        if ($cssClass !== null && EmotionInput::cssClassError($cssClass) !== null) {
            $cssClass = null;
            $warnings[] = self::warning(self::SETTING_REPLACED, $index, $component) + ['names' => ['cssClass']];
        }
        $values = $this->values($row['data'] ?? [], $path, $component, $found);
        foreach ($found as $code => $fields) {
            $warnings[] = self::warning($code, $index, $component) + ['fields' => array_values(array_unique($fields))];
        }

        return [
            'key' => 'e' . $index,
            'component' => $component,
            'cssClass' => $cssClass !== null ? (string) $cssClass : null,
            'position' => self::rect($row, $path),
            'viewports' => $viewports,
            'values' => $values,
        ];
    }

    /**
     * @param array<string, mixed>             $component
     * @param array<string, list<string>>|null $found     fields by the code of the warning
     *
     * @param-out array<string, list<string>> $found
     *
     * @return array<string, Value>
     */
    private function values(mixed $rows, string $path, array $component, ?array &$found): array
    {
        $found = [];
        if (!\is_array($rows) || \count($rows) > EmotionInput::MAX_VALUES) {
            throw new UnexpectedValueException($path . '.data');
        }
        $fields = [];
        foreach ($component['fields'] as $field) {
            $fields[$field['name']] ??= $field;
        }
        $values = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                throw new UnexpectedValueException($path . '.data');
            }
            $name = $row['key'] ?? $row['fieldId'] ?? null;
            $value = $row['value'] ?? null;
            $field = \is_string($name) ? $fields[$name] ?? null : null;
            if ($field === null) {
                if ($value !== null && $value !== '') {
                    $found[self::FIELD_MISSING][] = \is_scalar($name) ? mb_substr((string) $name, 0, self::MAX_NAME) : '?';
                }
                continue;
            }
            $json = EmotionValues::isJson((string) $field['valueType']);
            $label = self::label(['form' => $field['form'], 'field' => $field], $name);
            $sent = \is_scalar($value) ? (string) $value : ($value === null ? '' : json_encode($value, \JSON_THROW_ON_ERROR));
            $text = self::storable($sent);
            if ($text !== $sent) {
                $found[self::CHARACTERS_REMOVED][] = $label;
            }
            if (\strlen($text) > self::MAX_VALUE_BYTES) {
                throw new UnexpectedValueException($path . '.data');
            }
            if ($json && \in_array(strtolower(trim($text)), ['', 'null'], true)) {
                // Sliders of the shop break on both
                $text = '[]';
            } elseif ($json && !self::isReadable($text, (string) ($field['form']['format'] ?? ''))) {
                $text = '[]';
                $found[self::VALUE_INVALID][] = $label;
            }
            // The last one of a name applies, as in the shop
            $values[$name] = [
                'fieldId' => EmotionInput::fieldOfChoice($field['form'], $text) ?? (int) $field['id'],
                'json' => $json,
                'text' => $text,
                'field' => $field,
                'form' => $field['form'],
            ];
        }

        return $values;
    }

    /**
     * Whether the shop can work with a stored list. Of other lists than those of the core only the syntax is known.
     */
    private static function isReadable(string $text, string $format): bool
    {
        $value = EmotionValues::present($text, true);
        if (isset($value['invalid'])) {
            return false;
        }
        $columns = self::LIST_COLUMNS[$format] ?? null;
        if ($columns === null) {
            return true;
        }
        if (!\is_array($value['value'])) {
            return false;
        }
        foreach ($value['value'] as $row) {
            if (!\is_array($row) || ($row !== [] && array_is_list($row))) {
                return false;
            }
            foreach ($columns as $name) {
                if (\is_array($row[$name] ?? null)) {
                    return false;
                }
            }
            // The template calculates with them
            foreach ($format === 'banner-areas' ? ['x', 'y', 'width', 'height'] : [] as $name) {
                if (!is_numeric($row[$name] ?? 0)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Empties the fields whose picture or video is not there.
     *
     * @param array<int, Element> $elements
     * @param list<string>|null   $allowed
     * @param list<string>        $mediaTypes
     * @param list<Warning>       $warnings
     *
     * @return array<int, Element>
     */
    private function withMedia(array $elements, ?array $allowed, array $mediaTypes, array &$warnings): array
    {
        $used = [];
        foreach ($elements as $element) {
            foreach ($element['values'] as $value) {
                $used = [...$used, ...EmotionValues::mediaPaths(EmotionValues::present($value['text'], $value['json'])['value'], self::isMedia($value['field'], $mediaTypes))];
            }
        }
        $used = array_values(array_unique($used));
        $usable = $allowed === null ? $this->reader->media($used) : array_fill_keys($allowed, true);

        foreach ($elements as $index => $element) {
            $missing = [];
            foreach ($element['values'] as $name => $value) {
                $api = EmotionValues::present($value['text'], $value['json'])['value'];
                if (\is_array($api)) {
                    $text = self::withPictures($api, $usable, ($value['form']['format'] ?? null) === 'banner-slides');
                } else {
                    $isGone = self::isMedia($value['field'], $mediaTypes) && \is_string($api) && !\in_array(trim($api), ['', '0'], true) && !isset($usable[$api]);
                    $text = $isGone ? '' : null;
                }
                if ($text !== null) {
                    $element['values'][$name] = ['text' => $text] + $value;
                    $missing[] = self::label($value, $name);
                }
            }
            if ($missing !== []) {
                $elements[$index] = $element;
                $warnings[] = self::warning(self::ASSET_MISSING, $index, $element['component']) + ['fields' => $missing];
            }
        }

        return $elements;
    }

    /**
     * The list without the pictures that are not there, null if all are. A slide is nothing without its picture; in lists
     * of plugins the row can have other content, so only the path goes. Rows that never had a picture stay as they are.
     *
     * @param array<array-key, mixed> $rows
     * @param array<array-key, mixed> $usable by path
     */
    private static function withPictures(array $rows, array $usable, bool $isSlider): ?string
    {
        $kept = [];
        $isChanged = false;
        foreach ($rows as $key => $row) {
            $path = \is_array($row) ? $row['path'] ?? null : null;
            if (\is_array($row) && \is_string($path) && trim($path) !== '' && !isset($usable[$path])) {
                $isChanged = true;
                if ($isSlider) {
                    continue;
                }
                $row['path'] = '';
            }
            $kept[$key] = $row;
        }

        return $isChanged ? json_encode($isSlider ? array_values($kept) : $kept, \JSON_THROW_ON_ERROR) : null;
    }

    /**
     * @param array<int, Element> $elements
     * @param list<Warning>       $warnings
     */
    private function findMissingRecords(array $elements, array &$warnings): void
    {
        $known = [];
        foreach ($elements as $index => $element) {
            $raw = array_map(static fn (array $value): mixed => EmotionValues::present($value['text'], $value['json'])['value'], $element['values']);
            // All fields of the element: conditions also name those the file has no value for
            $forms = EmotionFieldMapper::resolve(array_values(array_filter(array_column($element['component']['fields'], 'form'))), $raw);
            $visible = FieldCondition::visibility($forms, $raw);
            $missing = [];
            foreach ($forms as $form) {
                $name = (string) $form['name'];
                if (!\array_key_exists($name, $raw) || !($visible[$name] ?? true)) {
                    continue;
                }
                if (($form['format'] ?? null) === 'manufacturers') {
                    $isMissing = !$this->haveManufacturers($raw[$name] ?? null);
                } elseif ($form['type'] === ConfigFieldMapper::TYPE_ENTITY) {
                    $value = EmotionFieldMapper::read($form, $raw[$name] ?? null)['value'];
                    $key = serialize([$form['entity'] ?? null, $value]);
                    $isMissing = $known[$key] ??= $this->records->check($form, $value, null, null) !== null;
                } else {
                    continue;
                }
                if ($isMissing) {
                    $missing[] = (string) $form['label'];
                }
            }
            if ($missing !== []) {
                $warnings[] = self::warning(self::REFERENCE_MISSING, $index, $element['component']) + ['fields' => $missing];
            }
        }
    }

    private function haveManufacturers(mixed $rows): bool
    {
        $ids = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            $id = EmotionLists::id(\is_array($row) ? $row['supplierId'] ?? null : null);
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }

        return $ids === [] || (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_supplier WHERE id IN (?)', [array_values($ids)], [ArrayParameterType::INTEGER]) === \count($ids);
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return Rect
     */
    private static function rect(array $row, string $path): array
    {
        $rect = [];
        foreach (['startRow', 'startCol', 'endRow', 'endCol'] as $name) {
            $value = $row[$name] ?? null;
            if ((!\is_int($value) && !(\is_string($value) && preg_match('/^-?[0-9]{1,7}$/D', $value) === 1)) || abs((int) $value) > self::MAX_CELL) {
                throw new UnexpectedValueException($path . '.' . $name);
            }
            $rect[$name] = (int) $value;
        }

        return $rect;
    }

    /**
     * @param array<string, mixed> $component
     *
     * @return array{code: string, element: int, key: string, component: string}
     */
    private static function warning(string $code, int $index, array $component): array
    {
        return ['code' => $code, 'element' => $index + 1, 'key' => 'e' . $index, 'component' => (string) $component['name']];
    }

    /**
     * @param array{field: array<string, mixed>, form: array<string, mixed>|null, ...} $value
     */
    private static function label(array $value, string $name): string
    {
        return (string) ($value['form']['label'] ?? $value['field']['label'] ?? $name);
    }
}
