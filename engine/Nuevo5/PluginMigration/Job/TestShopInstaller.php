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

namespace Nuevo5\PluginMigration\Job;

use DateTimeImmutable;
use FilesystemIterator;
use Nuevo5\PluginMigration\Migration\FileWriter;
use Nuevo5\PluginMigration\Migration\Workspace;
use Nuevo5\PluginMigration\Plugin\PluginInfo;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use SplFileInfo;
use Throwable;

/**
 * Installs the adapted copy of an upload in the shop (step M1c3, meant for a test shop): copies it into the plugin
 * directory and registers it (install()), then installs and activates it (activate(), a second request). Activating
 * runs the code of the plugin.
 *
 * An existing plugin of the same name is never overwritten or updated.
 */
final class TestShopInstaller
{
    public const NAMESPACES = ['Frontend', 'Backend', 'Core'];
    private const NAME_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{0,99}$/';

    /**
     * @param array<string, string> $pluginDirectories the "plugin_directories" section of config.php
     */
    public function __construct(
        private readonly InstallerService $installer,
        private readonly array $pluginDirectories,
        private readonly string $projectDirectory,
    ) {
    }

    /**
     * Copies the adapted copy into the plugin directory and refreshes the plugin list. Installing and activating is a
     * second request (activate()): the kernel only knows a new plugin from the next request on.
     *
     * @param string|null $namespace folder of a legacy plugin (Frontend, Backend, Core), only used if the archive has
     *                               none
     *
     * @throws MigrationJobException if the copy cannot be copied
     */
    public function install(MigrationJobs $jobs, MigrationJob $job, ?string $namespace = null, ?DateTimeImmutable $now = null): MigrationJob
    {
        if ($job->installedAt !== null) {
            throw new MigrationJobException(MigrationJobException::ALREADY_INSTALLED, sprintf('Diese Kopie wurde bereits in den Shop kopiert (%s).', $job->installedTo ?? ''));
        }
        $plugin = $jobs->adaptedPlugin($job);
        $name = $plugin['name'];
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new MigrationJobException(MigrationJobException::NOT_INSTALLABLE, 'Der Name des Plugins ist ungültig.');
        }
        $target = $this->target($plugin['format'], $plugin['namespace'] !== '' ? $plugin['namespace'] : (string) $namespace, $name);
        $existing = $this->existing($name);
        if ($existing !== []) {
            throw new MigrationJobException(MigrationJobException::PLUGIN_EXISTS, sprintf('Ein Plugin "%s" ist bereits vorhanden (%s); es wird nicht überschrieben. Bitte das Plugin im Plugin-Manager entfernen oder die angepasste Kopie herunterladen.', $name, $this->relative($existing[0])));
        }
        if ($this->isKnown($name)) {
            throw new MigrationJobException(MigrationJobException::PLUGIN_EXISTS, sprintf('Ein Plugin "%s" ist im Plugin-Manager bereits eingetragen; es wird nicht überschrieben.', $name));
        }

        $this->copy($plugin['directory'], $target);
        self::clearOpcodeCache();
        $job = $jobs->markInstalled($job, $name, $this->relative($target), $now);
        try {
            $this->installer->refreshPluginList();
        } catch (Throwable $exception) {
            throw new MigrationJobException(MigrationJobException::INSTALL_FAILED, sprintf('Die Dateien liegen in %s, aber die Plugin-Liste konnte nicht aktualisiert werden: %s', $this->relative($target), $exception->getMessage()), $exception, $exception->getMessage());
        }

