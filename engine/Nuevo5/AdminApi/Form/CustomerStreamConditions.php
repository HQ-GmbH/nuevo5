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

use DateTimeImmutable;
use ReflectionClass;
use Shopware\Bundle\CustomerSearchBundle\Condition as C;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use stdClass;

/**
 * Conditions of a customer stream (step C3a6). The Ext JS backend sends them as JSON keyed by class name. The Admin
 * API accepts only the conditions of the core, as a list of {type, ...parameters}, checks each parameter and creates
 * the objects itself. Stored conditions are
 * kept in the format of the Ext JS backend (class name, optional "|suffix", named constructor arguments), so both
 * backends, the cron job and the indexer read the same data. Conditions of plugins or with data this class does not
 * understand are reported as "unsupported" and kept unchanged when the stream is saved.
 */
final class CustomerStreamConditions
{
    public const MAX_CONDITIONS = 50;
    public const MAX_VALUES = 500;
    public const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    public const DEVICES = ['desktop', 'tablet', 'mobile'];

    private const COMPARE = ['=', '!=', '<', '<=', '>', '>='];
    private const ATTRIBUTE_OPERATORS = ['=', '!=', '<', '<=', '>', '>=', 'IN', 'NOT IN', 'BETWEEN', 'STARTS_WITH', 'ENDS_WITH', 'CONTAINS'];

    /**
     * type => [class, [parameter => kind]]. Kinds: ids (list of positive integers), strings (list of texts),
     * weekdays, devices, count (whole number >= 0), amount (number >= 0), compare (operator), date, text, accountMode,
     * age (operator and value), attribute (field, operator, value).
     */
    private const TYPES = [
        'age' => [C\AgeCondition::class, ['operator' => 'ageOperator', 'value' => 'ageValue']],
        'accountMode' => [C\AccountModeCondition::class, ['accountMode' => 'accountMode']],
        'customerAttribute' => [C\CustomerAttributeCondition::class, ['field' => 'field', 'operator' => 'attributeOperator', 'value' => 'attributeValue']],
        'hasAddressWithCountry' => [C\HasAddressWithCountryCondition::class, ['countryIds' => 'ids']],
        'hasNoAddressWithCountry' => [C\HasNoAddressWithCountryCondition::class, ['countryIds' => 'ids']],
        'hasCanceledOrders' => [C\HasCanceledOrdersCondition::class, []],
        'hasNoCanceledOrders' => [C\HasNoCanceledOrdersCondition::class, []],
        'hasNewsletterRegistration' => [C\HasNewsletterRegistrationCondition::class, []],
        'hasNoNewsletterRegistration' => [C\HasNoNewsletterRegistrationCondition::class, []],
        'hasOrderCount' => [C\HasOrderCountCondition::class, ['minimumOrderCount' => 'count', 'operator' => 'compare']],
        'hasTotalOrderAmount' => [C\HasTotalOrderAmountCondition::class, ['minimumOrderAmount' => 'amount', 'operator' => 'compare']],
        'isCustomerSince' => [C\IsCustomerSinceCondition::class, ['customerSince' => 'date', 'operator' => 'compare']],
        'isInCustomerGroup' => [C\IsInCustomerGroupCondition::class, ['ids' => 'ids']],
        'isNotInCustomerGroup' => [C\IsNotInCustomerGroupCondition::class, ['ids' => 'ids']],
        'orderedAtWeekday' => [C\OrderedAtWeekdayCondition::class, ['weekdays' => 'weekdays']],
        'orderedInLastDays' => [C\OrderedInLastDaysCondition::class, ['lastDays' => 'count']],
        'notOrderedInLastDays' => [C\NotOrderedInLastDaysCondition::class, ['lastDays' => 'count']],
        'orderedInShop' => [C\OrderedInShopCondition::class, ['shopIds' => 'ids']],
        'notOrderedInShop' => [C\NotOrderedInShopCondition::class, ['shopIds' => 'ids']],
        'registeredInShop' => [C\RegisteredInShopCondition::class, ['shopIds' => 'ids']],
        'notRegisteredInShop' => [C\NotRegisteredInShopCondition::class, ['shopIds' => 'ids']],
        'orderedOnDevice' => [C\OrderedOnDeviceCondition::class, ['devices' => 'devices']],
        'orderedProduct' => [C\OrderedProductCondition::class, ['numbers' => 'strings']],
        'notOrderedProduct' => [C\NotOrderedProductCondition::class, ['numbers' => 'strings']],
        'orderedProductOfCategory' => [C\OrderedProductOfCategoryCondition::class, ['categoryIds' => 'ids']],
        'notOrderedProductOfCategory' => [C\NotOrderedProductOfCategoryCondition::class, ['categoryIds' => 'ids']],
        'orderedProductOfManufacturer' => [C\OrderedProductOfManufacturerCondition::class, ['manufacturerIds' => 'ids']],
        'notOrderedProductOfManufacturer' => [C\NotOrderedProductOfManufacturerCondition::class, ['manufacturerIds' => 'ids']],
        'orderedWithDelivery' => [C\OrderedWithDeliveryCondition::class, ['dispatchIds' => 'ids']],
        'notOrderedWithDelivery' => [C\NotOrderedWithDeliveryCondition::class, ['dispatchIds' => 'ids']],
        'orderedWithPayment' => [C\OrderedWithPaymentCondition::class, ['paymentIds' => 'ids']],
        'notOrderedWithPayment' => [C\NotOrderedWithPaymentCondition::class, ['paymentIds' => 'ids']],
        'salutation' => [C\SalutationCondition::class, ['salutations' => 'strings']],
        'notSalutation' => [C\NotSalutationCondition::class, ['salutations' => 'strings']],
        'searchTerm' => [SearchTermCondition::class, ['term' => 'text']],
    ];

