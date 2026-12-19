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

namespace Nuevo5\AdminApi\Filter;

/**
 * A checked condition of the filter builder: field, operator, value and the parameter of the field (e.g. the
 * customer group of a price). Created by {@see ConditionTree::parse()} only.
 */
final class Condition
{
    /**
     * @param bool|int|float|string|list<int|string>|null $value
     */
    public function __construct(
        public readonly FilterField $field,
        public readonly string $operator,
        public readonly bool|int|float|string|array|null $value,
        public readonly ?string $parameter,
    ) {
    }

    /**
     * Stored form (JSON), as a client sends it.
     *
     * @return array{field: string, operator: string, value: bool|int|float|string|list<int|string>|null, parameter?: string}
     */
    public function toArray(): array
    {
        $data = ['field' => $this->field->name, 'operator' => $this->operator, 'value' => $this->value];
        if ($this->parameter !== null) {
            $data['parameter'] = $this->parameter;
        }

        return $data;
    }
}
