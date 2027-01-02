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

namespace Nuevo5\AdminApi\Voucher;

use Nuevo5\AdminApi\Form\DateInput;
use Nuevo5\Components\Voucher\VoucherType;

/**
 * Checks the fields of a voucher (docs/admin-api/vouchers.md); {@see VoucherWriter} checks what needs the database:
 * records, codes and order numbers. Only the fields sent are changed.
 *
 * @phpstan-type Values array{description?: string, type?: string, mode?: string, voucherCode?: string|null, orderCode?: string, numberOfUnits?: int, perCustomer?: int, percental?: bool, value?: float, minimumCharge?: float, shippingFree?: bool, validFrom?: string|null, validTo?: string|null, tax?: string, manufacturerId?: int|null, strict?: bool, articleNumbers?: list<string>, shopId?: int|null, customerGroupId?: int|null, customerStreamIds?: list<int>}
 */
final class VoucherInput
{
    public const GENERAL = 'general';

    public const INDIVIDUAL = 'individual';

    /**
     * Voucher without a type
     */
    public const NO_TYPE = 'none';

    public const TAX_WORDS = ['default', 'auto', 'none'];

    public const MAX_AMOUNT = 9999999.99;

    public const MAX_UNITS = 9999999;

    public const MAX_ARTICLES = 500;

    public const MAX_STREAMS = 100;

    /**
     * Length of the code of a voucher and of its order number
     */
    public const MAX_CODE = 100;

    private const FIELDS = [
        'description', 'type', 'mode', 'voucherCode', 'orderCode', 'numberOfUnits', 'perCustomer', 'percental', 'value', 'minimumCharge',
        'shippingFree', 'validFrom', 'validTo', 'tax', 'manufacturerId', 'strict', 'articleNumbers', 'shopId', 'customerGroupId',
        'customerStreamIds', 'attributes',
    ];

    private const REQUIRED = ['description', 'mode', 'orderCode', 'value'];

    /**
     * @var Values
     */
    private array $values = [];

    /**
     * @var list<array{field: string, code: string}>
     */
    private array $errors = [];

    /**
     * @param array<string, mixed> $body
     */
    private function __construct(private readonly array $body)
    {
    }

