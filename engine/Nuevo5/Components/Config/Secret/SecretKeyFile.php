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

namespace Nuevo5\Components\Config\Secret;

use SensitiveParameter;

/**
 * File with the keys next to config.php (config_secrets.php) or at the place config.php names (nuevo5_secrets.key_file).
 *
 * It is read as text: a changed file is valid at once, whatever OPcache does. As a PHP file it shows nothing if a web
 * server delivers it. Whoever reads config.php must be able to read it, and nobody else: it gets the same owner, group
 * and rights to read. If that is not possible, only its owner may read it, or nothing is written if somebody else needs it.
 * If config.php is readable for all users of the server, the key file is not, unless the web server or the console could
 * then not read it any more.
 */
final class SecretKeyFile
{
    public const NAME = 'config_secrets.php';

    public const OK = 'ok';
    public const MISSING = 'missing';
    public const UNREADABLE = 'unreadable';
    public const INVALID = 'invalid';

    private const HEAD = "<?php exit; // Keys for stored passwords. Keep them secret, back them up apart from the database. ?>\n";

    private const MAX_BYTES = 65536;

    /**
     * The web server and the console write here: the owners tell who they are.
     */
    private const RUNTIME = ['var/cache', 'var/log', 'web/cache', 'media/temp', 'files/documents', 'files/downloads'];

    private readonly string $rootDir;

    /**
     * @param string|null $configured path from config.php
     */
    public function __construct(
        string $rootDir,
        private readonly string $environment,
        private readonly ?string $configured = null,
    ) {
        $this->rootDir = rtrim($rootDir, '/');
    }

    /**
     * If config.php is a link (releases with a shared directory), the file belongs next to its target.
     */
    public function path(): string
    {
        if ($this->configured !== null && $this->configured !== '') {
            return $this->configured;
        }
        $path = $this->rootDir . '/' . self::NAME;
        $config = $this->configFile();
        $target = $config !== null && is_link($config) ? realpath($config) : false;

        return $target === false || is_file($path) ? $path : \dirname($target) . '/' . self::NAME;
    }

    /**
     * @return self::OK|self::MISSING|self::UNREADABLE|self::INVALID
     */
    public function state(): string
    {
        $path = $this->path();
        clearstatcache(true, $path);
        if (!file_exists($path)) {
            return self::MISSING;
        }
        $text = @file_get_contents($path, false, null, 0, self::MAX_BYTES);

        return $text === false ? self::UNREADABLE : ($this->parse($text) === null ? self::INVALID : self::OK);
    }

    /**
     * Null if the file is missing, unreadable or damaged ({@see self::state()}).
     */
    public function read(): ?SecretKeyRing
    {
        $path = $this->path();
        $text = is_file($path) ? @file_get_contents($path, false, null, 0, self::MAX_BYTES) : false;

        return $text === false ? null : $this->parse($text);
    }

