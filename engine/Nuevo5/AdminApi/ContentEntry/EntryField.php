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

namespace Nuevo5\AdminApi\ContentEntry;

use Nuevo5\AdminApi\ContentType\FieldType;
use Nuevo5\AdminApi\Entity\ContentTypes;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\ConfigValueFormat;
use Nuevo5\AdminApi\Form\FieldValidator;

/**
 * One field of the entries of a content type: how the form shows it, and how the shop stores its value. Several records
 * are stored as "|1|2|", products by their order number, everything else by its id.
 *
 * @phpstan-type Column array{nullable: bool, unicode: bool, characters: int|null, bytes: int|null}
 */
final class EntryField
{
    public const INPUTS = [
        FieldType::KIND_TEXT => ConfigFieldMapper::TYPE_TEXT,
        FieldType::KIND_LONG => ConfigFieldMapper::TYPE_TEXTAREA,
        FieldType::KIND_HTML => ConfigFieldMapper::TYPE_HTML,
        FieldType::KIND_CODE => ConfigFieldMapper::TYPE_TEXTAREA,
        FieldType::KIND_INTEGER => ConfigFieldMapper::TYPE_INTEGER,
        FieldType::KIND_BOOLEAN => ConfigFieldMapper::TYPE_BOOLEAN,
        FieldType::KIND_DATE => ConfigFieldMapper::TYPE_DATE,
        FieldType::KIND_CHOICE => ConfigFieldMapper::TYPE_SELECT,
        FieldType::KIND_MEDIA => ConfigFieldMapper::TYPE_MEDIA,
        FieldType::KIND_RECORD => ConfigFieldMapper::TYPE_ENTITY,
    ];

    private const TEXTS = [FieldType::KIND_TEXT, FieldType::KIND_LONG, FieldType::KIND_HTML, FieldType::KIND_CODE];

    /**
     * Range of the column (INT)
     */
    private const MIN_INTEGER = -2147483648;
    private const MAX_INTEGER = 2147483647;

    /**
     * @param array{min: int|null, max: int|null, options: list<array{value: string, label: string}>} $settings
     * @param Column                                                                                  $column
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $help,
        public readonly FieldType $type,
        public readonly bool $required,
        public readonly bool $listed,
        public readonly bool $searchable,
        public readonly bool $translatable,
        public readonly array $settings,
        private readonly array $column,
    ) {
    }

    /**
     * Description of the input for the form, as for configuration forms. null: only the classic backend can fill the
     * field, because it is one of a plugin or its choices are defined in Ext JS.
     *
     * @return array<string, mixed>|null
     */
    public function input(): ?array
    {
        $options = self::options($this->type, $this->settings['options']);
        if ($options === null) {
            return null;
        }
        $input = [
            'name' => $this->name,
            'type' => self::INPUTS[$this->type->kind],
            'label' => $this->label,
            'help' => $this->help !== '' ? $this->help : null,
            'required' => $this->required && $this->type->kind !== FieldType::KIND_BOOLEAN,
            'scope' => 'record',
            'default' => null,
            'value' => null,
            'inherited' => false,
            'readOnly' => false,
            'translatable' => $this->translatable,
        ] + $options;
        if ($this->type->kind === FieldType::KIND_CODE) {
            $input['code'] = true;
        }
        if ($this->type->kind === FieldType::KIND_INTEGER) {
            foreach (['min', 'max'] as $limit) {
                if ($this->settings[$limit] !== null) {
                    $input[$limit] = (float) $this->settings[$limit];
                }
            }
        }
        if ($this->isText()) {
            $input['maxLength'] = $this->column['characters'] ?? $this->column['bytes'] ?? ConfigFieldMapper::MAX_TEXT_LENGTH;
        }

        return $input;
    }

