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

namespace Nuevo5\AdminApi\ShopForm;

use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks the fields of a form (docs/admin-api/forms.md). A value equal to the stored one is always accepted.
 */
final class FormInput
{
    public const ATTRIBUTE_TABLE = 's_cms_support_attributes';

    /**
     * API name => column and longest value
     */
    private const TEXTS = [
        'name' => ['name', 255],
        'email' => ['email', 255],
        'emailSubject' => ['email_subject', 255],
        'emailTemplate' => ['email_template', 100000],
        'text' => ['text', ArticleInput::MAX_HTML_LENGTH],
        'text2' => ['text2', ArticleInput::MAX_HTML_LENGTH],
        'metaTitle' => ['meta_title', 255],
        'metaKeywords' => ['meta_keywords', 5000],
        'metaDescription' => ['meta_description', 5000],
    ];

    private const REQUIRED = ['name', 'email', 'emailSubject', 'emailTemplate'];

    /**
     * Stored exactly as sent
     */
    private const VERBATIM = ['emailTemplate', 'text', 'text2'];

    /**
     * @param array<string, mixed>      $body    without "changed", "force" and "fields"
     * @param array<string, mixed>|null $stored  row of s_cms_support, null for a new form
     * @param list<int>                 $shopIds all shops
     *
     * @return array{values: array<string, string|bool|null>, attributes: mixed, errors: list<array{field: string, code: string}>} values by column
     */
    public static function check(array $body, ?array $stored, array $shopIds): array
    {
        $values = [];
        $errors = [];
        foreach ($body as $name => $value) {
            $name = (string) $name;
            if ($name === 'attributes') {
                continue;
            }
            $result = match (true) {
                isset(self::TEXTS[$name]) => self::text($name, $value, $stored),
                $name === 'active' => \is_bool($value) ? ['active' => $value] : 'type',
                $name === 'shopIds' => self::shops($value, $stored, $shopIds),
                default => 'unknown',
            };
            if (\is_string($result)) {
                $errors[] = ['field' => $name, 'code' => $result];
            } else {
                $values += $result;
            }
        }
        foreach ($stored === null ? self::REQUIRED : [] as $name) {
            if (!\array_key_exists($name, $body)) {
                $errors[] = ['field' => $name, 'code' => 'required'];
            }
        }

        return ['values' => $values, 'attributes' => $body['attributes'] ?? [], 'errors' => $errors];
    }

    /**
     * Mail addresses the form is sent to, separated by commas.
     *
     * @return list<string>
     */
    public static function recipients(string $email): array
    {
        return array_map(trim(...), explode(',', $email));
    }

    /**
     * Ids of the shops a form is limited to; none: every shop.
     *
     * @return list<int>
     */
    public static function shopIds(?string $stored): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(explode('|', (string) $stored), ctype_digit(...)))));
    }

    /**
     * @param array<string, mixed>|null $stored
     *
     * @return array<string, string>|string values or the code of the error
     */
    private static function text(string $name, mixed $value, ?array $stored): array|string
    {
        if ($value !== null && !\is_string($value)) {
            return 'type';
        }
        [$column, $maxLength] = self::TEXTS[$name];
        $value = (string) $value;
        if ($stored !== null && $value === (string) $stored[$column]) {
            return [$column => $value];
        }
        $text = \in_array($name, self::VERBATIM, true) ? $value : trim(str_replace("\r\n", "\n", $value));

        return match (true) {
            mb_strlen($text) > $maxLength => 'length',
            !TranslationStore::isStorable($text) => 'characters',
            trim($text) === '' && \in_array($name, self::REQUIRED, true) => 'required',
            $name === 'email' => self::email($text),
            // One line: a line break would end the header of the mail
            $name === 'emailSubject' && preg_match('/[\r\n]/', $text) === 1 => 'invalid',
            default => [$column => $text],
        };
    }

    /**
     * The shop sends the mail to every address and fails if one of them is wrong.
     *
     * @return array<string, string>|string
     */
    private static function email(string $value): array|string
    {
        $recipients = self::recipients($value);
        foreach ($recipients as $recipient) {
            if (filter_var($recipient, \FILTER_VALIDATE_EMAIL) === false) {
                return 'invalid';
            }
        }

        return ['email' => implode(', ', array_unique($recipients))];
    }

    /**
     * @param array<string, mixed>|null $stored
     * @param list<int>                 $shopIds
     *
     * @return array<string, string|null>|string
     */
    private static function shops(mixed $value, ?array $stored, array $shopIds): array|string
    {
        if (!\is_array($value) || !array_is_list($value)) {
            return 'type';
        }
        foreach ($value as $id) {
            if (!\is_int($id) || $id < 1) {
                return 'type';
            }
        }
        $ids = array_values(array_unique($value));
        if (array_diff($ids, $shopIds, self::shopIds($stored !== null ? (string) $stored['shop_ids'] : null)) !== []) {
            return 'not_found';
        }
        $column = $ids === [] ? null : '|' . implode('|', $ids) . '|';

        return mb_strlen((string) $column) > 255 ? 'length' : ['shop_ids' => $column];
    }
}