    /**
     * Replaces the file in one step and reads it back.
     *
     * @throws SecretKeyException if that is not safely possible; the file is then as before
     */
    public function write(#[SensitiveParameter] SecretKeyRing $ring): void
    {
        $path = $this->path();
        $directory = \dirname($path);
        if (is_link($path)) {
            throw new SecretKeyException(\sprintf('"%s" is a link. Change the keys at its target.', basename($path)));
        }
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new SecretKeyException('The directory for the key file cannot be written to.');
        }
        $temporary = $directory . '/.' . basename($path, '.php') . '-' . bin2hex(random_bytes(8)) . '.php';
        $handle = @fopen($temporary, 'x');
        if ($handle === false) {
            throw new SecretKeyException('The key file cannot be created.');
        }
        try {
            // Nobody else may read it before the owner is right
            if (\DIRECTORY_SEPARATOR !== '\\' && !@chmod($temporary, 0600)) {
                throw new SecretKeyException('The rights of the key file cannot be set.');
            }
            $text = self::HEAD . json_encode($ring->toArray(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) . "\n";
            $written = fwrite($handle, $text) === \strlen($text) && fflush($handle) && fsync($handle);
            fclose($handle);
            if (!$written) {
                throw new SecretKeyException('The key file cannot be written.');
            }
            $this->protect($temporary);
            if (@file_get_contents($temporary) !== $text || !@rename($temporary, $path)) {
                throw new SecretKeyException('The key file cannot be written.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
        clearstatcache(true, $path);
        if ($this->read()?->toArray() !== $ring->toArray()) {
            throw new SecretKeyException('The key file cannot be read back.');
        }
    }

    /**
     * Whether other users of the server can read the file although nobody needs that.
     */
    public function isTooOpen(): bool
    {
        $path = $this->path();
        clearstatcache(true, $path);
        $mode = \DIRECTORY_SEPARATOR === '\\' || !is_file($path) ? 0 : (int) @fileperms($path);

        return ($mode & 0004) !== 0 && $this->isEnough($path, $mode & 0770);
    }

    /**
     * Takes away the right to read from other users if nobody needs it. Without the right to do so the file stays as it is.
     */
    public function restrict(): void
    {
        if ($this->isTooOpen()) {
            @chmod($this->path(), (int) @fileperms($this->path()) & 0770);
        }
    }

    /**
     * Gives the file the owner and the group of config.php and the rights to read, but none for other users.
     */
    private function protect(string $file): void
    {
        $config = $this->configFile();
        if ($config === null) {
            throw new SecretKeyException('Without a config.php nobody can tell who has to read the key file. Enter the key in the configuration instead.');
        }
        if (\DIRECTORY_SEPARATOR === '\\') {
            return;
        }
        $configMode = (int) @fileperms($config);
        $mode = $configMode & 0640 | 0600;
        $owner = @fileowner($config);
        $group = @filegroup($config);
        if (@filegroup($file) !== $group) {
            @chgrp($file, (int) $group);
        }
        if (@fileowner($file) !== $owner) {
            @chown($file, (int) $owner);
        }
        clearstatcache(true, $file);
        if (($configMode & 0004) !== 0) {
            // Readable for all: then neither owner nor group matter
            $mode = $this->isEnough($file, $mode) ? $mode : 0644;
        } elseif (@fileowner($file) !== $owner || (($mode & 0040) !== 0 && @filegroup($file) !== $group)) {
            // Never open it to another group: its owner alone, if nobody else needs it
            $mode = 0600;
            if (!$this->isEnough($file, $mode) || $this->mayGroupWrite((int) $group)) {
                throw new SecretKeyException('The shop could not read the key file: run the command as the user who owns config.php.');
            }
        }
        if (!@chmod($file, $mode)) {
            throw new SecretKeyException('The rights of the key file cannot be set.');
        }
    }

    /**
     * Whether every user who needs the file could read it with these rights: the owner of config.php, this process, the
     * owner of the shop's files (the console usually runs as this user) and the other one of web server and console, as
     * far as their files show who that is.
     */
    private function isEnough(string $file, int $mode): bool
    {
        $config = $this->configFile();
        $owner = $config === null ? false : @fileowner($config);
        $self = self::userId();
        if ($owner === false || $self === null) {
            return false;
        }
        $program = @fileowner($this->rootDir . '/shopware.php');
        $users = $program === false ? [$owner, $self] : [$owner, $self, $program];
        $isUnknown = false;
        foreach (self::RUNTIME as $directory) {
            $path = $this->rootDir . '/' . $directory;
            if (!is_dir($path)) {
                continue;
            }
            $users[] = (int) @fileowner($path);
            // The web server itself knows who it is
            $isUnknown = $isUnknown || (\PHP_SAPI === 'cli' && ((int) @fileperms($path) & 0002) !== 0);
            foreach (\array_slice(@scandir($path) ?: [], 0, 500) as $name) {
                if ($name !== '.' && $name !== '..') {
                    $users[] = (int) @fileowner($path . '/' . $name);
                }
            }
        }
        // The administrator reads everything
        $users = array_diff(array_unique($users), [0]);
        if ($isUnknown && array_diff($users, [$owner, $self]) === []) {
            // Everybody may write there, perhaps because the web server is somebody else
            return false;
        }
        foreach ($users as $user) {
            if ($user !== @fileowner($file) && (($mode & 0040) === 0 || !self::isInGroup($user, (int) @filegroup($file)))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the group of config.php may write where the web server writes. On the console that means the web server may
     * be in this group although it has not left any files yet. The web server itself knows who it is.
     */
    private function mayGroupWrite(int $group): bool
    {
        foreach (\PHP_SAPI === 'cli' ? self::RUNTIME : [] as $directory) {
            $path = $this->rootDir . '/' . $directory;
            if (is_dir($path) && @filegroup($path) === $group && ((int) @fileperms($path) & 0020) !== 0) {
                return true;
            }
        }

        return false;
    }

    private static function userId(): ?int
    {
        if (\function_exists('posix_geteuid')) {
            return posix_geteuid();
        }
        $handle = @tmpfile();

        return $handle === false ? null : (fstat($handle)['uid'] ?? null);
    }

    private static function isInGroup(int $user, int $group): bool
    {
        if (!\function_exists('posix_getpwuid') || !\function_exists('posix_getgrgid')) {
            return false;
        }
        if ($user === posix_geteuid()) {
            return $group === posix_getegid() || \in_array($group, posix_getgroups() ?: [], true);
        }
        $entry = posix_getpwuid($user);

        return $entry !== false && ($entry['gid'] === $group || \in_array($entry['name'], posix_getgrgid($group)['members'] ?? [], true));
    }

    private function configFile(): ?string
    {
        foreach (['config_' . $this->environment . '.php', 'config.php'] as $name) {
            if (is_file($this->rootDir . '/' . $name)) {
                return $this->rootDir . '/' . $name;
            }
        }

        return null;
    }

    private function parse(#[SensitiveParameter] string $text): ?SecretKeyRing
    {
        $start = strpos($text, "\n");
        $data = str_starts_with($text, '<?php exit;') && $start !== false ? json_decode(substr($text, $start), true) : null;

        return \is_array($data) ? SecretKeyRing::fromArray($data) : null;
    }
}
