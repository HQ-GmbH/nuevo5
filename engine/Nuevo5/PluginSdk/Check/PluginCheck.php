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

namespace Nuevo5\PluginSdk\Check;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Check of a plugin on the page "System check", see docs/plugins/systempruefung.md. Register the class as a service with
 * the tag "nuevo5.plugin_sdk.system_check" ({@see \Nuevo5\PluginSdk\Tags::SYSTEM_CHECK}).
 *
 * It runs every night and when the page is opened. The result is stored: only codes and numbers, no names or personal
 * data. If run() throws, the page says that the check failed.
 */
#[PluginApi]
interface PluginCheck
{
    /**
     * Unique key that begins with the prefix of the plugin, e.g. "acme-size-advisor-empty": small letters, digits and
     * hyphens, at most 46 characters. It must not change, results are stored with it.
     */
    public function key(): string;

    /**
     * All of these rights are needed to see details, besides the one for the page.
     *
     * @return non-empty-list<array{0: string, 1: string}>
     */
    public function rights(): array;

    /**
     * @param string $language "de" or "en"
     */
    public function info(string $language): PluginCheckInfo;

    /**
     * What is wrong, an empty list if nothing is. Reads only; each database query may take at most 5 seconds, and calls
     * to other servers do not belong here.
     *
     * @return list<PluginCheckFinding>
     */
    public function run(): array;
}
