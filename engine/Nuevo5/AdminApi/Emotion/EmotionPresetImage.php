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

namespace Nuevo5\AdminApi\Emotion;

use Nuevo5\AdminApi\Media\MediaLibrary;

/**
 * Pictures of presets as the page can show them: embedded data, media, and files a plugin brings with it. Everything
 * else (addresses of other servers, other files of the server) is left out; paths of the server are never named.
 */
final class EmotionPresetImage
{
    private const TYPES = ['gif' => 'gif', 'jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'svg' => 'svg+xml', 'webp' => 'webp'];

    /**
     * Directories with plugins
     */
    private const DIRECTORIES = ['custom', 'engine/Shopware/Plugins'];

    /**
     * Larger files would make the list slow; a preview does not need them
     */
    private const MAX_BYTES = 1048576;

    public function __construct(private readonly MediaLibrary $media, private readonly string $rootDirectory)
    {
    }

    /**
     * @param list<mixed> $images stored values
     *
     * @return array<string, string> source for <img> by the stored value, only those that can be shown
     */
    public function sources(array $images): array
    {
        $images = array_values(array_unique(array_filter($images, static fn (mixed $image): bool => \is_string($image) && $image !== '')));
        $paths = array_values(array_filter($images, static fn (string $image): bool => str_starts_with($image, 'media/')));
        $media = $this->media->byPaths($paths);
        $sources = [];
        foreach ($images as $image) {
            $source = match (true) {
                preg_match('~^data:image/(?:gif|jpe?g|png|svg\+xml|webp)[;,]~i', $image) === 1 => $image,
                str_starts_with($image, 'media/') => $media[$image]['path'] ?? $media[$image]['url'] ?? null,
                default => $this->pluginFile($image),
            };
            if ($source !== null) {
                $sources[$image] = $source;
            }
        }

        return $sources;
    }

    private function pluginFile(string $image): ?string
    {
        $path = (string) preg_replace('#^file://#', '', $image);
        $type = self::TYPES[strtolower(pathinfo($path, \PATHINFO_EXTENSION))] ?? null;
        if ($type === null || preg_match('~^[a-z][a-z0-9+.-]*:~i', $path) === 1 || str_contains($path, "\0")) {
            return null;
        }
        $root = rtrim($this->rootDirectory, '/');
        $real = realpath($path) ?: realpath($root . '/' . ltrim($path, '/'));
        if ($real === false || !is_file($real) || filesize($real) > self::MAX_BYTES) {
            return null;
        }
        foreach (self::DIRECTORIES as $directory) {
            $directory = realpath($root . '/' . $directory);
            if ($directory !== false && str_starts_with($real, $directory . \DIRECTORY_SEPARATOR)) {
                $content = file_get_contents($real);

                return $content !== false ? 'data:image/' . $type . ';base64,' . base64_encode($content) : null;
            }
        }

        return null;
    }
}
