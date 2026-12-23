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

use Closure;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use RuntimeException;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Emotion\EmotionExporterInterface;

/**
 * Export of a shopping world as a ZIP file that this backend, the Ext JS module and other shops can import.
 *
 * @phpstan-import-type Raw from EmotionFormat
 */
final class EmotionExport
{
    private const MAX_NAMED = 50;

    /**
     * @param Closure(): MediaServiceInterface $mediaService
     */
    public function __construct(
        private readonly EmotionReader $reader,
        private readonly EmotionExporterInterface $exporter,
        private readonly MediaLibrary $media,
        private readonly Closure $mediaService,
    ) {
    }

    /**
     * The file is already deleted, only the open stream still has its content: nothing stays behind if the client leaves
     * during the download.
     *
     * @return array{name: string, size: int, stream: resource}
     */
    public function export(int $id, bool $skipMissing): array
    {
        $raw = $this->reader->raw($id);
        if (!$skipMissing) {
            $missing = $this->missing($raw);
            if ($missing !== []) {
                throw new ProblemException(409, 'Conflict', 'Pictures or videos of the shopping world are missing. Repeat the request with "skipMissing": true to export without them.', extensions: [
                    'code' => 'media_missing',
                    'media' => \array_slice($missing, 0, self::MAX_NAMED),
                    'mediaCount' => \count($missing),
                ]);
            }
        }
        $file = $this->exporter->export($id);
        try {
            $stream = fopen($file, 'rb');
            $size = filesize($file);
        } finally {
            unlink($file);
        }
        if ($stream === false || $size === false) {
            throw new RuntimeException('The export cannot be read.');
        }

        return ['name' => (string) $raw['emotion']['name'], 'size' => $size, 'stream' => $stream];
    }

    /**
     * Paths the elements show without a medium or without its file.
     *
     * @param Raw $raw
     *
     * @return list<string>
     */
    private function missing(array $raw): array
    {
        $paths = array_values(array_filter(EmotionFormat::mediaPaths($raw, $this->reader->mediaTypes()), static fn (string $path): bool => trim($path) !== '0'));
        $media = $this->media->byPaths($paths);
        $service = ($this->mediaService)();

        return array_values(array_filter($paths, static fn (string $path): bool => !isset($media[$path]) || !$service->has((string) $media[$path]['file'])));
    }
}