    /**
     * @param array<string, mixed> $body     without "changed" and "force"
     * @param bool                 $creating description, kind, order number and value are required
     *
     * @return array{values: Values, attributes: mixed, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, bool $creating): array
    {
        $input = new self($body);
        foreach (array_diff(array_map(strval(...), array_keys($body)), self::FIELDS) as $name) {
            $input->error($name, 'unknown');
        }
        if ($creating) {
            foreach (self::REQUIRED as $name) {
                if (!\array_key_exists($name, $body)) {
                    $input->error($name, 'required');
                }
            }
        }
        $input->read();

        return ['values' => $input->values, 'attributes' => $body['attributes'] ?? [], 'errors' => $input->errors];
    }

    private function read(): void
    {
        $description = $this->text('description', 255, true);
        if ($description !== null) {
            $this->values['description'] = $description;
        }
        $orderCode = $this->text('orderCode', self::MAX_CODE, true);
        if ($orderCode !== null) {
            $this->values['orderCode'] = $orderCode;
        }
        if ($this->has('voucherCode')) {
            $code = $this->text('voucherCode', self::MAX_CODE, false);
            // The shop removes backslashes from what the customer types
            if ($code !== null && preg_match('/[\\\\\p{C}]/u', $code) !== 0) {
                $this->error('voucherCode', 'invalid');
            }
            $this->values['voucherCode'] = $code;
        }
        if ($this->has('type')) {
            $type = $this->body['type'];
            if ($type === self::NO_TYPE || VoucherType::ofStored($type) !== null) {
                $this->values['type'] = $type;
            } else {
                $this->error('type', $type === null ? 'required' : 'option');
            }
        }
        if ($this->has('mode')) {
            $mode = $this->body['mode'];
            if ($mode === self::GENERAL || $mode === self::INDIVIDUAL) {
                $this->values['mode'] = $mode;
            } else {
                $this->error('mode', $mode === null ? 'required' : 'option');
            }
        }
        foreach (['numberOfUnits', 'perCustomer'] as $field) {
            $number = $this->has($field) ? $this->body[$field] : null;
            if ($this->has($field) && !\is_int($number)) {
                $this->error($field, $number === null ? 'required' : 'type');
            } elseif (\is_int($number)) {
                $this->range($field, $number, 1, self::MAX_UNITS);
                $this->values[$field] = $number;
            }
        }
        foreach (['percental', 'shippingFree', 'strict'] as $field) {
            if ($this->has($field)) {
                $flag = $this->body[$field];
                if (\is_bool($flag)) {
                    $this->values[$field] = $flag;
                } else {
                    $this->error($field, $flag === null ? 'required' : 'type');
                }
            }
        }
        foreach (['value', 'minimumCharge'] as $field) {
            $amount = $this->has($field) ? $this->body[$field] : null;
            if ($this->has($field) && !\is_int($amount) && !\is_float($amount)) {
                $this->error($field, $amount === null ? 'required' : 'type');
            } elseif (\is_int($amount) || \is_float($amount)) {
                $this->range($field, $amount, 0, self::MAX_AMOUNT);
                $this->values[$field] = round((float) $amount, 2);
            }
        }
        $this->readRestrictions();
    }

    private function readRestrictions(): void
    {
        foreach (['validFrom', 'validTo'] as $field) {
            if ($this->has($field)) {
                $day = $this->body[$field];
                if ($day !== null && DateInput::exact($day) === null) {
                    $this->error($field, 'type');
                } else {
                    $this->values[$field] = $day;
                }
            }
        }
        if ($this->has('tax')) {
            $tax = $this->body['tax'];
            if (\is_string($tax) && (\in_array($tax, self::TAX_WORDS, true) || preg_match('/^[1-9][0-9]{0,9}$/D', $tax) === 1)) {
                $this->values['tax'] = $tax;
            } else {
                $this->error('tax', $tax === null ? 'required' : 'option');
            }
        }
        foreach (['manufacturerId', 'shopId', 'customerGroupId'] as $field) {
            if ($this->has($field)) {
                $id = $this->body[$field];
                if ($id !== null && (!\is_int($id) || $id < 1)) {
                    $this->error($field, 'type');
                } else {
                    $this->values[$field] = $id;
                }
            }
        }
        if ($this->has('articleNumbers')) {
            $numbers = [];
            foreach ($this->list('articleNumbers', self::MAX_ARTICLES) as $number) {
                // The numbers are stored in one text, separated by semicolons
                if (!\is_string($number) || trim($number) === '' || str_contains($number, ';')) {
                    $this->error('articleNumbers', 'type');
                    break;
                }
                $numbers[trim($number)] = trim($number);
            }
            $this->values['articleNumbers'] = array_values($numbers);
        }
        if ($this->has('customerStreamIds')) {
            $ids = [];
            foreach ($this->list('customerStreamIds', self::MAX_STREAMS) as $id) {
                if (!\is_int($id) || $id < 1) {
                    $this->error('customerStreamIds', 'type');
                    break;
                }
                $ids[$id] = $id;
            }
            $this->values['customerStreamIds'] = array_values($ids);
        }
    }

    private function has(string $field): bool
    {
        return \array_key_exists($field, $this->body);
    }

    private function text(string $field, int $maxLength, bool $required): ?string
    {
        if (!$this->has($field)) {
            return null;
        }
        $value = $this->body[$field];
        if ($value !== null && !\is_string($value)) {
            $this->error($field, 'type');

            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            if ($required) {
                $this->error($field, 'required');
            }

            return null;
        }
        if (mb_strlen($value) > $maxLength) {
            $this->error($field, 'length');
        }

        return $value;
    }

    private function range(string $field, int|float $value, int $min, int|float $max): void
    {
        if ($value < $min) {
            $this->error($field, 'min');
        } elseif ($value > $max) {
            $this->error($field, 'max');
        }
    }

    /**
     * @return list<mixed>
     */
    private function list(string $field, int $max): array
    {
        $value = $this->body[$field];
        if (!\is_array($value) || !array_is_list($value)) {
            $this->error($field, $value === null ? 'required' : 'type');

            return [];
        }
        if (\count($value) > $max) {
            $this->error($field, 'too_many');

            return [];
        }

        return $value;
    }

    private function error(string $field, string $code): void
    {
        $this->errors[] = ['field' => $field, 'code' => $code];
    }
}
