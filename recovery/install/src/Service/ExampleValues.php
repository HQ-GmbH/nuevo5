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
 * Example values for test shops, only on request. There is deliberately none for the password. Nobody receives mails to
 * example.com, the domain is reserved for examples (RFC 2606).
 */
final class ExampleValues
{
    private const SHOP = ['name' => 'Testshop', 'email' => 'shop@example.com'];

    private const ADMIN = ['name' => 'Test Admin', 'username' => 'testadmin', 'email' => 'admin@example.com'];

    /**
     * @return array<string, string> by the name of the field in the browser
     */
    public static function forPage(): array
    {
        return [
            'c_config_shopName' => self::SHOP['name'],
            'c_config_mail' => self::SHOP['email'],
            'c_config_admin_name' => self::ADMIN['name'],
            'c_config_admin_username' => self::ADMIN['username'],
            'c_config_admin_email' => self::ADMIN['email'],
        ];
    }

    public static function fillShop(Shop $shop): void
    {
        self::fill($shop, self::SHOP);
    }

    public static function fillAdmin(AdminUser $adminUser): void
    {
        self::fill($adminUser, self::ADMIN);
    }

    /**
     * What was given stays.
     *
     * @param array<string, string> $examples
     */
    private static function fill(object $struct, array $examples): void
    {
        foreach ($examples as $field => $value) {
            if (trim((string) $struct->$field) === '') {
                $struct->$field = $value;
            }
        }
    }
}
