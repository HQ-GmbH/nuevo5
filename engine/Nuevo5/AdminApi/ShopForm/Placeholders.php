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

/**
 * Placeholders in the mail of a form. The shop only replaces these texts (Shopware_Controllers_Frontend_Forms::
 * replaceVariables()) and removes HTML; it runs no Smarty there, so everything else in braces stays in the mail as it is.
 *
 * @phpstan-type MailProblem array{field: string, code: 'unknown'|'smarty'|'html', line: int, text: string, suggestion: string|null}
 */
final class Placeholders
{
    public const GENERAL = ['sShopname', 'sDateTime', 'sIP'];

    private const COMMANDS = ['if', 'else', 'elseif', 'foreach', 'foreachelse', 'section', 'literal', 'strip', 'include', 'ldelim', 'rdelim', 'block', 'capture'];
    private const PREFIX = 'sVars.';
    private const MAX_PROBLEMS = 50;
    private const MAX_TEXT = 100;

    /**
     * Names of the inputs of a field: a field with two inputs has two names.
     *
     * @return list<string>
     */
    public static function names(string $type, string $name): array
    {
        return $type === 'text2' ? array_values(array_filter(explode(';', $name), static fn (string $part): bool => $part !== '')) : [$name];
    }

    public static function of(string $name): string
    {
        return '{' . self::PREFIX . $name . '}';
    }

    /**
     * What the recipient would see as raw text, or not at all.
     *
     * @param list<string> $names inputs of the form
     *
     * @return list<MailProblem>
     */
    public static function problems(string $field, string $text, array $names): array
    {
        $problems = [];
        $known = [...array_map(self::of(...), $names), ...array_map(static fn (string $name): string => '{' . $name . '}', self::GENERAL)];
        preg_match_all('/\{([^{}]{1,500})\}/u', $text, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        foreach ($matches as [[$found, $offset], [$content]]) {
            if (\in_array($found, $known, true)) {
                continue;
            }
            $suggestion = self::suggestion($content, $names);
            $code = match (true) {
                // Commands that also stand alone and look like the name of a field
                $suggestion === null && \in_array($content, self::COMMANDS, true) => 'smarty',
                $suggestion !== null, preg_match('/^\$?[A-Za-z_][A-Za-z0-9_.;-]*$/D', $content) === 1 => 'unknown',
                preg_match('/^[A-Za-z\/$*#]/', $content) === 1 => 'smarty',
                default => null,
            };
            if ($code !== null) {
                $problems[$offset] = self::problem($field, $code, $text, $offset, $found, $suggestion);
            }
        }
        // strip_tags() also takes "<" without ">", with everything behind it
        $plain = str_replace($known, array_map(static fn (string $name): string => str_repeat('x', \strlen($name)), $known), $text);
        preg_match_all('/<(?=\S)[^>]*>?/', $plain, $tags, \PREG_OFFSET_CAPTURE);
        foreach ($tags[0] as [$found, $offset]) {
            $problems[$offset] = self::problem($field, 'html', $text, $offset, substr($text, $offset, \strlen($found)), null);
        }
        ksort($problems);

        return \array_slice(array_values($problems), 0, self::MAX_PROBLEMS);
    }

    /**
     * Renames placeholders in a text.
     *
     * @param array<string, string> $names old name => new name
     */
    public static function rename(string $text, array $names): string
    {
        $replace = [];
        foreach ($names as $old => $new) {
            $replace[self::of((string) $old)] = self::of($new);
        }

        return $replace === [] ? $text : strtr($text, $replace);
    }

    /**
     * Text of the mail as the shop sends it.
     *
     * @param array<string, string> $values  input by name
     * @param array<string, string> $general by the names in GENERAL
     */
    public static function fill(string $text, array $values, array $general): string
    {
        foreach ($values as $name => $value) {
            $text = str_replace(self::of((string) $name), $value, $text);
        }
        foreach ($general as $name => $value) {
            $text = str_replace('{' . $name . '}', $value, $text);
        }

        return strip_tags($text);
    }

    /**
     * What was probably meant: {$sShopname}, {email}, {sVars.Email}, {config name=shopName}, {sVars.zip;city}.
     *
     * @param list<string> $names
     */
    private static function suggestion(string $content, array $names): ?string
    {
        $content = trim($content);
        if (preg_match('/^config\s+name\s*=\s*["\']?shopname["\']?$/i', $content) === 1) {
            return '{sShopname}';
        }
        $wanted = strtolower((string) preg_replace('/^\$?(?:sVars\.)?/i', '', $content));
        $found = [];
        foreach (explode(';', $wanted) as $part) {
            foreach ($names as $name) {
                if (strtolower($name) === $part) {
                    $found[] = self::of($name);
                    continue 2;
                }
            }
            foreach (self::GENERAL as $name) {
                if (strtolower($name) === $part) {
                    $found[] = '{' . $name . '}';
                    continue 2;
                }
            }

            return null;
        }

        return implode(' ', $found);
    }

    /**
     * @param 'unknown'|'smarty'|'html' $code
     *
     * @return MailProblem
     */
    private static function problem(string $field, string $code, string $text, int $offset, string $found, ?string $suggestion): array
    {
        return [
            'field' => $field,
            'code' => $code,
            'line' => substr_count($text, "\n", 0, $offset) + 1,
            'text' => mb_strlen($found) > self::MAX_TEXT ? mb_substr($found, 0, self::MAX_TEXT) . '…' : $found,
            'suggestion' => $suggestion,
        ];
    }
}
