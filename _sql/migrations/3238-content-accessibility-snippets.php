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
 * Roadmap R5: texts for screen readers at sliders, image gallery, shopping worlds, comparison and navigation (German
 * and English) for existing shops. Existing snippets with the same name are kept (INSERT IGNORE).
 */
class Migrations_Migration3238 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'frontend/index/accessibility';

    /**
     * name => locale => value, identical to snippets/frontend/index/accessibility.ini
     */
    public const VALUES = [
        'A11ySliderPrevious' => [
            'de_DE' => 'Zurück',
            'en_GB' => 'Previous',
        ],
        'A11ySliderNext' => [
            'de_DE' => 'Weiter',
            'en_GB' => 'Next',
        ],
        'A11ySliderPosition' => [
            'de_DE' => 'Bild %s von %s',
            'en_GB' => 'Image %s of %s',
        ],
        'A11ySliderGoTo' => [
            'de_DE' => 'Bild %s von %s anzeigen',
            'en_GB' => 'Show image %s of %s',
        ],
        'A11yMotionStop' => [
            'de_DE' => 'Automatische Bewegung anhalten',
            'en_GB' => 'Stop automatic movement',
        ],
        'A11yMotionStart' => [
            'de_DE' => 'Automatische Bewegung starten',
            'en_GB' => 'Start automatic movement',
        ],
        'A11yGalleryOpen' => [
            'de_DE' => 'Bild vergrößern',
            'en_GB' => 'Enlarge image',
        ],
        'A11yGalleryLabel' => [
            'de_DE' => 'Bilder in groß',
            'en_GB' => 'Large images',
        ],
        'A11yZoomIn' => [
            'de_DE' => 'Vergrößern',
            'en_GB' => 'Zoom in',
        ],
        'A11yZoomOut' => [
            'de_DE' => 'Verkleinern',
            'en_GB' => 'Zoom out',
        ],
        'A11yZoomReset' => [
            'de_DE' => 'Größe zurücksetzen',
            'en_GB' => 'Reset size',
        ],
        'A11yVideoLabel' => [
            'de_DE' => 'Video',
            'en_GB' => 'Video',
        ],
        'A11yVideoPlay' => [
            'de_DE' => 'Video abspielen',
            'en_GB' => 'Play video',
        ],
        'A11yVideoPause' => [
            'de_DE' => 'Video anhalten',
            'en_GB' => 'Pause video',
        ],
        'A11yYoutubeTitle' => [
            'de_DE' => 'YouTube-Video',
            'en_GB' => 'YouTube video',
        ],
        'A11yIframeTitle' => [
            'de_DE' => 'Eingebetteter Inhalt',
            'en_GB' => 'Embedded content',
        ],
        'A11yProductsLoaded' => [
            'de_DE' => '%s weitere Produkte geladen',
            'en_GB' => '%s more products loaded',
        ],
        'A11yCompareAdded' => [
            'de_DE' => 'Der Artikel wurde zum Vergleich hinzugefügt.',
            'en_GB' => 'The item has been added to the comparison.',
        ],
        'A11yCompareRemoved' => [
            'de_DE' => '%s wurde aus dem Vergleich entfernt.',
            'en_GB' => '%s has been removed from the comparison.',
        ],
        'A11yCompareEmpty' => [
            'de_DE' => 'Der Vergleich ist leer.',
            'en_GB' => 'The comparison is empty.',
        ],
        'A11yCompareRemoveItem' => [
            'de_DE' => 'Aus dem Vergleich entfernen:',
            'en_GB' => 'Remove from comparison:',
        ],
        'A11yRatingStars' => [
            'de_DE' => '%s von 5 Sternen',
            'en_GB' => '%s out of 5 stars',
        ],
        'A11yMenuToggle' => [
            'de_DE' => 'Untermenü von %s',
            'en_GB' => 'Submenu of %s',
        ],
        'A11yNavMain' => [
            'de_DE' => 'Hauptnavigation',
            'en_GB' => 'Main navigation',
        ],
        'A11yNavBreadcrumb' => [
            'de_DE' => 'Sie befinden sich hier',
            'en_GB' => 'You are here',
        ],
        'A11yNavService' => [
            'de_DE' => 'Service, Sprache und Vergleich',
            'en_GB' => 'Service, language and comparison',
        ],
        'A11yNavShop' => [
            'de_DE' => 'Suche, Konto und Warenkorb',
            'en_GB' => 'Search, account and cart',
        ],
        'A11yNavProducts' => [
            'de_DE' => 'Weitere Produkte',
            'en_GB' => 'More products',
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
