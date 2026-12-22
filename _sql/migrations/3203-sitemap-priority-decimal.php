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
 * Priority of the own addresses of the sitemap (docs/backend/caches.md): the sitemap protocol allows 0.0 to 1.0, the
 * column only whole numbers. Larger numbers were invalid and become 1.0, smaller ones 0.0.
 */
class Migrations_Migration3203 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql('UPDATE `s_sitemap_custom` SET `priority` = LEAST(GREATEST(`priority`, 0), 1)');
        $this->addSql('ALTER TABLE `s_sitemap_custom` MODIFY `priority` DECIMAL(2,1) NOT NULL');
    }
}
