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

/**
 * Differences between two snapshots of the plugin interface and whether they can break a plugin. When in doubt the
 * answer is yes: whoever makes the change can state in changes.json why it does no harm.
 *
 * @phpstan-type Change array{symbol: string, kind: 'added'|'removed'|'changed', from: string|null, to: string|null, breaking: bool}
 */
final class ApiChanges
{
    /**
     * Types of index.d.ts whose values come from the backend: more properties do no harm. In all others a new property
     * without "?" is one that existing plugins do not fill.
     */
    private const FROM_BACKEND = ['AdminSdk', 'SdkApi', 'SdkProblem', 'SdkComponents', 'RecordProps', 'CellProps', 'TileProps', 'EmotionFormProps', 'EntityItem', 'MediaItem'];

    /**
     * @param array<array-key, mixed> $before snapshot of php.json
     * @param array<array-key, mixed> $after
     *
     * @return list<Change>
     */
    public static function php(array $before, array $after): array
    {
        $old = self::map($before['classes'] ?? []);
        $new = self::map($after['classes'] ?? []);
        $changes = [];
        foreach ($old + $new as $class => $unused) {
            $class = (string) $class;
            if (!isset($new[$class])) {
                $changes[] = self::change($class, $old[$class], null, true);
            } elseif (!isset($old[$class])) {
                $changes[] = self::change($class, null, $new[$class], false);
            } else {
                array_push($changes, ...self::phpClass($class, self::map($old[$class]), self::map($new[$class])));
            }
        }
        unset($before['classes'], $after['classes']);

        return [...$changes, ...self::tree($before, $after)];
    }

    /**
     * @param array<array-key, mixed> $before snapshot of admin.json, storefront.json or webhooks.json
     * @param array<array-key, mixed> $after
     *
     * @return list<Change>
     */
    public static function tree(array $before, array $after, string $path = ''): array
    {
        $changes = [];
        if (array_is_list($before) && array_is_list($after)) {
            // Order does not matter
            foreach (array_diff(array_map(self::text(...), $before), array_map(self::text(...), $after)) as $text) {
                $changes[] = self::change($path . '.' . $text, $text, null, true);
            }
            // Another type to inherit from can bring properties existing plugins do not fill
            $breaking = preg_match('/\.(?:extends|&)$/D', $path) === 1 && self::isRequiredFromPlugin($path);
            foreach (array_diff(array_map(self::text(...), $after), array_map(self::text(...), $before)) as $text) {
                $changes[] = self::change($path . '.' . $text, null, $text, $breaking);
            }

            return $changes;
        }
        foreach ($before + $after as $key => $unused) {
            $symbol = $path === '' ? (string) $key : $path . '.' . $key;
            $optional = str_ends_with((string) $key, '?') ? substr((string) $key, 0, -1) : $key . '?';
            if (!isset($before[$key]) && isset($before[$optional])) {
                continue; // reported together with the old name
            }
            if (!isset($after[$key]) && isset($after[$optional])) {
                $changes[] = self::change($symbol, $before[$key], $optional . ': ' . self::text($after[$optional]), true);
            } elseif (!isset($after[$key])) {
                $changes[] = self::change($symbol, $before[$key], null, true);
            } elseif (!isset($before[$key])) {
                $changes[] = self::change($symbol, null, $after[$key], self::isRequiredFromPlugin($symbol));
            } elseif (\is_array($before[$key]) && \is_array($after[$key])) {
                array_push($changes, ...self::tree($before[$key], $after[$key], $symbol));
            } elseif ($before[$key] !== $after[$key]) {
                $changes[] = self::change($symbol, $before[$key], $after[$key], true);
            }
        }

        return $changes;
    }

    /**
     * One line per change for the output.
     *
     * @param Change $change
     */
    public static function line(array $change): string
    {
        [$from, $to] = [(string) $change['from'], (string) $change['to']];
        // Long signatures: from shortly before the first difference
        $same = 0;
        while ($change['kind'] === 'changed' && isset($from[$same], $to[$same]) && $from[$same] === $to[$same]) {
            ++$same;
        }
        $start = $same > 100 ? $same - 60 : 0;
        $short = static fn (string $text): string => ($start > 0 ? '… ' : '') . mb_strcut($text, $start, 200) . (\strlen($text) > $start + 200 ? ' …' : '');

        return match ($change['kind']) {
            'removed' => '  removed  ' . $change['symbol'] . (str_ends_with($change['symbol'], '.' . $from) ? '' : '   (was: ' . $short($from) . ')'),
            'added' => '  added    ' . $change['symbol'] . (str_ends_with($change['symbol'], '.' . $to) ? '' : '   (' . $short($to) . ')'),
            'changed' => sprintf("  changed  %s\n             from: %s\n             to:   %s", $change['symbol'], $short($from), $short($to)),
        };
    }

