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

namespace Nuevo5\AdminApi\Plugin;

use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * Where the files of plugins are, and everything that moves or deletes them. The code of a plugin is never executed.
 *
 * New files are first copied completely next to the plugin directories (a name starting with a dot is not loaded as a
 * plugin) and then renamed, so that a request never sees half of a plugin.
 */
final class PluginDirectories
{
    public const NEW_STYLE = ['ShopwarePlugins', 'ProjectPlugins'];

    public const LEGACY = ['Frontend', 'Backend', 'Core'];

    private const NAME = '/^[A-Za-z][A-Za-z0-9_]*$/D';

    private readonly Filesystem $filesystem;

    /**
     * @param array<string, string> $directories   "plugin_directories" of config.php
     * @param string                $workDirectory "plugin_management.directory" of config.php
     */
    public function __construct(private readonly array $directories, private readonly string $workDirectory)
    {
        $this->filesystem = new Filesystem();
    }

    public static function isNewStyle(string $namespace): bool
    {
        return \in_array($namespace, self::NEW_STYLE, true);
    }

    public function workDirectory(): string
    {
        return rtrim($this->workDirectory, '/');
    }

    /**
     * Directory of a plugin, null if the shop has no such plugin directory. The directory need not exist.
     */
    public function path(string $namespace, string $source, string $name): ?string
    {
        if (preg_match(self::NAME, $name) !== 1) {
            return null;
        }
        $base = $this->base($namespace, $source);
        if ($base === null) {
            return null;
        }

        return self::isNewStyle($namespace) ? $base . '/' . $name : $base . '/' . $namespace . '/' . $name;
    }

    public static function mainFile(string $namespace, string $name): string
    {
        return self::isNewStyle($namespace) ? $name . '.php' : 'Bootstrap.php';
    }

    /**
     * Every directory of a plugin with this name, whatever the case of the letters.
     *
     * @return list<array{namespace: string, source: string, name: string}>
     */
    public function find(string $name): array
    {
        return array_values(array_filter($this->all(), static fn (array $place): bool => strcasecmp($place['name'], $name) === 0));
    }

    /**
     * Directories of third-party plugins whose names are not in the list.
     *
     * @param list<string> $known names in lower case letters
     *
     * @return list<array{namespace: string, source: string, name: string}>
     */
    public function unknown(array $known): array
    {
        return array_values(array_filter($this->all(), fn (array $place): bool => $place['source'] !== 'Default'
            && !\in_array(strtolower($place['name']), $known, true)
            && is_file($this->path($place['namespace'], $place['source'], $place['name']) . '/' . self::mainFile($place['namespace'], $place['name']))));
    }

    /**
     * True if the files of this plugin can be created, replaced or removed by the web server.
     */
    public function isWritable(string $namespace, string $source, string $name): bool
    {
        $path = $this->path($namespace, $source, $name);
        $base = $this->base($namespace, $source);
        if ($path === null || $base === null || !is_dir($base) || !is_writable($base)) {
            return false;
        }
        $parent = \dirname($path);

        return is_dir($parent) ? is_writable($parent) : is_writable(\dirname($parent));
    }

    /**
     * Puts the files of a checked package in place. The files it replaces are kept, see restore().
     *
     * @throws RuntimeException
     */
    public function replace(string $package, string $namespace, string $source, string $name, ?string $previousVersion): void
    {
        $path = $this->path($namespace, $source, $name);
        $base = $this->base($namespace, $source);
        if ($path === null || $base === null || is_link($path)) {
            throw new RuntimeException('The plugin directory cannot be replaced.');
        }
        $temporary = $base . '/.nuevo5-new-' . bin2hex(random_bytes(6));
        try {
            $this->filesystem->mirror($package, $temporary);
            if (is_dir($path)) {
                $this->keep($path, $namespace, $source, $name, $previousVersion);
            }
            $this->swap($temporary, $path, $base);
        } catch (Throwable $exception) {
            $this->discard($temporary);
            throw new RuntimeException('The files of the plugin could not be put in place.', 0, $exception);
        }
        $this->resetOpcodeCache();
    }

    /**
     * Version whose files were kept when an upload replaced them, null if there is none.
     */
    public function previousVersion(string $namespace, string $source, string $name): ?string
    {
        $previous = $this->readPrevious($name);
        if ($previous === null || $previous['namespace'] !== $namespace || $previous['source'] !== $source) {
            return null;
        }

        return $previous['version'];
    }

    /**
     * Puts the files back that the last upload replaced.
     *
     * @throws RuntimeException
     */
    public function restore(string $namespace, string $source, string $name): void
    {
        $path = $this->path($namespace, $source, $name);
        $base = $this->base($namespace, $source);
        if ($path === null || $base === null || is_link($path) || $this->previousVersion($namespace, $source, $name) === null) {
            throw new RuntimeException('There are no previous files of this plugin.');
        }
        $temporary = $base . '/.nuevo5-new-' . bin2hex(random_bytes(6));
        try {
            $this->filesystem->mirror($this->previousDirectory($name) . '/files', $temporary);
            $this->swap($temporary, $path, $base);
        } catch (Throwable $exception) {
            $this->discard($temporary);
            throw new RuntimeException('The previous files could not be put back.', 0, $exception);
        }
        $this->discard($this->previousDirectory($name));
        $this->resetOpcodeCache();
    }

