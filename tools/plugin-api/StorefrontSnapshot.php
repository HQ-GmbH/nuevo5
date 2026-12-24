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

namespace Nuevo5\Tools\PluginApi;

use RuntimeException;

/**
 * Describes the native events of the storefront (docs/handbuch/storefront-ereignisse.md): names, fields of "detail" and
 * the values that stand in the scripts of the theme. The scripts are only read. A field not every place sends has a "?".
 */
final class StorefrontSnapshot
{
    /**
     * @param array<string, string> $scripts name => source
     *
     * @return array{events: array<string, array<string, list<string>|string>>}
     */
    public static function describe(array $scripts): array
    {
        $prefix = '';
        $areas = [];
        $sent = [];
        foreach ($scripts as $script => $source) {
            $isHelper = preg_match("/new window\\.CustomEvent\\('([^']*)' \\+ name, \\{ detail: detail \\}\\)/", $source, $match) === 1;
            $prefix = $isHelper ? $match[1] : $prefix;
            $object = $isHelper ? 'this' : 'window\.nuevo5Events';

            preg_match_all('/' . $object . '\\.dispatch\\(([^,(){}]+), \\{([^{}]*)\\}\\);/', $source, $calls, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
            preg_match_all("/window\\.nuevo5Events\\.(?:before|after)Replace\\([^;]*, '([\\w-]+)'\\);/", $source, $replacements);
            if (\count($calls) + \count($replacements[0]) !== preg_match_all('/' . $object . '\.dispatch\(|window\.nuevo5Events\.(?:before|after)Replace\(/', $source)) {
                throw new RuntimeException(sprintf('%s sends an event in a way the snapshot cannot read. Write name and fields into the call: window.nuevo5Events.dispatch(\'name\', { field: value });', $script));
            }
            array_push($areas, ...$replacements[1]);
            foreach ($calls as $call) {
                $fields = [];
                foreach (preg_split('/,\s*(?=\w+:)/', trim($call[2][0])) ?: [] as $field) {
                    [$name, $value] = array_map(trim(...), explode(':', $field, 2)) + [1 => ''];
                    $fields[$name] = preg_match("/^'([^']*)'$/D", $value, $match) === 1 ? [$match[1]] : [];
                }
                foreach (self::names($call[1][0], substr($source, 0, $call[0][1]), $script) as $name) {
                    $sent[$name][] = $fields;
                }
            }
        }
        if ($prefix === '' || $sent === []) {
            throw new RuntimeException('The events of the storefront are not found in the scripts of the theme.');
        }

        $events = [];
        foreach ($sent as $name => $calls) {
            $fields = [];
            foreach (array_keys(array_merge(...$calls)) as $field) {
                $values = array_merge(...array_column($calls, $field));
                if ($field === 'area') {
                    $values = $areas;
                }
                sort($values);
                $always = \count(array_column($calls, $field)) === \count($calls);
                $fields[$field . ($always ? '' : '?')] = $values === [] ? 'any' : array_values(array_unique($values));
            }
            ksort($fields);
            $events[$prefix . $name] = $fields;
        }
        ksort($events);

        return ['events' => $events];
    }

    /**
     * Names an event is sent with: 'name', or variable + '-suffix' inside of $.each(['a', 'b'], function (index, variable).
     *
     * @return list<string>
     */
    private static function names(string $expression, string $before, string $script): array
    {
        if (preg_match("/^'([\\w-]+)'$/D", trim($expression), $match) === 1) {
            return [$match[1]];
        }
        if (preg_match("/^(\\w+) \\+ '([\\w-]+)'$/D", trim($expression), $match) === 1
            && preg_match_all('/\$\.each\(\[([^\]]*)\], function \(\w+, ' . $match[1] . '\)/', $before, $loops) > 0
            && preg_match_all("/'([\\w-]+)'/", (string) end($loops[1]), $values) > 0) {
            return array_map(static fn (string $value): string => $value . $match[2], $values[1]);
        }
        throw new RuntimeException(sprintf('%s: the name of the event "%s" cannot be read. Write it into the call.', $script, trim($expression)));
    }
}
