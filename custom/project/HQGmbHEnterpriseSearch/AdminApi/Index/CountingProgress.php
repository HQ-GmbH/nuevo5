<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Index;

use Shopware\Bundle\ESIndexingBundle\Console\ProgressHelperInterface;

/**
 * Progress of an indexing step without console output: counts what the indexers report.
 */
final class CountingProgress implements ProgressHelperInterface
{
    private int $total = 0;

    private int $done = 0;

    public function start($count, $label = '')
    {
        $this->total += max(0, (int) $count);
    }

    public function advance($step = 1)
    {
        $this->done += max(0, (int) $step);
    }

    public function finish()
    {
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function getDone(): int
    {
        return $this->done;
    }
}
