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
 * The note in the footer links to the website of the project. Texts edited by the shop operator stay as they are.
 */
class Migrations_Migration3240 extends AbstractMigration
{
    /**
     * delivered value => new value
     */
    public const TEXTS = [
        'Realized with nuevo5' => 'Realized with <a href="https://www.nuevo5.de/" target="_blank" rel="nofollow noopener" title="nuevo5.de, opens in a new tab">nuevo5</a>',
        'Realisiert mit nuevo5' => 'Realisiert mit <a href="https://www.nuevo5.de/" target="_blank" rel="nofollow noopener" title="nuevo5.de, öffnet in einem neuen Tab">nuevo5</a>',
    ];

    public function up($modus)
    {
        foreach (self::TEXTS as $old => $new) {
            $this->addSql(sprintf(
                "UPDATE s_core_snippets SET `value` = %s WHERE `namespace` = 'frontend/index/footer' AND `name` = 'IndexCopyright' AND `value` = %s AND (`dirty` = 0 OR `dirty` IS NULL)",
                $this->connection->quote($new),
                $this->connection->quote($old)
            ));
        }
    }
}
