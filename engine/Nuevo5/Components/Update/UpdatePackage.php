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

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;
use ZipArchive;

/**
 * The package on the disk: download in var/, check, unpack for the updater, start of the updater. Every step can break
 * off and goes on where it stopped.
 *
 * Nothing opens the ZIP file before its check sum is the one of the signed description.
 */
class UpdatePackage
{
    /**
     * Same places as in recovery/update/index.php.
     */
    public const UPDATER_FILE = 'files/update/update.json';

    private const UPDATER_DIRECTORY = 'files/update';
    private const PROGRESS = 'unpacked.json';
    private const INSTALLER = 'recovery/install';
    private const INSTALLER_LOCK = self::INSTALLER . '/data/install.lock';
    private const DENY = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";
    private const CHUNK = 262144;

    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly string $rootDir,
        private readonly string $workDirectory,
        private readonly UpdateSource $source,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * The updater is at work, the shop shows its maintenance page.
     */
    public function isRunning(): bool
    {
        return file_exists($this->rootDir . '/' . self::UPDATER_FILE);
    }

    /**
     * Bytes of the package that are here already.
     */
    public function size(UpdateManifest $manifest): int
    {
        clearstatcache();
        foreach ([$this->file($manifest), $this->file($manifest) . '.part'] as $file) {
            if (is_file($file)) {
                return (int) filesize($file);
            }
        }

        return 0;
    }

    public function isDownloaded(UpdateManifest $manifest): bool
    {
        return is_file($this->file($manifest));
    }

    /**
     * One step of the download. When the last byte is there, the package is checked; a wrong one is deleted at once.
     *
     * @param bool $preReleases whether the description came from the address of the pre-releases
     *
     * @throws UpdateException
     *
     * @return int bytes that are here now
     */
    public function download(UpdateManifest $manifest, int $seconds, bool $preReleases = false): int
    {
        if ($this->isDownloaded($manifest)) {
            return $manifest->size;
        }
        $this->prepareWorkDirectory();
        $this->removeOthers($manifest);
        $part = $this->file($manifest) . '.part';
        $bytes = $this->source->download($manifest, $part, microtime(true) + $seconds, $preReleases);
        if ($bytes < $manifest->size) {
            return $bytes;
        }
        $this->verify($manifest, $part);
        $this->contents($manifest, $part);
        $this->filesystem->rename($part, $this->file($manifest), true);

        return $manifest->size;
    }

    /**
     * Names of the files in the package.
     *
     * @throws UpdateException
     *
     * @return list<string>
     */
    public function files(UpdateManifest $manifest): array
    {
        $file = $this->file($manifest);
        if (!is_file($file)) {
            throw new UpdateException(UpdateException::NOT_DOWNLOADED, 'The package is not here.');
        }
        $this->verify($manifest, $file);

        return $this->contents($manifest, $file);
    }

    /**
     * @return array{done: int, total: int, complete: bool}
     */
    public function unpacked(UpdateManifest $manifest): array
    {
        $state = json_decode((string) @file_get_contents($this->workDirectory . '/' . self::PROGRESS), true);
        if (!\is_array($state) || ($state['sha256'] ?? null) !== $manifest->sha256 || !is_dir($this->rootDir . '/' . self::UPDATER_DIRECTORY . '/files')) {
            return ['done' => 0, 'total' => 0, 'complete' => false];
        }

        return ['done' => (int) $state['done'], 'total' => (int) $state['total'], 'complete' => $state['complete'] === true];
    }

