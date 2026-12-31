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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\Components\Emotion\AutofillConfig;
use Nuevo5\Components\Emotion\AutofillReferences;

/**
 * Checks what a client sends for a shopping world against the stored state and says what has to be written. Reads only.
 *
 * What is equal to the stored state is no change: it is neither checked nor written, so that opening and saving leaves
 * every row as it was, also with old values that would not be accepted today.
 *
 * @phpstan-import-type Raw from EmotionFormat
 * @phpstan-import-type Rect from EmotionGrid
 * @phpstan-import-type View from EmotionGrid
 * @phpstan-import-type Place from EmotionGrid
 * @phpstan-import-type Grid from EmotionGrid
 *
 * @phpstan-type Component array<string, mixed>
 * @phpstan-type Errors list<array{field: string, code: string}>
 * @phpstan-type StoredValue array{rowId: int|null, fieldId: int, json: bool, text: string|null, api: mixed}
 * @phpstan-type ValuePlan array{rowId: int|null, fieldId: int, text: string}
 * @phpstan-type ElementPlan array{id: int|null, key: string|null, copyOf: int|null, componentId: int, cssClass: array{string}|null, position: Rect|null, viewports: array<string, View>, values: list<ValuePlan>}
 * @phpstan-type Plan array{settings: array<string, mixed>, autofill: array{string|null}|null, attributes: array<string, mixed>, elements: list<ElementPlan>, removed: list<int>}
 */
final class EmotionInput
{
    /**
     * Largest body with a whole shopping world
     */
    public const MAX_BYTES = 8388608;

    public const MAX_ELEMENTS = 1000;
    public const MAX_VALUES = 200;

    private const MAX_CSS_CLASS = 255;
    private const MAX_CELL = 1000000;

    /**
     * What the API adds to an element when it is read; ignored, so that it can be sent back as it is
     */
    private const READ_ONLY = ['xType', 'unknownValues', 'translatedShopIds'];

    private const RECT = ['startRow', 'startCol', 'endRow', 'endCol'];

    /**
     * @var array<string, string|null> error codes of records by what was asked
     */
    private array $recordErrors = [];

