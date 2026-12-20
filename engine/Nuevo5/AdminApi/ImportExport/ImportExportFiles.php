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

namespace Nuevo5\AdminApi\ImportExport;

use DateTimeImmutable;
use JsonException;

/**
 * Files of the article import and export in the directory of {@see ImportExportSettings} (outside the web root).
 *
 * - Uploads: "upload-<id>.<csv|xlsx>" with "upload-<id>.json" (owner, original name, format, time). The id is
 *   random (32 hex characters); only the owner (backend user or access key) can use an upload. An upload is deleted
 *   when its rows have been taken into a run, otherwise after {@see self::MAX_AGE} seconds.
 * - Exports: "export-<run id>.<csv|xlsx>" (and "export-<run id>.jsonl" while the run collects its rows), deleted
 *   after {@see self::MAX_AGE} seconds or with the run.
 */
final class ImportExportFiles
{
    public const MAX_AGE = 86400;

    private const ID = '/^[0-9a-f]{32}$/';

    public function __construct(private readonly ImportExportSettings $settings)
    {
    }

    /**
     * Keeps an uploaded file and answers its id.
     */
    public function storeUpload(string $source, string $originalName, string $format, string $owner, bool $move): string
    {
        $id = bin2hex(random_bytes(16));
        $directory = $this->settings->directory();
        $target = $directory . '/upload-' . $id . '.' . $format;
        $ok = $move ? @move_uploaded_file($source, $target) || @rename($source, $target) : @copy($source, $target);
        if (!$ok) {
            throw new TableException('write', 'The file cannot be stored.');
        }
        @chmod($target, 0600);
        $meta = ['owner' => $owner, 'name' => mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 200), 'format' => $format, 'createdAt' => (new DateTimeImmutable())->format(DATE_ATOM)];
        file_put_contents($directory . '/upload-' . $id . '.json', (string) json_encode($meta, JSON_UNESCAPED_UNICODE));

        return $id;
    }

    /**
     * Path, original name and format of an upload of $owner, or null.
     *
     * @return array{path: string, name: string, format: string}|null
     */
    public function upload(string $id, string $owner): ?array
    {
        if (preg_match(self::ID, $id) !== 1) {
            return null;
        }
        $directory = $this->settings->directory();
        $metaFile = $directory . '/upload-' . $id . '.json';
        if (!is_file($metaFile)) {
            return null;
        }
        try {
            $meta = json_decode((string) file_get_contents($metaFile), true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!\is_array($meta) || ($meta['owner'] ?? null) !== $owner || !\in_array($meta['format'] ?? null, TableReader::FORMATS, true)) {
            return null;
        }
        $path = $directory . '/upload-' . $id . '.' . $meta['format'];

        return is_file($path) ? ['path' => $path, 'name' => (string) ($meta['name'] ?? ''), 'format' => (string) $meta['format']] : null;
    }

    public function deleteUpload(string $id): void
    {
        if (preg_match(self::ID, $id) !== 1) {
            return;
        }
        foreach (glob($this->settings->directory() . '/upload-' . $id . '.*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * Path of the file of an export run (format "csv", "xlsx" or "jsonl" for the collected rows).
     */
    public function exportPath(int $runId, string $format): string
    {
        return $this->settings->directory() . '/export-' . $runId . '.' . $format;
    }

    public function deleteExport(int $runId): void
    {
        foreach (['csv', 'xlsx', 'jsonl'] as $format) {
            $path = $this->exportPath($runId, $format);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Deletes uploads and exports older than {@see self::MAX_AGE} and export files whose run no longer exists.
     *
     * @param callable(int): bool $runExists
     *
     * @return int files deleted
     */
    public function cleanup(callable $runExists, ?int $now = null): int
    {
        $now ??= time();
        $deleted = 0;
        $directory = $this->settings->directory();
        foreach (array_merge(glob($directory . '/upload-*') ?: [], glob($directory . '/export-*') ?: []) as $file) {
            $name = basename($file);
            $old = (int) @filemtime($file) < $now - self::MAX_AGE;
            $orphan = preg_match('/^export-(\d+)\./', $name, $match) === 1 && !$runExists((int) $match[1]);
            if (($old || $orphan) && @unlink($file)) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
