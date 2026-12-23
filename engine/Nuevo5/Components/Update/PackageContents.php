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

namespace Nuevo5\Components\Update;

use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use ZipArchive;

/**
 * Rules for the files of an update package, used when it is signed and again in the shop: only plain relative paths,
 * no links, nothing that belongs to the operator, and everything the updater needs.
 */
final class PackageContents
{
    public const ASSETS = 'update-assets';

    /**
     * Without them, the updater would replace the files but leave the database as it is.
     */
    private const MIGRATION = '#^' . self::ASSETS . '/migrations/\d+-[^/]+\.php$#D';

    private const VERSION_FILE = 'engine/Nuevo5/Components/Update/Nuevo5Version.php';

    private const REQUIRED = [
        'shopware.php',
        'recovery/update/index.php',
        'vendor/autoload.php',
        self::ASSETS . '/version',
        self::VERSION_FILE,
    ];

    /**
     * Settings, plugins and data of the shop. The updater overwrites without asking.
     */
    private const FOREIGN = '#^(?:config(?:_[^/]*)?\.php|files/update/.*|var/updates/.*|custom/plugins/[^/]+/.*|engine/Shopware/Plugins/(?:Community|Local)/[^/]+/[^/]+/.*)$#iD';

    /**
     * Lines of the list of deleted files (update-assets/cleanup.txt) that would delete data of the operator.
     */
    private const PROTECTED = '#^(?:config(?:_[^/]*)?\.php|(?:files|media|custom|custom/plugins|custom/project|engine|engine/Shopware|engine/Shopware/Plugins|engine/Shopware/Plugins/(?:Community|Local)(?:/[^/]+)?|themes|themes/(?:Frontend|Backend)|var|vendor|recovery|web)/?|(?:files|media|custom/plugins)/.*)$#iD';

    /**
     * @throws UpdateException
     *
     * @return list<string> names of the files
     */
    public static function check(string $zipFile, string $version, int $maxFiles, int $maxBytes): array
    {
        try {
            // Room for the entries of the directories
            $names = (new SafeZipExtractor($maxFiles * 2, UpdateManifest::MAX_PACKAGE_BYTES, $maxBytes))->fileNames($zipFile);
        } catch (ExtractionException $exception) {
            throw new UpdateException(UpdateException::PACKAGE, 'The package is not safe: ' . $exception->getMessage(), $exception);
        }
        if (\count($names) > $maxFiles) {
            throw new UpdateException(UpdateException::PACKAGE, 'The package has more files than the description says.');
        }
        foreach ($names as $name) {
            if (preg_match(self::FOREIGN, $name) === 1) {
                throw new UpdateException(UpdateException::PACKAGE, sprintf('The package contains "%s", which belongs to the operator of the shop.', $name));
            }
        }
        foreach (array_diff(self::REQUIRED, $names) as $missing) {
            throw new UpdateException(UpdateException::PACKAGE, sprintf('The package does not contain "%s".', $missing));
        }

        if (preg_grep(self::MIGRATION, $names) === []) {
            throw new UpdateException(UpdateException::PACKAGE, sprintf('The package contains no migrations in "%s/migrations/".', self::ASSETS));
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
            throw new UpdateException(UpdateException::PACKAGE, 'The package cannot be read.');
        }
        try {
            // Otherwise the shop would offer the same update again after installing it
            if (!str_contains((string) $zip->getFromName(self::VERSION_FILE), "const VERSION = '" . $version . "';")) {
                throw new UpdateException(UpdateException::PACKAGE, 'The files of the package have another version than the description.');
            }
            foreach (preg_split('/\r\n|\n|\r/', (string) $zip->getFromName(self::ASSETS . '/cleanup.txt')) ?: [] as $line) {
                if ($line !== '' && !self::mayBeDeleted($line)) {
                    throw new UpdateException(UpdateException::PACKAGE, sprintf('The list of deleted files contains "%s".', $line));
                }
            }
        } finally {
            $zip->close();
        }

        return $names;
    }

    private static function mayBeDeleted(string $line): bool
    {
        $name = SafeZipExtractor::safeName($line);

        return $name !== null && preg_match(self::PROTECTED, $name) !== 1;
    }
}
