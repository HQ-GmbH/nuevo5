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
 * Texts of the compatibility mode of the new backend (docs/BACKEND-ARCHITEKTUR.md, C1c).
 *
 * The Ext JS backend shows them when the new backend embeds a menu entry that does not exist or that the role
 * may not open (backend/index/controller/main.js, startEmbeddedModule). This migration adds them in German and
 * English for existing shops. Existing snippets with the same name are kept (INSERT IGNORE).
 */
class Migrations_Migration3017 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'backend/index/controller/main';

    /**
     * name => locale => value, identical to snippets/backend/index/controller/main.ini
     */
    public const VALUES = [
        'nuevo5_embed/not_found_title' => [
            'de_DE' => 'Modul nicht verfügbar',
            'en_GB' => 'Module not available',
        ],
        'nuevo5_embed/not_found_text' => [
            'de_DE' => 'Dieses Modul gibt es nicht, oder Ihre Rolle darf es nicht öffnen.',
            'en_GB' => 'This module does not exist or your role is not allowed to open it.',
        ],
    ];

    public function up($modus)
    {
        foreach (self::VALUES as $name => $values) {
            foreach ($values as $locale => $value) {
                $this->addSql(sprintf(
                    'INSERT IGNORE INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)'
                    . ' SELECT %s, 1, id, %s, %s, NOW(), NOW(), 0 FROM s_core_locales WHERE locale = %s',
                    $this->connection->quote(self::SNIPPET_NAMESPACE),
                    $this->connection->quote($name),
                    $this->connection->quote($value),
                    $this->connection->quote($locale)
                ));
            }
        }
    }
}
