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

namespace Shopware\Tests\Unit\PluginMigration;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Copies a fixture plugin from Fixtures/ into a temporary directory. PHP files are stored as "*.php.fixture" (they
 * contain deprecated and invalid code on purpose and must not be linted, fixed or analysed as part of nuevo5) and get
 * their ".php" name back here.
 */
final class FixturePlugin
{
    public const DIRECTORY = __DIR__ . '/Fixtures';

    /**
     * Matches the expectation markers "// expect: a, b", "{* expect: a *}" and "<!-- expect: a -->".
     */
    private const MARKER = '/(?:\/\/|\{\*|<!--)\s*expect:\s*([a-z0-9][a-z0-9, -]*?)\s*(?:\*\}|-->|$)/';

    private function __construct()
    {
    }

    /**
     * @return string the temporary directory that contains the plugin directory
     */
    public static function materialize(string $name): string
    {
        $target = self::createTemporaryDirectory();
        self::copy(self::DIRECTORY . '/' . $name, $target . '/' . $name);

        return $target;
    }

    public static function createTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/nuevo5_plugin_migration_' . bin2hex(random_bytes(6));
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create ' . $directory);
        }

        return $directory;
    }

    public static function remove(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($directory);
    }

    /**
     * Expected findings of a fixture plugin from the markers in its files.
     *
     * @return list<string> entries "<file>:<line>:<rule>", sorted
     */
    public static function expectations(string $name): array
    {
        $root = self::DIRECTORY . '/' . $name;
        $expected = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $relative = self::targetName(substr($file->getPathname(), \strlen($root) + 1));
            foreach (file($file->getPathname()) ?: [] as $index => $line) {
                if (!preg_match(self::MARKER, $line, $match)) {
                    continue;
                }
                foreach (explode(',', $match[1]) as $rule) {
                    $expected[] = $relative . ':' . ($index + 1) . ':' . trim($rule);
                }
            }
        }
        sort($expected);

        return $expected;
    }

    private static function copy(string $source, string $target): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        mkdir($target, 0700, true);
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            $relative = substr($file->getPathname(), \strlen($source) + 1);
            if ($file->isDir()) {
                mkdir($target . '/' . $relative, 0700, true);
            } else {
                copy($file->getPathname(), $target . '/' . self::targetName($relative));
            }
        }
    }

    private static function targetName(string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);

        return str_ends_with($relative, '.php.fixture') ? substr($relative, 0, -\strlen('.fixture')) : $relative;
    }
}
