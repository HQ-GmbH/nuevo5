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

use Nuevo5\AdminApi\ContentType\TypeRegistration;
use Nuevo5\AdminApi\ContentType\TypeSchema;
use Nuevo5\AdminApi\Entity\ContentTypes;

/**
 * A content type as the pages of its entries need it.
 */
final class EntryType
{
    /**
     * @param array<string, EntryField>                        $fields by name, in the order of the form
     * @param list<array{label: string, fields: list<string>}> $groups
     * @param array<array-key, mixed>                          $config stored definition
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly bool $showInFrontend,
        public readonly ?string $titleField,
        public readonly array $fields,
        public readonly array $groups,
        public readonly array $config,
    ) {
    }

    /**
     * Name of the table; it is made of letters, digits, "-" and "_" and comes from the definition, never from the request.
     */
    public function table(): string
    {
        return TypeSchema::table($this->name);
    }

    /**
     * Name of the type in /v1/entities, /v1/translations and /v1/usages.
     */
    public function recordType(): string
    {
        return ContentTypes::PREFIX . str_replace('_', '-', strtolower($this->name));
    }

    /**
     * @param 'read'|'create'|'edit'|'delete' $privilege
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function rights(string $name, string $privilege): array
    {
        return [[TypeRegistration::resource($name), $privilege]];
    }

    /**
     * Row of the table with every field under its name. After a plugin has changed only upper and lower case in the name
     * of a field, the column keeps the old spelling.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function row(array $row): array
    {
        $columns = array_change_key_case($row);
        foreach ($this->fields as $field) {
            if (!\array_key_exists($field->name, $row)) {
                $row[$field->name] = $columns[strtolower($field->name)] ?? null;
            }
        }

        return $row;
    }

    /**
     * Field with the name of an entry: the title field, otherwise the first one.
     */
    public function title(): ?EntryField
    {
        return $this->fields[$this->titleField ?? ''] ?? (array_values($this->fields)[0] ?? null);
    }
}
