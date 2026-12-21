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
 * Name of the close button of modal boxes for screen readers (jquery.accessibility.js, $.modal as ARIA dialog) in
 * German and English for existing shops. Existing snippets with the same name are kept (INSERT IGNORE).
 */
class Migrations_Migration3196 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'frontend/index/accessibility';

    /**
     * name => locale => value, identical to snippets/frontend/index/accessibility.ini
     */
    public const VALUES = [
        'A11yDialogClose' => [
            'de_DE' => 'Schließen',
            'en_GB' => 'Close',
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
