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
 * The legacy table s_billing_template was delivered with an element "Logo oben" whose value loaded an image
 * from www.shopwaredemo.de. This is an external connection to a domain of shopware AG. The element is emptied,
 * but only while it still contains exactly the delivered value; values changed by the shop operator stay untouched.
 */
class Migrations_Migration3010 extends AbstractMigration
{
    public const DELIVERED_LOGO = '<p><img src="http://www.shopwaredemo.de/eMail_logo.jpg" alt="" width="393" height="78" /></p>';

    public function up($modus)
    {
        $this->addSql(sprintf(
            "UPDATE s_billing_template SET `value` = '' WHERE `name` = 'top' AND `group` = 'header' AND `value` = %s",
            $this->connection->quote(self::DELIVERED_LOGO)
        ));
    }
}
