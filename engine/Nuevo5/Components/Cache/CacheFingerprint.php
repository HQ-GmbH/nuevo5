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

namespace Nuevo5\Components\Cache;

use Composer\InstalledVersions;
use FilesystemIterator;
use OutOfBoundsException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Fingerprint of the code whose state is stored in the shared caches (APCu, Redis): Doctrine metadata, query and
 * result cache and the general Zend cache.
 *
 * Shared caches outlive an update: PHP-FPM keeps its APCu until it is restarted, and the command line cannot clear it
 * (for APCu, CacheMark also covers a cleared cache). Before, the namespaces only depended on the revision of the kernel,
 * which stays "___REVISION___" for development states; after an update from Doctrine ORM 2 to ORM 3 PHP-FPM read the
 * metadata of ORM 2 from APCu and every page failed. The fingerprint changes with every update of the Composer
 * packages (vendor/composer/installed.php contains the version and reference of every package and of the root
 * package) and of the model files of the core, so the caches start with a new namespace.
 *
 * create() reads about 2 MB of files and is only called while the service container is built (kernel parameter
 * "nuevo5.cache_fingerprint"), not per request. forDoctrinePackages() is the cheap fallback for code that builds
 * the model configuration without the container.
 */
final class CacheFingerprint
{
    /**
     * Directories (relative to the root directory) whose PHP files define the mapping of the core models.
     */
    public const MODEL_DIRECTORIES = [
        'engine/Shopware/Models',
        'engine/Shopware/Components/Model',
        'engine/Nuevo5/Components/Model',
    ];

    /**
     * Composer metadata of the installed packages, relative to the root directory.
     */
    public const INSTALLED_PACKAGES_FILE = 'vendor/composer/installed.php';

    /**
     * Packages whose version decides the format of the cached metadata and queries.
     */
    public const DOCTRINE_PACKAGES = ['doctrine/orm', 'doctrine/dbal', 'doctrine/persistence'];

    private function __construct()
    {
    }

    /**
     * @param array<string, string> $release release information of the kernel (keys version, version_text, revision)
     */
    public static function create(string $rootDir, array $release): string
    {
        $rootDir = rtrim($rootDir, '/\\');

        $parts = [
            'version' => (string) ($release['version'] ?? ''),
            'version_text' => (string) ($release['version_text'] ?? ''),
            'revision' => (string) ($release['revision'] ?? ''),
            'packages' => self::hashFile($rootDir . '/' . self::INSTALLED_PACKAGES_FILE),
            'models' => self::hashDirectories($rootDir, self::MODEL_DIRECTORIES),
        ];

        return hash('xxh128', serialize($parts));
    }

    /**
     * Version and reference of the Doctrine packages from the Composer metadata (no file access beyond the
     * metadata Composer has already loaded or loads once).
     */
    public static function forDoctrinePackages(): string
    {
        $parts = [];
        foreach (self::DOCTRINE_PACKAGES as $package) {
            try {
                $parts[] = $package . '@' . InstalledVersions::getVersion($package) . '#' . InstalledVersions::getReference($package);
            } catch (OutOfBoundsException) {
                $parts[] = $package . '@-';
            }
        }

        return hash('xxh128', implode('|', $parts));
    }

    private static function hashFile(string $file): string
    {
        if (!is_file($file)) {
            return '';
        }

        return (string) hash_file('xxh128', $file);
    }

    /**
     * Hash of the relative paths and contents of all PHP files below the directories (sorted, so the order of the
     * file system does not matter). Contents instead of modification times: servers of a cluster share a Redis cache
     * and must arrive at the same fingerprint for the same code.
     *
     * @param list<string> $directories
     */
    private static function hashDirectories(string $rootDir, array $directories): string
    {
        $files = [];
        foreach ($directories as $directory) {
            $path = $rootDir . '/' . $directory;
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
            );
            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen($rootDir) + 1));
                $files[$relative] = $file->getPathname();
            }
        }

        ksort($files, SORT_STRING);

        $context = hash_init('xxh128');
        foreach ($files as $relative => $pathname) {
            hash_update($context, $relative . "\0" . self::hashFile($pathname) . "\n");
        }

        return hash_final($context);
    }
}
