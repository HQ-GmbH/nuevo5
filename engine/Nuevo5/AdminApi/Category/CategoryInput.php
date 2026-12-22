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

namespace Nuevo5\AdminApi\Category;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Checks the fields of a category. Only the fields listed here can be changed. A value the category already has is
 * always valid, so that a category with an old template or a deleted image can be saved.
 */
final class CategoryInput
{
    public const ATTRIBUTE_TABLE = 's_categories_attributes';

    /**
     * "extend" takes the layout of the category above
     */
    public const BOX_LAYOUTS = ['extend', 'basic', 'minimal', 'image', 'list'];

    private const FLAGS = ['active', 'blog', 'hideTop'];

    /**
     * Texts with their greatest length: characters, for TEXT columns bytes
     */
    private const TEXTS = [
        'name' => 255,
        'cmsHeadline' => 255,
        'metaTitle' => 255,
    ];

    private const LONG_TEXTS = [
        'cmsText' => 16777215,
        'metaDescription' => 65535,
        'metaKeywords' => 65535,
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributes,
        private readonly RecordFieldChecker $records,
    ) {
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $stored values of the category as {@see CategoryDetails::values()}, null for a new one
     *
     * @return array{values: array<string, mixed>, attributes: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    public function check(array $input, ?array $stored, ?int $id, AdminApiContext $context): array
    {
        $values = [];
        $attributes = [];
        $errors = [];
        if ($stored === null && !\array_key_exists('name', $input)) {
            $errors[] = ['field' => 'name', 'code' => 'required'];
        }
        foreach ($input as $name => $value) {
            $name = (string) $name;
            if ($name === 'attributes') {
                $fields = $this->attributes->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
                $checked = $this->attributes->validate($fields, $value, 'attributes.', self::ATTRIBUTE_TABLE, $id, $context);
                $attributes = $checked['values'];
                array_push($errors, ...$checked['errors']);
                continue;
            }
            if (\is_string($value) && $name !== 'cmsText') {
                $value = trim($value);
            }
            if ($stored !== null && \array_key_exists($name, $stored) && $value === $stored[$name]) {
                continue;
            }
            // An empty text means "not set"
            $value = $value === '' && $name !== 'name' ? null : $value;
            $error = $this->error($name, $value, $stored[$name] ?? null, $context);
            if ($error !== null) {
                $errors[] = ['field' => $name, 'code' => $error];
                continue;
            }
            $values[$name] = $value;
        }

        return ['values' => $values, 'attributes' => $attributes, 'errors' => $errors];
    }

    private function error(string $name, mixed $value, mixed $stored, AdminApiContext $context): ?string
    {
        if (\in_array($name, self::FLAGS, true)) {
            return \is_bool($value) ? null : 'type';
        }
        if ($name === 'name' && $value === '') {
            return 'required';
        }
        if (isset(self::TEXTS[$name])) {
            if (!\is_string($value)) {
                return $value === null && $name !== 'name' ? null : 'type';
            }

            return mb_strlen($value) > self::TEXTS[$name] ? 'too_long' : null;
        }
        if (isset(self::LONG_TEXTS[$name])) {
            if ($value !== null && !\is_string($value)) {
                return 'type';
            }

            return $value !== null && \strlen($value) > self::LONG_TEXTS[$name] ? 'too_long' : null;
        }

        return match ($name) {
            'external' => self::externalError($value),
            'externalTarget' => self::patternError($value, '/^[A-Za-z0-9_-]+$/D', 32),
            // Loaded as "frontend/listing/<template>"
            'template' => self::patternError($value, '~^[A-Za-z0-9_-]+(?:[/.][A-Za-z0-9_-]+)*\.tpl$~D', 255),
            'productBoxLayout' => $value === null || \in_array($value, self::BOX_LAYOUTS, true) ? null : 'option',
            'streamId' => $this->recordError(['type' => ConfigFieldMapper::TYPE_ENTITY] + ConfigFieldMapper::entity('product-stream', 'id', false), $value, $stored, $context),
            'mediaId' => $this->recordError(['type' => ConfigFieldMapper::TYPE_MEDIA] + ConfigFieldMapper::media('image', 'id', false), $value, $stored, $context),
            'shopIds' => $this->idsError($value, 's_core_shops', $stored),
            'blockedCustomerGroupIds' => $this->idsError($value, 's_core_customergroups', $stored),
            default => 'unknown',
        };
    }

    /**
     * Only addresses of web pages: the shop redirects to the address.
     */
    private static function externalError(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!\is_string($value)) {
            return 'type';
        }
        if (mb_strlen($value) > 255) {
            return 'too_long';
        }

        return preg_match('~^https?://[^\s/?#<>"\']+[^\s<>"\']*$~iD', $value) === 1 ? null : 'url';
    }

    private static function patternError(mixed $value, string $pattern, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!\is_string($value)) {
            return 'type';
        }
        if (\strlen($value) > $maxLength) {
            return 'too_long';
        }

        return preg_match($pattern, $value) === 1 ? null : 'invalid';
    }

    /**
     * @param array<string, mixed> $field
     */
    private function recordError(array $field, mixed $value, mixed $stored, AdminApiContext $context): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!\is_int($value) || $value < 1) {
            return 'type';
        }

        return $this->records->check($field, $value, $stored, $context);
    }

    private function idsError(mixed $value, string $table, mixed $stored): ?string
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > 1000) {
            return 'type';
        }
        foreach ($value as $id) {
            if (!\is_int($id) || $id < 1) {
                return 'type';
            }
        }
        $new = array_values(array_diff(array_unique($value), \is_array($stored) ? $stored : []));
        if ($new !== []) {
            $found = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE id IN (?)', [$new], [ArrayParameterType::INTEGER]);
            if ($found !== \count($new)) {
                return 'not_found';
            }
        }

        return $table === 's_core_shops' && \strlen(implode('|', $value)) > 253 ? 'too_long' : null;
    }
}