    /**
     * An area of a banner may be without a link, because an old one was removed from it
     */
    private bool $areasWithoutLink = false;

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributeForm,
        private readonly RecordFieldChecker $records,
        private readonly MediaLibrary $media,
        private readonly AutofillReferences $autofillReferences,
        private readonly ElementDefinitions $definitions,
    ) {
    }

    /**
     * Throws 422 with all errors.
     *
     * @param array<string, mixed>  $body       without "changed" and "force"
     * @param Raw|null              $raw        stored rows, null for a new shopping world
     * @param array<int, Component> $components of ComponentLibrary by id
     *
     * @return Plan
     */
    public function check(array $body, ?array $raw, array $components, AdminApiContext $context, bool $areasWithoutLink = false): array
    {
        $this->recordErrors = [];
        $this->areasWithoutLink = $areasWithoutLink;
        $errors = [];
        foreach (array_diff(array_keys($body), ['settings', 'autofill', 'attributes', 'elements']) as $name) {
            $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
        }
        $id = $raw !== null ? (int) $raw['emotion']['id'] : null;
        $stored = $raw !== null ? EmotionFormat::present($raw) : null;

        $sent = $body['settings'] ?? [];
        $settings = [];
        if (!self::isObject($sent)) {
            $errors[] = ['field' => 'settings', 'code' => 'type'];
        } else {
            $checked = EmotionSettings::check($sent, $stored['settings'] ?? null, fn (string $name, array $ids): array => $this->existing($name, $ids, $id));
            $settings = $checked['values'];
            if (\array_key_exists('customerStreamIds', $sent) && $sent['customerStreamIds'] === null && ($raw === null || $raw['emotion']['customer_stream_ids'] === null)) {
                unset($settings['customerStreamIds']);
            }
            $errors = [...$errors, ...$checked['errors'], ...$this->landingPageErrors($settings, $stored['settings'] ?? null, $id)];
        }

        $autofill = null;
        if (\array_key_exists('autofill', $body)) {
            $autofill = $this->autofill($body['autofill'], $raw, $settings + ($stored['settings'] ?? EmotionFormOptions::DEFAULTS), $context, $errors);
        }

        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $attributes = $this->attributes($body['attributes'], $id, $context, $errors);
        }

        $before = $raw !== null && $stored !== null ? self::grid($stored['settings'], self::places($stored['elements'], $components)) : null;
        $elements = [];
        $removed = [];
        $places = $before['places'] ?? [];
        if (\array_key_exists('elements', $body)) {
            ['plans' => $elements, 'removed' => $removed, 'places' => $places] = $this->elements($body['elements'], $raw, $stored['elements'] ?? [], $components, $context, $errors);
        }
        $after = self::grid($settings + ($stored['settings'] ?? EmotionFormOptions::DEFAULTS), $places);
        $errors = [...$errors, ...EmotionGrid::check($after, $before)];

        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['settings' => $settings, 'autofill' => $autofill, 'attributes' => $attributes, 'elements' => $elements, 'removed' => $removed];
    }

    /**
     * Checks single settings of a shopping world that does not exist yet, e.g. those chosen for an import. An inactive
     * one may be without a category.
     *
     * @param array<string, mixed> $sent
     * @param array<string, mixed> $stored settings the sent ones are compared with
     *
     * @return array{values: array<string, mixed>, errors: Errors}
     */
    public function settings(array $sent, array $stored): array
    {
        $checked = EmotionSettings::check($sent, $stored, fn (string $name, array $ids): array => $this->existing($name, $ids, null));
        $checked['errors'] = array_values(array_filter($checked['errors'], static fn (array $error): bool => $error !== ['field' => 'settings.categoryIds', 'code' => 'required']));

        return $checked;
    }

    /**
     * The text to store for a changed value of one field in another language, or the code of its error.
     *
     * @param array<string, mixed> $form   of a field without JSON
     * @param string|null          $before stored translation
     *
     * @return array{string}|string
     */
    public function translation(array $form, mixed $value, ?string $before, AdminApiContext $context): array|string
    {
        if (($form['readOnly'] ?? false) === true) {
            return 'readOnly';
        }
        $code = EmotionFieldMapper::check($form, $value, $before)
            ?? $this->recordError($form, EmotionFieldMapper::read($form, $value)['value'], EmotionFieldMapper::read($form, $before)['value'], $context);

        return $code ?? [EmotionValues::toStorage($this->normalized($form, $value, $before), false)];
    }

    /**
     * Places of the elements in the format of the API, by the keys EmotionGrid compares.
     *
     * @param list<array<string, mixed>> $elements
     * @param array<int, Component>      $components
     *
     * @return array<array-key, Place>
     */
    public static function places(array $elements, array $components): array
    {
        $places = [];
        foreach ($elements as $element) {
            $places['e' . $element['id']] = [
                'position' => $element['position'],
                'viewports' => (array) $element['viewports'],
                'limits' => $components[$element['componentId']]['limits'] ?? null,
                'field' => null,
            ];
        }

        return $places;
    }

    /**
     * @param array<string, mixed>    $settings
     * @param array<array-key, Place> $places
     *
     * @return Grid
     */
    public static function grid(array $settings, array $places): array
    {
        return ['mode' => (string) $settings['mode'], 'cols' => (int) $settings['cols'], 'rows' => (int) $settings['rows'], 'places' => $places];
    }

    /**
     * Stored values by id of the element and name of the field. The last row of a name applies, as in the shop.
     *
     * @param Raw $raw
     *
     * @return array<int, array<string, StoredValue>>
     */
    public static function storedValues(array $raw): array
    {
        $values = [];
        foreach ($raw['values'] as $row) {
            $field = $raw['fields'][(int) $row['fieldID']] ?? null;
            if ($field !== null) {
                $text = \is_scalar($row['value']) ? (string) $row['value'] : null;
                $values[(int) $row['elementID']][$field['name']] = [
                    'rowId' => (int) $row['id'],
                    'fieldId' => (int) $row['fieldID'],
                    'json' => $field['json'],
                    'text' => $text,
                    'api' => EmotionValues::present($text, $field['json'])['value'],
                ];
            }
        }

        return $values;
    }

    /**
     * Radio buttons are one field each, the value belongs to the chosen one.
     *
     * @param array<string, mixed>|null $form
     */
    public static function fieldOfChoice(?array $form, mixed $value): ?int
    {
        foreach (\is_array($form['options'] ?? null) ? $form['options'] : [] as $option) {
            if (\is_array($option) && isset($option['fieldId']) && ($option['value'] ?? null) === $value) {
                return (int) $option['fieldId'];
            }
        }

        return null;
    }

    /**
     * @param Component $component
     */
    public static function isActive(array $component): bool
    {
        return !\is_array($component['plugin'] ?? null) || $component['plugin']['active'] === true;
    }

    public static function cssClassError(mixed $value): ?string
    {
        if ($value !== null && !\is_string($value)) {
            return 'type';
        }
        $value = trim((string) $value);
        if (mb_strlen($value) > self::MAX_CSS_CLASS) {
            return 'length';
        }

        return preg_match('/^(?:[A-Za-z][A-Za-z0-9_-]*(?: +|$))*$/D', $value) === 1 ? null : 'format';
    }

    /**
     * Text of the settings "fill free areas with articles", null if they stay as they are.
     *
     * @param Raw|null             $raw
     * @param array<string, mixed> $settings as they will be stored
     * @param Errors               $errors
     *
     * @return array{string|null}|null
     */
    private function autofill(mixed $sent, ?array $raw, array $settings, AdminApiContext $context, array &$errors): ?array
    {
        $text = $raw['emotion']['autofill'] ?? null;
        $stored = AutofillConfig::fromJson(\is_string($text) ? $text : null);
        // Settings that cannot be read are read as null, so null does not remove them
        if ($sent === null) {
            return $stored !== null ? [null] : null;
        }
        if ($stored !== null && \is_array($sent) && ChangeGuard::fingerprint($sent) === ChangeGuard::fingerprint($stored->toArray())) {
            return null;
        }
        $found = AutofillConfig::validate($sent, (int) $settings['cols'], (string) $settings['mode'], $settings['devices'], ($settings['categoryIds'] ?? []) !== []);
        if ($found !== [] || !\is_array($sent)) {
            $errors = [...$errors, ...$found];

            return null;
        }
        $config = AutofillConfig::fromArray($sent);
        // Sources the shopping world already has stay valid, even if the record is gone
        $new = array_filter($config->sources, static fn (array $source): bool => !\in_array($source, $stored->sources ?? [], true));
        $isStreamAllowed = $context->isAllowed('productstream', 'read');
        foreach ($new as $index => $source) {
            if ($source['type'] === 'stream' && !$isStreamAllowed) {
                $found[] = ['field' => 'autofill.sources.' . $index . '.streamId', 'code' => 'forbidden'];
            }
        }
        foreach ($found === [] ? $this->autofillReferences->errors($config) : [] as $error) {
            if (preg_match('/^autofill\.sources\.(\d+)\./', $error['field'], $match) !== 1 || isset($new[(int) $match[1]])) {
                $found[] = $error;
            }
        }
        $errors = [...$errors, ...$found];

        return $found === [] ? [$config->toJson()] : null;
    }

    /**
     * @param array<string, mixed>      $changed
     * @param array<string, mixed>|null $stored
     *
     * @return Errors
     */
    private function landingPageErrors(array $changed, ?array $stored, ?int $id): array
    {
        if (!EmotionSettings::changes($changed, ['landingPage', 'parentId'])) {
            return [];
        }
        $all = $changed + ($stored ?? EmotionFormOptions::DEFAULTS);
        $parentId = $all['parentId'] ?? null;
        $hasChildren = $id !== null && $this->connection->fetchOne('SELECT 1 FROM s_emotion WHERE parent_id = ? AND preview_id IS NULL LIMIT 1', [$id]) !== false;
        if ($all['landingPage'] !== true) {
            return match (true) {
                isset($changed['parentId']) => [['field' => 'settings.parentId', 'code' => 'option']],
                $hasChildren && isset($changed['landingPage']) => [['field' => 'settings.landingPage', 'code' => 'has_children']],
                default => [],
            };
        }
        if ($parentId === null) {
            return [];
        }
        $master = $this->connection->fetchAssociative('SELECT is_landingpage, parent_id FROM s_emotion WHERE id = ? AND preview_id IS NULL', [$parentId]);
        $code = match (true) {
            $master === false => 'not_found',
            // Only two levels: the shop shows the children of a master, not theirs
            $parentId === $id, (int) $master['is_landingpage'] !== 1, (int) $master['parent_id'] > 0 => 'option',
            $hasChildren => 'has_children',
            default => null,
        };

        return $code !== null ? [['field' => 'settings.parentId', 'code' => $code]] : [];
    }

    /**
     * Of the ids those a setting can choose.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function existing(string $setting, array $ids, ?int $ownId): array
    {
        $sql = match ($setting) {
            // Not the root, which is no category of the shop
            'categoryIds' => 'SELECT id FROM s_categories WHERE id IN (?) AND parent IS NOT NULL',
            'shopIds' => 'SELECT id FROM s_core_shops WHERE id IN (?)',
            'customerStreamIds' => 'SELECT id FROM s_customer_streams WHERE id IN (?)',
            'replacementIds' => 'SELECT id FROM s_emotion WHERE id IN (?) AND preview_id IS NULL AND is_landingpage = 0 AND id <> ' . (int) $ownId,
            'templateId' => 'SELECT id FROM s_emotion_templates WHERE id IN (?)',
            default => null,
        };

        return $sql === null ? [] : array_map(intval(...), $this->connection->fetchFirstColumn($sql, [$ids], [ArrayParameterType::INTEGER]));
    }

    /**
     * Free text fields whose value changes.
     *
     * @param Errors $errors
     *
     * @return array<string, mixed>
     */
    private function attributes(mixed $sent, ?int $id, AdminApiContext $context, array &$errors): array
    {
        $table = EmotionReader::ATTRIBUTE_TABLE;
        $fields = $this->attributeForm->describe($table, $context->getIdentity()->locale ?? null)['fields'];
        $stored = $id !== null ? $this->attributeForm->values($table, $id, $fields) : [];
        if (\is_array($sent)) {
            // Also read-only fields and old values can be sent back as they were read
            $sent = array_filter($sent, static fn (mixed $value, int|string $name): bool => !\array_key_exists($name, $stored) || $value !== $stored[$name], \ARRAY_FILTER_USE_BOTH);
        }
        $checked = $this->attributeForm->validate($fields, $sent, 'attributes.', $table, $id, $context);
        $errors = [...$errors, ...$checked['errors']];
        foreach ($checked['values'] as $name => $value) {
            if (!TranslationStore::isStorable($value)) {
                $errors[] = ['field' => 'attributes.' . $name, 'code' => 'characters'];
            }
        }

        return $checked['values'];
    }

    /**
     * @param Raw|null                   $raw
     * @param list<array<string, mixed>> $stored     elements in the format of the API
     * @param array<int, Component>      $components
     * @param Errors                     $errors
     *
     * @return array{plans: list<ElementPlan>, removed: list<int>, places: array<array-key, Place>}
     */
    private function elements(mixed $sent, ?array $raw, array $stored, array $components, AdminApiContext $context, array &$errors): array
    {
        $result = ['plans' => [], 'removed' => [], 'places' => []];
        if (!\is_array($sent) || !array_is_list($sent)) {
            $errors[] = ['field' => 'elements', 'code' => 'type'];

            return $result;
        }
        if (\count($sent) > self::MAX_ELEMENTS) {
            $errors[] = ['field' => 'elements', 'code' => 'too_many'];

            return $result;
        }
        $storedById = array_column($stored, null, 'id');
        $storedValues = $raw !== null ? self::storedValues($raw) : [];
        $ids = [];
        $keys = [];
        foreach ($sent as $index => $element) {
            $path = 'elements.' . $index;
            $error = static function (string $field, string $code) use (&$errors, $path): void {
                $errors[] = ['field' => $path . $field, 'code' => $code];
            };
            if (!self::isObject($element)) {
                $error('', 'type');
                continue;
            }
            foreach (array_diff(array_keys($element), ['id', 'key', 'copyOf', 'componentId', 'cssClass', 'position', 'viewports', 'values', ...self::READ_ONLY]) as $name) {
                $error('.' . $name, 'unknown');
            }
            $id = $element['id'] ?? null;
            $key = $element['key'] ?? null;
            $copyOf = $element['copyOf'] ?? null;
            if ($id !== null && !\is_int($id)) {
                $error('.id', 'type');
                continue;
            }
            if ($id !== null && (!isset($storedById[$id]) || isset($ids[$id]))) {
                // Never created again: its translations and unknown values would be lost without a word
                $error('.id', isset($ids[$id]) ? 'duplicate' : 'unknown');
                continue;
            }
            if ($id !== null) {
                $ids[$id] = true;
            }
            if ($key === null ? $id === null : !\is_string($key) || preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $key) !== 1) {
                $error('.key', $key === null ? 'required' : 'format');
            } elseif ($key !== null) {
                if (isset($keys[$key])) {
                    $error('.key', 'duplicate');
                }
                $keys[$key] = true;
            }
            if ($copyOf !== null && (!\is_int($copyOf) || $id !== null || !isset($storedById[$copyOf]))) {
                $error('.copyOf', !\is_int($copyOf) ? 'type' : ($id !== null ? 'immutable' : 'not_found'));
                continue;
            }
            // What the element is compared with: its own stored state or that of the element it is a copy of
            $source = $id !== null ? $storedById[$id] : ($copyOf !== null ? $storedById[$copyOf] : null);

            $componentId = $element['componentId'] ?? ($id !== null ? $source['componentId'] : null);
            if (!\is_int($componentId)) {
                $error('.componentId', $componentId === null ? 'required' : 'type');
                continue;
            }
            $component = $components[$componentId] ?? null;
            if ($source !== null ? $componentId !== $source['componentId'] : $component === null || !self::isActive($component)) {
                $error('.componentId', match (true) {
                    $id !== null => 'immutable',
                    $source === null && $component === null => 'not_found',
                    default => 'option',
                });
                continue;
            }

            $cssClass = null;
            if (\array_key_exists('cssClass', $element) && (!\is_string($element['cssClass'] ?? '') || (string) $element['cssClass'] !== (string) ($source['cssClass'] ?? ''))) {
                $code = self::cssClassError($element['cssClass']);
                if ($code !== null) {
                    $error('.cssClass', $code);
                } else {
                    $cssClass = [trim((string) $element['cssClass'])];
                }
            } elseif ($id === null && ($source['cssClass'] ?? null) !== null) {
                $cssClass = [(string) $source['cssClass']];
            }

            $position = \array_key_exists('position', $element) ? self::rect($element['position'], $path . '.position', false, $errors) : ($id !== null ? $source['position'] : null);
            if ($position === null) {
                if (!\array_key_exists('position', $element)) {
                    $error('.position', 'required');
                }
                continue;
            }
            unset($position['visible']);
            $ownViews = $id !== null ? (array) $source['viewports'] : [];
            $views = $this->viewports($element['viewports'] ?? [], $source !== null ? (array) $source['viewports'] : [], $path . '.viewports', $errors);
            $result['places'][$id !== null ? 'e' . $id : 'n' . $index] = [
                'position' => $position,
                'viewports' => $views + $ownViews,
                'limits' => $component['limits'] ?? null,
                'field' => $path,
            ];

            $reference = $source !== null ? $storedValues[$source['id']] ?? [] : [];
            $result['plans'][] = [
                'id' => $id,
                'key' => $key,
                'copyOf' => $copyOf,
                'componentId' => $componentId,
                'cssClass' => $cssClass,
                'position' => $id !== null && $position === $source['position'] ? null : $position,
                'viewports' => array_filter($views, static fn (array $view, string $alias): bool => $view !== ($ownViews[$alias] ?? null), \ARRAY_FILTER_USE_BOTH),
                'values' => [
                    ...($id !== null && !\array_key_exists('values', $element) ? [] : $this->values($element['values'] ?? [], $path . '.values', $component, $reference, $id === null, $context, $errors)),
                    ...($copyOf !== null && $raw !== null ? self::unknownValues($raw, $copyOf) : []),
                ],
            ];
        }
        $result['removed'] = array_values(array_diff(array_keys($storedById), array_keys($ids)));

        return $result;
    }

    /**
     * Views the client sent, also those that did not change.
     *
     * @param array<string, View> $stored of the element or of the one it is a copy of
     * @param Errors              $errors
     *
     * @return array<string, View>
     */
    private function viewports(mixed $sent, array $stored, string $path, array &$errors): array
    {
        if (!self::isObject($sent)) {
            $errors[] = ['field' => $path, 'code' => 'type'];

            return [];
        }
        $views = [];
        foreach ($sent as $alias => $view) {
            $alias = (string) $alias;
            // Views of plugins are kept, but not made here
            if (!isset(EmotionFormat::DEVICES[$alias]) && !isset($stored[$alias])) {
                $errors[] = ['field' => $path . '.' . $alias, 'code' => 'unknown'];
                continue;
            }
            $checked = self::rect($view, $path . '.' . $alias, true, $errors);
            if ($checked !== null && isset($checked['visible'])) {
                $views[$alias] = $checked;
            }
        }

        return $views;
    }

    /**
     * Values to be written: the changed ones, for a new element all of them.
     *
     * @param Component|null             $component null: the kind of element does not exist any more
     * @param array<string, StoredValue> $reference values the sent ones are compared with, by name
     * @param Errors                     $errors
     *
     * @return list<ValuePlan>
     */
    private function values(mixed $sent, string $path, ?array $component, array $reference, bool $isNew, AdminApiContext $context, array &$errors): array
    {
        if (!\is_array($sent) || !array_is_list($sent) || \count($sent) > self::MAX_VALUES) {
            $errors[] = ['field' => $path, 'code' => \is_array($sent) && array_is_list($sent) ? 'too_many' : 'type'];

            return [];
        }
        /** @var list<array<string, mixed>> $fields */
        $fields = $component['fields'] ?? [];
        $byId = array_column($fields, null, 'id');
        $forms = [];
        $firstOf = [];
        foreach ($fields as $field) {
            $firstOf[$field['name']] ??= $field;
            // The values of an element whose plugin is inactive can be seen, not changed
            if ($component !== null && self::isActive($component) && $field['form'] !== null) {
                $forms[$field['name']] ??= $field['form'];
            }
        }
        $fieldNames = array_column($reference, 'fieldId');
        $fieldNames = $fieldNames !== [] ? array_combine($fieldNames, array_keys($reference)) : [];

        $values = [];
        foreach ($sent as $index => $entry) {
            $fieldId = self::isObject($entry) ? $entry['fieldId'] ?? null : null;
            if (!self::isObject($entry) || !\is_int($fieldId)) {
                $errors[] = ['field' => $path . '.' . $index, 'code' => 'type'];
                continue;
            }
            $name = isset($byId[$fieldId]) ? (string) $byId[$fieldId]['name'] : (isset($fieldNames[$fieldId]) ? (string) $fieldNames[$fieldId] : null);
            if ($name === null || ($entry['name'] ?? $name) !== $name || array_diff(array_keys($entry), ['fieldId', 'name', 'value', 'invalid']) !== []) {
                $errors[] = ['field' => $path . '.' . $index, 'code' => 'unknown'];
                continue;
            }
            if (isset($values[$name]) || !\array_key_exists('value', $entry)) {
                $errors[] = ['field' => $path . '.' . $name, 'code' => isset($values[$name]) ? 'duplicate' : 'required'];
                continue;
            }
            $values[$name] = [
                'fieldId' => $fieldId,
                'json' => isset($byId[$fieldId]) ? EmotionValues::isJson((string) $byId[$fieldId]['valueType']) : $reference[$name]['json'],
                'value' => $entry['value'],
            ];
        }

        $before = array_map(static fn (array $value): mixed => $value['api'], $reference);
        $after = array_map(static fn (array $value): mixed => $value['value'], $values) + $before;
        $plans = [];
        if ($isNew) {
            foreach ($firstOf as $name => $field) {
                if (!isset($values[$name]) && !isset($reference[$name])) {
                    $text = self::preset($field, $forms[$name] ?? null);
                    $after[$name] = EmotionValues::present($text, EmotionValues::isJson((string) $field['valueType']))['value'];
                    $plans[] = ['rowId' => null, 'fieldId' => (int) $field['id'], 'text' => $text];
                }
            }
            foreach (array_diff_key($reference, $values) as $value) {
                $plans[] = self::copied($value);
            }
        }
        $names = array_keys($forms);
        $forms = $forms !== [] ? array_combine($names, EmotionFieldMapper::resolve(array_values($forms), $after)) : [];
        $wrong = [];
        $isChanged = $isNew && $reference === [];
        foreach ($values as $name => ['fieldId' => $fieldId, 'json' => $json, 'value' => $value]) {
            $old = $reference[$name] ?? null;
            if ((!$isNew || $old !== null) && EmotionValues::isUnchanged($old['text'] ?? null, $value, $json)) {
                if ($isNew && $old !== null) {
                    $plans[] = self::copied($old);
                }
                continue;
            }
            $isChanged = true;
            $form = $forms[$name] ?? null;
            $found = $this->valueErrors($form, $firstOf[$name] ?? null, $value, $old, $isNew, $context);
            foreach ($found as $field => $code) {
                $errors[] = ['field' => $path . '.' . $name . ($field !== '' ? '.' . $field : ''), 'code' => $code];
                $wrong[$name] = true;
            }
            if ($found !== []) {
                continue;
            }
            $text = EmotionValues::toStorage($form !== null ? $this->normalized($form, $value, $old['api'] ?? null) : $value, $json, $old['text'] ?? null);
            $after[$name] = EmotionValues::present($text, $json)['value'];
            if ($isNew || $old === null || $text !== $old['text']) {
                $plans[] = ['rowId' => $isNew ? null : $old['rowId'] ?? null, 'fieldId' => self::fieldOfChoice($form, $value) ?? $fieldId, 'text' => $text];
            }
        }
        // A value that was missing before stays a warning, see EmotionWarnings
        $missingBefore = $reference !== [] || !$isNew ? EmotionFieldMapper::missing(EmotionFieldMapper::resolve(array_values($forms), $before), $before) : [];
        foreach (array_diff(EmotionFieldMapper::missing(array_values($forms), $after), $missingBefore) as $name) {
            if (!isset($wrong[$name])) {
                $errors[] = ['field' => $path . '.' . $name, 'code' => 'required'];
                $wrong[$name] = true;
            }
        }
        // The plugin only gets values that fit to the fields
        if ($component !== null && $isChanged && $wrong === [] && self::isActive($component)) {
            foreach ($this->definitions->errors($component, array_replace(array_fill_keys(array_keys($firstOf), null), array_intersect_key($after, $firstOf))) as $name => $code) {
                $errors[] = ['field' => $path . '.' . $name, 'code' => $code];
            }
        }

        return $plans;
    }

    /**
     * Errors of a changed value by place in the value; '' is the value itself.
     *
     * @param array<string, mixed>|null $form
     * @param array<string, mixed>|null $field
     * @param StoredValue|null          $old
     *
     * @return array<string, string>
     */
    private function valueErrors(?array $form, ?array $field, mixed $value, ?array $old, bool $isNew, AdminApiContext $context): array
    {
        $isPreset = $isNew && $old === null && ($value === null || $value === '' || $value === [] || $value === ($field['defaultValue'] ?? null));
        if ($form === null || ($form['readOnly'] ?? false) === true) {
            return $isPreset ? [] : ['' => 'readOnly'];
        }
        $before = $old['api'] ?? null;
        $code = EmotionFieldMapper::check($form, $value, $before);
        if ($code !== null) {
            return ['' => $code];
        }
        if ($form['type'] === EmotionFieldMapper::TYPE_JSON) {
            return \is_array($value) ? $this->listErrors((string) ($form['format'] ?? ''), $value, \is_array($before) ? $before : [], $context) : [];
        }
        $code = $this->recordError($form, EmotionFieldMapper::read($form, $value)['value'], EmotionFieldMapper::read($form, $before)['value'], $context);

        return $code !== null ? ['' => $code] : [];
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param array<array-key, mixed> $before
     *
     * @return array<string, string>
     */
    private function listErrors(string $format, array $rows, array $before, AdminApiContext $context): array
    {
        $errors = [];
        if ($format === 'banner-areas') {
            $errors = EmotionLists::areas($rows, $before);
            if ($this->areasWithoutLink) {
                $errors = array_values(array_filter($errors, static fn (array $error): bool => $error['code'] !== 'required' || !str_ends_with($error['field'], '.link')));
            }
        } elseif ($format === 'banner-slides') {
            $errors = EmotionLists::slides($this->storedPaths($rows, $before), $before, $this->mediaPaths($rows));
        } elseif ($format === 'manufacturers') {
            ['ids' => $ids, 'errors' => $errors] = EmotionLists::newIds($rows, $before, 'supplierId');
            $field = ['type' => ConfigFieldMapper::TYPE_ENTITY] + ConfigFieldMapper::entity('manufacturer', 'id', false);
            foreach ($ids as $index => $id) {
                $code = $this->recordError($field, $id, null, $context);
                if ($code !== null) {
                    $errors[] = ['field' => $index . '.supplierId', 'code' => $code];
                }
            }
        }

        return array_column($errors, 'code', 'field');
    }

    /**
     * Elements often use the same records, each is looked up once.
     *
     * @param array<string, mixed> $form
     */
    private function recordError(array $form, mixed $value, mixed $before, AdminApiContext $context): ?string
    {
        if ($value === null || $value === $before || !\in_array($form['type'], [ConfigFieldMapper::TYPE_MEDIA, ConfigFieldMapper::TYPE_ENTITY], true)) {
            return null;
        }
        $key = serialize([$form['type'], $form['entity'] ?? null, $form['media'] ?? null, $value, $before]);
        if (!\array_key_exists($key, $this->recordErrors)) {
            $this->recordErrors[$key] = $this->records->check($form, $value, $before, $context);
        }

        return $this->recordErrors[$key];
    }

    /**
     * Value as the shop expects it: media as path, also if the client sent their address on this server, and none as
     * empty text, because the shop takes "0" for a path.
     *
     * @param array<string, mixed> $form
     */
    private function normalized(array $form, mixed $value, mixed $before): mixed
    {
        if (($form['format'] ?? null) === 'banner-slides' && \is_array($value)) {
            return $this->storedPaths($value, \is_array($before) ? $before : []);
        }
        if ($form['type'] === ConfigFieldMapper::TYPE_MEDIA && \is_string($value)) {
            if (EmotionFieldMapper::read($form, $value)['value'] === null) {
                return '';
            }
            if ($this->media->typesByPath([$value]) !== []) {
                return $this->media->storedPath($value);
            }
        }

        return $value;
    }

    /**
     * Pictures that did not change keep the spelling of their path.
     *
     * @param array<array-key, mixed> $rows
     * @param array<array-key, mixed> $before
     *
     * @return array<array-key, mixed>
     */
    private function storedPaths(array $rows, array $before): array
    {
        return array_map(function (mixed $row) use ($before): mixed {
            if (\is_array($row) && \is_string($row['path'] ?? null) && $row['path'] !== ''
                && !EmotionLists::isStoredSlide($row, $before) && preg_match('#^https?://#i', $row['path']) !== 1
            ) {
                $row['path'] = $this->media->storedPath($row['path']);
            }

            return $row;
        }, $rows);
    }

    /**
     * @param array<array-key, mixed> $rows
     *
     * @return array<int, string> stored paths of the media the rows name, by id
     */
    private function mediaPaths(array $rows): array
    {
        $ids = array_values(array_filter(array_map(static fn (mixed $row): ?int => \is_array($row) ? EmotionLists::id($row['mediaId'] ?? null) : null, $rows)));
        $paths = [];
        foreach ($ids === [] ? [] : $this->connection->fetchAllKeyValue('SELECT id, path FROM s_media WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]) as $id => $path) {
            $paths[(int) $id] = (string) $path;
        }

        return $paths;
    }

    /**
     * Text of a field of a new element that was not sent.
     *
     * @param array<string, mixed>      $field
     * @param array<string, mixed>|null $form
     */
    private static function preset(array $field, ?array $form): string
    {
        if (EmotionValues::isJson((string) $field['valueType'])) {
            return '[]';
        }
        $default = (string) $field['defaultValue'];
        if ($form === null) {
            return $default;
        }
        $read = EmotionFieldMapper::read($form, $default);

        // The preset "0" of a medium means none, but the shop would take it for a path
        return !$read['readable'] || ($form['type'] === ConfigFieldMapper::TYPE_MEDIA && $read['value'] === null) ? '' : $default;
    }

    /**
     * @param StoredValue $value
     *
     * @return ValuePlan
     */
    private static function copied(array $value): array
    {
        // Sliders of the shop break on an empty text
        return ['rowId' => null, 'fieldId' => $value['fieldId'], 'text' => $value['json'] && $value['api'] === null ? '[]' : (string) $value['text']];
    }

    /**
     * Values of fields that do not exist any more, for a copy.
     *
     * @param Raw $raw
     *
     * @return list<ValuePlan>
     */
    private static function unknownValues(array $raw, int $elementId): array
    {
        $values = [];
        foreach ($raw['values'] as $row) {
            if ((int) $row['elementID'] === $elementId && !isset($raw['fields'][(int) $row['fieldID']])) {
                $values[] = ['rowId' => null, 'fieldId' => (int) $row['fieldID'], 'text' => \is_scalar($row['value']) ? (string) $row['value'] : ''];
            }
        }

        return $values;
    }

    /**
     * @param Errors $errors
     *
     * @return ($withVisible is true ? View|null : Rect|null)
     */
    private static function rect(mixed $sent, string $path, bool $withVisible, array &$errors): ?array
    {
        if (!self::isObject($sent)) {
            $errors[] = ['field' => $path, 'code' => 'type'];

            return null;
        }
        $names = $withVisible ? [...self::RECT, 'visible'] : self::RECT;
        $count = \count($errors);
        foreach (array_diff(array_keys($sent), $names) as $name) {
            $errors[] = ['field' => $path . '.' . $name, 'code' => 'unknown'];
        }
        foreach ($names as $name) {
            $value = $sent[$name] ?? null;
            if ($value === null || ($name === 'visible' ? !\is_bool($value) : !\is_int($value))) {
                $errors[] = ['field' => $path . '.' . $name, 'code' => $value === null ? 'required' : 'type'];
            } elseif ($name !== 'visible' && abs($value) > self::MAX_CELL) {
                $errors[] = ['field' => $path, 'code' => EmotionGrid::OUTSIDE];
            }
        }
        if (\count($errors) > $count) {
            return null;
        }
        $rect = ['startRow' => $sent['startRow'], 'startCol' => $sent['startCol'], 'endRow' => $sent['endRow'], 'endCol' => $sent['endCol']];

        return $withVisible ? $rect + ['visible' => $sent['visible']] : $rect;
    }

    /**
     * @phpstan-assert-if-true array<string, mixed> $value
     */
    private static function isObject(mixed $value): bool
    {
        return \is_array($value) && ($value === [] || !array_is_list($value));
    }
}
