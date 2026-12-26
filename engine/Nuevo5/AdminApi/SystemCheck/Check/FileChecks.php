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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\Components\Config\Secret\SecretKeyFile;

/**
 * Permissions of files and forgotten files in the directory of the shop. Every file has a reason of its own, so that an
 * acknowledgement never hides the next one.
 */
class FileChecks
{
    private const CODE = ['shopware.php', 'engine', 'custom/plugins', 'themes', 'vendor'];

    private const LEFTOVER = '/(?:\.(?:sql|gz|zip|tar|tgz|bak|old|orig|save|swp)|~)$|^(?:config(?:_\w+)?\.php\..+|phpinfo\.php|info\.php|adminer.*\.php)$/iD';

    public function __construct(
        private readonly string $rootDir,
        private readonly string $environment,
        private readonly ?SecretKeyFile $keyFile = null,
    ) {
    }

    /**
     * Files with the password of the database, and the file with the keys of other stored passwords.
     *
     * @return iterable<CheckFinding>
     */
    public function configPermissions(): iterable
    {
        $files = [];
        foreach (['config.php', 'config_' . $this->environment . '.php', '.env'] as $file) {
            $files[$file] = $this->mode($file);
        }
        $keyFile = $this->keyFile === null ? null : basename($this->keyFile->path());
        if ($keyFile !== null) {
            // It may have another place
            $files[$keyFile] = self::modeOf($this->keyFile->path());
        }
        foreach ($files as $file => $mode) {
            if ($mode === null) {
                continue;
            }
            if ($mode === false) {
                yield self::finding('unknown', Severity::Unknown, $file);
            } elseif (($mode & 0002) !== 0) {
                yield self::finding('writable', Severity::Error, $file);
            } elseif (($mode & 0004) !== 0) {
                // Without a common group the web server or the console could not read the keys any more
                yield self::finding($file === $keyFile && !$this->keyFile?->isTooOpen() ? 'shared' : 'readable', Severity::Hint, $file);
            }
        }
    }

    /**
     * Only the directories themselves: looking into all of them would take minutes.
     *
     * @return iterable<CheckFinding>
     */
    public function codePermissions(): iterable
    {
        foreach (self::CODE as $file) {
            $mode = $this->mode($file);
            if ($mode === false) {
                yield self::finding('unknown', Severity::Unknown, $file);
            } elseif ($mode !== null && ($mode & 0002) !== 0) {
                yield self::finding('writable', Severity::Error, $file);
            }
        }
    }

    /**
     * Copies and backups that anyone may be able to download. Only the directory of the shop itself.
     *
     * @return iterable<CheckFinding>
     */
    public function leftovers(): iterable
    {
        $names = @scandir($this->rootDir);
        if ($names === false) {
            yield CheckFinding::of('unknown', Severity::Unknown);

            return;
        }
        foreach ($names as $name) {
            if (str_ends_with(strtolower($name), '.dist') || preg_match(self::LEFTOVER, $name) !== 1 || !is_file($this->rootDir . '/' . $name)) {
                continue;
            }
            yield self::finding('leftover', Severity::Warning, $name);
        }
    }

    /**
     * @return int|false|null null if the file does not exist, false if the permissions cannot be told
     */
    private function mode(string $file): int|false|null
    {
        return self::modeOf($this->rootDir . '/' . $file);
    }

    private static function modeOf(string $path): int|false|null
    {
        if (!file_exists($path)) {
            return null;
        }

        return \DIRECTORY_SEPARATOR === '\\' ? false : @fileperms($path);
    }

    private static function finding(string $code, Severity $severity, string $file): CheckFinding
    {
        // Names of files may be of any length and have any bytes
        return new CheckFinding(substr($code, 0, 8) . '-' . sha1($file), $severity, $code, label: mb_substr(mb_scrub($file, 'UTF-8'), 0, 255));
    }
}
