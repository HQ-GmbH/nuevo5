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

namespace Nuevo5\AdminApi\Cronjob;

use DateTimeImmutable;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * What a page says about the cron job it depends on, e.g. the one that deletes old entries of the mail log.
 *
 * @phpstan-type CronjobSummaryData array{id: int, active: bool, state: string, lastRun: string|null}
 */
final class CronjobSummary
{
    /**
     * @return CronjobSummaryData|null null if the shop has no such cron job
     */
    public static function of(CronjobRepository $cronjobs, string $action): ?array
    {
        $id = $cronjobs->idOfEvent($action);
        if ($id === null) {
            return null;
        }
        try {
            $row = $cronjobs->find($id);
        } catch (ProblemException) {
            return null;
        }

        return [
            'id' => $id,
            'active' => $row['active'],
            'state' => CronjobRepository::state($row),
            'lastRun' => $row['start'] !== null ? (new DateTimeImmutable($row['start']))->format(\DATE_ATOM) : null,
        ];
    }
}
