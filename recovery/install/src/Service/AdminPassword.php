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

namespace Shopware\Recovery\Install\Service;

use RuntimeException;
use SensitiveParameter;

/**
 * The password of the first administrator, as long as in the new backend (BackendUserInput::MIN_PASSWORD_LENGTH)
 */
final class AdminPassword
{
    public const MIN_LENGTH = 8;

    /**
     * @param string $message text with %s for the number of characters
     *
     * @throws RuntimeException
     */
    public static function check(#[SensitiveParameter] mixed $password, string $message = 'The password of the administrator needs at least %s characters.'): string
    {
        if (!\is_string($password) || mb_strlen($password) < self::MIN_LENGTH) {
            throw new RuntimeException(sprintf($message, self::MIN_LENGTH));
        }

        return $password;
    }
}
