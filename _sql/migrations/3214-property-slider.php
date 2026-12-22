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
 * Slider for a property in the filter of listings and search (docs/backend/properties.md): switched off for every
 * stored property. "numeric_value" is only filled if somebody enters the number of a value by hand; otherwise the
 * shop reads the number from the text of the value.
 */
class Migrations_Migration3214 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql("ALTER TABLE `s_filter_options`
  ADD COLUMN `slider` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `slider_unit` varchar(30) NOT NULL DEFAULT '',
  ADD COLUMN `slider_digits` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `slider_step` decimal(12,4) DEFAULT NULL");
        $this->addSql('ALTER TABLE `s_filter_values` ADD COLUMN `numeric_value` decimal(16,4) DEFAULT NULL');
    }
}
