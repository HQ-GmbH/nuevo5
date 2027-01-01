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

namespace Nuevo5\DemoData;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\UsageCheck;

/**
 * Decides what removing the demo data deletes. The question before the removal, the removal itself and its result all ask
 * here, so they cannot say different things.
 *
 * Deleted is a record that install() has noted, whose fingerprint is unchanged and to which nothing refers that stays.
 * Everything else stays as it is. Only ordered articles are deactivated, unless something that stays uses them.
 *
 * @phpstan-import-type Row from DemoDataStructure
 * @phpstan-import-type Reference from DemoDataReferences
 *
 * @phpstan-type Reason array{type: string, label: string|null}
 * @phpstan-type Decision array{table: string, type: string, id: int, name: string, action: 'delete'|'deactivate'|'keep', reasons: list<Reason>, rows: list<Row>}
 */
class DemoDataRemoval
{
    public const DELETE = 'delete';
    public const DEACTIVATE = 'deactivate';
    public const KEEP = 'keep';

    /**
     * Reasons besides the types of using records
     */
    public const CHANGED = 'changed';
    public const ORDERED = 'order';

    /**
     * Assignments between articles. In an unchanged article they are only as delivered: one that stays must not hold all
     * the articles install() has assigned to it.
     */
    private const DELIVERED = ['s_articles_similar.relatedarticle', 's_articles_relationships.relatedarticle'];

    /**
     * Both stay or both go: a set with its property and values, a group with its options, an article with its variants set
     * and with its entry as a premium. true: they are one thing for the operator and stay for the same reasons
     */
    private const TOGETHER = [
        's_filter_values.optionID' => true,
        's_article_configurator_options.group_id' => true,
        's_articles.configurator_set_id' => true,
        's_addon_premiums.ordernumber' => false,
        's_addon_premiums.ordernumber_export' => false,
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly DemoDataStructure $structure,
        private readonly DemoDataRecords $records,
        private readonly DemoDataReferences $references,
        private readonly UsageCheck $usages,
    ) {
    }

    /**
     * @return list<Decision> about every noted record that is still there
     */
    public function decisions(): array
    {
        $rows = [];
        $changed = [];
        $missing = [];
        foreach ($this->records->notes() as $table => $notes) {
            $rows[$table] = $this->structure->rows($table, array_keys($notes));
            $fingerprints = $this->records->fingerprints($table, $rows[$table]);
            foreach ($notes as $id => $fingerprint) {
                if (!isset($fingerprints[$id])) {
                    $missing[$table . ':' . $id] = true;
                } elseif ($fingerprints[$id] !== $fingerprint) {
                    $changed[$table . ':' . $id] = true;
                }
            }
        }
        $records = [];
        foreach ($rows as $table => $found) {
            foreach ($found as $row) {
                foreach ($row['owners'] as $id) {
                    $records[$table . ':' . $id][] = $row;
                }
            }
        }

        $ordered = $this->ordered($rows[DemoDataStructure::ARTICLE] ?? [], $changed);
        $changed += $this->header($rows, $changed + $missing);
        $references = [...$this->references->find($rows), ...$this->fromPlugins($rows)];
        // First as if nothing was ordered: what has a reason then is in use and stays as it is
        $ordered = array_diff_key($ordered, $ordered === [] ? [] : self::spread($records, $references, $changed, []));
        $reasons = self::spread($records, $references, $changed, $ordered);

        $decisions = [];
        foreach (array_keys(DemoDataStructure::TYPES) as $table) {
            foreach ($records as $record => $found) {
                if (!str_starts_with($record, $table . ':')) {
                    continue;
                }
                $decisions[] = [
                    'table' => $table,
                    'type' => DemoDataStructure::TYPES[$table],
                    'id' => (int) substr($record, \strlen($table) + 1),
                    'name' => self::name($table, $found),
                    'action' => isset($ordered[$record]) ? self::DEACTIVATE : (isset($reasons[$record]) ? self::KEEP : self::DELETE),
                    'reasons' => array_values($reasons[$record] ?? []),
                    'rows' => $found,
                ];
            }
        }

        return $decisions;
    }

    /**
     * What stays, without the parts of records that are named anyway.
     *
     * @param list<Decision> $decisions
     *
     * @return list<array{type: string, name: string, action: string, reasons: list<Reason>}>
     */
    public static function kept(array $decisions): array
    {
        $types = [];
        $kept = [];
        foreach ($decisions as $decision) {
            if ($decision['action'] !== self::DELETE) {
                $types[$decision['table']] = true;
            }
        }
        $header = false;
        foreach ($decisions as $decision) {
            $table = $decision['table'];
            if ($decision['action'] === self::DELETE || (self::whole($table) !== $table && isset($types[self::whole($table)]))) {
                continue;
            }
            if (\in_array($table, [DemoDataStructure::THEME_VALUE, DemoDataStructure::SNIPPET], true)) {
                // All values of the header stay together
                if ($header) {
                    continue;
                }
                $header = true;
            }
            $kept[] = ['type' => $decision['type'], 'name' => $decision['name'], 'action' => $decision['action'], 'reasons' => $decision['reasons']];
        }

        return $kept;
    }

