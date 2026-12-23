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

namespace Nuevo5\AdminApi\Dashboard\Task;

use DateTimeImmutable;
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Update\SoftwareUpdates;
use Nuevo5\Components\Update\UpdateSettings;

/**
 * An update that the last search has found. Loading the start page asks no server.
 */
final class SoftwareUpdateTask implements DashboardTask
{
    public function __construct(
        private readonly SoftwareUpdates $updates,
        private readonly UpdateSettings $settings,
    ) {
    }

    public function name(): string
    {
        return 'software-update';
    }

    public function position(): int
    {
        return 5;
    }

    public function rights(): array
    {
        return [['swagupdate', 'read'], ['swagupdate', 'notification']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        $manifest = $this->settings->read()['enabled'] ? $this->updates->available(new DateTimeImmutable()) : null;

        return new TaskResult($manifest !== null ? 1 : 0, $manifest !== null ? ['version' => $manifest->version, 'security' => $manifest->security ? '1' : null] : []);
    }
}
