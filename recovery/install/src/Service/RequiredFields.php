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

use Shopware\Recovery\Install\Struct\AdminUser;
use Shopware\Recovery\Install\Struct\Shop;

/**
 * What has to be entered for a new shop. The installer suggests neither names nor addresses nor a password.
 */
final class RequiredFields
{
    private const SHOP = ['name', 'email', 'host', 'locale'];

    private const ADMIN = ['username', 'password', 'email', 'name', 'locale'];

    /**
     * @return list<string> names of the properties without a value
     */
    public static function missingForShop(Shop $shop): array
    {
        return self::missing($shop, self::SHOP);
    }

    /**
     * @return list<string> names of the properties without a value
     */
    public static function missingForAdmin(AdminUser $adminUser): array
    {
        return self::missing($adminUser, self::ADMIN);
    }

    /**
     * @param list<string> $fields
     *
     * @return list<string>
     */
    private static function missing(object $struct, array $fields): array
    {
        return array_values(array_filter($fields, static fn (string $field): bool => trim((string) $struct->$field) === ''));
    }
}