    /**
     * @param list<string> $attributeFields columns of s_user_attributes a condition may use
     */
    public function __construct(private readonly array $attributeFields = [])
    {
    }

    /**
     * Types and their parameters, for the form of the client.
     *
     * @return list<array{type: string, parameters: array<string, string>}>
     */
    public static function describe(): array
    {
        $types = [];
        foreach (self::TYPES as $type => [, $parameters]) {
            $types[] = ['type' => $type, 'parameters' => $parameters];
        }

        return $types;
    }

    /**
     * Stored conditions (JSON of the Ext JS backend) as conditions of the API, the rest as unsupported.
     *
     * @return array{conditions: list<array<string, mixed>>, unsupported: array<string, mixed>}
     */
    public function fromStored(?string $json): array
    {
        $result = ['conditions' => [], 'unsupported' => []];
        $stored = $json !== null && $json !== '' ? json_decode($json, true) : [];
        if (!\is_array($stored)) {
            return $result;
        }
        $classes = array_combine(array_map(static fn (array $definition): string => $definition[0], self::TYPES), array_keys(self::TYPES));
        foreach ($stored as $key => $parameters) {
            $class = explode('|', (string) $key, 2)[0];
            $type = $classes[$class] ?? null;
            $condition = $type !== null && \is_array($parameters) ? ['type' => $type] + self::coerce($type, $parameters) : null;
            if ($condition !== null && $type === 'isCustomerSince' && \is_string($condition['customerSince'] ?? null)) {
                $condition['customerSince'] = substr($condition['customerSince'], 0, 10);
            }
            if ($condition === null || $this->checkOne($condition, '')['errors'] !== []) {
                $result['unsupported'][(string) $key] = $parameters;
                continue;
            }
            $result['conditions'][] = $this->checkOne($condition, '')['condition'];
        }

        return $result;
    }

