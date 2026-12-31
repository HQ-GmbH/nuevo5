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

namespace Nuevo5\PluginSdk\Internal;

/**
 * Takes the changes of the core besides the listeners of plugins, within the transaction that saves them: the webhooks
 * and the search ({@see ChangeSinks}).
 */
interface ChangeSink
{
    /**
     * False if nobody wants to hear of changes. Asked often, so the answer must be kept.
     */
    public function isActive(): bool;

    /**
     * Called right before the outermost commit, or right after a change without a transaction. Must not begin a
     * transaction. An exception makes saving fail.
     *
     * @param ChangeSet $changes may be changed, the caller does not need it any more
     */
    public function write(ChangeSet $changes): void;
}
