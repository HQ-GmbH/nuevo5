<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Filesystem;

use InvalidArgumentException;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\StorageAttributes;
use Nuevo5\Components\Filesystem\LegacyFilesystemMethods;
use RuntimeException;

/**
 * Filesystem restricted to a directory of another filesystem (sitemaps, filesystems of plugins). nuevo5: Flysystem 3
 * ({@see FilesystemOperator}); the methods of Flysystem 1 remain as bridge for plugins ({@see LegacyFilesystemMethods}).
 */
class PrefixFilesystem implements FilesystemOperator
{
    use LegacyFilesystemMethods;

    /**
     * @var FilesystemOperator
     */
    private $filesystem;

    /**
     * @var string
     */
    private $prefix;

    /**
     * @param string $prefix
     */
    public function __construct(FilesystemOperator $filesystem, $prefix)
    {
        if (empty($prefix)) {
            throw new InvalidArgumentException('The prefix must not be empty.');
        }

        $this->filesystem = $filesystem;
        $this->prefix = $this->normalizePrefix($prefix);
    }

    public function fileExists(string $location): bool
    {
        return $this->filesystem->fileExists($this->prefixPath($location));
    }

    public function directoryExists(string $location): bool
    {
        return $this->filesystem->directoryExists($this->prefixPath($location));
    }

    public function has(string $location): bool
    {
        return $this->filesystem->has($this->prefixPath($location));
    }

    public function read(string $location): string
    {
        return $this->filesystem->read($this->prefixPath($location));
    }

    public function readStream(string $location)
    {
        return $this->filesystem->readStream($this->prefixPath($location));
    }

    public function listContents(string $location = '', bool $deep = self::LIST_SHALLOW): DirectoryListing
    {
        return $this->filesystem->listContents($this->prefixPath($location), $deep)->map(
            fn (StorageAttributes $attributes): StorageAttributes => $attributes->withPath($this->stripPrefix($attributes->path()))
        );
    }

    public function lastModified(string $path): int
    {
        return $this->filesystem->lastModified($this->prefixPath($path));
    }

    public function fileSize(string $path): int
    {
        return $this->filesystem->fileSize($this->prefixPath($path));
    }

    public function mimeType(string $path): string
    {
        return $this->filesystem->mimeType($this->prefixPath($path));
    }

    public function visibility(string $path): string
    {
        return $this->filesystem->visibility($this->prefixPath($path));
    }

    /**
     * @param array<string, mixed> $config
     */
    public function write(string $location, string $contents, array $config = []): void
    {
        $this->filesystem->write($this->prefixPath($location), $contents, $config);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function writeStream(string $location, $contents, array $config = []): void
    {
        $this->filesystem->writeStream($this->prefixPath($location), $contents, $config);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->filesystem->setVisibility($this->prefixPath($path), $visibility);
    }

    public function delete(string $location): void
    {
        $this->filesystem->delete($this->prefixPath($location));
    }

    public function deleteDirectory(string $location): void
    {
        $this->filesystem->deleteDirectory($this->prefixPath($location));
    }

    /**
     * @param array<string, mixed> $config
     */
    public function createDirectory(string $location, array $config = []): void
    {
        $this->filesystem->createDirectory($this->prefixPath($location), $config);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function move(string $source, string $destination, array $config = []): void
    {
        $this->filesystem->move($this->prefixPath($source), $this->prefixPath($destination), $config);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function copy(string $source, string $destination, array $config = []): void
    {
        $this->filesystem->copy($this->prefixPath($source), $this->prefixPath($destination), $config);
    }

    /**
     * @param string $path
     *
     * @return string
     */
    public function stripPrefix($path)
    {
        $prefix = rtrim($this->prefix, '/');
        $path = (string) preg_replace('#^' . preg_quote($prefix, '#') . '#', '', $path);

        return ltrim($path, '/');
    }

    private function prefixPath(string $path): string
    {
        $this->checkPath($path);

        return $this->prefix . ltrim($path, '/');
    }

    private function normalizePrefix(string $prefix): string
    {
        return trim($prefix, '/') . '/';
    }

    /**
     * @throws RuntimeException
     */
    private function checkPath(string $path): void
    {
        if (!preg_match('#\.\./|\\0#msi', $path)) {
            return;
        }

        throw new RuntimeException('Path traversal is not allowed.');
    }
}
