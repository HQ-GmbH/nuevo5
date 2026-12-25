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
 * Texts for forms, calendar, prices and ratings for keyboard and screen reader users (jquery.accessibility-forms.js,
 * jquery.datepicker.js) in German and English for existing shops. Existing snippets with the same name are kept (INSERT IGNORE).
 */
class Migrations_Migration3239 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'frontend/index/accessibility';

    /**
     * name => locale => value, identical to snippets/frontend/index/accessibility.ini
     */
    public const VALUES = [
        'A11yFieldRequired' => [
            'de_DE' => 'Bitte füllen Sie dieses Feld aus.',
            'en_GB' => 'Please fill in this field.',
        ],
        'A11yCheckboxRequired' => [
            'de_DE' => 'Bitte setzen Sie dieses Häkchen, um fortzufahren.',
            'en_GB' => 'Please tick this box to continue.',
        ],
        'A11ySelectConfirm' => [
            'de_DE' => 'Die Auswahl gilt, sobald Sie die Eingabetaste drücken oder das Feld verlassen.',
            'en_GB' => 'The selection is applied with Enter or when you leave the field.',
        ],
        'A11yDateCalendar' => [
            'de_DE' => 'Kalender',
            'en_GB' => 'Calendar',
        ],
        'A11yDatePreviousMonth' => [
            'de_DE' => 'Vorheriger Monat',
            'en_GB' => 'Previous month',
        ],
        'A11yDateNextMonth' => [
            'de_DE' => 'Nächster Monat',
            'en_GB' => 'Next month',
        ],
        'A11yDateYear' => [
            'de_DE' => 'Jahr',
            'en_GB' => 'Year',
        ],
        'A11yDateHour' => [
            'de_DE' => 'Stunde',
            'en_GB' => 'Hour',
        ],
        'A11yDateMinute' => [
            'de_DE' => 'Minute',
            'en_GB' => 'Minute',
        ],
        'A11yDateSecond' => [
            'de_DE' => 'Sekunde',
            'en_GB' => 'Second',
        ],
        'A11yOldPrice' => [
            'de_DE' => 'Durchgestrichener Preis:',
            'en_GB' => 'Crossed-out price:',
        ],
        'A11yRatingLabel' => [
            'de_DE' => 'Bewertung',
            'en_GB' => 'Rating',
        ],
        'A11yRatingAtLeast' => [
            'de_DE' => '%s von 5 Sternen oder mehr',
            'en_GB' => '%s out of 5 stars or more',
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
