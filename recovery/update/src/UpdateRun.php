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

namespace Shopware\Recovery\Update;

/**
 * The session of the updater remembers which steps are done. If the shop went back to its old state in the meantime and
 * is updated again in the same browser, these steps are not done: otherwise the updater would skip the new files and the
 * migrations and go straight to deleting the old files.
 */
final class UpdateRun
{
    private const STEPS = ['DB_DONE', 'CLEANUP_DONE', 'changedTheme'];

    /**
     * @param array<string, mixed> $updateConfig content of files/update/update.json; "run" names the run, if there is one
     * @param array<string, mixed> $session
     *
     * @return array<string, mixed>
     */
    public static function sessionOf(array $updateConfig, array $session): array
    {
        $run = $updateConfig['run'] ?? null;
        if (!\is_string($run) || ($session['run'] ?? null) === $run) {
            return $session;
        }

        return ['run' => $run] + self::restarted($session);
    }

    /**
     * The updater starts with the first step again: none is done.
     *
     * @param array<string, mixed> $session
     *
     * @return array<string, mixed>
     */
    public static function restarted(array $session): array
    {
        return array_diff_key($session, array_flip(self::STEPS));
    }
}
