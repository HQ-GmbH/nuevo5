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
 * The default document templates (invoice, delivery note, credit note, cancellation) loaded their logo
 * from servers of shopware AG each time a PDF was created. This is an external connection and shows a
 * logo of shopware AG. The logo element is emptied, but only while it still contains one of the
 * delivered values; logos configured by the shop operator stay untouched.
 */
class Migrations_Migration3002 extends AbstractMigration
{
    public const DELIVERED_LOGOS = [
        '<p><img src="http://assets.shopware.com/demoshop-logo/logo--tablet.png" alt="Demoshop" /></p>',
        '<p><img src="http://www.shopware.de/logo/logo.png" alt="" /></p>',
    ];

    public function up($modus)
    {
        foreach (self::DELIVERED_LOGOS as $logo) {
            $this->addSql(sprintf(
                "UPDATE s_core_documents_box SET `value` = '' WHERE `name` = 'Logo' AND `value` = %s",
                $this->connection->quote($logo)
            ));
        }
    }
}
