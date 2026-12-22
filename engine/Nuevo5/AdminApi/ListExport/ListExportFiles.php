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

namespace Nuevo5\AdminApi\ListExport;

use Generator;
use JsonException;
use RuntimeException;

/**
 * Files of the list exports below var/nuevo5/list-exports (not reachable from the web, readable only by the user of
 * the shop): "<id>.jsonl" while the rows are collected, then "<id>.csv" or "<id>.xlsx".
 */
final class ListExportFiles
{
    private const EXTENSIONS = ['jsonl', 'csv', 'xlsx'];

    public function __construct(private readonly string $directory)
    {
    }

    public static function fromProjectDirectory(string $projectDirectory): self
    {
        return new self(rtrim($projectDirectory, '/') . '/var/nuevo5/list-exports');
    }

    public function path(int $exportId, string $extension): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('The directory of the list exports cannot be created.');
        }

        return $this->directory . '/' . $exportId . '.' . $extension;
    }

    /**
     * Adds rows behind the first $size bytes and answers the new size. Bytes behind $size come from a step that
     * was interrupted before it was recorded; its rows are read again.
     *
     * @param list<list<string|int|float|null>> $rows
     */
    public function append(int $exportId, int $size, array $rows): int
    {
        $path = $this->path($exportId, 'jsonl');
        $handle = @fopen($path, 'cb');
        if ($handle === false) {
            throw new RuntimeException('The file of a list export cannot be written.');
        }
        try {
            @chmod($path, 0600);
            if ((int) (fstat($handle)['size'] ?? 0) < $size) {
                throw new RuntimeException('The file of a list export is incomplete.');
            }
            ftruncate($handle, max(0, $size));
            fseek($handle, $size);
            $lines = '';
            foreach ($rows as $row) {
                $lines .= json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
            }
            if (fwrite($handle, $lines) !== \strlen($lines) || !fflush($handle)) {
                throw new RuntimeException('The file of a list export cannot be written.');
            }

            return $size + \strlen($lines);
        } finally {
            fclose($handle);
        }
    }

    /**
     * The collected rows, one at a time.
     *
     * @return Generator<int, list<string|int|float|null>>
     */
    public function rows(int $exportId): Generator
    {
        $handle = @fopen($this->path($exportId, 'jsonl'), 'rb');
        if ($handle === false) {
            throw new RuntimeException('The file of a list export cannot be read.');
        }
        try {
            while (($line = fgets($handle)) !== false) {
                try {
                    $row = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
                } catch (JsonException $exception) {
                    throw new RuntimeException('The file of a list export is damaged.', 0, $exception);
                }
                $cells = [];
                foreach (\is_array($row) ? $row : [] as $value) {
                    $cells[] = \is_string($value) || \is_int($value) || \is_float($value) ? $value : null;
                }
                yield $cells;
            }
        } finally {
            fclose($handle);
        }
    }

    public function deleteCollected(int $exportId): void
    {
        $path = $this->path($exportId, 'jsonl');
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function delete(int $exportId): void
    {
        foreach (self::EXTENSIONS as $extension) {
            $path = $this->path($exportId, $extension);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Deletes files last written before $before, e.g. of exports whose record is gone.
     */
    public function deleteOlderThan(int $before): int
    {
        $deleted = 0;
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            if (is_file($file) && (int) @filemtime($file) < $before && @unlink($file)) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
