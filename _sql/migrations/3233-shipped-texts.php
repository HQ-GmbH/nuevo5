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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Corrects shipped texts that were stored wrong: tags in the footer of plain text e-mails (migration 1709), an HTML
 * entity in the name of a country and the English description of the administrator role in German shops. Only values
 * that are still exactly as shipped are changed.
 */
class Migrations_Migration3233 extends AbstractMigration
{
    public const FOOTER_SHIPPED = "Mit freundlichen Grüßen\n\nIhr Team von {config name=shopName}\n\n{config name=address}<br/><br/>\nBankverbindung:<br/>\n{config name=bankAccount}";

    public const FOOTER = "Mit freundlichen Grüßen\n\nIhr Team von {config name=shopName}\n\n{config name=address}\n\nBankverbindung:\n{config name=bankAccount}";

    public const ROLE_SHIPPED = 'Default group that gains access to all shop functions';

    /**
     * recovery/install/data/sql/en.sql sets the English text again for new English shops
     */
    public const ROLE = 'Standardrolle mit Zugriff auf alle Funktionen des Shops';

    public function up($modus)
    {
        // CAST: the collations of the columns ignore case and accents
        $shipped = $this->connection->quote(serialize(self::FOOTER_SHIPPED));
        $footer = $this->connection->quote(serialize(self::FOOTER));
        $this->addSql(sprintf(
            "UPDATE s_core_config_elements SET `value` = %s WHERE `name` = 'emailfooterplain' AND CAST(`value` AS BINARY) = CAST(%s AS BINARY)",
            $footer,
            $shipped
        ));
        $this->addSql(sprintf(
            "UPDATE s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id SET v.`value` = %s WHERE e.`name` = 'emailfooterplain' AND CAST(v.`value` AS BINARY) = CAST(%s AS BINARY)",
            $footer,
            $shipped
        ));

        $this->addSql("UPDATE s_core_countries SET countryname = 'Rumänien' WHERE countryiso = 'RO' AND CAST(countryname AS BINARY) = CAST('Rum&auml;nien' AS BINARY)");

        $this->addSql(sprintf(
            "UPDATE s_core_auth_roles SET description = %s WHERE `name` = 'local_admins' AND CAST(description AS BINARY) = CAST(%s AS BINARY) AND EXISTS (SELECT 1 FROM s_core_shops s JOIN s_core_locales l ON l.id = s.locale_id WHERE s.`default` = 1 AND l.locale LIKE 'de%%')",
            $this->connection->quote(self::ROLE),
            $this->connection->quote(self::ROLE_SHIPPED)
        ));
    }
}