    /**
     * One step of unpacking into files/update, where the updater takes the files from. Nothing there is used before
     * start().
     *
     * @throws UpdateException
     *
     * @return array{done: int, total: int, complete: bool}
     */
    public function unpack(UpdateManifest $manifest, int $seconds): array
    {
        $this->assertNotRunning();
        $until = microtime(true) + $seconds;
        $files = $this->files($manifest);
        $state = $this->unpacked($manifest);
        if ($state['complete']) {
            return $state;
        }
        $target = $this->rootDir . '/' . self::UPDATER_DIRECTORY;
        if ($state['total'] !== \count($files)) {
            $state = ['done' => 0, 'total' => \count($files), 'complete' => false];
            $this->prepareUpdaterDirectory($target);
            $this->storeProgress($manifest, $state);
        }

        $zip = new ZipArchive();
        if ($zip->open($this->file($manifest), ZipArchive::RDONLY) !== true) {
            throw new UpdateException(UpdateException::PACKAGE, 'The package cannot be read.');
        }
        try {
            while ($state['done'] < $state['total'] && microtime(true) < $until) {
                $this->write($zip, $files[$state['done']], $target . '/files');
                ++$state['done'];
            }
        } finally {
            $zip->close();
            $this->storeProgress($manifest, $state);
        }
        if ($state['done'] === $state['total']) {
            $assets = $target . '/files/' . PackageContents::ASSETS;
            if (is_dir($assets)) {
                $this->filesystem->rename($assets, $target . '/' . PackageContents::ASSETS);
            }
            $state['complete'] = true;
            $this->storeProgress($manifest, $state);
        }

        return $state;
    }

    /**
     * Hands over to the updater: its own new files first, then the file that makes the shop show the maintenance page.
     * The updater only lets in who has the code, or the console of the server.
     *
     * @throws UpdateException
     *
     * @return string code for the updater
     */
    public function start(UpdateManifest $manifest, string $locale, string $returnPath): string
    {
        $this->assertNotRunning();
        $this->files($manifest);
        if (!$this->unpacked($manifest)['complete']) {
            throw new UpdateException(UpdateException::NOT_UNPACKED, 'The package is not unpacked.');
        }
        $code = bin2hex(random_bytes(32));
        $target = $this->rootDir . '/' . self::UPDATER_DIRECTORY;
        try {
            if (is_dir($target . '/files/' . self::INSTALLER) && !is_file($this->rootDir . '/' . self::INSTALLER_LOCK)) {
                // The operator may have deleted the installer: it comes back closed, never open
                $this->filesystem->dumpFile($this->rootDir . '/' . self::INSTALLER_LOCK, date('YmdHi'));
            }
            $this->filesystem->mirror($target . '/files/recovery', $this->rootDir . '/recovery', null, ['override' => true]);
            $this->filesystem->dumpFile($this->rootDir . '/' . self::UPDATER_FILE, json_encode([
                'locale' => $locale,
                'version' => $manifest->version,
                'returnPath' => $returnPath,
                'accessHash' => hash('sha256', $code),
            ], JSON_THROW_ON_ERROR));
        } catch (Throwable $exception) {
            throw new UpdateException(UpdateException::NOT_WRITABLE, 'The updater could not be prepared: ' . $exception->getMessage(), $exception);
        }

        return $code;
    }

    /**
     * Check sum of the package whose files are still in files/update, null if there are none.
     */
    public function unpackedChecksum(): ?string
    {
        $state = json_decode((string) @file_get_contents($this->workDirectory . '/' . self::PROGRESS), true);

        return \is_array($state) && \is_string($state['sha256'] ?? null) ? $state['sha256'] : null;
    }

    /**
     * Deletes the package and what was unpacked, never while the updater is at work.
     *
     * @throws UpdateException
     * @throws IOException     if a file cannot be deleted
     */
    public function remove(): void
    {
        $this->assertNotRunning();
        $this->removeOthers(null);
        $directory = $this->rootDir . '/' . self::UPDATER_DIRECTORY;
        if (is_file($this->workDirectory . '/' . self::PROGRESS)) {
            // Only what this class has unpacked: files of a manual update stay
            $this->filesystem->remove([$directory . '/files', $directory . '/' . PackageContents::ASSETS, $this->workDirectory . '/' . self::PROGRESS]);
        }
    }

    private function file(UpdateManifest $manifest): string
    {
        return $this->workDirectory . '/' . $manifest->sha256 . '.zip';
    }

