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

namespace Nuevo5\Components\CustomerLogin;

use RuntimeException;

/**
 * A login-as-customer token that cannot be used ({@see LoginAsCustomerService::redeem()}).
 */
class LoginAsCustomerException extends RuntimeException
{
    public const UNKNOWN = 'unknown';
    public const EXPIRED = 'expired';
    public const OTHER_CUSTOMER = 'other_customer';
    public const OTHER_SHOP = 'other_shop';
    public const NOT_ALLOWED = 'not_allowed';
    public const CUSTOMER_UNAVAILABLE = 'customer_unavailable';

    /**
     * @param array{userId: int, customerId: int, shopId: int}|null $grant what the token was issued for, if it was found
     */
    public function __construct(
        private readonly string $reason,
        private readonly ?array $grant = null,
    ) {
        parent::__construct('Login as customer rejected: ' . $reason);
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * @return array{userId: int, customerId: int, shopId: int}|null
     */
    public function getGrant(): ?array
    {
        return $this->grant;
    }
}
