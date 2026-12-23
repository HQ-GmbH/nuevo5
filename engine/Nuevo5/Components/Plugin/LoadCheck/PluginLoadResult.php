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

namespace Nuevo5\Components\Plugin\LoadCheck;

/**
 * What a trial start of the shop with a plugin has shown.
 */
final class PluginLoadResult
{
    public const PASSED = 'passed';

    public const FAILED = 'failed';

    /**
     * The shop could not try it: the check is off, no PHP process can be started, or the shop does not start in such a
     * process even without the plugin. The plugin is then handled as without the check.
     */
    public const SKIPPED = 'skipped';

    /**
     * @param self::*      $status
     * @param string|null  $reason     English text for messages and the log, null if passed
     * @param bool         $isDatabase failed with a query to the database
     * @param list<string> $notes      warnings of a passed start, e.g. an SDK version that does not fit; English
     * @param list<string> $hints      what works, but does not follow the rules for new plugins; only for the check command
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $reason = null,
        public readonly bool $isDatabase = false,
        public readonly array $notes = [],
        public readonly array $hints = [],
    ) {
    }
}
