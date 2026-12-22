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
 * Checks the fields of a mail template (docs/admin-api/mail-templates.md). Only the fields sent are changed. The texts
 * are Smarty templates and stored as they are; their syntax is checked by MailTemplateRenderer.
 *
 * @phpstan-type Checked array{values: array<string, string|bool>, attributes: mixed, errors: list<array{field: string, code: string}>}
 */
final class MailTemplateInput
{
    public const ADDRESS_FLAGS = FILTER_FLAG_EMAIL_UNICODE;

    /**
     * Longest value; the texts as wide as the column (mediumtext holds more, a mail should not)
     */
    private const TEXTS = [
        'name' => 255,
        'fromMail' => 255,
        'fromName' => 255,
        'subject' => 255,
        'content' => ArticleInput::MAX_HTML_LENGTH,
        'contentHtml' => ArticleInput::MAX_HTML_LENGTH,
    ];

    private const MULTILINE = ['content', 'contentHtml'];

    /**
     * @param array<string, mixed> $body        without "changed", "force" and "ignoreTemplateErrors"
     * @param list<string>         $required    fields that must be sent
     * @param bool                 $nameAllowed only own templates may be renamed: the shop finds the others by their name
     *
     * @return Checked
     */
    public static function check(array $body, array $required, bool $nameAllowed): array
    {
        $values = [];
        $errors = [];
        foreach ($body as $field => $value) {
            $field = (string) $field;
            if ($field === 'attributes') {
                continue;
            }
            if ($field === 'isHtml') {
                if (\is_bool($value)) {
                    $values[$field] = $value;
                } else {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                }
                continue;
            }
            if (!isset(self::TEXTS[$field])) {
                $errors[] = ['field' => $field, 'code' => 'unknown'];
                continue;
            }
            $error = self::error($field, $value, $nameAllowed);
            if ($error !== null) {
                $errors[] = ['field' => $field, 'code' => $error];
                continue;
            }
            $values[$field] = \in_array($field, self::MULTILINE, true) ? (string) $value : trim((string) $value);
        }
        foreach ($required as $field) {
            if (!\array_key_exists($field, $body)) {
                $errors[] = ['field' => $field, 'code' => 'required'];
            }
        }

        return ['values' => $values, 'attributes' => $body['attributes'] ?? [], 'errors' => $errors];
    }

    public static function isAddress(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL, self::ADDRESS_FLAGS) !== false;
    }

    private static function error(string $field, mixed $value, bool $nameAllowed): ?string
    {
        if ($field === 'name' && !$nameAllowed) {
            return 'readOnly';
        }
        if ($value !== null && !\is_string($value)) {
            return 'type';
        }
        $text = (string) $value;
        if (mb_strlen($text) > self::TEXTS[$field]) {
            return 'length';
        }

        return match (true) {
            ($field === 'name' || $field === 'subject') && trim($text) === '' => 'required',
            // A line break in the head of a mail would add further lines to it
            !\in_array($field, self::MULTILINE, true) && preg_match('/[\r\n\x00]/', $text) === 1 => 'invalid',
            // With variables the address is only known when the mail is sent
            $field === 'fromMail' && trim($text) !== '' && !str_contains($text, '{') && !self::isAddress(trim($text)) => 'invalid',
            default => null,
        };
    }
}
