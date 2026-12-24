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

use LogicException;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\FieldCondition;

/**
 * Takes over what a plugin changes in the description of its fields. Anything the backend or the storage cannot deal
 * with is an exception, so a plugin never gets a form that loses values.
 *
 * @phpstan-import-type Field from ComponentLibrary
 */
final class ElementFields
{
    private const CHANGEABLE = ['type', 'options', 'entity', 'multiple', 'label', 'help', 'required', 'readOnly', 'visibleWhen'];

    /**
     * Settings that belong to a type and go with it
     */
    private const SETTINGS = ['options', 'entity', 'multiple', 'media', 'maxItems', 'maxLength', 'min', 'max', 'code', 'format', 'entityTypeFrom'];

    private const TYPES = [
        ConfigFieldMapper::TYPE_TEXT, ConfigFieldMapper::TYPE_TEXTAREA, ConfigFieldMapper::TYPE_HTML, ConfigFieldMapper::TYPE_COLOR, ConfigFieldMapper::TYPE_BOOLEAN,
        ConfigFieldMapper::TYPE_INTEGER, ConfigFieldMapper::TYPE_FLOAT, ConfigFieldMapper::TYPE_SELECT, ConfigFieldMapper::TYPE_DATE, ConfigFieldMapper::TYPE_DATETIME,
        ConfigFieldMapper::TYPE_TIME, ConfigFieldMapper::TYPE_MEDIA, ConfigFieldMapper::TYPE_ENTITY, EmotionFieldMapper::TYPE_JSON,
    ];

    /**
     * Longer lists belong into an entity type with a search
     */
    private const MAX_OPTIONS = 1000;

    public function __construct(private readonly EntityTypeRegistry $entityTypes)
    {
    }

    /**
     * @param list<array<string, mixed>> $fields  as EmotionFieldMapper describes them
     * @param array<mixed>               $changed answer of the plugin
     *
     * @return list<array<string, mixed>>
     */
    public function change(array $fields, array $changed): array
    {
        $changed = array_values($changed);
        $names = static fn (array $list): array => array_map(static fn (mixed $field): array => \is_array($field) ? [$field['id'] ?? null, $field['name'] ?? null] : [], $list);
        if ($names($fields) !== $names($changed)) {
            throw new LogicException('fields() must return the same fields in the same order.');
        }
        $result = [];
        foreach ($fields as $index => $field) {
            $form = $changed[$index]['form'] ?? null;
            if ($form !== null && !self::isSame($form, $field['form'])) {
                if (!\is_array($form)) {
                    throw new LogicException(sprintf('"form" of the field "%s" must be an array.', $field['name']));
                }
                $field = array_replace($field, ['form' => $this->form($field, $form), 'reason' => null]);
            }
            $result[] = $field;
        }
        FieldCondition::assertValid(array_values(array_filter(array_column($result, 'form'), \is_array(...))));

        return $result;
    }

    /**
     * @param array<string, mixed> $field
     * @param array<mixed>         $form
     *
     * @return array<string, mixed>
     */
    private function form(array $field, array $form): array
    {
        /** @var Field $known */
        $known = $field;
        $name = $known['name'];
        if ($known['xType'] === 'radiofield') {
            // Each choice is a field of its own, the shop stores the number of the chosen one
            throw new LogicException(sprintf('The field "%s" is a radio button and cannot be changed.', $name));
        }
        $before = \is_array($field['form'] ?? null) ? $field['form'] : EmotionFieldMapper::base($known);
        foreach (array_diff_key($form, array_flip(self::CHANGEABLE)) as $key => $value) {
            if (!\array_key_exists($key, $before) || !self::isSame($value, $before[$key])) {
                throw new LogicException(sprintf('"%s" of the field "%s" cannot be changed.', $key, $name));
            }
        }
        $type = $form['type'] ?? $before['type'];
        if (!\in_array($type, self::TYPES, true)) {
            throw new LogicException(sprintf('The field "%s" has no valid type.', $name));
        }
        if (($type === EmotionFieldMapper::TYPE_JSON) !== EmotionValues::isJson($known['valueType'])) {
            throw new LogicException(sprintf('The field "%s" can only have the type "json" if it is stored that way, and no other then.', $name));
        }
        $result = $type === $before['type'] ? $before : array_diff_key($before, array_flip(self::SETTINGS));
        $result = ['type' => $type] + $this->settings($name, $type, $form, $before) + $result;

        foreach (['label', 'help'] as $key) {
            // plainText() must not run twice, it would take "&lt;b&gt;" for a tag then
            if (\array_key_exists($key, $form) && $form[$key] !== $before[$key]) {
                if (!\is_string($form[$key]) && ($form[$key] !== null || $key === 'label')) {
                    throw new LogicException(sprintf('"%s" of the field "%s" must be a text.', $key, $name));
                }
                $result[$key] = ConfigFieldMapper::plainText($form[$key]) ?? ($key === 'label' ? $name : null);
            }
        }
        foreach (['required', 'readOnly'] as $key) {
            if (\array_key_exists($key, $form)) {
                if (!\is_bool($form[$key])) {
                    throw new LogicException(sprintf('"%s" of the field "%s" must be true or false.', $key, $name));
                }
                $result[$key] = $form[$key];
            }
        }
        if ($type === ConfigFieldMapper::TYPE_BOOLEAN) {
            $result['required'] = false;
        }
        if (\array_key_exists('visibleWhen', $form)) {
            $conditions = $form['visibleWhen'] ?? [];
            if (!\is_array($conditions) || !array_is_list($conditions) || array_filter($conditions, \is_array(...)) !== $conditions) {
                throw new LogicException(sprintf('"visibleWhen" of the field "%s" must be a list of conditions.', $name));
            }
            unset($result['visibleWhen']);
            $result += $conditions !== [] ? ['visibleWhen' => $conditions] : [];
        }
        $result['default'] = EmotionFieldMapper::read($result, EmotionValues::present($known['defaultValue'], $type === EmotionFieldMapper::TYPE_JSON)['value'])['value'];

        return $result;
    }

