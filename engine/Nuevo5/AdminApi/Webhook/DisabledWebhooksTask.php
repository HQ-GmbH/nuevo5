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

namespace Nuevo5\AdminApi\Webhook;

use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Webhooks the shop has switched off itself.
 */
final class DisabledWebhooksTask implements DashboardTask
{
    public function __construct(private readonly Webhooks $webhooks)
    {
    }

    public function name(): string
    {
        return 'webhooks-disabled';
    }

    public function position(): int
    {
        return 65;
    }

    public function rights(): array
    {
        return [['webhooks', 'read']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        $webhooks = $this->webhooks->disabled();

        return new TaskResult(\count($webhooks), $webhooks !== [] ? ['name' => $webhooks[0]['name']] : []);
    }
}
