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

namespace Nuevo5\AdminApi\Payment;

use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks the fields of a payment method that a client changes. Values that stay as they are stored are not checked, so
 * old payment methods stay savable.
 *
 * @phpstan-import-type Surcharge from CountrySurcharges
 *
 * @phpstan-type Values array{description?: string, name?: string, additionalDescription?: string, active?: bool, position?: int, esdActive?: bool, mobileInactive?: bool, surcharge?: float, debitPercent?: float, countryIds?: list<int>, shopIds?: list<int>, countrySurcharges?: list<Surcharge>, class?: string, template?: string, table?: string, embedIFrame?: string}
 */
final class PaymentMethodInput
{
    /**
     * Technical fields; with a plugin they belong to the plugin.
     */
    public const TECHNICAL = ['name', 'class', 'template', 'table', 'embedIFrame'];

    private const FIELDS = [
        'description', 'additionalDescription', 'active', 'position', 'esdActive', 'mobileInactive', 'surcharge', 'debitPercent',
        'countryIds', 'shopIds', 'countrySurcharges', ...self::TECHNICAL,
    ];

    /**
     * Column "additionaldescription" (TEXT), in bytes
     */
    private const MAX_TEXT = 65535;

    private const MAX_AMOUNT = 999999.0;

    private const MAX_RECORDS = 1000;

    /**
     * Pattern and maximum length. The table name ends up in a query, the others in paths and class names.
     */
    private const PATTERNS = [
        'name' => ['/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', 255],
        'class' => ['/^[A-Za-z0-9_\\\\.-]*$/D', 255],
        'template' => ['/^(?!.*\.\.)[A-Za-z0-9_][A-Za-z0-9_.\/-]*$/D', 255],
        'table' => ['/^[A-Za-z0-9_]*$/D', 70],
        'embedIFrame' => ['/^(?!.*\.\.\/)(?!\/\/)(?!.*:)[^\s<>"\'\\\\]*$/D', 255],
    ];

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $stored null for a new payment method
     *
     * @return array{values: Values, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, ?array $stored, bool $fromPlugin): array
    {
        foreach ($stored ?? [] as $name => $value) {
            if (\array_key_exists($name, $body) && $body[$name] === $value) {
                unset($body[$name]);
            }
        }
        if ($stored === null) {
            $body += ['description' => null, 'name' => null];
        }
        $fields = new BodyFields($body, self::FIELDS);
        $values = [];
        foreach (array_keys($body) as $name) {
            if ($fromPlugin && \in_array($name, self::TECHNICAL, true)) {
                $fields->error($name, 'from_plugin');
                continue;
            }
            switch ($name) {
                case 'description':
                    $values[$name] = $fields->text($name, 255);
                    break;
                case 'additionalDescription':
                    $values[$name] = $fields->optionalText($name, self::MAX_TEXT);
                    if (\strlen($values[$name]) > self::MAX_TEXT && mb_strlen($values[$name]) <= self::MAX_TEXT) {
                        $fields->error($name, 'length');
                    }
                    break;
                case 'active':
                case 'esdActive':
                case 'mobileInactive':
                    $values[$name] = $fields->flag($name);
                    break;
                case 'position':
                    $values[$name] = $fields->integer($name, -999999, 999999);
                    break;
                case 'surcharge':
                    $values[$name] = $fields->decimal($name, -self::MAX_AMOUNT, self::MAX_AMOUNT);
                    break;
                case 'debitPercent':
                    $values[$name] = $fields->decimal($name, -100.0, 100.0);
                    break;
                case 'countryIds':
                case 'shopIds':
                    $values[$name] = self::ids($fields, $name, $body[$name]);
                    break;
                case 'countrySurcharges':
                    $values[$name] = self::surcharges($fields, $body[$name], \is_array($stored['countrySurcharges'] ?? null) ? $stored['countrySurcharges'] : []);
                    break;
                case 'name':
                    $values[$name] = $fields->text($name, self::PATTERNS[$name][1]);
                    self::format($fields, $name, $values[$name]);
                    break;
                case 'class':
                case 'template':
                case 'table':
                case 'embedIFrame':
                    $values[$name] = $fields->optionalText($name, self::PATTERNS[$name][1]);
                    self::format($fields, $name, $values[$name]);
                    break;
            }
        }
        foreach (['description', 'additionalDescription'] as $name) {
            if (isset($values[$name]) && !TranslationStore::isStorable($values[$name])) {
                $fields->error($name, 'characters');
            }
        }

        /** @var Values $checked the cases above set each field with its type */
        $checked = $values;

        return ['values' => $checked, 'errors' => $fields->errors()];
    }

    /**
     * Whether a technical field takes the value, for forms that do not send their fields through check()
     *
     * @param key-of<self::PATTERNS> $name
     */
    public static function isAllowed(string $name, string $value): bool
    {
        [$pattern, $length] = self::PATTERNS[$name];

        return $value === '' || (mb_strlen($value) <= $length && preg_match($pattern, $value) === 1);
    }

    private static function format(BodyFields $fields, string $name, string $value): void
    {
        if ($value !== '' && preg_match(self::PATTERNS[$name][0], $value) !== 1) {
            $fields->error($name, 'format');
        }
    }

    /**
     * @return list<int> sorted, without duplicates
     */
    private static function ids(BodyFields $fields, string $name, mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            $fields->error($name, $value === null ? 'required' : 'type');

            return [];
        }
        if (\count($value) > self::MAX_RECORDS) {
            $fields->error($name, 'too_many');

            return [];
        }
        /** @var list<int> $ids */
        $ids = array_values(array_unique($value));
        sort($ids);

        return $ids;
    }

    /**
     * @param array<mixed> $stored
     *
     * @return list<Surcharge>
     */
    private static function surcharges(BodyFields $fields, mixed $value, array $stored): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            $fields->error('countrySurcharges', $value === null ? 'required' : 'type');

            return [];
        }
        if (\count($value) > self::MAX_RECORDS) {
            $fields->error('countrySurcharges', 'too_many');

            return [];
        }
        $surcharges = [];
        foreach ($value as $index => $entry) {
            $prefix = 'countrySurcharges.' . $index;
            if (!\is_array($entry)) {
                $fields->error($prefix, 'type');
                continue;
            }
            $row = new BodyFields($entry, ['iso', 'amount'], $prefix . '.');
            $amount = $entry['amount'] ?? null;
            $surcharge = ['iso' => $entry['iso'] ?? null, 'amount' => \is_int($amount) || \is_float($amount) ? (float) $amount : null];
            if (!\is_string($surcharge['iso']) || !\in_array($surcharge, $stored, true)) {
                $surcharge = ['iso' => $row->text('iso', 255), 'amount' => $row->decimal('amount', -self::MAX_AMOUNT, self::MAX_AMOUNT)];
                if ($surcharge['iso'] !== '' && preg_match('/^[A-Z]{2}$/D', $surcharge['iso']) !== 1) {
                    $row->error('iso', 'format');
                }
                if (\in_array($surcharge['iso'], array_column($surcharges, 'iso'), true)) {
                    $row->error('iso', 'duplicate');
                }
            }
            foreach ($row->errors() as $error) {
                $fields->error($error['field'], $error['code']);
            }
            $surcharges[] = $surcharge;
        }

        return $surcharges;
    }
}