    /**
     * Properties of the input that depend on the kind of field: choices, media or records. null if there is no input.
     *
     * @param list<array{value: string, label: string}> $choices
     *
     * @return array<string, mixed>|null
     */
    public static function options(FieldType $type, array $choices): ?array
    {
        return match ($type->kind) {
            FieldType::KIND_CHOICE => $choices !== [] ? ['options' => array_values(array_filter($choices, static fn (array $choice): bool => $choice['value'] !== '')), 'multiple' => false] : null,
            FieldType::KIND_MEDIA => ConfigFieldMapper::media('any', 'id', $type->multiple),
            FieldType::KIND_RECORD => match ($type->target) {
                'product' => ConfigFieldMapper::entity('variant', 'number', $type->multiple, $type->multiple),
                'shop' => ConfigFieldMapper::entity('shop', 'id', $type->multiple, $type->multiple),
                default => ConfigFieldMapper::entity(ContentTypes::PREFIX . str_replace('_', '-', strtolower((string) $type->type)), 'id', $type->multiple, $type->multiple),
            },
            FieldType::KIND_OTHER => null,
            default => [],
        };
    }

    public function isText(): bool
    {
        return \in_array($this->type->kind, self::TEXTS, true);
    }

    /**
     * Value for the API: text, number, date as YYYY-MM-DD, ids and order numbers. The raw text for a field without input.
     */
    public function toApi(mixed $stored): mixed
    {
        $input = $this->input();
        $text = \is_scalar($stored) ? (string) $stored : '';

        return match ($input['type'] ?? null) {
            ConfigFieldMapper::TYPE_INTEGER => $text !== '' ? (int) $text : null,
            ConfigFieldMapper::TYPE_BOOLEAN => (bool) $stored,
            ConfigFieldMapper::TYPE_DATE => $text !== '' && !str_starts_with($text, '0000') ? substr($text, 0, 10) : null,
            ConfigFieldMapper::TYPE_SELECT => $text !== '' ? $text : null,
            ConfigFieldMapper::TYPE_MEDIA, ConfigFieldMapper::TYPE_ENTITY => ConfigValueFormat::records($stored, $input ?? []),
            default => $text,
        };
    }

    /**
     * Value for the table, in the format of the classic backend. $value comes from toApi() or validate().
     */
    public function toStored(mixed $value): string|int|null
    {
        if (\is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (\is_array($value)) {
            $value = $value !== [] ? '|' . implode('|', $value) . '|' : null;
        }
        if ($value === null) {
            return $this->column['nullable'] ? null : ($this->type->kind === FieldType::KIND_INTEGER || ($this->type->kind === FieldType::KIND_MEDIA && !$this->type->multiple) ? 0 : '');
        }

        // The column of a linked record is text, that of a medium a number
        return \is_int($value) && $this->type->kind !== FieldType::KIND_RECORD ? $value : (string) $value;
    }

    /**
     * Whether an entry has no value here; 0 and "no" are values.
     */
    public static function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /**
     * Checks a value of the API without looking up the records.
     *
     * @return array{error: string}|array{value: mixed}
     */
    public function validate(mixed $value): array
    {
        $input = $this->input();
        if ($input === null) {
            return ['error' => 'readOnly'];
        }
        if ($value === null || $value === '' || ($value === [] && ($input['multiple'] ?? false) === true)) {
            if ($this->type->kind === FieldType::KIND_BOOLEAN) {
                return ['error' => 'type'];
            }
            if ($input['required'] === true || ($this->type->kind === FieldType::KIND_DATE && !$this->column['nullable'])) {
                return ['error' => 'required'];
            }

            return ['value' => $this->toApi(null)];
        }
        $result = FieldValidator::validate($input, $value, true);
        if (isset($result['error'])) {
            return $result;
        }
        $stored = $this->toStored($result['value']);
        if (\is_int($stored)) {
            return match (true) {
                $stored < self::MIN_INTEGER => ['error' => 'min'],
                $stored > self::MAX_INTEGER => ['error' => 'max'],
                default => $result,
            };
        }

        return match (true) {
            $this->column['characters'] !== null && mb_strlen((string) $stored) > $this->column['characters'] => ['error' => $this->type->multiple ? 'too_many' : 'length'],
            $this->column['bytes'] !== null && \strlen((string) $stored) > $this->column['bytes'] => ['error' => 'length'],
            !$this->column['unicode'] && preg_match('/[\x{10000}-\x{10FFFF}]/u', (string) $stored) === 1 => ['error' => 'characters'],
            default => $result,
        };
    }
}
