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
 * Roadmap R5, part 2 (WCAG 3.3.1, 1.4.1, 4.1.3): snippets for labels and error texts at form fields and for
 * status messages read by screen readers.
 *
 * New snippets are added in German and English (INSERT IGNORE, existing snippets with the same name are kept).
 * Error notes that referred only to the colour ("alle rot markierten Felder") are reworded, but only where the
 * snippet still contains the delivered text and was not changed by the shop owner (dirty = 0).
 */
class Migrations_Migration3094 extends AbstractMigration
{
    /**
     * namespace => name => locale => value, identical to the snippet files under snippets/.
     */
    public const NEW_VALUES = [
        'frontend/_includes/form_field_error' => [
            'FormFieldErrorPrefix' => [
                'de_DE' => 'Fehler:',
                'en_GB' => 'Error:',
            ],
            'FormFieldErrorDefault' => [
                'de_DE' => 'Bitte füllen Sie dieses Feld korrekt aus.',
                'en_GB' => 'Please fill in this field correctly.',
            ],
        ],
        'frontend/index/accessibility' => [
            'A11yCartAdded' => [
                'de_DE' => 'Der Artikel wurde in den Warenkorb gelegt.',
                'en_GB' => 'The item has been added to the cart.',
            ],
            'A11yFilterResults' => [
                'de_DE' => '%s Produkte gefunden',
                'en_GB' => '%s products found',
            ],
            'A11yFilterRemove' => [
                'de_DE' => 'Filter entfernen:',
                'en_GB' => 'Remove filter:',
            ],
        ],
        'frontend/forms/elements' => [
            'SupportInfoFillField' => [
                'de_DE' => 'Bitte füllen Sie dieses Pflichtfeld aus.',
                'en_GB' => 'Please fill in this required field.',
            ],
        ],
        'frontend/newsletter/index' => [
            'sNewsletterLabelSelect' => [
                'de_DE' => 'Anmelden oder abmelden',
                'en_GB' => 'Subscribe or unsubscribe',
            ],
        ],
    ];

    /**
     * Namespace, locale, name, delivered value, new value (new value identical to the snippet files).
     */
    public const CHANGED_VALUES = [
        ['frontend/account/internalMessages', 'de_DE', 'ErrorFillIn', 'Bitte füllen Sie alle rot markierten Felder aus', 'Bitte prüfen Sie die markierten Felder. Was fehlt, steht jeweils direkt am Feld.'],
        ['frontend/account/internalMessages', 'en_GB', 'ErrorFillIn', 'Please fill out all fields that are marked red', 'Please check the marked fields. What is missing is shown at each field.'],
        ['frontend/forms/elements', 'de_DE', 'SupportInfoFillRedFields', 'Bitte füllen Sie alle rot markierten Felder aus.', 'Bitte füllen Sie alle Pflichtfelder aus. Die Hinweise stehen jeweils am Feld.'],
        ['frontend/forms/elements', 'en_GB', 'SupportInfoFillRedFields', 'Please fill out all fields that are marked red', 'Please fill in all required fields. The notes are shown at each field.'],
        ['frontend/blog/comments', 'de_DE', 'BlogInfoFailureFields', 'Bitte füllen Sie alle rot markierten Felder aus', 'Bitte füllen Sie alle Pflichtfelder aus.'],
        ['frontend/blog/comments', 'en_GB', 'BlogInfoFailureFields', 'Please complete all fields marked in red', 'Please fill in all required fields.'],
        ['frontend/detail/comment', 'de_DE', 'DetailCommentInfoFillOutFields', 'Bitte füllen Sie alle rot markierten Felder aus.', 'Bitte füllen Sie alle Pflichtfelder aus. Die Hinweise stehen jeweils am Feld.'],
        ['frontend/detail/comment', 'en_GB', 'DetailCommentInfoFillOutFields', 'Please complete all fields marked in red.', 'Please fill in all required fields. The notes are shown at each field.'],
    ];

    public function up($modus)
    {
        foreach (self::NEW_VALUES as $namespace => $names) {
            foreach ($names as $name => $values) {
                foreach ($values as $locale => $value) {
                    $this->addSql(sprintf(
                        'INSERT IGNORE INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)'
                        . ' SELECT %s, 1, id, %s, %s, NOW(), NOW(), 0 FROM s_core_locales WHERE locale = %s',
                        $this->connection->quote($namespace),
                        $this->connection->quote($name),
                        $this->connection->quote($value),
                        $this->connection->quote($locale)
                    ));
                }
            }
        }

        foreach (self::CHANGED_VALUES as [$namespace, $locale, $name, $delivered, $new]) {
            $this->addSql(sprintf(
                'UPDATE s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID SET s.`value` = %s, s.updated = NOW()'
                . ' WHERE s.`namespace` = %s AND s.`name` = %s AND l.locale = %s AND s.`value` = %s AND (s.dirty = 0 OR s.dirty IS NULL)',
                $this->connection->quote($new),
                $this->connection->quote($namespace),
                $this->connection->quote($name),
                $this->connection->quote($locale),
                $this->connection->quote($delivered)
            ));
        }
    }
}
