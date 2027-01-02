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

namespace Nuevo5\Components\Media;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\ClassOrigin;
use RuntimeException;
use Shopware\Bundle\ContentTypeBundle\Field\MediaField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaGrid;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\MediaBundle\Struct\MediaPosition;
use Shopware\Models\Media\Media;

/**
 * Searches the whole database for media, table by table: the clean-up of unused media ("sw:media:cleanup" and the media
 * manager) must never take a medium that is used somewhere, so in doubt a medium counts as used.
 *
 * - Texts of every table (product texts, shop pages, shopping worlds, content types, translations, free text fields,
 *   settings, tables of plugins, ...) that contain "media": every file name in them counts, whatever its folder,
 *   extension or thumbnail size, also escaped (JSON) and encoded (URL), and every number after "mediaId".
 * - Number columns whose name ends with "media" or "mediaId", and columns with a foreign key to s_media.
 * - The positions of the core and of plugins (event "Shopware_Collect_MediaPositions").
 * - Fields of content types that select media, also in translations. If the definition of a content type is missing
 *   (e.g. its plugin is not active), every number in its table counts as the id of a medium; the same applies to
 *   fields of a kind the core does not know.
 * - Media fields of shopping world elements and settings, whose value can be only an id.
 *
 * Not searched are only sessions, logs, statistics and the runs of the clean-up itself. Files of themes and plugins and
 * other systems that link to media are outside of the database and cannot be found.
 */
class MediaReferenceScanner
{
    /**
     * Rows read at once.
     */
    private const ROWS = 500;

    /**
     * Tables without a use of media, some of them large. Everything else is searched.
     */
    private const EXCLUDED = '/^(?:s_media|s_media_album|s_media_album_settings|s_media_used|s_core_sessions|s_core_sessions_backend|s_core_log|s_schema_version|s_statistics_\w+|s_nuevo5_media_\w+|s_nuevo5_background_worker|s_nuevo5_background_run_starts)$/D';

