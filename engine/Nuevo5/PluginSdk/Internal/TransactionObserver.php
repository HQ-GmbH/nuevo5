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
 * Hears of the transactions of {@see \Nuevo5\Components\Dbal\Connection}. Level 1 is the outermost transaction, the
 * levels below it are savepoints.
 */
interface TransactionObserver
{
    /**
     * A transaction began and has this level.
     */
    public function transactionBegan(int $level): void;

    /**
     * The transaction with this level is about to be committed.
     */
    public function transactionCommitting(int $level): void;

    /**
     * The commit announced before succeeded.
     */
    public function transactionCommitted(): void;

    /**
     * The transaction with this level and all below it are lost: rolled back, commit failed or connection closed.
     */
    public function transactionLost(int $level): void;
}
