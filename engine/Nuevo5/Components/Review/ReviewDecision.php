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

namespace Nuevo5\Components\Review;

/**
 * Result of ReviewVerification::decide(): whether a review may be written and how it is linked.
 */
final class ReviewDecision
{
    /**
     * The visitor has to log in first (restriction "customers" or "buyers").
     */
    public const ERROR_LOGIN = 'login';

    /**
     * The logged-in customer has not bought the article (restriction "buyers").
     */
    public const ERROR_PURCHASE = 'purchase';

    /**
     * The token of the reminder mail verifies the purchase; it has to be consumed before the review is saved.
     *
     * @param self::ERROR_*|null $error
     */
    public function __construct(
        public readonly ?string $error,
        public readonly ?int $customerId,
        public readonly ?int $orderId,
        public readonly ?string $token = null,
    ) {
    }

    public function isAllowed(): bool
    {
        return $this->error === null;
    }

    public function isVerified(): bool
    {
        return $this->error === null && $this->orderId !== null;
    }

    /**
     * The same decision without the verification, e.g. if the token was used in the meantime.
     */
    public function withoutVerification(): self
    {
        return new self($this->error, $this->customerId, null);
    }
}
