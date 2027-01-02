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
 * Roadmap R5 (accessibility of the storefront): new storefront snippets, e.g. the text of the skip link to the
 * main content (WCAG 2.4.1). Adds them in German and English for existing shops; existing snippets with the
 * same name are kept (INSERT IGNORE).
 */
class Migrations_Migration3092 extends AbstractMigration
{
    /**
     * namespace => name => locale => value, as in the snippet files of that time. Later texts come with the import of the
     * snippet files.
     */
    public const VALUES = [
        'frontend/index/index' => [
            'IndexSkipToContent' => [
                'de_DE' => 'Zum Hauptinhalt springen',
                'en_GB' => 'Skip to main content',
            ],
            'IndexLanguageSelectLabel' => [
                'de_DE' => 'Sprache',
                'en_GB' => 'Language',
            ],
            'IndexCurrencySelectLabel' => [
                'de_DE' => 'Währung',
                'en_GB' => 'Currency',
            ],
        ],
        'frontend/checkout/cart_footer' => [
            'CheckoutFooterAddProductButton' => [
                'de_DE' => 'Artikel hinzufügen',
                'en_GB' => 'Add item',
            ],
            'CheckoutFooterAddVoucherButton' => [
                'de_DE' => 'Gutschein einlösen',
                'en_GB' => 'Redeem voucher',
            ],
        ],
    ];

    public function up($modus)
    {
        foreach (self::VALUES as $namespace => $names) {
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
    }
}
