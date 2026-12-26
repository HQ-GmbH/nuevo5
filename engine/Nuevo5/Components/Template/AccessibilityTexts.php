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

declare(strict_types=1);

namespace Nuevo5\Components\Template;

/**
 * Texts of the storefront scripts for screen readers. The browser has the standard texts in the script of the theme
 * (jquery.accessibility-texts.js), so a page only needs those that the shop has changed or translated.
 */
final class AccessibilityTexts
{
    /**
     * Tells the script to add the standard texts. A theme that prints its own texts does not have it and gets nothing added:
     * the standard texts are German, the page may be in another language.
     */
    public const MARKER = '_standard';

    /**
     * The same texts as in jquery.accessibility-texts.js and in the German snippets
     */
    public const STANDARD = [
        'fieldRequired' => 'Bitte füllen Sie dieses Feld aus.',
        'checkboxRequired' => 'Bitte setzen Sie dieses Häkchen, um fortzufahren.',
        'selectConfirm' => 'Die Auswahl gilt, sobald Sie die Eingabetaste drücken oder das Feld verlassen.',
        'dateCalendar' => 'Kalender',
        'datePreviousMonth' => 'Vorheriger Monat',
        'dateNextMonth' => 'Nächster Monat',
        'dateYear' => 'Jahr',
        'dateHour' => 'Stunde',
        'dateMinute' => 'Minute',
        'dateSecond' => 'Sekunde',
        'fieldErrorPrefix' => 'Fehler:',
        'cartAdded' => 'Der Artikel wurde in den Warenkorb gelegt.',
        'cartRemoved' => 'Artikel entfernt. Neue Summe: %s',
        'cartEmpty' => 'Artikel entfernt. Der Warenkorb ist leer.',
        'cartLoadError' => 'Der Warenkorb konnte nicht geladen werden. Bitte noch einmal versuchen.',
        'shippingError' => 'Die Versandkosten konnten nicht berechnet werden. Bitte noch einmal versuchen.',
        'checkoutTotal' => 'Neue Gesamtsumme: %s',
        'filterResults' => '%s Produkte gefunden',
        'filterRemove' => 'Filter entfernen:',
        'dialogClose' => 'Schließen',
        'sliderPrevious' => 'Zurück',
        'sliderNext' => 'Weiter',
        'sliderPosition' => 'Bild %s von %s',
        'sliderGoTo' => 'Bild %s von %s anzeigen',
        'motionStop' => 'Automatische Bewegung anhalten',
        'motionStart' => 'Automatische Bewegung starten',
        'galleryOpen' => 'Bild vergrößern',
        'galleryLabel' => 'Bilder in groß',
        'zoomIn' => 'Vergrößern',
        'zoomOut' => 'Verkleinern',
        'zoomReset' => 'Größe zurücksetzen',
        'videoPlay' => 'Video abspielen',
        'videoPause' => 'Video anhalten',
        'productsLoaded' => '%s weitere Produkte geladen',
        'compareAdded' => 'Der Artikel wurde zum Vergleich hinzugefügt.',
        'compareRemoved' => '%s wurde aus dem Vergleich entfernt.',
        'compareEmpty' => 'Der Vergleich ist leer.',
        'menuToggle' => 'Untermenü von %s',
    ];

    /**
     * @param string $texts all texts as JSON object
     *
     * @return string JSON object without the standard texts, but with the marker; anything else stays as it is
     */
    public static function changed(string $texts): string
    {
        $all = json_decode($texts, true);
        if (!\is_array($all)) {
            return $texts;
        }

        $changed = array_filter(
            $all,
            static fn (mixed $text, int|string $key): bool => $text !== (self::STANDARD[$key] ?? null),
            ARRAY_FILTER_USE_BOTH
        );
        if (\count($changed) !== \count($all)) {
            $changed[self::MARKER] = true;
        }

        return json_encode((object) $changed, JSON_THROW_ON_ERROR);
    }
}
