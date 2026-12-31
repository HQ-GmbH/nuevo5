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

namespace Nuevo5\AdminApi\Settings;

/**
 * What the database does not say about a form of the settings: introduction, groups and better descriptions of single
 * fields.
 *
 * Keys of a field, all optional:
 * - type, options, required: replace those of the element (names of the elements, e.g. "number"); the value keeps its
 *   stored format. Whether a field applies per shop is always decided by the element
 * - label, help, group, min, max, maxLength, visibleWhen, requiredWhen: as in the field description
 * - pattern: regular expression for text values; format: "email"
 * - locked: shown, but never changed here
 * - rights: pairs of resource and privilege of which one is needed in addition to "config"; without it the field is locked
 * - confirm: question before saving, only for the value "confirmValue" if that key is set
 * - followUp: "seo" if the SEO URLs have to be generated again; preview: "html", "rgb" or "product-box"
 *
 * @phpstan-type FieldGroup array{name: string, label: string, help: string|null, collapsed: bool}
 */
final class FormDescription
{
    /**
     * @param list<FieldGroup>                    $groups
     * @param array<string, array<string, mixed>> $fields by name of the element
     */
    public function __construct(
        public readonly ?string $intro = null,
        public readonly array $groups = [],
        public readonly array $fields = [],
    ) {
    }

    /**
     * The other description comes on top: its introduction and its keys win.
     */
    public function merge(self $other): self
    {
        $groups = [];
        foreach ([...$this->groups, ...$other->groups] as $group) {
            $groups[$group['name']] = $group;
        }
        $fields = $this->fields;
        foreach ($other->fields as $name => $field) {
            $fields[$name] = array_replace($fields[$name] ?? [], $field);
        }

        return new self($other->intro ?? $this->intro, array_values($groups), $fields);
    }
}
