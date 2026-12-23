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

use RuntimeException;

/**
 * The shop does not start with this plugin or would leave out parts of it, so it was neither switched on nor updated.
 */
final class PluginLoadException extends RuntimeException
{
    public const ACTIVATE = 'activated';

    public const UPDATE = 'updated';

    public const REPLACE = 'put in place';

    /**
     * @param self::* $action
     */
    public function __construct(string $plugin, private readonly string $action, private readonly string $reason)
    {
        parent::__construct(sprintf('The plugin "%s" was not %s, because the shop would no longer start with it or would have to leave out parts of it. %s', $plugin, $action, $reason));
    }

    /**
     * What the plugin was tried for. UPDATE: its update() did not run; ACTIVATE after an update: it did.
     *
     * @return self::*
     */
    public function getAction(): string
    {
        return $this->action;
    }

    /**
     * What went wrong while the plugin was loaded, without paths outside the shop.
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
