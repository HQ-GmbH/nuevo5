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
 * Default labels of filters and sortings in the shop language.
 *
 * The delivered filters ("Sofort lieferbar", "Hersteller", "Preis" ...) and sortings ("Erscheinungsdatum" ...)
 * are stored in German only. A language shop showed them in German unless the operator translated each one.
 * CustomListingHydrator now reads unchanged, untranslated default labels from the snippet namespace
 * frontend/listing/nuevo5_default_labels; this migration adds those snippets (German and English).
 * Existing snippets with the same name are kept (INSERT IGNORE).
 */
class Migrations_Migration3008 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'frontend/listing/nuevo5_default_labels';

    /**
     * snippet name, German, English
     */
    public const LABELS = [
        ['facet_category', 'Kategorien', 'Categories'],
        ['facet_immediate_delivery', 'Sofort lieferbar', 'Immediate delivery'],
        ['facet_manufacturer', 'Hersteller', 'Manufacturer'],
        ['facet_price', 'Preis', 'Price'],
        ['facet_shipping_free', 'Versandkostenfrei', 'Free shipping'],
        ['facet_vote_average', 'Bewertung', 'Rating'],
        ['facet_weight', 'Gewicht', 'Weight'],
        ['facet_width', 'Breite', 'Width'],
        ['facet_height', 'Höhe', 'Height'],
        ['facet_length', 'Länge', 'Length'],
        ['sorting_release_date', 'Erscheinungsdatum', 'Release date'],
        ['sorting_popularity', 'Beliebtheit', 'Popularity'],
        ['sorting_price_asc', 'Niedrigster Preis', 'Lowest price'],
        ['sorting_price_desc', 'Höchster Preis', 'Highest price'],
        ['sorting_product_name', 'Artikelbezeichnung', 'Product name'],
        ['sorting_search_ranking', 'Beste Ergebnisse', 'Best results'],
    ];

    public function up($modus)
    {
        foreach (self::LABELS as [$name, $german, $english]) {
            foreach (['de_DE' => $german, 'en_GB' => $english] as $locale => $value) {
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
