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

namespace Nuevo5\AdminApi\Dashboard\Tile;

use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Datev\DatevStatus;


/**
 * Threshold for sales to consumers in other EU countries (DATEV export). "active": the DATEV export is switched on; only
 * then the start page warns although the tile is hidden.
 */
final class OssTile implements DashboardTile
{
    public function __construct(private readonly DatevStatus $status)
    {
    }

    public function name(): string
    {
        return 'oss';
    }

    public function rights(): array
    {
        return [['datev', 'read']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 80, visible: false);
    }

    /**
     * @return array{active: bool, oss: array<string, mixed>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        $status = $this->status->status();

        return ['active' => $status['active'] === true, 'oss' => $status['oss']];
    }
}
