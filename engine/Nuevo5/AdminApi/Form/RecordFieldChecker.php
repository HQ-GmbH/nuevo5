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

namespace Nuevo5\AdminApi\Form;

use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;

/**
 * Second check of fields of the types "media" and "entity", after FieldValidator has checked the form of the value:
 * the records must exist, and the user must be allowed to select them. Values the field already contains stay valid,
 * also when the record is gone, so that a form can be saved without repairing old references first.
 */
final class RecordFieldChecker
{
    private const MEDIA_TYPES = ['image' => ['IMAGE'], 'video' => ['VIDEO']];

    public function __construct(private readonly EntityTypeRegistry $types, private readonly MediaLibrary $media)
    {
    }

    /**
     * Error code, or null if the value may be stored.
     *
     * @param array<string, mixed> $field   description of the field
     * @param mixed                $value   value of FieldValidator::validate()
     * @param mixed                $stored  stored value in the form of the API
     * @param AdminApiContext|null $context null skips the check of the right (values that do not come from a user)
     */
    public function check(array $field, mixed $value, mixed $stored, ?AdminApiContext $context): ?string
    {
        $type = $field['type'] ?? null;
        if (($type !== ConfigFieldMapper::TYPE_MEDIA && $type !== ConfigFieldMapper::TYPE_ENTITY) || $value === $stored) {
            return null;
        }
        $kept = \is_array($stored) ? $stored : [$stored];
        $new = [];
        foreach (\is_array($value) ? $value : [$value] as $item) {
            if ((\is_int($item) || \is_string($item)) && !\in_array($item, $kept, true)) {
                $new[] = $item;
            }
        }
        if ($new === []) {
            return null;
        }

        return $type === ConfigFieldMapper::TYPE_MEDIA ? $this->media($field, $new) : $this->entity($field, $new, $context);
    }

    /**
     * @param array<string, mixed>       $field
     * @param non-empty-list<int|string> $values
     */
    private function entity(array $field, array $values, ?AdminApiContext $context): ?string
    {
        $definition = \is_array($field['entity'] ?? null) ? $field['entity'] : [];
        $type = $this->types->get((string) ($definition['type'] ?? ''));
        if ($type === null) {
            return 'not_found';
        }
        if ($context !== null && !RegisteredRights::isAllowed($context, $type->rights())) {
            return 'forbidden';
        }
        $found = [];
        foreach ($type->resolve($values, (string) ($definition['key'] ?? 'id')) as $item) {
            $found[mb_strtolower((string) $item->value)] = true;
        }
        foreach ($values as $value) {
            if (!isset($found[mb_strtolower((string) $value)])) {
                return 'not_found';
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>       $field
     * @param non-empty-list<int|string> $values
     */
    private function media(array $field, array $values): ?string
    {
        $definition = \is_array($field['media'] ?? null) ? $field['media'] : [];
        $types = ($definition['store'] ?? 'id') === 'path'
            ? $this->media->typesByPath(array_values(array_filter($values, \is_string(...))))
            : $this->media->typesById(array_values(array_filter($values, \is_int(...))));
        $accepted = self::MEDIA_TYPES[$definition['accept'] ?? 'any'] ?? null;
        foreach ($values as $value) {
            $type = $types[$value] ?? null;
            if ($type === null) {
                if (\is_string($value) && preg_match('#^https?://#i', $value) === 1) {
                    if (($definition['allowExternal'] ?? false) === true) {
                        continue;
                    }

                    return 'invalid';
                }

                return 'not_found';
            }
            if ($accepted !== null && !\in_array($type, $accepted, true)) {
                return 'option';
            }
        }

        return null;
    }
}
