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
 * Chart of a report. The user chooses one of the measures: figures with different units never share an axis.
 *
 * - "lines" and "columns": one position for every row in the order of the rows, one line or column for every column named
 * - "shares": bars with the share of the ten largest rows, always for the first column of the measure
 */
#[PluginApi]
final class ReportChart
{
    public const LINES = 'lines';
    public const COLUMNS = 'columns';
    public const SHARES = 'shares';

    /**
     * @param string                                            $category name of the column that names the rows
     * @param list<array{label: string, columns: list<string>}> $measures the first one is shown at the beginning
     */
    public function __construct(
        public readonly string $type,
        public readonly string $category,
        public readonly array $measures,
    ) {
        if (!\in_array($type, [self::LINES, self::COLUMNS, self::SHARES], true)) {
            throw new InvalidArgumentException(sprintf('Unknown type of chart "%s".', $type));
        }
    }
}