    /**
     * Moves the files of a plugin out of the plugin directory into the work directory, so that the shop no longer
     * loads them. Nothing is deleted.
     *
     * @throws RuntimeException
     *
     * @return string name of the directory below "withdrawn"
     */
    public function withdraw(string $namespace, string $source, string $name): string
    {
        $path = $this->path($namespace, $source, $name);
        if ($path === null || is_link($path) || !is_dir($path)) {
            throw new RuntimeException('The plugin directory cannot be moved.');
        }
        $this->prepareWorkDirectory();
        $target = $name . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $directory = $this->workDirectory() . '/withdrawn/' . $target;
        try {
            // First a full copy: the work directory can be on another file system
            $this->filesystem->mirror($path, $directory);
            $this->remove($namespace, $source, $name);
        } catch (Throwable $exception) {
            throw new RuntimeException('The files of the plugin could not be moved.', 0, $exception);
        }

        return $target;
    }

    /**
     * Deletes the files of a plugin. A symbolic link is removed itself, its target stays.
     *
     * @throws RuntimeException
     */
    public function remove(string $namespace, string $source, string $name): void
    {
        $path = $this->path($namespace, $source, $name);
        $base = $this->base($namespace, $source);
        if ($path === null || $base === null || $source === 'Default') {
            throw new RuntimeException('This plugin directory must not be deleted.');
        }
        if (is_link($path)) {
            if (!@unlink($path)) {
                throw new RuntimeException('The link of the plugin could not be deleted.');
            }
        } elseif (is_dir($path)) {
            // Out of the way in one step, then file by file
            $temporary = $base . '/.nuevo5-old-' . bin2hex(random_bytes(6));
            if (!@rename($path, $temporary)) {
                throw new RuntimeException('The files of the plugin could not be deleted.');
            }
            $this->discard($temporary);
        }
        $this->resetOpcodeCache();
    }

    public function forgetPrevious(string $name): void
    {
        if (preg_match(self::NAME, $name) === 1) {
            $this->discard($this->previousDirectory($name));
        }
    }

    private function keep(string $path, string $namespace, string $source, string $name, ?string $version): void
    {
        $this->prepareWorkDirectory();
        $directory = $this->previousDirectory($name);
        $this->discard($directory);
        $this->filesystem->mirror($path, $directory . '/files');
        $this->filesystem->dumpFile($directory . '/plugin.json', json_encode([
            'namespace' => $namespace,
            'source' => $source,
            'version' => $version ?? '',
        ], JSON_THROW_ON_ERROR));
    }

    private function swap(string $temporary, string $path, string $base): void
    {
        $this->filesystem->mkdir(\dirname($path));
        $old = null;
        if (is_dir($path)) {
            $old = $base . '/.nuevo5-old-' . bin2hex(random_bytes(6));
            $this->filesystem->rename($path, $old);
        }
        try {
            $this->filesystem->rename($temporary, $path);
        } catch (Throwable $exception) {
            if ($old !== null) {
                $this->filesystem->rename($old, $path);
            }
            throw $exception;
        }
        if ($old !== null) {
            $this->discard($old);
        }
    }

    /**
     * Removes one of the own temporary directories. What cannot be deleted stays; its name keeps it from being loaded.
     */
    private function discard(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }
        try {
            $this->filesystem->remove($directory);
        } catch (Throwable) {
        }
    }

    private function prepareWorkDirectory(): void
    {
        $directory = $this->workDirectory();
        $this->filesystem->mkdir($directory, 0750);
        if (!is_file($directory . '/.htaccess')) {
            $this->filesystem->dumpFile($directory . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
        }
    }

    private function previousDirectory(string $name): string
    {
        return $this->workDirectory() . '/previous/' . $name;
    }

    /**
     * @return array{namespace: string, source: string, version: string}|null
     */
    private function readPrevious(string $name): ?array
    {
        if (preg_match(self::NAME, $name) !== 1) {
            return null;
        }
        $file = $this->previousDirectory($name) . '/plugin.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!\is_array($data) || !is_dir($this->previousDirectory($name) . '/files')) {
            return null;
        }

        return [
            'namespace' => (string) ($data['namespace'] ?? ''),
            'source' => (string) ($data['source'] ?? ''),
            'version' => (string) ($data['version'] ?? ''),
        ];
    }

    /**
     * @return list<array{namespace: string, source: string, name: string}>
     */
    private function all(): array
    {
        $places = [];
        foreach (self::NEW_STYLE as $namespace) {
            foreach (self::entries($this->base($namespace, '')) as $entry) {
                $places[] = ['namespace' => $namespace, 'source' => '', 'name' => $entry];
            }
        }
        foreach (['Default', 'Local', 'Community'] as $source) {
            foreach (self::LEGACY as $namespace) {
                $base = $this->base($namespace, $source);
                foreach ($base !== null ? self::entries($base . '/' . $namespace) : [] as $entry) {
                    $places[] = ['namespace' => $namespace, 'source' => $source, 'name' => $entry];
                }
            }
        }

        return $places;
    }

    private function base(string $namespace, string $source): ?string
    {
        $key = self::isNewStyle($namespace) ? $namespace : (\in_array($namespace, self::LEGACY, true) ? $source : null);
        $directory = $key !== null ? ($this->directories[$key] ?? null) : null;

        return $directory !== null ? rtrim($directory, '/') : null;
    }

    /**
     * @return list<string>
     */
    private static function entries(?string $directory): array
    {
        if ($directory === null || !is_dir($directory)) {
            return [];
        }

        return array_values(array_filter(
            scandir($directory) ?: [],
            static fn (string $entry): bool => !str_starts_with($entry, '.') && is_dir($directory . '/' . $entry)
        ));
    }

    /**
     * The files changed below the feet of the opcode cache.
     */
    private function resetOpcodeCache(): void
    {
        if (\function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }
}
