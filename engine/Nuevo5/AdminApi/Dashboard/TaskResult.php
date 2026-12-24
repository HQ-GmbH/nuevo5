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

#[PluginApi]
final class TaskResult
{
    /**
     * @param int                        $count   the row is only shown if there is something to do
     * @param array<string, string|null> $details values for the texts of the tasks of nuevo5
     * @param string|null                $label   e.g. "Retouren prüfen"; like $hint and $action only for plugins, the texts
     *                                            of nuevo5 are in the user interface
     * @param string|null                $action  text of the link
     */
    public function __construct(
        public readonly int $count,
        public readonly array $details = [],
        public readonly ?string $label = null,
        public readonly ?string $hint = null,
        public readonly ?string $action = null,
        public readonly ?BackendLink $link = null,
    ) {
    }
}
