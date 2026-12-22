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

/**
 * Checks the fields of a premium article (docs/admin-api/manufacturers.md); the controller checks whether article and
 * shop exist. Only the fields sent are changed.
 *
 * @phpstan-type Values array{number?: string, exportNumber?: string|null, shopId?: int, startPrice?: float}
 */
final class PremiumInput
{
    public const MAX_PRICE = 9999999.99;

    private const FIELDS = ['number', 'exportNumber', 'shopId', 'startPrice'];

    /**
     * @param array<string, mixed> $body     without "changed" and "force"
     * @param bool                 $creating number, shop and minimum order value are required
     *
     * @return array{values: Values, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, bool $creating): array
    {
        $values = [];
        $errors = [];
        foreach (array_diff(array_map(strval(...), array_keys($body)), self::FIELDS) as $name) {
            $errors[] = ['field' => $name, 'code' => 'unknown'];
        }

        if (\array_key_exists('number', $body) || $creating) {
            $number = $body['number'] ?? null;
            $code = self::textError($number, true);
            if ($code !== null) {
                $errors[] = ['field' => 'number', 'code' => $code];
            } elseif (\is_string($number)) {
                $values['number'] = trim($number);
            }
        }
        if (\array_key_exists('exportNumber', $body)) {
            $number = $body['exportNumber'];
            $code = self::textError($number, false);
            if ($code !== null) {
                $errors[] = ['field' => 'exportNumber', 'code' => $code];
            } else {
                $values['exportNumber'] = \is_string($number) && trim($number) !== '' ? trim($number) : null;
            }
        }
        if (\array_key_exists('shopId', $body) || $creating) {
            $shopId = $body['shopId'] ?? null;
            if (\is_int($shopId) && $shopId >= 0) {
                $values['shopId'] = $shopId;
            } else {
                $errors[] = ['field' => 'shopId', 'code' => $shopId === null ? 'required' : 'type'];
            }
        }
        if (\array_key_exists('startPrice', $body) || $creating) {
            $price = $body['startPrice'] ?? null;
            $code = match (true) {
                $price === null => 'required',
                !\is_int($price) && !\is_float($price) => 'type',
                $price < 0 => 'min',
                $price > self::MAX_PRICE => 'max',
                default => null,
            };
            if ($code !== null) {
                $errors[] = ['field' => 'startPrice', 'code' => $code];
            } else {
                $values['startPrice'] = round((float) $price, 2);
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    private static function textError(mixed $value, bool $required): ?string
    {
        if ($value === null || (\is_string($value) && trim($value) === '')) {
            return $required ? 'required' : null;
        }
        if (!\is_string($value)) {
            return 'type';
        }

        return mb_strlen(trim($value)) > 255 ? 'length' : null;
    }
}
