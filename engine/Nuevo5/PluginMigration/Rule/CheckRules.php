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

namespace Nuevo5\PluginMigration\Rule;

/**
 * The part of the rules that the migration check (tools/umstiegs-check/nuevo5-umstiegs-check.php) can apply in a single
 * file, on the PHP version of the old shop and without a parser: names of classes, functions and constants, templates
 * and XML files. Rules that need the types of variables or the classes of nuevo5 are left to the plugin migration tool.
 * build/umstiegs-check/generate.php writes them into the check, a unit test keeps both in step.
 */
final class CheckRules
{
    /**
     * Matcher types and the keys of them that the check understands. A matcher with any other key is left out: applied
     * without it, it would report too much.
     */
    public const SUPPORTED = [
        'class_reference' => ['classes', 'prefixes', 'contexts'],
        'class_declaration' => ['prefixes'],
        'class_constant' => ['classes', 'constants'],
        'constant' => ['names'],
        'function_call' => ['functions', 'prefixes', 'minArgs', 'maxArgs'],
        'new' => ['classes', 'minArgs', 'maxArgs'],
        'static_call' => ['classes', 'methods', 'minArgs', 'maxArgs'],
        'method_call' => ['methods', 'receiver', 'unknownReceiver', 'minArgs', 'maxArgs'],
        'string_literal' => ['pattern'],
        'class_property' => ['parents', 'properties', 'static'],
        'class_method' => ['parents', 'methods', 'missingReturnType', 'firstParamType'],
        'return_type' => ['parents', 'methods', 'safe'],
        'template' => ['pattern'],
        'xml' => ['root', 'xpath', 'ids'],
    ];

    /**
     * Classes of the shop that plugins name instead of the class of the library. The check knows no inheritance.
     */
    private const CORE_CHILDREN = [
        'Symfony\Component\Console\Command\Command' => ['Shopware\Commands\ShopwareCommand'],
        'Doctrine\ORM\EntityManagerInterface' => ['Doctrine\ORM\EntityManager', 'Shopware\Components\Model\ModelManager'],
    ];

    private function __construct()
    {
    }

    /**
     * @return list<array{id: string, title: string, outcome: string, hint: string, match: list<array<string, mixed>>}>
     */
    public static function export(RuleSet $rules): array
    {
        $export = [];
        foreach ($rules->all() as $rule) {
            if ($rule->outcome() === Outcome::WORKS) {
                continue;
            }
            $matchers = array_values(array_filter(array_map(self::matcher(...), $rule->matchers)));
            if ($matchers === []) {
                continue;
            }
            $export[] = [
                'id' => $rule->id,
                'title' => $rule->title,
                'outcome' => $rule->outcome()->value,
                'hint' => $rule->hint,
                'match' => $matchers,
            ];
        }

        return $export;
    }

    /**
     * Classes of the services in the container that a matcher asks for.
     *
     * @param list<array{match: list<array<string, mixed>>, ...}> $export
     *
     * @return array<string, string>
     */
    public static function services(array $export): array
    {
        $classes = [];
        foreach ($export as $rule) {
            foreach ($rule['match'] as $matcher) {
                $classes = [...$classes, ...(array) ($matcher['receiver'] ?? [])];
            }
        }

        return array_intersect((require __DIR__ . '/../Resources/types.php')['services'], $classes);
    }

    /**
     * @param array<string, mixed> $matcher
     *
     * @return array<string, mixed>|null
     */
    private static function matcher(array $matcher): ?array
    {
        $type = (string) $matcher['type'];
        if (!isset(self::SUPPORTED[$type]) || array_diff(array_keys($matcher), ['type', ...self::SUPPORTED[$type]]) !== []) {
            return null;
        }
        if ($type === 'return_type') {
            // Whether the tool can add the type takes a closer look than the check has. It reports the method once, by
            // the rule for the methods the tool adapts, not by a second one that says "blocked".
            if (!isset($matcher['parents']) || ($matcher['safe'] ?? true) === false) {
                return null;
            }
            unset($matcher['safe']);
        }
        foreach (['parents', 'receiver'] as $key) {
            foreach ((array) ($matcher[$key] ?? []) as $parent) {
                $matcher[$key] = [...$matcher[$key], ...(self::CORE_CHILDREN[$parent] ?? [])];
            }
        }

        return $matcher;
    }
}
