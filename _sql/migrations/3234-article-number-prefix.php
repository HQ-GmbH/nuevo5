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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * New shops suggest article numbers that start with "NV" instead of "SW" (basic setting "backendAutoOrderNumberPrefix").
 * Existing shops, also those coming from Shopware 5, keep their prefix, so their numbers go on without a break.
 * Repeating the migration changes nothing.
 */
class Migrations_Migration3234 extends AbstractMigration
{
    public function up($modus)
    {
        if ($modus !== self::MODUS_INSTALL) {
            return;
        }
        $this->addSql(
            <<<'SQL'
UPDATE `s_core_config_elements` SET `value` = 's:2:"NV";' WHERE `name` = 'backendAutoOrderNumberPrefix' AND `value` = 's:2:"SW";'
SQL
        );
    }
}
