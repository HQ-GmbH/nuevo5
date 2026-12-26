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

namespace Nuevo5\Components\Plugin;

use Error;

/**
 * A plugin of the old style (Bootstrap.php) is switched on, but its class cannot be found, mostly because its files are
 * missing. An Error and no exception, as the call of a method on nothing was before: the shop must not go on without a
 * plugin that is meant to work.
 */
final class PluginNotLoadableError extends Error
{
    public function __construct(private readonly string $plugin)
    {
        parent::__construct(sprintf('The plugin "%s" is switched on, but its Bootstrap.php is missing or does not contain its class.', $plugin));
    }

    public function getPlugin(): string
    {
        return $this->plugin;
    }
}