    private const TEXT_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'varbinary'];

    private const INTEGER_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint'];

    /**
     * Values of media fields whose kind is stored in another table. A plugin can let them store the id ("valueField"),
     * then neither the value nor the column mentions a medium.
     */
    private const FIELD_VALUES = [
        's_emotion_element_value' => "SELECT DISTINCT v.value FROM s_emotion_element_value v INNER JOIN s_library_component_field f ON f.id = v.fieldID WHERE f.x_type LIKE '%media%'",
        's_core_config_elements' => "SELECT DISTINCT e.value FROM s_core_config_elements e WHERE e.type LIKE '%media%' OR e.options LIKE '%media%'",
        's_core_config_values' => "SELECT DISTINCT v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.type LIKE '%media%' OR e.options LIKE '%media%'",
        's_core_templates_config_values' => "SELECT DISTINCT v.value FROM s_core_templates_config_values v INNER JOIN s_core_templates_config_elements e ON e.id = v.element_id WHERE e.type LIKE '%media%'",
    ];

    /**
     * @var array<string, array{key: string|null, texts: list<string>, ids: list<string>, lists: list<string>}>|null
     */
    private ?array $tables = null;

    /**
     * @var list<string>|null
     */
    private ?array $translationKeys = null;

    public function __construct(private readonly Connection $connection, private readonly ?TypeProvider $types = null)
    {
    }

    /**
     * File name without folder and extension in lower case, as {@see self::references()} finds it; null if the name has
     * characters that cannot be found reliably in texts. Such media count as used.
     */
    public static function stem(string $path): ?string
    {
        return preg_match('~(?:^|/)([A-Za-z0-9_-]+)\.[A-Za-z0-9]{1,10}$~D', $path, $match) === 1 ? strtolower($match[1]) : null;
    }

    /**
     * File names (as {@see self::stem()}) and ids of media a text may refer to.
     *
     * @throws RuntimeException if a text cannot be searched: a use must not be missed without a word
     *
     * @return array{stems: list<string>, ids: list<int>}
     */
    public static function references(string $content): array
    {
        $texts = [$content];
        // "media%2Fimage%2Ffoo.jpg", "media&#x2F;image&#x2F;foo.jpg"
        if (str_contains($content, '%')) {
            $texts[] = rawurldecode($content);
        }
        if (str_contains($content, '&')) {
            $texts[] = html_entity_decode($content, \ENT_QUOTES | \ENT_HTML5);
        }

        $stems = [];
        $ids = [];
        foreach ($texts as $text) {
            foreach (self::matches('~([A-Za-z0-9_-]+)(?:@2x)?\.[A-Za-z0-9]{1,10}(?![A-Za-z0-9])~', $text) as $name) {
                $name = strtolower($name);
                $stems[$name] = true;
                // Thumbnail "foo_200x200.jpg" of "foo.jpg"
                $original = (string) preg_replace('/_\d{1,5}x\d{1,5}$/D', '', $name);
                $stems[$original] = true;
            }
            // JSON "mediaId":5 and "media":{"id":5}, serialized mediaId";i:5; and mediaId";s:1:"5";, lists "5|7", [5,7]
            $numbers = self::matches('~media(?:_?ids?)?[\\\\"\'\s]*(?:=>|[:;=])\s*(?:\{[\\\\"\'\s]*id[\\\\"\'\s]*:\s*)?(?:s:\d+:|i:)?[\[|"\'\\\\\s]*(\d+(?:[|,"\'\\\\\s]+\d+)*)~i', $text);
            // Serialized lists: also their positions, that is harmless
            $lists = self::matches('~media(?:_?ids?)?[\\\\"\'\s]*;\s*a:\d+:\{([^}]*)\}~i', $text);
            foreach (array_merge($numbers, $lists) as $list) {
                preg_match_all('/\d+/', $list, $values);
                foreach ($values[0] as $value) {
                    $ids[$value] = true;
                }
            }
        }

        return ['stems' => array_map(strval(...), array_keys($stems)), 'ids' => self::ids(array_keys($ids))];
    }

    /**
     * Tables to search, sorted by name. Reads the structure of the database again.
     *
     * @return list<string>
     */
    public function tables(): array
    {
        $this->tables = null;
        $this->translationKeys = null;

        return array_keys($this->structure());
    }

    /**
     * Searches one part of a table.
     *
     * @param list<MediaPosition> $positions positions of the core and of plugins
     * @param int|null            $after     "next" of the previous part
     *
     * @return array{stems: list<string>, ids: list<int>, next: int|null} "next" null: the table is finished
     */
    public function scan(string $table, array $positions, ?int $after = null): array
    {
        $structure = $this->structure()[$table] ?? null;
        if ($structure === null) {
            // Deleted meanwhile
            return ['stems' => [], 'ids' => [], 'next' => null];
        }
        $stems = [];
        $ids = [];
        if ($after === null) {
            $ids = $this->idsOfColumns($table, $structure, $positions);
            if ($table === 's_articles_img') {
                // Images without the id of their medium: only the name of the file
                $stems = array_map(static fn (mixed $name): string => strtolower((string) $name), $this->connection->fetchFirstColumn('SELECT DISTINCT img FROM s_articles_img WHERE media_id IS NULL'));
            }
        }
        [$texts, $next] = $this->texts($table, $structure, $after);
        $foundStems = array_fill_keys($stems, true);
        $foundIds = array_fill_keys($ids, true);
        foreach ($texts as $text) {
            $references = self::references($text);
            foreach ($references['stems'] as $stem) {
                $foundStems[$stem] = true;
            }
            foreach ($references['ids'] as $id) {
                $foundIds[$id] = true;
            }
            if ($table === 's_core_translations') {
                foreach (self::translated($text, $this->translationKeys()) as $id) {
                    $foundIds[$id] = true;
                }
            }
        }

        return ['stems' => array_map(strval(...), array_keys($foundStems)), 'ids' => self::ids(array_keys($foundIds)), 'next' => $next];
    }

    /**
     * Numbers in the given fields of a serialized translation.
     *
     * @param list<string> $keys
     *
     * @return list<int>
     */
    public static function translated(string $data, array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $names = implode('|', array_map(static fn (string $key): string => preg_quote($key, '~'), $keys));
        preg_match_all('~"(?:__attribute_)?(?:' . $names . ')";(?:s:\d+:"([\d|,\s]*)"|i:(\d+))~i', $data, $matches);
        $ids = [];
        foreach (array_merge($matches[1], $matches[2]) as $list) {
            preg_match_all('/\d+/', $list, $values);
            $ids = array_merge($ids, $values[0]);
        }

        return self::ids(array_values(array_unique($ids)));
    }

    /**
     * First group of every match.
     *
     * @return list<string>
     */
    private static function matches(string $pattern, string $text): array
    {
        if (preg_match_all($pattern, $text, $matches) === false) {
            throw new RuntimeException('A text could not be searched for media: ' . preg_last_error_msg());
        }

        return $matches[1];
    }

    /**
     * Texts of a part of a table that may contain media. Tables with a numeric primary key are read in parts.
     *
     * @param array{key: string|null, texts: list<string>, ids: list<string>, lists: list<string>} $structure
     *
     * @return array{0: iterable<string>, 1: int|null}
     */
    private function texts(string $table, array $structure, ?int $after): array
    {
        $conditions = [];
        foreach ($structure['texts'] as $column) {
            $name = $this->connection->quoteSingleIdentifier($column);
            // Both ways of writing: JSON and binary columns compare case-sensitive ("backgroundMediaId")
            $conditions[] = $name . " LIKE '%media%' OR " . $name . " LIKE '%Media%'";
        }
        if ($table === 's_core_translations') {
            foreach ($this->translationKeys() as $key) {
                $conditions[] = 'objectdata LIKE ' . $this->connection->quote('%' . addcslashes($key, '%_\\') . '"%');
            }
        }
        if ($conditions === []) {
            return [[], null];
        }
        $columns = array_map($this->connection->quoteSingleIdentifier(...), $structure['texts']);
        $from = ' FROM ' . $this->connection->quoteSingleIdentifier($table) . ' WHERE (' . implode(' OR ', $conditions) . ')';
        if ($structure['key'] === null) {
            return [$this->values($this->connection->iterateNumeric('SELECT ' . implode(', ', $columns) . $from)), null];
        }

        $key = $this->connection->quoteSingleIdentifier($structure['key']);
        $rows = $this->connection->fetchAllNumeric(
            'SELECT ' . $key . ', ' . implode(', ', $columns) . $from . ($after !== null ? ' AND ' . $key . ' > ' . $after : '') . ' ORDER BY ' . $key . ' LIMIT ' . self::ROWS
        );
        $next = \count($rows) === self::ROWS ? (int) $rows[self::ROWS - 1][0] : null;

        return [$this->values(array_map(static fn (array $row): array => \array_slice($row, 1), $rows)), $next];
    }

    /**
     * @param iterable<array<int, mixed>> $rows
     *
     * @return iterable<string>
     */
    private function values(iterable $rows): iterable
    {
        foreach ($rows as $row) {
            foreach ($row as $value) {
                if (\is_string($value) && $value !== '') {
                    yield $value;
                }
            }
        }
    }

    /**
     * @param array{key: string|null, texts: list<string>, ids: list<string>, lists: list<string>} $structure
     * @param list<MediaPosition>                                                                  $positions
     *
     * @return list<int>
     */
    private function idsOfColumns(string $table, array $structure, array $positions): array
    {
        $name = $this->connection->quoteSingleIdentifier($table);
        $ids = [];
        foreach ($structure['ids'] as $column) {
            $column = $this->connection->quoteSingleIdentifier($column);
            $ids = array_merge($ids, $this->connection->fetchFirstColumn('SELECT DISTINCT ' . $column . ' FROM ' . $name . ' WHERE ' . $column . ' > 0'));
        }
        if (isset(self::FIELD_VALUES[$table])) {
            foreach ($this->connection->fetchFirstColumn(self::FIELD_VALUES[$table]) as $value) {
                // Paths are found as texts
                if (!str_contains((string) $value, '/')) {
                    preg_match_all('/\d+/', (string) $value, $values);
                    $ids = array_merge($ids, $values[0]);
                }
            }
        }
        $lists = $structure['lists'];
        foreach ($positions as $position) {
            if ((string) $position->getSourceTable() !== $table) {
                continue;
            }
            if ($position->getParseType() === MediaPosition::PARSE_PIPES) {
                $lists[] = (string) $position->getSourceColumn();
            } elseif ($position->getParseType() === MediaPosition::PARSE_PLAIN) {
                $column = $this->connection->quoteSingleIdentifier((string) $position->getSourceColumn());
                $target = $this->connection->quoteSingleIdentifier((string) $position->getMediaColumn());
                $ids = array_merge($ids, $this->connection->fetchFirstColumn('SELECT DISTINCT m.id FROM s_media m INNER JOIN ' . $name . ' t ON t.' . $column . ' = m.' . $target));
            }
        }
        foreach (array_unique($lists) as $column) {
            $column = $this->connection->quoteSingleIdentifier($column);
            foreach ($this->connection->fetchFirstColumn('SELECT DISTINCT ' . $column . ' FROM ' . $name . ' WHERE ' . $column . " REGEXP '[0-9]' AND " . $column . " NOT REGEXP '[A-Za-z]'") as $list) {
                preg_match_all('/\d+/', (string) $list, $values);
                $ids = array_merge($ids, $values[0]);
            }
        }

        return self::ids(array_unique($ids));
    }

    /**
     * @return array<string, array{key: string|null, texts: list<string>, ids: list<string>, lists: list<string>}>
     */
    private function structure(): array
    {
        if ($this->tables !== null) {
            return $this->tables;
        }
        $columns = $this->connection->fetchAllNumeric(
            "SELECT c.TABLE_NAME, c.COLUMN_NAME, LOWER(c.DATA_TYPE), c.COLUMN_KEY
             FROM information_schema.COLUMNS c
             INNER JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
             WHERE c.TABLE_SCHEMA = DATABASE()
             ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION"
        );
        $references = [];
        foreach ($this->connection->fetchAllNumeric(
            "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 's_media'"
        ) as [$table, $column]) {
            $references[$table . '.' . $column] = true;
        }

        $contentTypes = $this->contentTypes();
        $tables = [];
        $keys = [];
        foreach ($columns as [$table, $column, $type, $columnKey]) {
            if (preg_match(self::EXCLUDED, (string) $table) === 1) {
                continue;
            }
            $tables[$table] ??= ['key' => null, 'texts' => [], 'ids' => [], 'lists' => []];
            $content = str_starts_with(strtolower((string) $table), 's_custom_') ? ($contentTypes[strtolower((string) $table)] ?? []) : null;
            $selectsMedia = $content !== null && ($content === [] ? strtolower((string) $column) !== 'id' : isset($content[strtolower((string) $column)]));
            $integer = \in_array($type, self::INTEGER_TYPES, true);
            if ($columnKey === 'PRI') {
                $keys[$table][] = $integer ? (string) $column : null;
            }
            if (\in_array($type, self::TEXT_TYPES, true)) {
                $tables[$table]['texts'][] = (string) $column;
                if ($selectsMedia || preg_match('/media(?:_?ids?)?$/i', (string) $column) === 1) {
                    $tables[$table]['lists'][] = (string) $column;
                }
            } elseif ($integer && !($table === 's_media_attributes' && strcasecmp((string) $column, 'mediaID') === 0)
                && ($selectsMedia || isset($references[$table . '.' . $column]) || preg_match('/media(?:_?id)?$/i', (string) $column) === 1)) {
                $tables[$table]['ids'][] = (string) $column;
            }
        }
        ksort($tables, \SORT_STRING);
        foreach ($keys as $table => $names) {
            if (\count($names) === 1 && isset($tables[$table])) {
                $tables[$table]['key'] = $names[0];
            }
        }

        return $this->tables = array_filter($tables, static fn (array $table): bool => $table['texts'] !== [] || $table['ids'] !== []);
    }

    /**
     * Columns of the known content types by table, true for those that select media; all names in lower case.
     *
     * @return array<string, array<string, true>>
     */
    private function contentTypes(): array
    {
        $tables = [];
        foreach ($this->types?->getTypes() ?? [] as $type) {
            // The entry without a column: the table of a type without media fields is not taken for an unknown one
            $columns = [' ' => true];
            foreach ($type->getFields() as $field) {
                if (self::selectsMedia($field)) {
                    $columns[strtolower($field->getName())] = true;
                }
            }
            $tables[strtolower($type->getTableName())] = $columns;
        }

        return $tables;
    }

    /**
     * A kind of field that a plugin added may select media as well.
     */
    private static function selectsMedia(Field $field): bool
    {
        $type = $field->getType();

        return $type instanceof MediaField || $type instanceof MediaGrid || !ClassOrigin::isIn($type, 'Shopware\Bundle\ContentTypeBundle\Field');
    }

    /**
     * Fields that hold media in translations: free text fields, fields of content types and of shopping world elements
     * that select media, and the image of categories.
     *
     * @return list<string>
     */
    private function translationKeys(): array
    {
        if ($this->translationKeys === null) {
            $keys = ['imagePath'];
            foreach ($this->connection->fetchFirstColumn('SELECT DISTINCT column_name FROM s_attribute_configuration WHERE entity = ?', [Media::class]) as $column) {
                $keys[] = (string) $column;
            }
            foreach ($this->connection->fetchFirstColumn("SELECT DISTINCT name FROM s_library_component_field WHERE x_type LIKE '%media%'") as $name) {
                $keys[] = (string) $name;
            }
            foreach ($this->types?->getTypes() ?? [] as $type) {
                foreach ($type->getFields() as $field) {
                    if (self::selectsMedia($field)) {
                        $keys[] = $field->getName();
                    }
                }
            }
            $this->translationKeys = array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));
        }

        return $this->translationKeys;
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<int>
     */
    private static function ids(array $values): array
    {
        // Larger numbers are no ids
        $values = array_filter($values, static fn (mixed $value): bool => \strlen((string) $value) <= 10);

        return array_values(array_filter(array_map('intval', $values), static fn (int $id): bool => $id > 0));
    }
}
