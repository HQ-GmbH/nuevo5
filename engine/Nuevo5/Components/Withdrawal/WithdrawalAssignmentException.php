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

namespace Nuevo5\Components\Withdrawal;

use RuntimeException;

/**
 * A withdrawal cannot be assigned to an order; the message is one of the constants.
 */
class WithdrawalAssignmentException extends RuntimeException
{
    public const UNKNOWN_WITHDRAWAL = 'unknown_withdrawal';

    public const UNKNOWN_ORDER = 'unknown_order';

    public const ALREADY_ASSIGNED = 'already_assigned';
}
