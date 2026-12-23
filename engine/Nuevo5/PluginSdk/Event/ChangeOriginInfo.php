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
 * Who made a change.
 */
#[PluginApi]
final class ChangeOriginInfo
{
    /**
     * @param string   $name    user name, name of the access token or of the plugin, empty for shop and console
     * @param int|null $tokenId id of the access token, only for {@see ChangeOriginKind::Token}
     */
    public function __construct(
        public readonly ChangeOriginKind $kind,
        public readonly string $name = '',
        public readonly ?int $tokenId = null,
    ) {
    }
}
