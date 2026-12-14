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

namespace Nuevo5\PluginMigration\Migration;

use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use Nuevo5\PluginMigration\Plugin\PluginInfoReader;
use RuntimeException;
use Throwable;

/**
 * A plugin to migrate, given as directory or ZIP file. A ZIP file is extracted safely into an own work directory
 * (see SafeZipExtractor), which close() removes again. The code is only read, never executed or included.
 */
final class PluginSource
{
    private function __construct(
        public readonly string $root,
        private readonly ?Workspace $workspace,
        private readonly ?string $workDirectory,
    ) {
    }

    public static function open(string $path, Workspace $workspace, ?SafeZipExtractor $extractor = null): self
    {
        if (is_link($path)) {
            throw new RuntimeException('Symbolische Verknüpfungen werden nicht geöffnet: ' . $path);
        }
        if (is_dir($path)) {
            return new self(PluginInfoReader::findRoot($path), null, null);
        }
        if (!is_file($path)) {
            throw new RuntimeException('Weder Verzeichnis noch Datei: ' . $path);
        }
        if (strtolower(pathinfo($path, \PATHINFO_EXTENSION)) !== 'zip') {
            throw new RuntimeException('Erwartet wird ein Plugin-Verzeichnis oder eine ZIP-Datei: ' . $path);
        }

        $directory = $workspace->create();
        try {
            ($extractor ?? new SafeZipExtractor())->extract($path, $directory . '/plugin');
        } catch (Throwable $exception) {
            $workspace->remove($directory);
            throw $exception;
        }

        return new self(PluginInfoReader::findRoot($directory . '/plugin'), $workspace, $directory);
    }

    public function isExtracted(): bool
    {
        return $this->workDirectory !== null;
    }

    public function close(): void
    {
        if ($this->workspace !== null && $this->workDirectory !== null && is_dir($this->workDirectory)) {
            $this->workspace->remove($this->workDirectory);
        }
    }
}
