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

namespace Nuevo5\AdminApi\ContentType;

/**
 * Names content types and their fields must not have.
 *
 * The name of a field becomes a column. Reserved words work there as long as every query quotes them; one that does
 * not, e.g. of a plugin or an export, stops the page with an error. The list covers MySQL 8.0 and 8.4 and MariaDB,
 * because a shop can move from one to the other.
 */
final class ReservedNames
{
    /**
     * Columns every table has, and "search", which the storage of the entries understands as the full text search
     */
    public const COLUMNS = ['id', 'created_at', 'updated_at', 'search'];

    /**
     * Reserved words of MySQL 8.0, MySQL 8.4 and MariaDB
     */
    public const WORDS = [
        'accessible', 'add', 'admin', 'all', 'alter', 'analyze', 'and', 'array', 'as', 'asc', 'asensitive', 'auto', 'before', 'bernoulli',
        'between', 'bigint', 'binary', 'blob', 'both', 'by', 'call', 'cascade', 'case', 'change', 'char', 'character', 'check', 'collate',
        'column', 'condition', 'constraint', 'continue', 'convert', 'create', 'cross', 'cube', 'cume_dist', 'current_date', 'current_role',
        'current_time', 'current_timestamp', 'current_user', 'cursor', 'database', 'databases', 'day_hour', 'day_microsecond', 'day_minute',
        'day_second', 'dec', 'decimal', 'declare', 'default', 'delayed', 'delete', 'delete_domain_id', 'dense_rank', 'desc', 'describe',
        'deterministic', 'distinct', 'distinctrow', 'div', 'do_domain_ids', 'double', 'drop', 'dual', 'each', 'else', 'elseif', 'empty',
        'enclosed', 'escaped', 'except', 'exists', 'exit', 'explain', 'false', 'fetch', 'first_value', 'float', 'float4', 'float8', 'for',
        'force', 'foreign', 'from', 'fulltext', 'function', 'general', 'generated', 'get', 'grant', 'group', 'grouping', 'groups', 'gtids',
        'having', 'high_priority', 'hour_microsecond', 'hour_minute', 'hour_second', 'if', 'ignore', 'ignore_domain_ids', 'ignore_server_ids',
        'in', 'index', 'infile', 'inner', 'inout', 'insensitive', 'insert', 'int', 'int1', 'int2', 'int3', 'int4', 'int8', 'integer',
        'intersect', 'interval', 'into', 'io_after_gtids', 'io_before_gtids', 'is', 'iterate', 'join', 'json_table', 'key', 'keys', 'kill',
        'lag', 'last_value', 'lateral', 'lead', 'leading', 'leave', 'left', 'like', 'limit', 'linear', 'lines', 'load', 'localtime',
        'localtimestamp', 'lock', 'log', 'long', 'longblob', 'longtext', 'loop', 'low_priority', 'manual', 'master_bind',
        'master_heartbeat_period', 'master_ssl_verify_server_cert', 'match', 'maxvalue', 'mediumblob', 'mediumint', 'mediumtext', 'member',
        'middleint', 'minute_microsecond', 'minute_second', 'mod', 'modifies', 'natural', 'no_write_to_binlog', 'not', 'nth_value', 'ntile',
        'null', 'numeric', 'of', 'offset', 'on', 'optimize', 'optimizer_costs', 'option', 'optionally', 'or', 'order', 'out', 'outer',
        'outfile', 'over', 'page_checksum', 'parallel', 'parse_tree', 'parse_vcol_expr', 'partition', 'percent_rank', 'persist',
        'persist_only', 'position', 'precision', 'primary', 'procedure', 'purge', 'qualify', 'range', 'rank', 'read', 'read_write', 'reads',
        'real', 'recursive', 'ref_system_id', 'references', 'regexp', 'release', 'rename', 'repeat', 'replace', 'require', 'resignal',
        'restrict', 'return', 'returning', 'revoke', 'right', 'rlike', 'row', 'row_number', 'rows', 's3', 'schema', 'schemas',
        'second_microsecond', 'select', 'sensitive', 'separator', 'set', 'show', 'signal', 'slow', 'smallint', 'spatial', 'specific', 'sql',
        'sql_big_result', 'sql_calc_found_rows', 'sql_small_result', 'sqlexception', 'sqlstate', 'sqlwarning', 'ssl', 'starting',
        'stats_auto_recalc', 'stats_persistent', 'stats_sample_pages', 'stored', 'straight_join', 'system', 'table', 'tablesample',
        'terminated', 'then', 'tinyblob', 'tinyint', 'tinytext', 'to', 'trailing', 'trigger', 'true', 'undo', 'union', 'unique', 'unlock',
        'unsigned', 'update', 'usage', 'use', 'using', 'utc_date', 'utc_time', 'utc_timestamp', 'values', 'varbinary', 'varchar',
        'varcharacter', 'varying', 'vector', 'virtual', 'when', 'where', 'while', 'window', 'with', 'write', 'xor', 'year_month', 'zerofill',
    ];

    /**
     * The shop answers for a type "faq" with the controller "CustomFaq" and protects it with the rights "customfaq".
     * These names would give a controller of the shop itself, e.g. "er" the customers, or its rights.
     */
    public const TYPES = [
        'er', 'ers', 'ergroup', 'ergroups', 'erstream', 'erstreams', 'erquickview', 'facet', 'facets', 'sorting', 'sortings', 'content_types',
    ];

    /**
     * For the check in the form.
     *
     * @return list<string>
     */
    public static function fields(): array
    {
        return [...self::COLUMNS, ...self::WORDS];
    }

    public static function isField(string $name): bool
    {
        return \in_array(strtolower($name), self::COLUMNS, true) || \in_array(strtolower($name), self::WORDS, true) || str_starts_with(strtolower($name), 'nuevo5_');
    }

    public static function isType(string $name): bool
    {
        return \in_array(strtolower($name), self::TYPES, true);
    }
}
