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

namespace Nuevo5\AdminApi\Partner;

use Nuevo5\AdminApi\Form\TextInput;

/**
 * Checks the fields of a partner (docs/admin-api/banners-partners.md); {@see PartnerWriter} checks what needs the
 * database: the tracking code of another partner and the customer. Only the fields sent are changed.
 *
 * @phpstan-type Values array{company?: string|null, trackingCode?: string|null, active?: bool, percent?: float, cookieLifeTime?: int, customerId?: int|null, contact?: string|null, street?: string|null, zipCode?: string|null, city?: string|null, country?: string|null, phone?: string|null, fax?: string|null, email?: string|null, web?: string|null, profile?: string|null}
 */
final class PartnerInput
{
    /**
     * Codes that begin like this belong to newsletters: the shop counts their clicks and never looks for a partner.
     */
    public const RESERVED_PREFIX = 'scampaign';

    /**
     * Twenty years
     */
    public const MAX_COOKIE_LIFE_TIME = 630720000;

    /**
     * Texts by name with the length of the column
     */
    public const TEXTS = [
        'company' => 255, 'trackingCode' => 255, 'contact' => 255, 'street' => 255, 'zipCode' => 15, 'city' => 255, 'country' => 255,
        'phone' => 50, 'fax' => 50, 'email' => 100, 'web' => 255, 'profile' => 60000,
    ];

    private const REQUIRED = ['company', 'trackingCode'];

    private const FIELDS = ['active', 'percent', 'cookieLifeTime', 'customerId', 'attributes'];

    /**
     * @param array<string, mixed> $body     without "changed" and "force"
     * @param bool                 $creating company and tracking code are required
     *
     * @return array{values: Values, attributes: mixed, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, bool $creating): array
    {
        $values = [];
        $errors = [];
        foreach (array_diff(array_map(strval(...), array_keys($body)), array_keys(self::TEXTS), self::FIELDS) as $name) {
            $errors[] = ['field' => $name, 'code' => 'unknown'];
        }
        foreach ($creating ? self::REQUIRED : [] as $name) {
            if (!\array_key_exists($name, $body)) {
                $errors[] = ['field' => $name, 'code' => 'required'];
            }
        }
        foreach (self::TEXTS as $name => $length) {
            if (!\array_key_exists($name, $body)) {
                continue;
            }
            [$text, $error] = TextInput::check($body[$name], $length, \in_array($name, self::REQUIRED, true), $name === 'profile');
            $values[$name] = $text;
            if ($error === null && $text !== null) {
                $error = match (true) {
                    $name === 'email' && filter_var($text, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false => 'invalid',
                    $name === 'trackingCode' && str_starts_with(strtolower($text), self::RESERVED_PREFIX) => 'newsletter_prefix',
                    default => null,
                };
            }
            if ($error !== null) {
                $errors[] = ['field' => $name, 'code' => $error];
            }
        }
        if (\array_key_exists('active', $body)) {
            if (\is_bool($body['active'])) {
                $values['active'] = $body['active'];
            } else {
                $errors[] = ['field' => 'active', 'code' => $body['active'] === null ? 'required' : 'type'];
            }
        }
        if (\array_key_exists('percent', $body)) {
            $percent = $body['percent'];
            if (!\is_int($percent) && !\is_float($percent)) {
                $errors[] = ['field' => 'percent', 'code' => $percent === null ? 'required' : 'type'];
            } elseif ($percent < 0 || $percent > 100) {
                $errors[] = ['field' => 'percent', 'code' => $percent < 0 ? 'min' : 'max'];
            } else {
                $values['percent'] = round((float) $percent, 2);
            }
        }
        if (\array_key_exists('cookieLifeTime', $body)) {
            $seconds = $body['cookieLifeTime'];
            if (!\is_int($seconds)) {
                $errors[] = ['field' => 'cookieLifeTime', 'code' => $seconds === null ? 'required' : 'type'];
            } elseif ($seconds < 0 || $seconds > self::MAX_COOKIE_LIFE_TIME) {
                $errors[] = ['field' => 'cookieLifeTime', 'code' => $seconds < 0 ? 'min' : 'max'];
            } else {
                $values['cookieLifeTime'] = $seconds;
            }
        }
        if (\array_key_exists('customerId', $body)) {
            $id = $body['customerId'];
            if ($id !== null && (!\is_int($id) || $id < 1)) {
                $errors[] = ['field' => 'customerId', 'code' => 'type'];
            } else {
                $values['customerId'] = $id;
            }
        }

        return ['values' => $values, 'attributes' => $body['attributes'] ?? [], 'errors' => $errors];
    }
}
