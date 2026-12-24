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

namespace Nuevo5\AdminApi\Entity;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Checked search request for an entity type.
 */
#[PluginApi]
final class EntityQuery
{
    public const DEFAULT_LIMIT = 25;
    public const MAX_LIMIT = 100;

    /**
     * @param array<string, string> $filters only names from EntityType::filters()
     * @param 'id'|'number'         $key     what EntityItem::$value contains
     */
    public function __construct(
        public readonly string $search = '',
        public readonly int $page = 1,
        public readonly int $limit = self::DEFAULT_LIMIT,
        public readonly array $filters = [],
        public readonly string $key = 'id',
        public readonly string $locale = 'en_GB',
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
