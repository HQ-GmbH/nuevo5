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
 * Result of one batch.
 */
final class MaintenanceStep
{
    /**
     * @param int                         $position    where the next batch of the stage begins
     * @param int                         $done        records of this batch
     * @param bool                        $finished    the stage is complete
     * @param int                         $failed      records of this batch that did not work
     * @param int                         $removed     records deleted
     * @param list<int>                   $failedShops shops that did not work
     * @param list<MaintenanceStage>|null $following   only with $finished: the plan after this stage, if this stage
     *                                                 changes how much there is to do
     * @param list<array<string, mixed>>  $notes       for the result of the run, kept in the order of the steps
     */
    public function __construct(
        public readonly int $position,
        public readonly int $done,
        public readonly bool $finished,
        public readonly int $failed = 0,
        public readonly int $removed = 0,
        public readonly array $failedShops = [],
        public readonly ?array $following = null,
        public readonly array $notes = [],
    ) {
    }

    /**
     * A stage with one batch.
     */
    public static function complete(int $done = 1): self
    {
        return new self(0, $done, true);
    }
}
