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

namespace Nuevo5\AdminApi\Article;

/**
 * One checked change of the mass editing (step C3c12): field, operator, value, customer group (prices) and, for free
 * text fields, the field description of {@see \Nuevo5\AdminApi\Form\AttributeForm::describe()}. Created by
 * {@see MassEditOperations::check()} only.
 */
final class MassEditOperation
{
    /**
     * @param bool|int|float|string|list<int>|null $value
     * @param array<string, mixed>|null            $attribute
     */
    public function __construct(
        public readonly string $field,
        public readonly string $operator,
        public readonly bool|int|float|string|array|null $value,
        public readonly ?string $customerGroup,
        public readonly string $scope,
        public readonly string $type,
        public readonly ?array $attribute = null,
    ) {
    }

    /**
     * Column of a free text field, or null.
     */
    public function column(): ?string
    {
        return $this->attribute !== null ? (string) $this->attribute['name'] : null;
    }

    /**
     * Stored form (JSON), as a client sends it.
     *
     * @return array{field: string, operator: string, value: bool|int|float|string|list<int>|null, customerGroup?: string}
     */
    public function toArray(): array
    {
        $data = ['field' => $this->field, 'operator' => $this->operator, 'value' => $this->value];
        if ($this->customerGroup !== null) {
            $data['customerGroup'] = $this->customerGroup;
        }

        return $data;
    }
}
