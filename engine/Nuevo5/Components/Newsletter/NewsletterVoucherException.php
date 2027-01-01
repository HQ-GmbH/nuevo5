<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Nuevo5\Components\Newsletter;

use RuntimeException;

/**
 * There is no code for the next recipient: sending has to stop, a mail without a code helps nobody.
 */
final class NewsletterVoucherException extends RuntimeException
{
    /**
     * @param NewsletterVouchers::INVALID|NewsletterVouchers::NO_CODES $reason
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct(NewsletterVouchers::MESSAGES[$reason]);
    }
}
