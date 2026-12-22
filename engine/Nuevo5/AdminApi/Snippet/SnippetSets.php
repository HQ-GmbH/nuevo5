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

namespace Nuevo5\AdminApi\Snippet;

use Doctrine\DBAL\Connection;

/**
 * Sets of text snippets: a shop with a language. The core looks a text up in several sets one after the other
 * ({@see \Shopware_Components_Snippet_Manager}); {@see self::chain()} names them in the same order, so that the backend
 * shows the text the shop shows.
 *
 * @phpstan-type SetKey array{shopId: int, localeId: int}
 * @phpstan-type SnippetSet array{shopId: int, localeId: int, shop: string, locale: string, language: string, shopLanguage: bool}
 */
class SnippetSets
{
    /**
     * German texts of the first shop: the texts every other set falls back to. The core uses these IDs as well.
     */
    public const BASE_SHOP = 1;
    public const BASE_LOCALE = 1;

    private const ENGLISH = 'en_GB';

    public function __construct(
        private readonly Connection $connection,
        private readonly bool $showPlaceholders = false,
    ) {
    }

    public static function isBase(int $shopId, int $localeId): bool
    {
        return $shopId === self::BASE_SHOP && $localeId === self::BASE_LOCALE;
    }

    /**
     * Every shop in its own language, the first shop in all languages used by shops and backend users (these texts are
     * the default for all shops and the texts of the backend), and what else has texts already.
     *
     * @return list<SnippetSet>
     */
    public function all(): array
    {
        $shops = $this->shops();
        $locales = $this->locales();
        $keys = [[self::BASE_SHOP, self::BASE_LOCALE]];
        foreach ($shops as $id => $shop) {
            $keys[] = [self::BASE_SHOP, $shop['localeId']];
            $keys[] = [$id, $shop['localeId']];
        }
        foreach ($this->connection->fetchFirstColumn('SELECT DISTINCT localeID FROM s_core_auth') as $localeId) {
            $keys[] = [self::BASE_SHOP, (int) $localeId];
        }
        foreach ($this->connection->fetchAllAssociative('SELECT DISTINCT shopID, localeID FROM s_core_snippets') as $row) {
            $keys[] = [(int) $row['shopID'], (int) $row['localeID']];
        }

        $sets = [];
        foreach ($keys as [$shopId, $localeId]) {
            if (!isset($shops[$shopId], $locales[$localeId])) {
                continue;
            }
            $sets[$shopId . '-' . $localeId] = [
                'shopId' => $shopId,
                'localeId' => $localeId,
                'shop' => $shops[$shopId]['name'],
                'locale' => $locales[$localeId]['code'],
                'language' => $locales[$localeId]['name'],
                'shopLanguage' => $shops[$shopId]['localeId'] === $localeId,
            ];
        }
        $sets = array_values($sets);
        usort($sets, static fn (array $a, array $b): int => [$a['shopId'], !$a['shopLanguage'], $a['localeId']] <=> [$b['shopId'], !$b['shopLanguage'], $b['localeId']]);

        return $sets;
    }

    public function exists(int $shopId, int $localeId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_core_shops s, s_core_locales l WHERE s.id = ? AND l.id = ?', [$shopId, $localeId]) !== false;
    }

    /**
     * The set itself, then those the core asks if it has no text. Null if shop or language do not exist.
     *
     * @return non-empty-list<SetKey>|null
     */
    public function chain(int $shopId, int $localeId): ?array
    {
        $shops = $this->shops();
        $locales = $this->locales();
        if (!isset($shops[$shopId], $locales[$localeId])) {
            return null;
        }
        $mainId = $shops[$shopId]['mainId'];
        $main = $mainId !== null && $mainId !== self::BASE_SHOP ? ($shops[$mainId] ?? null) : null;
        $keys = [[$shopId, $localeId]];
        if ($main !== null) {
            $keys[] = [(int) $mainId, $localeId];
        }
        $keys[] = [self::BASE_SHOP, $localeId];
        if ($main !== null) {
            $keys[] = [(int) $mainId, $main['localeId']];
        }
        $keys[] = [self::BASE_SHOP, self::BASE_LOCALE];
        if (!$this->showPlaceholders && $locales[$localeId]['code'] !== self::ENGLISH) {
            foreach ($locales as $id => $locale) {
                if ($locale['code'] === self::ENGLISH) {
                    $keys[] = [self::BASE_SHOP, $id];
                    break;
                }
            }
        }
        $chain = [];
        foreach ($keys as [$shop, $locale]) {
            $chain[$shop . '-' . $locale] = ['shopId' => $shop, 'localeId' => $locale];
        }

        return array_values($chain);
    }

    /**
     * Set of a column name of the import, e.g. "de_DE" and 1. Null if shop or language do not exist.
     *
     * @return SetKey|null
     */
    public function byCode(string $locale, int $shopId): ?array
    {
        $localeId = $this->connection->fetchOne('SELECT id FROM s_core_locales WHERE locale = ? ORDER BY id LIMIT 1', [$locale]);

        return $localeId !== false && $this->exists($shopId, (int) $localeId) ? ['shopId' => $shopId, 'localeId' => (int) $localeId] : null;
    }

    /**
     * @return array<int, array{name: string, mainId: int|null, localeId: int}>
     */
    private function shops(): array
    {
        $shops = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, main_id, name, locale_id FROM s_core_shops ORDER BY id') as $row) {
            $shops[(int) $row['id']] = ['name' => (string) $row['name'], 'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null, 'localeId' => (int) $row['locale_id']];
        }

        return $shops;
    }

    /**
     * @return array<int, array{code: string, name: string}>
     */
    private function locales(): array
    {
        $locales = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, locale, language, territory FROM s_core_locales ORDER BY id') as $row) {
            $territory = (string) $row['territory'];
            $locales[(int) $row['id']] = ['code' => (string) $row['locale'], 'name' => $row['language'] . ($territory !== '' ? ' (' . $territory . ')' : '')];
        }

        return $locales;
    }
}
