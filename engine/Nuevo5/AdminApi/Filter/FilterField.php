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

use InvalidArgumentException;

/**
 * One field of the filter builder (step C3c12, docs/BACKEND-ARCHITEKTUR.md): name, type and the SQL expression
 * the server compares. Fields are defined on the server only; a client chooses them by name, so no expression of a
 * client ever reaches the database. Meant to be reused by the rule engine (docs/ROADMAP.md, "Regel-Engine").
 *
 * - expression: SQL of the compared value, e.g. "d.instock". May contain "{parameter}", which is replaced by the
 *   bound value of the parameter of the condition (e.g. the customer group of a price).
 * - exists: linked rows ("FROM s_articles_prices p WHERE p.articledetailsID = d.id"); the condition then reads
 *   EXISTS (SELECT 1 <exists> AND <comparison>), and the negated operators NOT EXISTS (…). May contain "{parameter}".
 * - options: allowed values of an option field (value and label), or null for ids or keys from a source the client
 *   loads itself (optionSource, e.g. "suppliers"); optionType tells whether values are ids or keys.
 */
final class FilterField
{
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_INTEGER = 'integer';
    public const TYPE_NUMBER = 'number';
    public const TYPE_TEXT = 'text';
    public const TYPE_DATE = 'date';
    public const TYPE_OPTION = 'option';

    public const OPTION_ID = 'id';
    public const OPTION_KEY = 'key';

    /**
     * Operators per type. "empty" and "notEmpty" take no value, "in" and "notIn" a list.
     */
    public const OPERATORS = [
        self::TYPE_BOOLEAN => ['eq'],
        self::TYPE_INTEGER => ['eq', 'ne', 'lt', 'lte', 'gt', 'gte', 'empty', 'notEmpty'],
        self::TYPE_NUMBER => ['eq', 'ne', 'lt', 'lte', 'gt', 'gte', 'empty', 'notEmpty'],
        self::TYPE_TEXT => ['eq', 'ne', 'contains', 'notContains', 'startsWith', 'endsWith', 'empty', 'notEmpty'],
        self::TYPE_DATE => ['eq', 'lt', 'lte', 'gt', 'gte', 'empty', 'notEmpty'],
        self::TYPE_OPTION => ['in', 'notIn', 'empty', 'notEmpty'],
    ];

    /**
     * @var list<string>
     */
    private readonly array $operators;

    /**
     * @param list<array{value: string|int, label: string}>|null $options          allowed values of an option field
     * @param list<array{value: string, label: string}>|null     $parameterOptions allowed values of the parameter
     * @param list<string>|null                                  $operators        a subset of the operators of the type
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $expression,
        public readonly ?string $exists = null,
        public readonly string $group = '',
        public readonly ?string $label = null,
        public readonly ?array $options = null,
        public readonly string $optionType = self::OPTION_ID,
        public readonly ?string $optionSource = null,
        public readonly ?string $parameter = null,
        public readonly ?array $parameterOptions = null,
        ?array $operators = null,
    ) {
        if (!isset(self::OPERATORS[$type])) {
            throw new InvalidArgumentException(sprintf('Unknown type "%s" of filter field "%s".', $type, $name));
        }
        if ($operators !== null && array_diff($operators, self::OPERATORS[$type]) !== []) {
            throw new InvalidArgumentException(sprintf('Filter field "%s" names operators its type does not have.', $name));
        }
        if ($parameter === null && (str_contains($expression, '{parameter}') || str_contains((string) $exists, '{parameter}'))) {
            throw new InvalidArgumentException(sprintf('Filter field "%s" uses {parameter} without a parameter.', $name));
        }
        $this->operators = $operators ?? self::OPERATORS[$type];
    }

    /**
     * @return list<string>
     */
    public function operators(): array
    {
        return $this->operators;
    }

    /**
     * Description for clients (filter builder).
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        $description = ['name' => $this->name, 'type' => $this->type, 'group' => $this->group, 'operators' => $this->operators];
        if ($this->label !== null) {
            $description['label'] = $this->label;
        }
        if ($this->type === self::TYPE_OPTION) {
            $description['optionType'] = $this->optionType;
            if ($this->options !== null) {
                $description['options'] = $this->options;
            }
            if ($this->optionSource !== null) {
                $description['optionSource'] = $this->optionSource;
            }
        }
        if ($this->parameter !== null) {
            $description['parameter'] = ['name' => $this->parameter, 'options' => $this->parameterOptions ?? []];
        }

        return $description;
    }
}
