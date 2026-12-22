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

use Nuevo5\AdminApi\Dashboard\DashboardNote;
use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;


/**
 * Own note of the user; saving: PUT /v1/dashboard/note.
 */
final class NoteTile implements DashboardTile
{
    public function __construct(private readonly DashboardNote $note)
    {
    }

    public function name(): string
    {
        return 'note';
    }

    public function rights(): array
    {
        return [['widgets', 'swag-notice-widget']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 40);
    }

    /**
     * @return array{text: string, changed: string}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        return $this->note->read((int) ($context->getIdentity()->id ?? 0));
    }
}
