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

use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Reads the fields of a request body and collects the errors, so that the answer names all of them at once.
 *
 * Error codes: "unknown", "type", "required", "length", "min", "max", "decimals" and those the caller adds.
 */
final class BodyFields
{
    /**
     * @var list<array{field: string, code: string}>
     */
    private array $errors = [];

    /**
     * @param array<array-key, mixed> $body
     * @param list<string>            $allowed names of the fields; others are errors
     */
    public function __construct(private readonly array $body, array $allowed, private readonly string $prefix = '')
    {
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, $allowed, true)) {
                $this->error((string) $name, 'unknown');
            }
        }
    }

    public function text(string $field, int $maxLength): string
    {
        $value = $this->body[$field] ?? '';
        if (!\is_string($value)) {
            $this->error($field, 'type');

            return '';
        }
        $value = trim($value);
        if ($value === '') {
            $this->error($field, 'required');
        } elseif (mb_strlen($value) > $maxLength) {
            $this->error($field, 'length');
        }

        return $value;
    }

    /**
     * Text that may stay empty.
     */
    public function optionalText(string $field, int $maxLength): string
    {
        $value = $this->body[$field] ?? '';
        if (!\is_string($value)) {
            $this->error($field, 'type');

            return '';
        }
        $value = trim($value);
        if (mb_strlen($value) > $maxLength) {
            $this->error($field, 'length');
        }

        return $value;
    }

    public function integer(string $field, int $min, int $max): int
    {
        $value = $this->body[$field] ?? null;
        if (!\is_int($value)) {
            $this->error($field, $value === null ? 'required' : 'type');

            return $min;
        }
        if ($value < $min) {
            $this->error($field, 'min');
        } elseif ($value > $max) {
            $this->error($field, 'max');
        }

        return $value;
    }

    public function decimal(string $field, float $min, float $max, int $decimals = 2): float
    {
        $value = $this->body[$field] ?? null;
        if (!\is_int($value) && !\is_float($value)) {
            $this->error($field, $value === null ? 'required' : 'type');

            return $min;
        }
        $value = (float) $value;
        if ($value < $min) {
            $this->error($field, 'min');
        } elseif ($value > $max) {
            $this->error($field, 'max');
        } elseif (abs(round($value, $decimals) - $value) > 1e-9) {
            $this->error($field, 'decimals');
        }

        return round($value, $decimals);
    }

    public function flag(string $field): bool
    {
        $value = $this->body[$field] ?? null;
        if (!\is_bool($value)) {
            $this->error($field, $value === null ? 'required' : 'type');
        }

        return $value === true;
    }

    /**
     * ID of a record, null if none is chosen. Whether the record exists is checked by the caller.
     */
    public function id(string $field, bool $required = false): ?int
    {
        $value = $this->body[$field] ?? null;
        if ($value === null) {
            if ($required) {
                $this->error($field, 'required');
            }

            return null;
        }
        if (!\is_int($value) || $value < 1) {
            $this->error($field, 'type');

            return null;
        }

        return $value;
    }

    /**
     * Rows of a list field, each with its own fields: "discounts" => fields with the prefix "discounts.0.".
     *
     * @param list<string> $allowed names of the fields of a row
     *
     * @return list<self>
     */
    public function rows(string $field, array $allowed, int $maxRows): array
    {
        $value = $this->body[$field] ?? null;
        if (!\is_array($value) || !array_is_list($value)) {
            $this->error($field, $value === null ? 'required' : 'type');

            return [];
        }
        if (\count($value) > $maxRows) {
            $this->error($field, 'too_many');

            return [];
        }
        $rows = [];
        foreach ($value as $index => $row) {
            if (!\is_array($row)) {
                $this->error($field . '.' . $index, 'type');
                continue;
            }
            $rows[] = new self($row, $allowed, $this->prefix . $field . '.' . $index . '.');
        }

        return $rows;
    }

    public function error(string $field, string $code): void
    {
        $this->errors[] = ['field' => $this->prefix . $field, 'code' => $code];
    }

    /**
     * @return list<array{field: string, code: string}>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @param list<array{field: string, code: string}> $more errors found elsewhere, e.g. of rows()
     */
    public function assertValid(array $more = []): void
    {
        $errors = array_merge($this->errors, $more);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }
}
