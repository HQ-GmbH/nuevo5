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

namespace Nuevo5\PluginSdk\Emotion;

use Nuevo5\PluginSdk\PluginApi;

/**
 * What the new backend has to know about an element of a shopping world beyond its fields in the database, see
 * docs/plugins/einkaufswelt-elemente.md. Register the class as a service with the tag "nuevo5.admin_api.emotion_element"
 * ({@see \Nuevo5\PluginSdk\Tags::EMOTION_ELEMENT}).
 *
 * The element itself is still installed with "shopware.emotion_component_installer". Without a definition it keeps
 * working, with the form its fields give and without limits. A definition only applies to elements of its own plugin.
 */
#[PluginApi]
interface EmotionElementDefinition
{
    /**
     * "xtype" the element was installed with. Elements of the core cannot be described.
     */
    public function xType(): string;

    /**
     * New elements and changed sizes must keep to them. An element that is already outside can still be moved and saved.
     */
    public function limits(): ElementLimits;

    /**
     * Fields of the form as GET /v1/emotions/components names them, in the same order. Return them with changes in "form":
     * type, options, entity, multiple, label, help, required, readOnly and visibleWhen. "form" is null if the backend
     * cannot show the field, e.g. because of a store of the plugin; an array with "type" makes it editable. Fields
     * cannot be added, removed or renamed. If the answer has a mistake, the fields stay as they were.
     *
     * @param list<array<string, mixed>> $fields
     *
     * @return array<array<string, mixed>>
     */
    public function fields(array $fields): array;

    /**
     * Mistakes of a new or changed element, after the backend has checked every value against its field. Return codes by
     * field name, e.g. ['table_id' => 'option']: "required", "option", "format", "min", "max" and "not_found" have texts in
     * the backend, any other code of small letters, digits and "_" is shown as "not valid". Only read here.
     *
     * @param array<string, mixed> $values stored text by field name, null or empty without one; a list for fields with the value type "json"
     *
     * @return array<string, string>
     */
    public function validate(array $values): array;
}
