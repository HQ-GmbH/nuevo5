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

namespace Shopware\Recovery\Update;

use Shopware\Components\Migrations\Manager;

/**
 * What is left to do before old files may be deleted and the shop may open again. Files and migrations are looked up each
 * time. Nobody can see whether the texts are imported, so this is the only step the session has to remember.
 */
final class UpdateProgress
{
    public const FILES = 'files';
    public const MIGRATIONS = 'migrations';
    public const SNIPPETS = 'snippets';

    /**
     * @param UpdateLeftovers|null $package null for a manual update: the operator has replaced the files
     */
    public function __construct(private readonly ?UpdateLeftovers $package, private readonly Manager $migrations)
    {
    }

    /**
     * @param array<string, mixed> $session
     *
     * @return self::*|null first step that is not finished
     */
    public function openStep(array $session): ?string
    {
        if ($this->package !== null && $this->package->hasOpenFiles()) {
            return self::FILES;
        }
        if ($this->hasOpenMigrations()) {
            return self::MIGRATIONS;
        }

        return empty($session['DB_DONE']) ? self::SNIPPETS : null;
    }

    /**
     * After the import of the texts. If another step is still open, the texts are imported again after it.
     *
     * @param array<string, mixed> $session
     *
     * @return array<string, mixed>
     */
    public function withSnippets(array $session): array
    {
        $done = ['DB_DONE' => true] + $session;

        return $this->openStep($done) === null ? $done : $session;
    }

    private function hasOpenMigrations(): bool
    {
        return is_dir((string) $this->migrations->getMigrationPath())
            && $this->migrations->getNextMigrationForVersion($this->migrations->getCurrentVersion()) !== null;
    }
}
