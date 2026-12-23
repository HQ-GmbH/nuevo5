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

use Nuevo5\PluginSdk\PluginApi;

/**
 * Hears of saved orders, customers, articles and so on, see docs/plugins/ereignisse.md. Register the class as a service
 * with the tag "nuevo5.plugin_sdk.change_listener" ({@see \Nuevo5\PluginSdk\Tags::CHANGE_LISTENER}).
 *
 * Listeners run after the changes are committed and after the answer was sent, so they cannot prevent or delay saving.
 * Keep them short, and leave calls to other servers to a background run. An exception is logged and does not stop
 * other listeners. Changes a listener makes itself are not reported to the listeners of the same plugin.
 */
#[PluginApi]
interface ChangeListener
{
    /**
     * @return list<ChangedEntity>
     */
    public function entities(): array;

    public function onChange(EntityChange $change): void;
}