    /**
     * @return string table of the record that the operator knows
     */
    private static function whole(string $table): string
    {
        return match ($table) {
            DemoDataStructure::PROPERTY, DemoDataStructure::PROPERTY_VALUE => DemoDataStructure::PROPERTY_SET,
            DemoDataStructure::CONFIGURATOR_OPTION => DemoDataStructure::CONFIGURATOR_GROUP,
            DemoDataStructure::CONFIGURATOR_SET, DemoDataStructure::PREMIUM => DemoDataStructure::ARTICLE,
            default => $table,
        };
    }

    /**
     * What stays keeps what it refers to.
     *
     * @param array<string, list<Row>> $records
     * @param list<Reference>          $references
     * @param array<string, true>      $changed
     * @param array<string, true>      $ordered    only those to deactivate
     *
     * @return array<string, array<string, Reason>> by record; the others can go
     */
    private static function spread(array $records, array $references, array $changed, array $ordered): array
    {
        $reasons = [];
        foreach (array_keys($changed) as $record) {
            $reasons[$record][self::CHANGED] = ['type' => self::CHANGED, 'label' => null];
        }
        foreach (array_keys($ordered) as $record) {
            $reasons[$record][self::ORDERED] = ['type' => self::ORDERED, 'label' => null];
        }

        // User => used => whether they are one thing
        $uses = [];
        foreach ($references as $reference) {
            $name = $reference['table'] . '.' . $reference['column'];
            if ($reference['from'] === []) {
                $type = $reference['label'] !== null && $reference['column'] !== '' ? 'free-text-field' : DemoDataReferences::type($reference['table']);
                $reason = ['type' => $type ?? $reference['table'], 'label' => $reference['label']];
                if (!isset($ordered[$reference['to']]) && !isset($changed[$reference['to']])) {
                    $reasons[$reference['to']][implode('|', $reason)] = $reason;
                }
            }
            foreach ($reference['from'] as $from) {
                $leavesAnyway = (\in_array($name, self::DELIVERED, true) && !isset($changed[$from]))
                    // An ordered article stays out of sight, without the categories and no longer as a premium
                    || (isset($ordered[$from]) && str_starts_with($reference['to'], DemoDataStructure::CATEGORY . ':'))
                    || (isset($ordered[$reference['to']]) && str_starts_with($from, DemoDataStructure::PREMIUM . ':'));
                if (!$leavesAnyway) {
                    $one = self::TOGETHER[$name] ?? false;
                    $uses[$from][$reference['to']] = $one || ($uses[$from][$reference['to']] ?? false);
                    if (isset(self::TOGETHER[$name])) {
                        $uses[$reference['to']][$from] = $one || ($uses[$reference['to']][$from] ?? false);
                    }
                }
            }
        }
        // A property in a set is a row of both
        foreach ($records as $record => $rows) {
            foreach ($rows as $row) {
                if ($row['table'] === 's_filter_relations' && str_starts_with($record, DemoDataStructure::PROPERTY_SET . ':')) {
                    $property = DemoDataStructure::PROPERTY . ':' . $row['values']['optionID'];
                    if (isset($records[$property])) {
                        $uses[$record][$property] = $uses[$property][$record] = true;
                    }
                }
            }
        }

        $open = array_keys($reasons);
        while ($open !== []) {
            $user = array_pop($open);
            foreach ($uses[$user] ?? [] as $used => $one) {
                if (isset($changed[$used]) || isset($ordered[$used]) || !isset($records[$used])) {
                    continue;
                }
                $type = DemoDataStructure::TYPES[self::whole(explode(':', $user)[0])];
                $known = $reasons[$used] ?? [];
                $reasons[$used] = $known + ($one ? $reasons[$user] : [$type . '|' => ['type' => $type, 'label' => null]]);
                if (\count($reasons[$used]) > \count($known)) {
                    $open[] = $used;
                }
            }
        }

        return $reasons;
    }

    /**
     * Unchanged articles that were ordered. Cancelled orders (status -1) are baskets that never became an order.
     *
     * @param list<Row>           $rows
     * @param array<string, true> $changed
     *
     * @return array<string, true>
     */
    private function ordered(array $rows, array $changed): array
    {
        $numbers = [];
        foreach ($rows as $row) {
            if ($row['table'] === DemoDataStructure::VARIANT) {
                $numbers[mb_strtolower((string) $row['values']['ordernumber'])] = $row['owners'][0];
            }
        }
        $ordered = [];
        $join = ' FROM s_order_details d INNER JOIN s_order o ON o.id = d.orderID AND o.status <> -1 WHERE ';
        $ids = $numbers === [] ? [] : [
            ...$this->connection->fetchFirstColumn('SELECT DISTINCT d.articleID' . $join . 'd.modus IN (0, 1) AND d.articleID IN (?)', [array_values(array_unique($numbers))], [ArrayParameterType::INTEGER]),
            ...array_map(
                static fn (mixed $number): int => $numbers[mb_strtolower((string) $number)] ?? 0,
                $this->connection->fetchFirstColumn('SELECT DISTINCT d.articleordernumber' . $join . 'd.articleordernumber IN (?)', [array_map(strval(...), array_keys($numbers))], [ArrayParameterType::STRING])
            ),
        ];
        foreach ($ids as $id) {
            $record = DemoDataStructure::ARTICLE . ':' . $id;
            if ((int) $id > 0 && !isset($changed[$record])) {
                $ordered[$record] = true;
            }
        }

        return $ordered;
    }

