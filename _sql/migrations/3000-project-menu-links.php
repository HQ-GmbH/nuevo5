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
 * Project migrations of nuevo5 start at 3000 to keep them apart from the upstream numbering.
 *
 * - "Feedback senden" opened the issue tracker of shopware AG; it now opens the issues of this project.
 * - "Support" opened the support area of the Shopware account (account.shopware.com); this project offers
 *   no support there, so the entry is removed.
 */
class Migrations_Migration3000 extends AbstractMigration
{
    public const PROJECT_ISSUES_URL = 'https://github.com/HQ-GmbH/nuevo5/issues';

    public function up($modus)
    {
        $this->addSql(sprintf(
            "UPDATE s_core_menu SET onclick = 'window.open(\\'%s\\')' WHERE `name` = 'Feedback senden'",
            self::PROJECT_ISSUES_URL
        ));

        $this->addSql("DELETE FROM s_core_menu WHERE controller = 'Support' AND onclick LIKE '%account.shopware.com/shops/support%'");
    }
}
