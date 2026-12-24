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

namespace Nuevo5\AdminApi\Dashboard;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Content of the tile of a plugin: short rows of text and a link. The user interface shows everything as text.
 */
#[PluginApi]
final class TileContent
{
    public const MAX_ROWS = 10;

    /**
     * @param list<array{label: string, value: string}> $rows      at most ten, further ones are left out
     * @param string|null                               $empty     text without rows
     * @param string|null                               $linkLabel text of the link, e.g. "Synonyme pflegen"
     */
    public function __construct(
        private readonly array $rows,
        private readonly ?string $empty = null,
        private readonly ?string $linkLabel = null,
        private readonly ?BackendLink $link = null,
    ) {
    }

    /**
     * @return array{rows: list<array{label: string, value: string}>, empty: string|null, linkLabel: string|null, link: array<string, mixed>|null}
     */
    public function toArray(): array
    {
        return [
            'rows' => array_map(
                static fn (array $row): array => ['label' => mb_substr($row['label'], 0, 255), 'value' => mb_substr($row['value'], 0, 100)],
                \array_slice($this->rows, 0, self::MAX_ROWS)
            ),
            'empty' => $this->empty,
            'linkLabel' => $this->linkLabel,
            'link' => $this->link?->toArray(),
        ];
    }
}
