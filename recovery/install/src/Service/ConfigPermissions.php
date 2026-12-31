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

namespace Shopware\Recovery\Install\Service;

/**
 * Takes the right to read config.php from all other users of the server (640), if the web server, the console and the
 * owner of the files can still read it then.
 *
 * In the browser the web server itself writes the file. On the console nothing tells for sure which user it has: the
 * rights only change if the directories it writes into show it. Otherwise the file stays as it is, and
 * {@see self::hint()} names the command for it.
 */
final class ConfigPermissions
{
    private const MODE = 0640;

    /**
     * The web server has to write into them, so they show which user it is
     */
    private const WRITABLE = ['var/cache', 'web/cache', 'files', 'media'];

    /**
     * Users of web servers in the usual distributions
     */
    private const WEB_USERS = ['www-data', 'apache', 'nginx', 'http', 'httpd', 'wwwrun', '_www', 'www'];

    public function __construct(
        private readonly string $shopPath,
        private readonly bool $isConsole = \PHP_SAPI === 'cli',
    ) {
    }

    public function restrict(string $file): void
    {
        clearstatcache();
        if (!$this->isOpen($file)) {
            return;
        }
        $mode = (int) @fileperms($file);
        $group = $this->isConsole ? $this->sharedGroup($file) : @filegroup($file);
        if ($group === false || !$this->isReadableForAll($file, $group)) {
            return;
        }
        if ($group !== @filegroup($file) && !@chgrp($file, $group)) {
            return;
        }
        // Refused if the file belongs to another user, then it stays as it is
        @chmod($file, $mode & self::MODE);
    }

    /**
     * What is left to do by hand if other users of the server can still read the file, empty if nothing is.
     *
     * @return list<string>
     */
    public function hint(string $file): array
    {
        clearstatcache();
        if (!$this->isConsole || !$this->isOpen($file)) {
            return [];
        }
        $path = escapeshellarg($file);
        $data = $this->webUsers() !== [] ? posix_getpwuid($this->webUsers()[0]) : false;
        $data = $data !== false ? posix_getgrgid($data['gid']) : false;
        $group = $data !== false ? $data['name'] : 'GROUP_OF_THE_WEB_SERVER';
        $lines = [
            'Other users of this server can read config.php. As soon as the files have their final owner, run:',
            sprintf('  chgrp %s %s && chmod 640 %s', $group, $path, $path),
            sprintf('Replace "%s" if PHP runs with another group in the web server.', $group),
        ];
        if (self::currentUser() !== 0) {
            $lines[] = 'If PHP runs with your own user there, this is enough:';
            $lines[] = '  chmod 640 ' . $path;
        }

        return $lines;
    }

    /**
     * Whether the directories show which user the web server has, and that owner and group of config.php are enough for it.
     *
     * @param int                                            $user        user on the console
     * @param array{owner: int, group: int}                  $file        config.php
     * @param int                                            $shopOwner   owner of the files of the shop
     * @param list<array{owner: int, group: int, mode: int}> $directories the web server writes into them
     * @param list<int>                                      $webUsers    known users of web servers on this system
     * @param callable(int $user, int $group): bool          $isMember
     */
    public static function isProven(int $user, array $file, int $shopOwner, array $directories, array $webUsers, callable $isMember): bool
    {
        // root usually hands the files over to another user afterwards
        if ($user === 0 || $directories === []) {
            return false;
        }
        $canRead = static fn (int $reader): bool => $reader === $file['owner'] || $isMember($reader, $file['group']);
        foreach ($directories as $directory) {
            // Any user may write here: nothing tells which one the web server has
            if (($directory['mode'] & 0002) !== 0) {
                return false;
            }
            $owner = $directory['owner'];
            // Handed over to another user than the rest of the shop, or to a known one
            if ($owner !== 0 && $owner !== $file['owner'] && ($owner !== $shopOwner || \in_array($owner, $webUsers, true))) {
                if (!$canRead($owner)) {
                    return false;
                }
                continue;
            }
            // Shared with the group of the web server
            $members = array_filter($webUsers, static fn (int $webUser): bool => $webUser !== $file['owner'] && $isMember($webUser, $directory['group']));
            if (($directory['mode'] & 0020) === 0 || $directory['group'] !== $file['group'] || $members === []) {
                // Perhaps the web server has the user of the console, perhaps the owner changes later
                return false;
            }
        }

        return true;
    }

    /**
     * Whether other users than owner and group have rights. Windows has no such rights.
     */
    private function isOpen(string $file): bool
    {
        $mode = @fileperms($file);

        return \DIRECTORY_SEPARATOR !== '\\' && $mode !== false && ($mode & 0777 & ~self::MODE) !== 0;
    }

    /**
     * Whether the owner of the file and this group are enough
     */
    private function isReadableForAll(string $file, int $group): bool
    {
        $owner = @fileowner($file);
        $shopOwner = @fileowner($this->shopPath . '/shopware.php');
        if ($owner === false || $shopOwner === false) {
            return false;
        }
        // Console and FTP use the owner of the shop
        if ($shopOwner !== $owner && !self::isMember($shopOwner, $group)) {
            return false;
        }
        if (!$this->isConsole) {
            // The web server itself has written the file
            return true;
        }
        $user = self::currentUser();

        return $user !== null && self::isProven(
            $user,
            ['owner' => $owner, 'group' => $group],
            $shopOwner,
            $this->writableDirectories(),
            $this->webUsers(),
            self::isMember(...)
        );
    }

    /**
     * The new file has the main group of the user on the console, not always the one shared with the web server.
     */
    private function sharedGroup(string $file): int|false
    {
        $groups = [];
        foreach ($this->writableDirectories() as $directory) {
            if (($directory['mode'] & 0020) !== 0) {
                $groups[$directory['group']] = true;
            }
        }

        return \count($groups) === 1 ? (int) array_key_first($groups) : @filegroup($file);
    }

    /**
     * @return list<array{owner: int, group: int, mode: int}>
     */
    private function writableDirectories(): array
    {
        $directories = [];
        foreach (self::WRITABLE as $name) {
            $directory = $this->shopPath . '/' . $name;
            if (is_dir($directory)) {
                $directories[] = ['owner' => (int) @fileowner($directory), 'group' => (int) @filegroup($directory), 'mode' => (int) @fileperms($directory)];
            }
        }

        return $directories;
    }

    /**
     * @return list<int>
     */
    private function webUsers(): array
    {
        if (!\function_exists('posix_getpwnam') || !\function_exists('posix_getpwuid') || !\function_exists('posix_getgrgid')) {
            return [];
        }
        $users = [];
        foreach (self::WEB_USERS as $name) {
            $data = posix_getpwnam($name);
            if ($data !== false) {
                $users[] = $data['uid'];
            }
        }

        return $users;
    }

    private static function currentUser(): ?int
    {
        return \function_exists('posix_geteuid') ? posix_geteuid() : null;
    }

    private static function isMember(int $user, int $group): bool
    {
        if (!\function_exists('posix_getpwuid') || !\function_exists('posix_getgrgid')) {
            return false;
        }
        $data = posix_getpwuid($user);

        return $data !== false && ($data['gid'] === $group || \in_array($data['name'], posix_getgrgid($group)['members'] ?? [], true));
    }
}