        return $job;
    }

    /**
     * Installs and activates the copied plugin. This runs the code of the plugin.
     *
     * @throws MigrationJobException if the copy was not copied into the shop or installing fails
     */
    public function activate(MigrationJobs $jobs, MigrationJob $job, ?DateTimeImmutable $now = null): MigrationJob
    {
        if ($job->installedAt === null || $job->installedName === null) {
            throw new MigrationJobException(MigrationJobException::NOT_INSTALLED, 'Die angepasste Kopie wurde noch nicht in den Shop kopiert.');
        }
        try {
            $plugin = $this->installer->getPluginByName($job->installedName);
            $this->installer->installPlugin($plugin);
            $this->installer->activatePlugin($plugin);
        } catch (Throwable $exception) {
            throw new MigrationJobException(MigrationJobException::INSTALL_FAILED, sprintf('Die Installation ist fehlgeschlagen (Dateien in %s): %s', $job->installedTo ?? '', $exception->getMessage()), $exception, $exception->getMessage());
        }

        return $jobs->markActivated($job, $now);
    }

    private function target(string $format, string $namespace, string $name): string
    {
        if ($format === PluginInfo::FORMAT_PLUGIN_XML) {
            return $this->directory('ShopwarePlugins') . '/' . $name;
        }
        if ($format === PluginInfo::FORMAT_LEGACY && \in_array($namespace, self::NAMESPACES, true)) {
            return $this->directory('Community') . '/' . $namespace . '/' . $name;
        }
        if ($format === PluginInfo::FORMAT_LEGACY) {
            throw new MigrationJobException(MigrationJobException::NAMESPACE_REQUIRED, 'Bei einem Plugin im alten Format fehlt im Archiv der Ordner Frontend/, Backend/ oder Core/. Bitte den Ordner wählen; im Zweifel weiß der Hersteller, in welchen Ordner das Plugin gehört.');
        }

        throw new MigrationJobException(MigrationJobException::NOT_INSTALLABLE, 'Das Format des Plugins wurde nicht erkannt.');
    }

    /**
     * Existing directories of a plugin with this name (as the plugin manager looks for them).
     *
     * @return list<string>
     */
    private function existing(string $name): array
    {
        $paths = [$this->directory('ShopwarePlugins') . '/' . $name];
        foreach ($this->pluginDirectories as $directory) {
            $paths[] = rtrim($directory, '/') . '/' . $name;
            foreach (self::NAMESPACES as $namespace) {
                $paths[] = rtrim($directory, '/') . '/' . $namespace . '/' . $name;
            }
        }

        return array_values(array_filter(array_unique($paths), static fn (string $path): bool => file_exists($path) || is_link($path)));
    }

    private function isKnown(string $name): bool
    {
        try {
            $this->installer->getPluginByName($name);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function directory(string $key): string
    {
        $directory = $this->pluginDirectories[$key] ?? '';
        if ($directory === '') {
            throw new MigrationJobException(MigrationJobException::NOT_INSTALLABLE, sprintf('Das Plugin-Verzeichnis "%s" ist nicht eingerichtet.', $key), null, $key);
        }

        return rtrim($directory, '/');
    }

    /**
     * Copies into a temporary directory next to the target and renames it, so the plugin list never sees half a
     * plugin. Symbolic links are not copied.
     */
    private function copy(string $source, string $target): void
    {
        $parent = \dirname($target);
        if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
            throw new MigrationJobException(MigrationJobException::NOT_INSTALLABLE, sprintf('Das Verzeichnis %s kann nicht angelegt werden.', $this->relative($parent)), null, $this->relative($parent));
        }
        if (!is_writable($parent)) {
            throw new MigrationJobException(MigrationJobException::NOT_INSTALLABLE, sprintf('Das Verzeichnis %s ist nicht beschreibbar.', $this->relative($parent)), null, $this->relative($parent));
        }
        $temporary = $parent . '/.' . basename($target) . '.nuevo5-' . bin2hex(random_bytes(4));
        try {
            FileWriter::directory($temporary);
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || $file->isLink()) {
                    continue;
                }
                $relative = substr($file->getPathname(), \strlen($source) + 1);
                if ($file->isDir()) {
                    FileWriter::directory($temporary . '/' . $relative);
                } else {
                    FileWriter::copy($file->getPathname(), $temporary . '/' . $relative);
                }
            }
            if (file_exists($target) || !rename($temporary, $target)) {
                throw new RuntimeException('Cannot move the plugin to ' . $this->relative($target));
            }
        } catch (Throwable $exception) {
            if (is_dir($temporary)) {
                Workspace::removeTree($temporary);
            }
            throw new MigrationJobException(MigrationJobException::NOT_INSTALLABLE, 'Das Plugin konnte nicht kopiert werden: ' . $exception->getMessage(), $exception, $exception->getMessage());
        }
    }

    private function relative(string $path): string
    {
        $root = rtrim($this->projectDirectory, '/') . '/';

        return str_starts_with($path, $root) ? substr($path, \strlen($root)) : $path;
    }

    private static function clearOpcodeCache(): void
    {
        if (\function_exists('opcache_reset')) {
            opcache_reset();
        }
    }
}
