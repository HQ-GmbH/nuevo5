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

/**
 * Standard texts for screen readers. The page overwrites those the shop has changed or translated (frontend/index/index.tpl).
 * A page asks for them with "_standard"; a theme that prints its own window.a11ySnippets keeps exactly those.
 * Every text here must be the same as in Nuevo5\Components\Template\AccessibilityTexts and in the German snippets.
 */
;(function ($, window) {
    'use strict';

    var texts = window.a11ySnippets;

    if (!texts || !texts._standard) {
        return;
    }
    delete texts._standard;

    window.a11ySnippets = $.extend({
        'fieldRequired': 'Bitte füllen Sie dieses Feld aus.',
        'checkboxRequired': 'Bitte setzen Sie dieses Häkchen, um fortzufahren.',
        'selectConfirm': 'Die Auswahl gilt, sobald Sie die Eingabetaste drücken oder das Feld verlassen.',
        'dateCalendar': 'Kalender',
        'datePreviousMonth': 'Vorheriger Monat',
        'dateNextMonth': 'Nächster Monat',
        'dateYear': 'Jahr',
        'dateHour': 'Stunde',
        'dateMinute': 'Minute',
        'dateSecond': 'Sekunde',
        'fieldErrorPrefix': 'Fehler:',
        'cartAdded': 'Der Artikel wurde in den Warenkorb gelegt.',
        'cartRemoved': 'Artikel entfernt. Neue Summe: %s',
        'cartEmpty': 'Artikel entfernt. Der Warenkorb ist leer.',
        'cartLoadError': 'Der Warenkorb konnte nicht geladen werden. Bitte noch einmal versuchen.',
        'shippingError': 'Die Versandkosten konnten nicht berechnet werden. Bitte noch einmal versuchen.',
        'checkoutTotal': 'Neue Gesamtsumme: %s',
        'filterResults': '%s Produkte gefunden',
        'filterRemove': 'Filter entfernen:',
        'dialogClose': 'Schließen',
        'sliderPrevious': 'Zurück',
        'sliderNext': 'Weiter',
        'sliderPosition': 'Bild %s von %s',
        'sliderGoTo': 'Bild %s von %s anzeigen',
        'motionStop': 'Automatische Bewegung anhalten',
        'motionStart': 'Automatische Bewegung starten',
        'galleryOpen': 'Bild vergrößern',
        'galleryLabel': 'Bilder in groß',
        'zoomIn': 'Vergrößern',
        'zoomOut': 'Verkleinern',
        'zoomReset': 'Größe zurücksetzen',
        'videoPlay': 'Video abspielen',
        'videoPause': 'Video anhalten',
        'productsLoaded': '%s weitere Produkte geladen',
        'compareAdded': 'Der Artikel wurde zum Vergleich hinzugefügt.',
        'compareRemoved': '%s wurde aus dem Vergleich entfernt.',
        'compareEmpty': 'Der Vergleich ist leer.',
        'menuToggle': 'Untermenü von %s'
    }, texts);
})(jQuery, window);
