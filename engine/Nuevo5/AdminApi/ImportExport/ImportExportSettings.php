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

use RuntimeException;
use Shopware_Components_Config;

/**
 * Limits and storage of the import and export of articles (docs/ROADMAP.md, "Import und Export von Artikeln").
 *
 * The limits are basic settings (form "Artikel-Import und -Export", migration 3180): largest file in MB, rows of an
 * import, rows of an export. Invalid values count as the default; values are kept within minimum and maximum.
 *
 * Files are kept outside the web root in var/nuevo5/article-import-export/ of the shop (not reachable through the
 * web server, see docs/SYSTEMANFORDERUNGEN.md for nginx): uploads until their rows are taken into a run, export files
 * until they are downloaded or a day has passed ({@see ImportExportFiles}).
 */
final class ImportExportSettings
{
    public const MAX_FILE_SIZE = 'nuevo5ArticleImportMaxFileSize';

    public const MAX_IMPORT_ROWS = 'nuevo5ArticleImportMaxRows';

    public const MAX_EXPORT_ROWS = 'nuevo5ArticleExportMaxRows';

    /**
     * Images of the import may be downloaded from http/https addresses (migration 3182, default off).
     */
    public const IMAGE_URLS = 'nuevo5ArticleImportImageUrls';

    /**
     * Setting => [default, minimum, maximum]; the same values as migration 3180.
     */
    public const LIMITS = [
        self::MAX_FILE_SIZE => [20, 1, 500],
        self::MAX_IMPORT_ROWS => [10000, 1, 50000],
        self::MAX_EXPORT_ROWS => [10000, 1, 50000],
    ];

    public function __construct(
        private readonly Shopware_Components_Config $config,
        private readonly string $directory,
    ) {
    }

    /**
     * Directory of the files, relative to the project directory unless absolute.
     */
    public static function fromProjectDirectory(Shopware_Components_Config $config, string $projectDirectory): self
    {
        return new self($config, rtrim($projectDirectory, '/') . '/var/nuevo5/article-import-export');
    }

    /**
     * Largest file in bytes.
     */
    public function maxFileSize(): int
    {
        return $this->value(self::MAX_FILE_SIZE) * 1024 * 1024;
    }

    public function maxImportRows(): int
    {
        return $this->value(self::MAX_IMPORT_ROWS);
    }

    public function maxExportRows(): int
    {
        return $this->value(self::MAX_EXPORT_ROWS);
    }

    public function imageUrls(): bool
    {
        $value = $this->config->get(self::IMAGE_URLS, false);

        return $value === true || $value === 1 || $value === '1';
    }

    /**
     * The directory of the files; created (only readable by the user of the shop) if missing.
     */
    public function directory(): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('The directory of the article import and export cannot be created.');
        }

        return $this->directory;
    }

    /**
     * Value of a setting within its limits; invalid values count as the default.
     */
    public static function normalize(string $name, mixed $value): int
    {
        [$default, $min, $max] = self::LIMITS[$name] ?? [1, 1, 1];
        if (\is_string($value)) {
            $value = trim($value);
        }
        if (\is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1) {
            $value = (int) $value;
        } elseif (\is_float($value) && floor($value) === $value && abs($value) < 1e9) {
            $value = (int) $value;
        }
        if (!\is_int($value) || $value < 1) {
            return $default;
        }

        return max($min, min($max, $value));
    }

    private function value(string $name): int
    {
        return self::normalize($name, $this->config->get($name, self::LIMITS[$name][0]));
    }
}
