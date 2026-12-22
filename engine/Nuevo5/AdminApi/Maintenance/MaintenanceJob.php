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

namespace Nuevo5\AdminApi\Maintenance;

/**
 * What a maintenance run has to do.
 */
final class MaintenanceJob
{
    /**
     * @param int|null             $shopId    null: all active shops
     * @param array<string, mixed> $options   of the kind, checked when the run was created
     * @param string               $startedAt "YYYY-MM-DD HH:MM:SS"
     */
    public function __construct(
        public readonly string $kind,
        public readonly ?int $shopId = null,
        public readonly array $options = [],
        public readonly string $startedAt = '1970-01-01 00:00:00',
    ) {
    }
}
