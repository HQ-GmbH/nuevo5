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
 * Wording only (decided 2026-12-20): the help text of the field "nuevo5_guarantee_years" (migration 3030) says
 * "ohne zusätzliche Kosten" instead of "unentgeltlich". The text is only replaced if it still has the wording of
 * migration 3030; a text changed by the shop owner is kept. No legal statement changes. The help text has no
 * translation (migration 3030 creates none).
 */
class Migrations_Migration3171 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
UPDATE `s_attribute_configuration`
SET `help_text` = 'Nur bei einer Haltbarkeitsgarantie von mehr als zwei Jahren für die gesamte Ware, die ohne zusätzliche Kosten gewährt wird, z. B. 5 oder 3,5'
WHERE `table_name` = 's_articles_attributes' AND `column_name` = 'nuevo5_guarantee_years'
  AND `help_text` = 'Nur bei einer unentgeltlichen Haltbarkeitsgarantie von mehr als zwei Jahren für die gesamte Ware, z. B. 5 oder 3,5'
SQL);
    }
}
