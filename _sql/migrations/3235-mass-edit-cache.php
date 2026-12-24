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
 * The settings "clearCache" and "batchItemsPerRequest" of the mass edit had no effect so far. Pages of changed articles
 * are renewed at once now, and the number of articles per request stays at 512, unless the shop stored own values.
 */
class Migrations_Migration3235 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql("UPDATE s_core_config_elements e INNER JOIN s_core_config_forms f ON f.id = e.form_id SET e.value = 'b:1;' WHERE f.name = 'MultiEdit' AND e.name = 'clearCache'");
        $this->addSql("UPDATE s_core_config_elements e INNER JOIN s_core_config_forms f ON f.id = e.form_id SET e.value = 'i:512;' WHERE f.name = 'MultiEdit' AND e.name = 'batchItemsPerRequest'");
    }
}