    /**
     * Checks the conditions of a request.
     *
     * @return array{conditions: list<array<string, mixed>>, errors: list<array{field: string, code: string}>}
     */
    public function check(mixed $input): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            return ['conditions' => [], 'errors' => [['field' => 'conditions', 'code' => 'type']]];
        }
        if (\count($input) > self::MAX_CONDITIONS) {
            return ['conditions' => [], 'errors' => [['field' => 'conditions', 'code' => 'length']]];
        }
        $conditions = [];
        $errors = [];
        $keys = [];
        foreach ($input as $index => $condition) {
            $checked = $this->checkOne($condition, 'conditions.' . $index . '.');
            if ($checked['errors'] !== []) {
                array_push($errors, ...$checked['errors']);
                continue;
            }
            $key = self::key($checked['condition']);
            if (isset($keys[$key])) {
                $errors[] = ['field' => 'conditions.' . $index . '.type', 'code' => 'duplicate'];
                continue;
            }
            $keys[$key] = true;
            $conditions[] = $checked['condition'];
        }

        return ['conditions' => $conditions, 'errors' => $errors];
    }

    /**
     * Checked conditions (and kept unsupported ones) as JSON for s_customer_streams.conditions; null without any.
     *
     * @param list<array<string, mixed>> $conditions
     * @param array<string, mixed>       $unsupported
     */
    public static function toStored(array $conditions, array $unsupported = []): ?string
    {
        $stored = [];
        foreach ($conditions as $condition) {
            $parameters = $condition;
            unset($parameters['type']);
            $stored[self::key($condition)] = $parameters === [] ? new stdClass() : $parameters;
        }
        $stored += $unsupported;

        return $stored === [] ? null : json_encode($stored, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Condition objects for a search, created without reflection.
     *
     * @param list<array<string, mixed>> $conditions checked conditions
     *
     * @return list<ConditionInterface>
     */
    public static function create(array $conditions): array
    {
        $objects = [];
        foreach ($conditions as $condition) {
            $class = self::TYPES[(string) $condition['type']][0];
            $parameters = $condition;
            unset($parameters['type']);
            // named arguments; conditions without parameters have no constructor at all
            $object = (new ReflectionClass($class))->newInstanceArgs($parameters);
            \assert($object instanceof ConditionInterface);
            $objects[] = $object;
        }

        return $objects;
    }

    /**
     * Key in the stored JSON: the class, for free text fields with the field as suffix (as the Ext JS backend does).
     *
     * @param array<string, mixed> $condition
     */
    private static function key(array $condition): string
    {
        $class = self::TYPES[(string) $condition['type']][0];

        return $condition['type'] === 'customerAttribute' ? $class . '|' . $condition['field'] : $class;
    }

    /**
     * @return array{condition: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    private function checkOne(mixed $condition, string $prefix): array
    {
        if (!\is_array($condition) || !\is_string($condition['type'] ?? null) || !isset(self::TYPES[$condition['type']])) {
            return ['condition' => [], 'errors' => [['field' => $prefix . 'type', 'code' => 'option']]];
        }
        $type = $condition['type'];
        $definition = self::TYPES[$type][1];
        $result = ['type' => $type];
        $errors = [];
        foreach (array_keys($condition) as $name) {
            if ($name !== 'type' && !isset($definition[$name])) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'unknown'];
            }
        }
        foreach ($definition as $name => $kind) {
            $value = $condition[$name] ?? null;
            if ($kind === 'compare' && $value === null) {
                $value = '>='; // default of the condition classes
            }
            $code = $this->checkValue($kind, $value, $condition);
            if ($code !== null) {
                $errors[] = ['field' => $prefix . $name, 'code' => $code];
                continue;
            }
            $result[$name] = $this->normalize($kind, $value);
        }

        return ['condition' => $result, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function checkValue(string $kind, mixed $value, array $condition): ?string
    {
        switch ($kind) {
            case 'ids':
                return self::isList($value) && array_filter($value, static fn (mixed $id): bool => !\is_int($id) || $id < 1) === [] ? null : ($value === [] ? 'required' : 'type');
            case 'strings':
                return self::isList($value) && array_filter($value, static fn (mixed $text): bool => !\is_string($text) || trim($text) === '' || mb_strlen($text) > 255) === [] ? null : ($value === [] ? 'required' : 'type');
            case 'weekdays':
            case 'devices':
                $allowed = $kind === 'weekdays' ? self::WEEKDAYS : self::DEVICES;

                return self::isList($value) && array_diff($value, $allowed) === [] ? null : ($value === [] ? 'required' : 'option');
            case 'count':
                return \is_int($value) && $value >= 0 && $value <= 1000000 ? null : ($value === null ? 'required' : 'type');
            case 'amount':
                return (\is_int($value) || \is_float($value)) && $value >= 0 && $value < 1e12 ? null : ($value === null ? 'required' : 'type');
            case 'compare':
            case 'ageOperator':
                $allowed = $kind === 'compare' ? self::COMPARE : [...self::COMPARE, 'BETWEEN'];

                return \is_string($value) && \in_array($value, $allowed, true) ? null : ($value === null ? 'required' : 'option');
            case 'ageValue':
                if (($condition['operator'] ?? null) === 'BETWEEN') {
                    return self::range($value, static fn (mixed $bound): bool => \is_int($bound) && $bound >= 0 && $bound <= 200);
                }

                return \is_int($value) && $value >= 0 && $value <= 200 ? null : ($value === null ? 'required' : 'type');
            case 'date':
                $date = \is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

                return $date !== false && $date->format('Y-m-d') === $value ? null : ($value === null ? 'required' : 'type');
            case 'text':
                return \is_string($value) && trim($value) !== '' ? (mb_strlen($value) <= 255 ? null : 'length') : ($value === null || $value === '' ? 'required' : 'type');
            case 'accountMode':
                return $value === 0 || $value === 1 ? null : ($value === null ? 'required' : 'option');
            case 'field':
                return \is_string($value) && \in_array(strtolower($value), $this->attributeFields, true) ? null : ($value === null ? 'required' : 'option');
            case 'attributeOperator':
                return \is_string($value) && \in_array($value, self::ATTRIBUTE_OPERATORS, true) ? null : ($value === null ? 'required' : 'option');
            case 'attributeValue':
                $scalar = static fn (mixed $item): bool => (\is_string($item) && mb_strlen($item) <= 255) || \is_int($item) || \is_float($item);

                return match ($condition['operator'] ?? null) {
                    'IN', 'NOT IN' => self::isList($value) && \count($value) <= self::MAX_VALUES && array_filter($value, static fn (mixed $item): bool => !$scalar($item)) === [] ? null : 'type',
                    'BETWEEN' => self::range($value, $scalar),
                    '=', '!=' => $value === null || $scalar($value) ? null : 'type',
                    default => $scalar($value) ? null : ($value === null ? 'required' : 'type'),
                };
        }

        return 'type';
    }

    private function normalize(string $kind, mixed $value): mixed
    {
        return match ($kind) {
            'ids' => array_values(array_unique($value)),
            'strings', 'weekdays', 'devices' => array_values(array_unique(array_map('trim', $value))),
            'amount' => (float) $value,
            'text' => trim($value),
            'field' => strtolower($value),
            'ageValue', 'attributeValue' => \is_array($value) && !array_is_list($value) ? array_intersect_key($value, ['min' => 0, 'max' => 0]) : $value,
            default => $value,
        };
    }

    /**
     * Numbers the Ext JS backend may have stored as text.
     *
     * @param array<mixed> $parameters
     *
     * @return array<mixed>
     */
    private static function coerce(string $type, array $parameters): array
    {
        $number = static fn (mixed $value, bool $float): mixed => \is_string($value) && is_numeric($value) ? ($float ? (float) $value : (ctype_digit($value) ? (int) $value : $value)) : $value;
        foreach (self::TYPES[$type][1] as $name => $kind) {
            if (!\array_key_exists($name, $parameters)) {
                continue;
            }
            $value = $parameters[$name];
            $parameters[$name] = match ($kind) {
                'ids' => \is_array($value) ? array_map(static fn (mixed $id): mixed => $number($id, false), $value) : $value,
                'count', 'accountMode' => $number($value, false),
                'amount' => \is_int($value) ? (float) $value : $number($value, true),
                'ageValue' => \is_array($value) ? array_map(static fn (mixed $bound): mixed => $number($bound, false), $value) : $number($value, false),
                default => $value,
            };
        }

        return $parameters;
    }

    private static function isList(mixed $value): bool
    {
        return \is_array($value) && $value !== [] && array_is_list($value) && \count($value) <= self::MAX_VALUES;
    }

    /**
     * {min, max} with at least one bound, as the BETWEEN operator of the search needs it.
     *
     * @param callable(mixed): bool $valid
     */
    private static function range(mixed $value, callable $valid): ?string
    {
        if (!\is_array($value) || array_is_list($value) || array_diff(array_keys($value), ['min', 'max']) !== []) {
            return 'type';
        }
        $bounds = array_filter($value, static fn (mixed $bound): bool => $bound !== null);
        if ($bounds === []) {
            return 'required';
        }
        foreach ($bounds as $bound) {
            if (!$valid($bound)) {
                return 'type';
            }
        }

        return null;
    }
}
