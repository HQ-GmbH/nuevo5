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
 * Texts of the contrast hint of the theme manager (backend/theme/controller/detail.js, showContrastWarnings) in German
 * and English for existing shops. Existing snippets with the same name are kept (INSERT IGNORE).
 */
class Migrations_Migration3195 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'backend/theme/main';

    /**
     * name => locale => value, identical to snippets/backend/theme/main.ini
     */
    public const VALUES = [
        'contrast_title' => [
            'de_DE' => 'Kontrast prüfen',
            'en_GB' => 'Check contrast',
        ],
        'contrast_intro' => [
            'de_DE' => 'Die Konfiguration ist gespeichert. Diese Farbpaare liegen unter dem Kontrast, den WCAG 2.1 AA verlangt; Text oder Felder sind dann schwer lesbar:',
            'en_GB' => 'The configuration has been saved. These colour pairs are below the contrast required by WCAG 2.1 AA, so text or fields may be hard to read:',
        ],
        'contrast_on' => [
            'de_DE' => 'auf',
            'en_GB' => 'on',
        ],
        'contrast_minimum' => [
            'de_DE' => 'mindestens',
            'en_GB' => 'minimum',
        ],
        'contrast_hint' => [
            'de_DE' => 'Werte mit anderen LESS-Funktionen oder Transparenz werden nicht geprüft.',
            'en_GB' => 'Values that use other LESS functions or transparency are not checked.',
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
