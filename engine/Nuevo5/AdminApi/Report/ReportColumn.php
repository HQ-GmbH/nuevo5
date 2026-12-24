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

namespace Nuevo5\AdminApi\Report;

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Column of a report. The type decides how the page and the export show the values:
 *
 * - "day" 2026-12-21, "month" 2026-12, "week" the Monday 2026-12-21, "weekday" 1 (Monday) to 7, "hour" 0 to 23
 * - "text", "integer", "decimal", "money" (in the default currency), "percent" (12.5 is 12.5 %)
 * - "url": address of another website, shown as text with a link
 */
#[PluginApi]
final class ReportColumn
{
    public const TYPES = ['day', 'month', 'week', 'weekday', 'hour', 'text', 'integer', 'decimal', 'money', 'percent', 'url'];

    /**
     * @param string      $name     key in the rows
     * @param string|null $help     explanation behind the info symbol of the heading
     * @param int|null    $shopId   the values belong to this shop only
     * @param bool        $sortable sorting by this column is possible
     * @param string|null $article  key in the rows with the id of an article the text leads to
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $label,
        public readonly ?string $help = null,
        public readonly ?int $shopId = null,
        public readonly bool $sortable = true,
        public readonly ?string $article = null,
    ) {
        if (!\in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf('Report column "%s": unknown type "%s".', $name, $type));
        }
    }

    /**
     * @return array{name: string, type: string, label: string, help: string|null, shopId: int|null, sortable: bool, article: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
            'label' => $this->label,
            'help' => $this->help,
            'shopId' => $this->shopId,
            'sortable' => $this->sortable,
            'article' => $this->article,
        ];
    }
}
