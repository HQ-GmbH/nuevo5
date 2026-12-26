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

namespace Nuevo5\Components\DependencyInjection;

use Symfony\Component\Config\ConfigCache;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Config\Resource\ReflectionClassResource;
use Symfony\Component\Config\Resource\ResourceInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Cache of the container that checks its source files without reading Symfony's description of about 1,000 resources.
 *
 * Symfony considers a file or a class fresh as long as none of its files is newer than the cache. The list of these files
 * is enough for that and stays in the OPcache. Only if a file is newer or missing, Symfony decides as before. The same
 * holds for files whose existence matters, such as the extension.json that many plugins do not have.
 *
 * Most of the files are PHP classes. PHP itself looks for changes in them only every two seconds (opcache.revalidate_freq),
 * so between two requests within this time they are not checked again. All other files are checked in every request.
 */
class ContainerCache extends ConfigCache
{
    private const SECONDS_BETWEEN_CLASS_CHECKS = 2;

    public function isFresh(): bool
    {
        return $this->allFilesAreOlder() || parent::isFresh();
    }

    /**
     * @param array<ResourceInterface>|null $metadata
     */
    public function write(string $content, ?array $metadata = null): void
    {
        $filesystem = new Filesystem();
        // An old list must not describe the new container
        $filesystem->remove($this->listFile());
        parent::write($content, $metadata);

        $files = self::files($metadata ?? []);
        if ($files === null) {
            return;
        }
        try {
            $filesystem->dumpFile($this->listFile(), '<?php return ' . var_export($files, true) . ";\n");
            $filesystem->chmod($this->listFile(), 0666, umask());
        } catch (IOException) {
            // Without the list Symfony checks the resources
        }
        if (\function_exists('opcache_invalidate') && filter_var(\ini_get('opcache.enable'), FILTER_VALIDATE_BOOL)) {
            @opcache_invalidate($this->listFile(), true);
        }
    }

    private function allFilesAreOlder(): bool
    {
        $time = @filemtime($this->getPath());
        $list = $time === false || !is_file($this->listFile()) ? null : @include $this->listFile();
        if (!isset($list['files'], $list['classes'], $list['existence']) || !self::areOlder($list['files'], $time)) {
            return false;
        }
        foreach ($list['existence'] as $file => $exists) {
            if (file_exists((string) $file) !== $exists) {
                return false;
            }
        }

        $checked = \function_exists('apcu_enabled') && apcu_enabled() ? 'nuevo5-container-' . $time . '-' . $this->getPath() : null;
        if ($checked !== null && apcu_exists($checked)) {
            return true;
        }
        if (!self::areOlder($list['classes'], $time)) {
            return false;
        }
        if ($checked !== null) {
            apcu_store($checked, true, self::SECONDS_BETWEEN_CLASS_CHECKS);
        }

        return true;
    }

    /**
     * @param list<string> $files
     */
    private static function areOlder(array $files, int $time): bool
    {
        foreach ($files as $file) {
            $changed = @filemtime($file);
            if ($changed === false || $changed > $time) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<ResourceInterface> $resources
     *
     * @return array{files: list<string>, classes: list<string>, existence: array<string, bool>}|null null: there are resources that need more than the age of files
     */
    private static function files(array $resources): ?array
    {
        $files = $classes = $existence = [];
        foreach ($resources as $resource) {
            if ($resource instanceof FileResource) {
                $files[$resource->getResource()] = true;
            } elseif ($resource instanceof ReflectionClassResource) {
                $classes += array_fill_keys(array_keys($resource->__serialize()['files']), true);
            } elseif ($resource instanceof FileExistenceResource) {
                $existence[$resource->getResource()] = $resource->__serialize()['exists'];
            } else {
                return null;
            }
        }

        return [
            'files' => array_map('strval', array_keys($files)),
            'classes' => array_map('strval', array_keys(array_diff_key($classes, $files))),
            'existence' => $existence,
        ];
    }

    private function listFile(): string
    {
        return $this->getPath() . '.files.php';
    }
}