    /**
     * @param array<mixed>         $form
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed>
     */
    private function settings(string $name, string $type, array $form, array $before): array
    {
        if (($form['multiple'] ?? false) !== false && $type !== ConfigFieldMapper::TYPE_ENTITY) {
            throw new LogicException(sprintf('Only a selection of records can have several values, not the field "%s".', $name));
        }
        $given = array_intersect_key($form, ['options' => 0, 'entity' => 0, 'multiple' => 0]);
        if ($type === $before['type'] && self::isSame($given, array_intersect_key($before, $given))) {
            return [];
        }
        if ($type === ConfigFieldMapper::TYPE_SELECT) {
            return ['options' => self::options($name, $form['options'] ?? null), 'multiple' => false];
        }
        if ($type === ConfigFieldMapper::TYPE_ENTITY) {
            return $this->entity($name, $form, $before);
        }

        return match ($type) {
            ConfigFieldMapper::TYPE_TEXT, ConfigFieldMapper::TYPE_TEXTAREA, ConfigFieldMapper::TYPE_HTML => ['maxLength' => ConfigFieldMapper::MAX_TEXT_LENGTH],
            // As for the media fields of the core: elements store the path
            ConfigFieldMapper::TYPE_MEDIA => ConfigFieldMapper::media('any', 'path', false),
            EmotionFieldMapper::TYPE_JSON => ['maxItems' => ConfigFieldMapper::MAX_ITEMS],
            default => [],
        };
    }

    /**
     * The settings of an entity contain an object, and "1" is not "01"
     */
    private static function isSame(mixed $a, mixed $b): bool
    {
        return serialize($a) === serialize($b);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function options(string $name, mixed $options): array
    {
        if (!\is_array($options) || \count($options) > self::MAX_OPTIONS) {
            throw new LogicException(sprintf('The field "%s" needs "options", at most %d.', $name, self::MAX_OPTIONS));
        }
        $result = [];
        foreach ($options as $option) {
            $value = \is_array($option) ? $option['value'] ?? null : null;
            $label = \is_array($option) ? $option['label'] ?? null : null;
            // Values are stored as text
            if ((!\is_string($value) && !\is_int($value)) || !\is_string($label) || isset($result[' ' . $value])) {
                throw new LogicException(sprintf('Each of the "options" of the field "%s" needs a "label" and a "value" of its own.', $name));
            }
            $result[' ' . $value] = ['value' => (string) $value, 'label' => $label];
        }

        return array_values($result);
    }

    /**
     * @param array<mixed>         $form
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed>
     */
    private function entity(string $name, array $form, array $before): array
    {
        $entity = $form['entity'] ?? $before['entity'] ?? null;
        $isMultiple = $form['multiple'] ?? $before['multiple'] ?? false;
        if (!\is_array($entity) || !\is_string($entity['type'] ?? null) || !\is_string($entity['key'] ?? 'id') || !\is_bool($entity['sortable'] ?? false) || !\is_bool($isMultiple)) {
            throw new LogicException(sprintf('The field "%s" needs "entity" with "type" and "key".', $name));
        }
        $key = $entity['key'] ?? 'id';
        $type = $this->entityTypes->get($entity['type']);
        if ($type === null || !\in_array($key, $type->keys(), true)) {
            throw new LogicException(sprintf('The field "%s" names the unknown type of records "%s" or its unknown key "%s".', $name, $entity['type'], $key));
        }

        return ConfigFieldMapper::entity($entity['type'], $key, $isMultiple, $entity['sortable'] ?? false, (array) ($entity['filter'] ?? []));
    }
}