    /**
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     *
     * @return list<Change>
     */
    private static function phpClass(string $class, array $before, array $after): array
    {
        $changes = [];
        $isInterface = $before['kind'] === 'interface';
        $isAbstract = str_contains(self::text($before['kind']), 'abstract ');
        $isFinal = str_contains(self::text($before['kind']), 'final ');
        if ($before['kind'] !== $after['kind']) {
            $changes[] = self::change($class, $before['kind'], $after['kind'], self::text($before['kind']) !== 'final ' . self::text($after['kind']));
        }
        if (($before['extends'] ?? null) !== ($after['extends'] ?? null)) {
            $changes[] = self::change($class . ' extends', $before['extends'] ?? null, $after['extends'] ?? null, true);
        }
        foreach (['implements', 'uses'] as $section) {
            foreach (self::tree(self::map($before[$section] ?? []), self::map($after[$section] ?? []), $class . ' ' . $section) as $change) {
                $change['breaking'] = $change['breaking'] || $isInterface || $isAbstract;
                $changes[] = $change;
            }
        }
        if (($before['attribute'] ?? null) !== ($after['attribute'] ?? null)) {
            $changes[] = self::change($class . ' attribute', $before['attribute'] ?? null, $after['attribute'] ?? null, true);
        }
        foreach (['cases' => '%s', 'constants' => '%s', 'properties' => '%s', 'methods' => '%s()'] as $section => $format) {
            $old = self::map($before[$section] ?? []);
            $new = self::map($after[$section] ?? []);
            foreach ($old + $new as $name => $unused) {
                $symbol = $class . '::' . sprintf($format, $name);
                if (!isset($new[$name])) {
                    $changes[] = self::change($symbol, $old[$name], null, true);
                } elseif (!isset($old[$name])) {
                    $abstract = \is_array($new[$name]) && str_contains(self::text($new[$name]['modifiers'] ?? ''), 'abstract');
                    // Whoever implements or extends it does not have the new method or has another one with this name
                    $breaking = $section === 'methods' && ($isInterface || $abstract);
                    if ($name === '__construct' && \is_array($new[$name])) {
                        // "new" worked without arguments so far
                        $breaking = $breaking || !self::onlyMoreOptionalParameters(['parameters' => []] + $new[$name], $new[$name], true);
                    }
                    $changes[] = self::change($symbol, null, $new[$name], $breaking);
                } elseif ($old[$name] !== $new[$name]) {
                    $breaking = !\is_array($old[$name]) || !\is_array($new[$name])
                        || !self::onlyMoreOptionalParameters($old[$name], $new[$name], $isFinal || $name === '__construct');
                    $changes[] = self::change($symbol, $old[$name], $new[$name], $breaking);
                }
            }
        }

        return $changes;
    }

    /**
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     */
    private static function onlyMoreOptionalParameters(array $before, array $after, bool $cannotBeOverridden): bool
    {
        $old = self::map($before['parameters'] ?? []);
        $new = self::map($after['parameters'] ?? []);
        unset($before['parameters'], $after['parameters']);
        if (!$cannotBeOverridden || $before !== $after || \array_slice($new, 0, \count($old), true) !== $old) {
            return false;
        }
        foreach (\array_slice($new, \count($old), null, true) as $name => $type) {
            if (!str_contains(self::text($type), ' = ') && !str_contains((string) $name, '...')) {
                return false;
            }
        }

        return true;
    }

    private static function isRequiredFromPlugin(string $symbol): bool
    {
        $parts = explode('.', $symbol);
        if ($parts[0] !== 'types' || \count($parts) < 3 || str_ends_with($symbol, '?')) {
            return false;
        }

        return \in_array('props', \array_slice($parts, 2, -1), true) || !\in_array($parts[1], self::FROM_BACKEND, true);
    }

    /**
     * @return Change
     */
    private static function change(string $symbol, mixed $from, mixed $to, bool $breaking): array
    {
        return [
            'symbol' => $symbol,
            'kind' => $from === null ? 'added' : ($to === null ? 'removed' : 'changed'),
            'from' => $from === null ? null : self::text($from),
            'to' => $to === null ? null : self::text($to),
            'breaking' => $breaking,
        ];
    }

    private static function text(mixed $value): string
    {
        if (\is_array($value) && (isset($value['parameters']) || isset($value['return']) || isset($value['modifiers']))) {
            $parameters = [];
            foreach (self::map($value['parameters'] ?? []) as $name => $type) {
                $parameters[] = $name . ': ' . self::text($type);
            }

            return trim(self::text($value['modifiers'] ?? '') . ' (' . implode(', ', $parameters) . ')' . (isset($value['return']) ? ' → ' . self::text($value['return']) : ''));
        }

        return \is_scalar($value) ? (string) $value : json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }
}