    /**
     * @throws UpdateException
     */
    private function verify(UpdateManifest $manifest, string $file): void
    {
        clearstatcache(true, $file);
        if (filesize($file) !== $manifest->size || !hash_equals($manifest->sha256, (string) hash_file('sha256', $file))) {
            $this->filesystem->remove($file);
            throw new UpdateException(UpdateException::PACKAGE, 'The package is not the one of the signed description and was deleted.');
        }
    }

    /**
     * @throws UpdateException
     *
     * @return list<string>
     */
    private function contents(UpdateManifest $manifest, string $file): array
    {
        try {
            return PackageContents::check($file, $manifest->version, $manifest->files, $manifest->unpackedSize);
        } catch (UpdateException $exception) {
            $this->filesystem->remove($file);
            throw $exception;
        }
    }

    private function write(ZipArchive $zip, string $name, string $target): void
    {
        $path = $target . '/' . $name;
        $this->filesystem->mkdir(\dirname($path));
        if (is_link($path)) {
            throw new UpdateException(UpdateException::NOT_WRITABLE, sprintf('"%s" is a link.', $name));
        }
        $stat = $zip->statName($name);
        $stream = $zip->getStream($name);
        $handle = $stream !== false ? @fopen($path, 'wb') : false;
        if ($stream === false || $handle === false) {
            throw new UpdateException($stream === false ? UpdateException::PACKAGE : UpdateException::NOT_WRITABLE, sprintf('"%s" could not be unpacked.', $name));
        }
        $written = 0;
        try {
            while (!feof($stream)) {
                $chunk = (string) fread($stream, self::CHUNK);
                if (@fwrite($handle, $chunk) !== \strlen($chunk)) {
                    throw new UpdateException(UpdateException::NOT_WRITABLE, sprintf('"%s" could not be written, maybe the disk is full.', $name));
                }
                $written += \strlen($chunk);
            }
        } finally {
            fclose($handle);
            fclose($stream);
        }
        if ($written !== ($stat['size'] ?? null)) {
            throw new UpdateException(UpdateException::PACKAGE, sprintf('"%s" is damaged in the package.', $name));
        }
    }

    /**
     * @param array{done: int, total: int, complete: bool} $state
     */
    private function storeProgress(UpdateManifest $manifest, array $state): void
    {
        $this->filesystem->dumpFile($this->workDirectory . '/' . self::PROGRESS, json_encode(['sha256' => $manifest->sha256] + $state, JSON_THROW_ON_ERROR));
    }

    private function prepareWorkDirectory(): void
    {
        try {
            $this->filesystem->mkdir($this->workDirectory, 0750);
            if (!is_file($this->workDirectory . '/.htaccess')) {
                $this->filesystem->dumpFile($this->workDirectory . '/.htaccess', self::DENY);
            }
        } catch (Throwable $exception) {
            throw new UpdateException(UpdateException::NOT_WRITABLE, 'The directory for updates cannot be created.', $exception);
        }
    }

    private function prepareUpdaterDirectory(string $target): void
    {
        if (is_link($target)) {
            throw new UpdateException(UpdateException::NOT_WRITABLE, 'The directory of the updater is a link.');
        }
        try {
            $this->filesystem->remove([$target . '/files', $target . '/' . PackageContents::ASSETS]);
            $this->filesystem->mkdir($target . '/files');
            // Files of the new version must not be reachable or run before they are at their place
            $this->filesystem->dumpFile($target . '/.htaccess', self::DENY);
        } catch (Throwable $exception) {
            throw new UpdateException(UpdateException::NOT_WRITABLE, 'The directory of the updater cannot be written.', $exception);
        }
    }

    private function removeOthers(?UpdateManifest $manifest): void
    {
        foreach (glob($this->workDirectory . '/*.zip*') ?: [] as $file) {
            if ($manifest === null || !str_starts_with(basename($file), $manifest->sha256 . '.zip')) {
                $this->filesystem->remove($file);
            }
        }
    }

    private function assertNotRunning(): void
    {
        if ($this->isRunning()) {
            throw new UpdateException(UpdateException::RUNNING, 'The updater is already at work.');
        }
    }
}
