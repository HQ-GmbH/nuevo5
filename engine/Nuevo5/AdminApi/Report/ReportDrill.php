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

use Nuevo5\PluginSdk\PluginApi;

/**
 * Link in the rows of a report that opens another report (or the same one) for the row, e.g. the subcategories.
 */
#[PluginApi]
final class ReportDrill
{
    /**
     * @param string      $report name of the report to open
     * @param string      $label  text of the link
     * @param string      $key    key in the rows whose value the report gets as {@see ReportQuery::$parent}
     * @param string|null $when   key in the rows that is true if the row has the link; null: every row
     */
    public function __construct(
        public readonly string $report,
        public readonly string $label,
        public readonly string $key,
        public readonly ?string $when = null,
    ) {
    }
}
