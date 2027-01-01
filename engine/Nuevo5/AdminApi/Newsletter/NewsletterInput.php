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

namespace Nuevo5\AdminApi\Newsletter;

use DateTimeImmutable;
use Nuevo5\AdminApi\Form\ArticleInput;
use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks the fields of a newsletter (docs/admin-api/newsletters.md). Only the fields sent are changed.
 *
 * @phpstan-import-type Element from NewsletterElements
 *
 * @phpstan-type Values array{subject?: string, headline?: string, content?: string, senderMail?: string, senderName?: string, plainText?: bool, published?: bool, templateId?: int, shopId?: int, customerGroup?: string, scheduledAt?: string|null, confirmedOnly?: bool, customerGroups?: list<string>, recipientGroups?: list<int>, customerStreams?: list<int>, elements?: list<Element>}
 */
final class NewsletterInput
{
    /**
     * Text fields with their longest value
     */
    public const TEXTS = [
        'subject' => 100,
        'headline' => 255,
        'content' => ArticleInput::MAX_HTML_LENGTH,
        'senderMail' => 255,
        'senderName' => 255,
        'customerGroup' => 25,
    ];

    /**
     * Smarty templates
     */
    public const TEMPLATES = ['subject', 'headline', 'content', 'senderName'];

    public const REQUIRED = ['subject', 'senderMail'];

    private const FLAGS = ['plainText', 'published', 'confirmedOnly'];

    private const LISTS = ['customerGroups', 'recipientGroups', 'customerStreams'];

    private const MAX_SELECTED = 200;

    /**
     * @param array<string, mixed> $body
     *
     * @return array{values: Values, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, bool $isNew): array
    {
        $values = [];
        $errors = [];
        foreach ($body as $field => $value) {
            $field = (string) $field;
            if ($field === 'elements') {
                ['values' => $values['elements'], 'errors' => $found] = NewsletterElementInput::check($value);
                $errors = [...$errors, ...$found];
                continue;
            }
            [$checked, $error] = match (true) {
                isset(self::TEXTS[$field]) => self::text($field, $value),
                \in_array($field, self::FLAGS, true) => [$value, \is_bool($value) ? null : 'type'],
                $field === 'templateId' || $field === 'shopId' => [$value, \is_int($value) && $value > 0 ? null : 'type'],
                $field === 'scheduledAt' => self::time($value),
                \in_array($field, self::LISTS, true) => self::selected($field, $value),
                default => [null, 'unknown'],
            };
            if ($error !== null) {
                $errors[] = ['field' => $field, 'code' => $error];
            } else {
                $values[$field] = $checked;
            }
        }
        if ($isNew) {
            foreach (self::REQUIRED as $field) {
                if (!\array_key_exists($field, $body)) {
                    $errors[] = ['field' => $field, 'code' => 'required'];
                }
            }
        }

        /** @var Values $checked */
        $checked = $values;

        return ['values' => $checked, 'errors' => $errors];
    }

    public static function textError(string $text, int $length, bool $isLine): ?string
    {
        return match (true) {
            mb_strlen($text) > $length => 'length',
            // A line break in the head of a mail would add further lines to it
            $isLine && preg_match('/[\r\n\x00]/', $text) === 1 => 'invalid',
            !TranslationStore::isStorable($text) => 'characters',
            default => null,
        };
    }

    /**
     * @return array{0: string|null, 1: string|null} value and error
     */
    private static function text(string $field, mixed $value): array
    {
        if ($value !== null && !\is_string($value)) {
            return [null, 'type'];
        }
        $text = $field === 'content' ? (string) $value : trim((string) $value);
        $error = match (true) {
            $text === '' && ($field === 'customerGroup' || \in_array($field, self::REQUIRED, true)) => 'required',
            self::textError($text, self::TEXTS[$field], $field !== 'content') !== null => self::textError($text, self::TEXTS[$field], $field !== 'content'),
            // With variables the address is only known when the mail is sent
            $field === 'senderMail' && !str_contains($text, '{') && !MailTemplateInput::isAddress($text) => 'invalid',
            default => null,
        };

        return [$text, $error];
    }

    /**
     * @return array{0: string|null, 1: string|null} value and error
     */
    private static function time(mixed $value): array
    {
        if ($value === null) {
            return [null, null];
        }
        $time = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i', substr(str_replace('T', ' ', $value), 0, 16)) : false;
        if ($time === false || $time->format('Y-m-d H:i') !== substr(str_replace('T', ' ', (string) $value), 0, 16) || (int) $time->format('Y') > 9999) {
            return [null, 'invalid'];
        }

        return [$time->format('Y-m-d H:i:s'), null];
    }

    /**
     * @return array{0: list<int>|list<string>|null, 1: string|null} value and error
     */
    private static function selected(string $field, mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            return [null, 'type'];
        }
        if (\count($value) > self::MAX_SELECTED) {
            return [null, 'max'];
        }
        foreach ($value as $key) {
            if ($field === 'customerGroups' ? !\is_string($key) || $key === '' : !\is_int($key) || $key < 1) {
                return [null, 'type'];
            }
        }

        return [array_values(array_unique($value)), null];
    }
}
