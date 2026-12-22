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

use Nuevo5\AdminApi\Dashboard\ConditionalTile;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Setup\SetupChecklist;

/**
 * Setup checklist: how much is done and what comes next. Disappears when nothing is missing.
 */
final class SetupTile implements ConditionalTile
{
    private const NEXT = 3;

    public function __construct(private readonly SetupChecklist $checklist)
    {
    }

    public function name(): string
    {
        return 'setup';
    }

    public function rights(): array
    {
        return [['config', 'read']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 5, wide: true);
    }

    public function isNeeded(AdminApiContext $context): bool
    {
        return $this->checklist->hasOpenItems();
    }

    /**
     * @return array{complete: bool, counts: array<string, int>, next: list<string>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        $state = $this->checklist->read($context);
        $open = array_filter($state['items'], static fn (array $item): bool => $item['status'] === SetupChecklist::OPEN);

        return ['complete' => $state['complete'], 'counts' => $state['counts'], 'next' => \array_slice(array_column($open, 'key'), 0, self::NEXT)];
    }
}
