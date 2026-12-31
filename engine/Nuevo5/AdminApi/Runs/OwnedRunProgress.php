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

namespace Nuevo5\AdminApi\Runs;

use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Additional interface of a {@see RunProgressProvider} whose runs belong to the user or access key that started them:
 * for everybody else a run does not exist, whatever their rights are.
 */
interface OwnedRunProgress extends RunProgressProvider
{
    /**
     * Whether the run exists and belongs to this user or access key.
     */
    public function isOwnRun(int $runId, AdminApiContext $context): bool;
}
