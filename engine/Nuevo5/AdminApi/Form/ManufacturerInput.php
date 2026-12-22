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
 * Checks the fields of a manufacturer (docs/admin-api/manufacturers.md). Only the fields sent are changed, so a stored
 * value that would no longer be accepted does not block saving another field.
 *
 * The description is HTML and stored as it is, like in the Ext JS backend and the REST API.
 *
 * @phpstan-type Checked array{values: array<string, string|null>, gpsr: array<string, string|bool|null>, attributes: mixed, errors: list<array{field: string, code: string}>}
 */
final class ManufacturerInput
{
    /**
     * API name => column of s_articles_supplier_attributes (GPSR, Art. 19 Regulation (EU) 2023/988)
     */
    public const GPSR_COLUMNS = [
        'tradeName' => 'nuevo5_gpsr_name',
        'address' => 'nuevo5_gpsr_address',
        'email' => 'nuevo5_gpsr_email',
        'outsideEu' => 'nuevo5_gpsr_outside_eu',
        'responsibleName' => 'nuevo5_gpsr_rp_name',
        'responsibleAddress' => 'nuevo5_gpsr_rp_address',
        'responsibleEmail' => 'nuevo5_gpsr_rp_email',
    ];

    /**
     * Longest value; "link" and "name" as wide as their columns
     */
    private const TEXTS = [
        'name' => 100,
        'link' => 100,
        'description' => ArticleInput::MAX_HTML_LENGTH,
        'metaTitle' => 255,
        'metaDescription' => 255,
        'metaKeywords' => 5000,
        'logo' => 255,
    ];

    private const GPSR_LENGTHS = ['address' => 2000, 'responsibleAddress' => 2000];

    /**
     * @param array<string, mixed> $body     without "changed" and "force"
     * @param bool                 $creating the name is required
     *
     * @return Checked
     */
    public static function check(array $body, bool $creating): array
    {
        $values = [];
        $gpsr = [];
        $errors = [];
        foreach ($body as $name => $value) {
            $name = (string) $name;
            if ($name === 'attributes') {
                continue;
            }
            if ($name === 'gpsr') {
                $gpsr = self::gpsr($value, $errors);
                continue;
            }
            if (!isset(self::TEXTS[$name])) {
                $errors[] = ['field' => $name, 'code' => 'unknown'];
                continue;
            }
            $checked = self::text($value, self::TEXTS[$name], $name === 'description');
            $error = $checked['error'] ?? match (true) {
                $name === 'name' && $checked['value'] === null => 'required',
                $name === 'link' && $checked['value'] !== null && !self::isWebAddress($checked['value']) => 'invalid',
                default => null,
            };
            if ($error !== null) {
                $errors[] = ['field' => $name, 'code' => $error];
                continue;
            }
            $values[$name] = $checked['value'] ?? null;
        }
        if ($creating && !\array_key_exists('name', $body)) {
            $errors[] = ['field' => 'name', 'code' => 'required'];
        }

        return ['values' => $values, 'gpsr' => $gpsr, 'attributes' => $body['attributes'] ?? [], 'errors' => $errors];
    }

    /**
     * Only http and https, so that a link in the shop never runs a script.
     */
    public static function isWebAddress(string $value): bool
    {
        if (preg_match('~^https?://[^\s<>"\'\\\\]+$~iu', $value) !== 1) {
            return false;
        }
        $host = parse_url($value, PHP_URL_HOST);

        return \is_string($host) && $host !== '';
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, string|bool|null> by column
     */
    private static function gpsr(mixed $input, array &$errors): array
    {
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            $errors[] = ['field' => 'gpsr', 'code' => 'type'];

            return [];
        }
        $values = [];
        foreach ($input as $name => $value) {
            $name = (string) $name;
            $column = self::GPSR_COLUMNS[$name] ?? null;
            if ($column === null) {
                $errors[] = ['field' => 'gpsr.' . $name, 'code' => 'unknown'];
                continue;
            }
            if ($name === 'outsideEu') {
                if (\is_bool($value)) {
                    $values[$column] = $value;
                } else {
                    $errors[] = ['field' => 'gpsr.' . $name, 'code' => 'type'];
                }
                continue;
            }
            $checked = self::text($value, self::GPSR_LENGTHS[$name] ?? 255, false);
            $text = $checked['value'] ?? null;
            $error = $checked['error'] ?? null;
            if ($text !== null && ($name === 'email' || $name === 'responsibleEmail') && !self::isElectronicAddress($text)) {
                $error = 'invalid';
            }
            if ($error !== null) {
                $errors[] = ['field' => 'gpsr.' . $name, 'code' => $error];
                continue;
            }
            $values[$column] = $text;
        }

        return $values;
    }

    /**
     * The regulation asks for an electronic address: an e-mail address or e.g. the address of a contact form.
     */
    private static function isElectronicAddress(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false || self::isWebAddress($value);
    }

    /**
     * @return array{error: string}|array{value: string|null}
     */
    private static function text(mixed $value, int $maxLength, bool $html): array
    {
        if ($value === null) {
            return ['value' => null];
        }
        if (!\is_string($value)) {
            return ['error' => 'type'];
        }
        $text = $html ? $value : trim(str_replace("\r\n", "\n", $value));
        if (mb_strlen($text) > $maxLength) {
            return ['error' => 'length'];
        }

        return ['value' => trim($text) === '' ? null : $text];
    }
}
