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
 * The delivered shop name "Shopware Demo" becomes "nuevo5 Demo", and the form mails of the demo data use
 * {sShopname} instead of "Shopware Demoshop":
 * - the default value of the setting shopName (s_core_config_elements) is only changed while it is still the
 *   delivered value; a shop name set in the installer or in the backend (s_core_config_values) stays untouched,
 * - the demo data contain two form mails whose wording differs from the install data (handled by migration 3005);
 *   they are only changed while they still equal the delivered demo text. The typo "Rükgabe" is corrected.
 */
class Migrations_Migration3006 extends AbstractMigration
{
    public const SHOP_NAME_OLD = 'Shopware Demo';

    public const SHOP_NAME_NEW = 'nuevo5 Demo';

    /**
     * Delivered demo mail templates => neutral values.
     */
    public const DEMO_FORM_MAILS = [
        "Kontaktformular Shopware Demoshop\r\n\r\nAnrede: {sVars.anrede}\r\nVorname: {sVars.vorname}\r\nNachname: {sVars.nachname}\r\neMail: {sVars.email}\r\nTelefon: {sVars.telefon}\r\nBetreff: {sVars.betreff}\r\nKommentar: \r\n{sVars.kommentar}\r\n\r\n\r\n" => "Kontaktformular {sShopname}\r\n\r\nAnrede: {sVars.anrede}\r\nVorname: {sVars.vorname}\r\nNachname: {sVars.nachname}\r\neMail: {sVars.email}\r\nTelefon: {sVars.telefon}\r\nBetreff: {sVars.betreff}\r\nKommentar: \r\n{sVars.kommentar}\r\n\r\n\r\n",
        "Rükgabe - Shopware Demoshop\n \nKundennummer: {sVars.kdnr}\neMail: {sVars.email}\n \nRechnungsnummer: {sVars.rechnung}\nArtikelnummer: {sVars.artikel}\n \nKommentar:\n \n{sVars.info}" => "Rückgabe - {sShopname}\n \nKundennummer: {sVars.kdnr}\neMail: {sVars.email}\n \nRechnungsnummer: {sVars.rechnung}\nArtikelnummer: {sVars.artikel}\n \nKommentar:\n \n{sVars.info}",
    ];

    public function up($modus)
    {
        $this->addSql(sprintf(
            "UPDATE s_core_config_elements SET `value` = %s WHERE `name` = 'shopName' AND `value` = %s",
            $this->connection->quote(serialize(self::SHOP_NAME_NEW)),
            $this->connection->quote(serialize(self::SHOP_NAME_OLD))
        ));

        foreach (self::DEMO_FORM_MAILS as $old => $new) {
            $this->addSql(sprintf(
                'UPDATE s_cms_support SET email_template = %s WHERE email_template = %s',
                $this->connection->quote($new),
                $this->connection->quote($old)
            ));
        }
    }
}
