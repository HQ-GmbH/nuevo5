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

namespace Nuevo5\PluginSdk\Event;

use Nuevo5\PluginSdk\Internal\OriginStack;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Service for plugins: names the plugin as the origin of changes, so that its own listeners do not hear of them.
 */
#[PluginApi]
final class ChangeOrigin
{
    /**
     * @internal the container creates this service
     */
    public function __construct(private readonly OriginStack $origins)
    {
    }

    /**
     * Runs $work with the plugin as the origin of all changes it makes. Listeners of other plugins still hear of them.
     *
     * @template T
     *
     * @param string        $plugin technical name of the plugin, for example "AcmeSizeAdvisor"
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(string $plugin, callable $work): mixed
    {
        return $this->origins->during(new ChangeOriginInfo(ChangeOriginKind::Plugin, $plugin), $work);
    }
}
