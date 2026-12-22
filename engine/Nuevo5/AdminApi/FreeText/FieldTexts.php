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

namespace Nuevo5\AdminApi\FreeText;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;

/**
 * Texts of a field in the languages of the backend: snippets of the namespace backend/attribute_columns, which the
 * forms of both backends read first and the texts of the field itself only after them.
 *
 * The snippets of all languages fall back to English. With only an English text, German users would see English instead
 * of the text of the field; the other languages therefore get the text of the field as soon as an English one exists.
 * read() leaves these copies out.
 *
 * @phpstan-import-type Texts from FieldInput
 *
 * @phpstan-type BaseTexts array{label: string, helpText: string, supportText: string, options: list<array{value: string, label: string}>}
 */
final class FieldTexts
{
    private const NAMESPACE = 'backend/attribute_columns';
    private const FALLBACK = 'en_GB';
    private const TEXTS = ['label', 'helpText', 'supportText'];

    /**
     * Length of s_core_snippets.name
     */
    private const NAME_LENGTH = 255;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Languages the backend offers, setting "backendLocales".
     *
     * @param array<mixed> $ids
     *
     * @return list<array{id: int, locale: string, label: string}>
     */
    public function locales(array $ids): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, locale, language, territory FROM s_core_locales WHERE id IN (?) ORDER BY id',
            [array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, array_values($ids))],
            [ArrayParameterType::INTEGER]
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'locale' => (string) $row['locale'],
            'label' => $row['language'] . ' (' . $row['territory'] . ')',
        ], $rows);
    }

    /**
     * @param BaseTexts $base    texts of the field itself
     * @param list<int> $locales
     *
     * @return array<int, Texts> by language, only those with a text of their own
     */
    public function read(string $table, string $column, array $base, array $locales): array
    {
        $names = $this->names($table, $column, $base);
        $texts = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT localeID, name, value FROM s_core_snippets WHERE namespace = ? AND shopID = 1 AND localeID IN (?) AND name IN (?)',
            [self::NAMESPACE, $locales, array_map(strval(...), array_keys($names))],
            [ParameterType::STRING, ArrayParameterType::INTEGER, ArrayParameterType::STRING]
        ) as $row) {
            [$kind, $option, $original] = $names[(string) $row['name']] ?? [null, null, ''];
            $value = (string) $row['value'];
            if ($kind === null || $value === '' || $value === $original) {
                continue;
            }
            $locale = (int) $row['localeID'];
            $texts[$locale] ??= ['label' => null, 'helpText' => null, 'supportText' => null, 'options' => []];
            if ($kind === 'options') {
                $texts[$locale]['options'][(string) $option] = $value;
            } else {
                $texts[$locale][$kind] = $value;
            }
        }
        ksort($texts);

        return $texts;
    }

    /**
     * Replaces the texts of a field, also those of options that are gone.
     *
     * @param BaseTexts         $base
     * @param array<int, Texts> $translations by language
     * @param list<int>         $locales
     */
    public function write(string $table, string $column, array $base, array $translations, array $locales): void
    {
        $fallback = (int) $this->connection->fetchOne('SELECT id FROM s_core_locales WHERE locale = ?', [self::FALLBACK]);
        $names = $this->names($table, $column, $base);
        $this->remove($table, $column, $locales);
        $now = date('Y-m-d H:i:s');
        foreach ($locales as $locale) {
            foreach ($names as $name => [$kind, $option, $original]) {
                $text = self::text($translations[$locale] ?? null, $kind, $option);
                if ($text === null && $locale !== $fallback && self::text($translations[$fallback] ?? null, $kind, $option) !== null) {
                    $text = $original !== '' ? $original : null;
                }
                if ($text !== null && mb_strlen((string) $name) <= self::NAME_LENGTH) {
                    try {
                        $this->connection->insert('s_core_snippets', [
                            'namespace' => self::NAMESPACE,
                            'shopID' => 1,
                            'localeID' => $locale,
                            'name' => $name,
                            'value' => $text,
                            'created' => $now,
                            'updated' => $now,
                            // Changed by the user: an update of nuevo5 does not overwrite it
                            'dirty' => 1,
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        // Older lists can have choices like "a" and "ä", which are one name for the table: the first one
                        // keeps its text, FieldInput refuses new ones
                    }
                }
            }
        }
    }

    /**
     * Moves all texts of a field to its new name, also those in languages the backend does not offer at the moment.
     */
    public function rename(string $table, string $column, string $newColumn): void
    {
        $this->remove($table, $newColumn);
        $prefix = $table . '_' . $column . '_';
        $newPrefix = $table . '_' . $newColumn . '_';
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, name FROM s_core_snippets WHERE namespace = ? AND shopID = 1 AND (name IN (?) OR LEFT(name, ?) = ?)',
            [self::NAMESPACE, array_map(static fn (string $text): string => $prefix . $text, self::TEXTS), mb_strlen($prefix . 'options_store_'), $prefix . 'options_store_'],
            [ParameterType::STRING, ArrayParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING]
        );
        foreach ($rows as $row) {
            $name = $newPrefix . mb_substr((string) $row['name'], mb_strlen($prefix));
            if (mb_strlen($name) <= self::NAME_LENGTH) {
                $this->connection->update('s_core_snippets', ['name' => $name], ['id' => (int) $row['id']]);
            }
        }
        $this->remove($table, $column);
    }

    /**
     * Removes all texts of a field.
     *
     * @param list<int>|null $locales null for every language
     */
    public function remove(string $table, string $column, ?array $locales = null): void
    {
        $prefix = $table . '_' . $column . '_';
        // Exact names and the prefix of the options, so that "color" does not reach the texts of "color_code"
        $this->connection->executeStatement(
            'DELETE FROM s_core_snippets WHERE namespace = ? AND shopID = 1 AND (name IN (?) OR LEFT(name, ?) = ?)' . ($locales !== null ? ' AND localeID IN (?)' : ''),
            array_merge(
                [self::NAMESPACE, array_map(static fn (string $text): string => $prefix . $text, self::TEXTS), mb_strlen($prefix . 'options_store_'), $prefix . 'options_store_'],
                $locales !== null ? [$locales] : []
            ),
            array_merge(
                [ParameterType::STRING, ArrayParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING],
                $locales !== null ? [ArrayParameterType::INTEGER] : []
            )
        );
    }

    /**
     * @param BaseTexts $base
     *
     * @return array<string, array{0: 'label'|'helpText'|'supportText'|'options', 1: string|null, 2: string}> name of the snippet => kind, option, text of the field
     */
    private function names(string $table, string $column, array $base): array
    {
        $prefix = $table . '_' . $column . '_';
        $names = [];
        foreach (self::TEXTS as $text) {
            $names[$prefix . $text] = [$text, null, $base[$text]];
        }
        foreach ($base['options'] as $option) {
            $names[$prefix . 'options_store_' . strtolower($option['value'])] = ['options', $option['value'], $option['label']];
        }

        return $names;
    }

    /**
     * @param Texts|null $texts
     */
    private static function text(?array $texts, string $kind, ?string $option): ?string
    {
        if ($texts === null) {
            return null;
        }

        return match ($kind) {
            'label' => $texts['label'],
            'helpText' => $texts['helpText'],
            'supportText' => $texts['supportText'],
            default => $texts['options'][(string) $option] ?? null,
        };
    }
}