    /**
     * Plugins can say that they need a record, also if nothing in the database shows it.
     *
     * @param array<string, list<Row>> $rows
     *
     * @return list<Reference>
     */
    private function fromPlugins(array $rows): array
    {
        $found = [];
        foreach ($rows as $table => $records) {
            $ids = [];
            foreach ($records as $row) {
                if ($row['alias'] === $table) {
                    $ids[] = $row['owners'][0];
                }
            }
            foreach ($ids === [] ? [] : $this->usages->fromPlugins(DemoDataStructure::TYPES[$table], $ids) as $id => $usages) {
                foreach ($usages as $usage) {
                    $found[] = ['from' => [], 'to' => $table . ':' . $id, 'table' => $usage->type, 'column' => '', 'label' => $usage->label];
                }
            }
        }

        return $found;
    }

    /**
     * The header of the theme is one thing: if the operator has changed one of its values or has added one in this shop or
     * one of its language shops, or a text block in any shop, all of them stay. Otherwise his text would be there, but the
     * header switched off.
     *
     * @param array<string, list<Row>> $rows
     * @param array<string, true>      $changed also records that are gone
     *
     * @return array<string, true> records that count as changed
     */
    private function header(array $rows, array $changed): array
    {
        $values = $rows[DemoDataStructure::THEME_VALUE] ?? [];
        $records = [
            ...array_map(static fn (array $row): string => DemoDataStructure::THEME_VALUE . ':' . $row['owners'][0], $values),
            ...array_map(static fn (array $row): string => DemoDataStructure::SNIPPET . ':' . $row['owners'][0], $rows[DemoDataStructure::SNIPPET] ?? []),
        ];
        if ($records === []) {
            return [];
        }
        foreach (array_keys($changed) as $record) {
            if (str_starts_with($record, DemoDataStructure::THEME_VALUE . ':') || str_starts_with($record, DemoDataStructure::SNIPPET . ':')) {
                return array_fill_keys($records, true);
            }
        }
        $shops = array_values(array_unique(array_map(static fn (array $row): int => (int) $row['values']['shop_id'], $values)));
        $own = $this->connection->fetchOne(
            'SELECT 1 FROM s_core_templates_config_values v INNER JOIN s_core_templates_config_elements e ON e.id = v.element_id AND e.name LIKE ?
             INNER JOIN s_core_shops s ON s.id = v.shop_id AND (s.id IN (?) OR s.main_id IN (?)) WHERE v.id NOT IN (?) LIMIT 1',
            [DemoTheme::CONFIG_PREFIX . '%', $shops ?: [0], $shops ?: [0], array_map(static fn (array $row): int => $row['owners'][0], $values) ?: [0]],
            [1 => ArrayParameterType::INTEGER, 2 => ArrayParameterType::INTEGER, 3 => ArrayParameterType::INTEGER]
        );

        // The shop itself writes the text blocks empty and the label of the list as delivered
        $own = $own !== false ? $own : $this->connection->fetchOne(
            "SELECT 1 FROM s_core_snippets WHERE `namespace` = ? AND (dirty = 1 OR (`value` <> '' AND `name` <> ?)) AND id NOT IN (?) LIMIT 1",
            [DemoTheme::SNIPPET_NAMESPACE, DemoTheme::SNIPPET_LABEL, array_map(static fn (array $row): int => $row['owners'][0], $rows[DemoDataStructure::SNIPPET] ?? []) ?: [0]],
            [2 => ArrayParameterType::INTEGER]
        );

        return $own !== false ? array_fill_keys($records, true) : [];
    }

    /**
     * @param list<Row> $rows
     */
    private static function name(string $table, array $rows): string
    {
        $values = $rows[0]['values'];
        $number = '';
        foreach ($rows as $row) {
            if ($table === DemoDataStructure::ARTICLE && $row['table'] === DemoDataStructure::VARIANT && $row['values']['id'] === $values['main_detail_id']) {
                $number = $row['values']['ordernumber'] . ' ';
            }
        }

        return $number . match ($table) {
            DemoDataStructure::BLOG_POST => $values['title'],
            DemoDataStructure::CATEGORY => $values['description'],
            DemoDataStructure::PROPERTY_VALUE => $values['value'],
            DemoDataStructure::PREMIUM => $values['ordernumber'],
            DemoDataStructure::THEME_VALUE, DemoDataStructure::SNIPPET => DemoTheme::TEMPLATE,
            default => $values['name'],
        };
    }
}
