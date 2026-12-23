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

namespace Nuevo5\Components\Emotion;

use Doctrine\DBAL\Connection;

/**
 * The settings "fill free areas with articles" in presets and files of shopping worlds. Ids of streams, categories and
 * sortings mean something else in another shop, so their names go with them, and an id alone is never enough.
 *
 * @phpstan-import-type Source from AutofillConfig
 *
 * @phpstan-type Warning array{code: string, names?: list<string>}
 */
class AutofillTransfer
{
    /**
     * The settings cannot be read, e.g. those of a later version
     */
    public const SKIPPED = 'autofill_skipped';

    /**
     * Streams or categories this shop does not have; the areas are not filled until somebody chooses others
     */
    public const SOURCES_MISSING = 'autofill_sources_missing';

    /**
     * Sortings this shop does not have; the first active one applies
     */
    public const SORTING_MISSING = 'autofill_sorting_missing';

    public function __construct(private readonly Connection $connection, private readonly AutofillReferences $references)
    {
    }

    /**
     * Stored settings with the names of their sources, null without readable settings.
     *
     * @return array<string, mixed>|null
     */
    public function describe(?string $stored): ?array
    {
        $config = AutofillConfig::fromJson($stored);
        if ($config === null) {
            return null;
        }
        $data = ['version' => AutofillConfig::VERSION] + $config->toArray();
        $data['sources'] = array_map(fn (array $source): array => $source + match ($source['type']) {
            'stream' => ['name' => $this->text('SELECT name FROM s_product_streams WHERE id = ?', $source['streamId'])],
            'category' => [
                'path' => $source['categoryId'] !== null ? $this->path($source['categoryId']) : null,
                'sortingLabel' => $source['sortingId'] !== null ? $this->text('SELECT label FROM s_search_custom_sorting WHERE id = ?', $source['sortingId']) : null,
            ],
        }, $config->sources);

        return $data;
    }

    /**
     * Settings for this shop from those of a preset or file.
     *
     * @return array{config: AutofillConfig|null, warnings: list<Warning>}
     */
    public function resolve(mixed $data): array
    {
        if ($data === null) {
            return ['config' => null, 'warnings' => []];
        }
        if (!\is_array($data) || ($data['version'] ?? null) !== AutofillConfig::VERSION) {
            return ['config' => null, 'warnings' => [['code' => self::SKIPPED]]];
        }
        $sources = [];
        $missing = [];
        $sortings = [];
        foreach (\is_array($data['sources'] ?? null) ? $data['sources'] : [] as $source) {
            if (!\is_array($source)) {
                continue;
            }
            $type = $source['type'] ?? null;
            if ($type === 'stream') {
                $name = \is_string($source['name'] ?? null) ? $source['name'] : '';
                $id = self::match($source['streamId'] ?? null, $this->ids('SELECT id, name FROM s_product_streams WHERE name = ?', $name));
                if ($id !== null) {
                    $sources[] = ['type' => 'stream', 'streamId' => $id];
                } else {
                    $missing[] = $name;
                }
            } elseif ($type === 'category') {
                // Without an own category the source shows the category the shopping world is in
                $id = null;
                if (($source['categoryId'] ?? null) !== null) {
                    $path = self::names($source['path'] ?? null);
                    $id = self::match($source['categoryId'], $this->categories($path));
                    if ($id === null) {
                        $missing[] = implode(' > ', $path);
                        continue;
                    }
                }
                $sources[] = ['type' => 'category', 'categoryId' => $id, 'sortingId' => $this->sorting($source, $sortings)];
            }
        }
        $config = AutofillConfig::fromArray(['sources' => $sources, 'active' => ($data['active'] ?? false) === true && $missing === []] + $data);
        $warnings = [];
        if ($missing !== []) {
            $warnings[] = ['code' => self::SOURCES_MISSING, 'names' => $missing];
        }
        if ($sortings !== []) {
            $warnings[] = ['code' => self::SORTING_MISSING, 'names' => array_values(array_unique($sortings))];
        }

        return ['config' => $config, 'warnings' => $warnings];
    }

    /**
     * The record with this id if its name is the same as well, else the only one with that name.
     *
     * @param list<int> $found ids of the records with that name
     */
    private static function match(mixed $id, array $found): ?int
    {
        if (\is_int($id) && \in_array($id, $found, true)) {
            return $id;
        }

        return \count($found) === 1 ? $found[0] : null;
    }

    /**
     * @param array<mixed> $source
     * @param list<string> $missing
     */
    private function sorting(array $source, array &$missing): ?int
    {
        $sortingId = $source['sortingId'] ?? null;
        if ($sortingId === null) {
            return null;
        }
        $label = \is_string($source['sortingLabel'] ?? null) ? $source['sortingLabel'] : '';
        $found = array_values(array_filter(
            $this->ids('SELECT id, label FROM s_search_custom_sorting WHERE label = ?', $label),
            fn (int $id): bool => $this->references->sorting($id) !== null
        ));
        $id = self::match($sortingId, $found);
        if ($id === null) {
            $missing[] = $label;
        }

        return $id;
    }

    /**
     * Names from the top level down to the category, without the root of all categories.
     *
     * @return list<string>
     */
    private function path(int $categoryId): array
    {
        $names = [];
        for ($seen = []; $categoryId > 0 && !isset($seen[$categoryId]); $categoryId = (int) $row['parent']) {
            $seen[$categoryId] = true;
            $row = $this->connection->fetchAssociative('SELECT parent, description FROM s_categories WHERE id = ?', [$categoryId]);
            if ($row === false || $row['parent'] === null) {
                break;
            }
            array_unshift($names, (string) $row['description']);
        }

        return $names;
    }

    /**
     * Categories with this path.
     *
     * @param list<string> $path
     *
     * @return list<int>
     */
    private function categories(array $path): array
    {
        $parents = $path === [] ? [] : array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE parent IS NULL'));
        foreach ($path as $name) {
            $children = [];
            foreach ($parents as $parentId) {
                $children = [...$children, ...$this->ids('SELECT id, description FROM s_categories WHERE description = ? AND parent = ?', $name, $parentId)];
            }
            $parents = $children;
        }

        return $parents;
    }

    /**
     * Ids of the records with exactly this name; the database takes "Schuhe" and "schuhe" for the same.
     *
     * @return list<int>
     */
    private function ids(string $sql, string $name, int|string ...$parameters): array
    {
        $ids = [];
        foreach ($name === '' ? [] : $this->connection->fetchAllKeyValue($sql, [$name, ...array_values($parameters)]) as $id => $found) {
            if ((string) $found === $name) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    private function text(string $sql, int $id): ?string
    {
        $text = $this->connection->fetchOne($sql, [$id]);

        return $text !== false ? (string) $text : null;
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $path): array
    {
        return \is_array($path) ? array_values(array_filter($path, \is_string(...))) : [];
    }
}
