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

namespace Nuevo5\PluginMigration\Fix;

/**
 * Minimal unified diff for the preview of fixes, without external libraries. The fixers change lines in place, so
 * old and new content usually have the same number of lines and are compared line by line; otherwise the changed
 * range between common start and end is shown as one block.
 */
final class UnifiedDiff
{
    private const CONTEXT = 3;

    private function __construct()
    {
    }

    public static function create(string $before, string $after, string $fromLabel, string $toLabel): string
    {
        if ($before === $after) {
            return '';
        }
        $old = explode("\n", $before);
        $new = explode("\n", $after);
        $header = '--- ' . $fromLabel . "\n" . '+++ ' . $toLabel . "\n";

        if (\count($old) === \count($new)) {
            $changed = [];
            foreach ($old as $index => $line) {
                if ($line !== $new[$index]) {
                    $changed[] = $index;
                }
            }

            return $header . self::hunks($old, $new, $changed);
        }

        $start = 0;
        $max = min(\count($old), \count($new));
        while ($start < $max && $old[$start] === $new[$start]) {
            ++$start;
        }
        $endOld = \count($old) - 1;
        $endNew = \count($new) - 1;
        while ($endOld >= $start && $endNew >= $start && $old[$endOld] === $new[$endNew]) {
            --$endOld;
            --$endNew;
        }
        $from = max(0, $start - self::CONTEXT);
        $toOld = min(\count($old) - 1, $endOld + self::CONTEXT);
        $toNew = min(\count($new) - 1, $endNew + self::CONTEXT);
        $lines = [];
        for ($i = $from; $i < $start; ++$i) {
            $lines[] = ' ' . $old[$i];
        }
        for ($i = $start; $i <= $endOld; ++$i) {
            $lines[] = '-' . $old[$i];
        }
        for ($i = $start; $i <= $endNew; ++$i) {
            $lines[] = '+' . $new[$i];
        }
        for ($i = $endOld + 1; $i <= $toOld; ++$i) {
            $lines[] = ' ' . $old[$i];
        }

        return $header . sprintf('@@ -%d,%d +%d,%d @@', $from + 1, $toOld - $from + 1, $from + 1, $toNew - $from + 1) . "\n" . implode("\n", $lines) . "\n";
    }

    /**
     * @param list<string> $old
     * @param list<string> $new
     * @param list<int>    $changed
     */
    private static function hunks(array $old, array $new, array $changed): string
    {
        $output = '';
        $count = \count($old);
        $i = 0;
        while ($i < \count($changed)) {
            $first = $changed[$i];
            $last = $first;
            while ($i + 1 < \count($changed) && 2 * self::CONTEXT + 1 >= $changed[$i + 1] - $last) {
                $last = $changed[++$i];
            }
            ++$i;
            $from = max(0, $first - self::CONTEXT);
            $to = min($count - 1, $last + self::CONTEXT);
            $lines = [];
            $pending = [];
            for ($line = $from; $line <= $to; ++$line) {
                if ($old[$line] === $new[$line]) {
                    $lines[] = ' ' . $old[$line];
                } else {
                    $lines[] = '-' . $old[$line];
                    $pending[] = '+' . $new[$line];
                    if (!isset($old[$line + 1]) || $old[$line + 1] === $new[$line + 1]) {
                        array_push($lines, ...$pending);
                        $pending = [];
                    }
                }
            }
            $length = $to - $from + 1;
            $output .= sprintf('@@ -%d,%d +%d,%d @@', $from + 1, $length, $from + 1, $length) . "\n" . implode("\n", $lines) . "\n";
        }

        return $output;
    }
}
