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
 * The snippet with the copyright year of the structured data was delivered with "2014". Empty means: the current year.
 * A year entered in the backend stays.
 */
class Migrations_Migration3341 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(
            <<<'SQL'
UPDATE `s_core_snippets` SET `value` = ''
WHERE `namespace` = 'frontend/index/header' AND `name` = 'IndexMetaCopyrightYear' AND `value` = '2014' AND (`dirty` = 0 OR `dirty` IS NULL)
SQL
        );
    }
}
