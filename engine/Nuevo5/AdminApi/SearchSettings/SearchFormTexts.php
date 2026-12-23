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

namespace Nuevo5\AdminApi\SearchSettings;

use Nuevo5\AdminApi\Settings\FormDescription;
use Nuevo5\AdminApi\Settings\SettingsFormExtension;

/**
 * Groups and plain texts of the basic settings form "Search", on top of CoreFormTexts. German for "de_*", English for
 * all other languages.
 */
final class SearchFormTexts implements SettingsFormExtension
{
    private const GROUPS = [
        'results' => ['Ergebnisseite', 'Result page', false],
        'input' => ['Eingabe und Suchvorschläge', 'Input and suggestions', false],
        'match' => ['Genauigkeit der Treffer', 'Accuracy of the hits', false],
        'expert' => ['Feinabstimmung', 'Fine tuning', true],
    ];

    /**
     * Field => group, label and help, German and English each
     */
    private const FIELDS = [
        'searchFacets' => ['results', ['Filter auf der Ergebnisseite', 'Filters on the result page'], ['Die Suche zeigt nur die Filter aus dieser Liste, in dieser Reihenfolge. Füge neue Filter hier hinzu, sonst erscheinen sie nur in Kategorien.', 'The search shows only the filters of this list, in this order. Add new filters here, otherwise they appear in categories only.']],
        'searchSortings' => ['results', ['Sortierungen auf der Ergebnisseite', 'Sortings on the result page'], ['Die erste Sortierung gilt zu Beginn, die übrigen stehen zur Auswahl.', 'The first sorting applies at the beginning, the others can be chosen.']],
        'searchProductBoxLayout' => ['results', ['Darstellung der Artikel', 'Look of the articles'], null],
        'fuzzysearchselectperpage' => ['results', ['Auswahl: Artikel pro Seite', 'Choice: articles per page'], ['Trenne die Zahlen mit einem senkrechten Strich, z. B. 12|24|36.', 'Separate numbers with a vertical bar, e.g. 12|24|36.']],
        'minsearchlenght' => ['input', ['Mindestlänge des Suchworts', 'Minimum length of a search word'], ['Kürzere Eingaben lösen keine Suche aus.', 'Shorter input starts no search.']],
        'maxlivesearchresults' => ['input', ['Vorschläge während der Eingabe', 'Suggestions while typing'], ['Höchstzahl der Artikel in der Vorschau unter dem Suchfeld.', 'Largest number of articles in the preview below the search field.']],
        'badwords' => ['input', ['Wörter, die die Suche übergeht', 'Words the search ignores'], ['Füllwörter wie „und“ oder „der“, mit Komma getrennt.', 'Fill words such as “and” or “the”, separated by commas.']],
        'enableAndSearchLogic' => ['match', ['Alle Suchwörter müssen vorkommen', 'All search words must match'], ['An: „rotes Kleid“ findet nur Artikel mit beiden Wörtern. Aus: Ein Wort genügt.', 'On: “red dress” finds only articles with both words. Off: one word is enough.']],
        'activateNumberSearch' => ['match', ['Artikelnummern direkt finden', 'Find article numbers directly'], ['Eine genau eingegebene Artikelnummer führt zum Artikel, auch bei Varianten.', 'An article number typed exactly leads to the article, also for variants.']],
        'fuzzysearchmindistancentop' => ['match', ['Mindestrelevanz im Vergleich zum besten Treffer (%)', 'Minimum relevance compared with the best hit (%)'], ['Höher: weniger, aber passendere Treffer. Üblich: 20.', 'Higher: fewer but better hits. Usual: 20.']],
        'fuzzysearchexactmatchfactor' => ['expert', ['Gewicht genauer Treffer', 'Weight of exact hits'], ['Üblich: 100.', 'Usual: 100.']],
        'fuzzysearchpatternmatchfactor' => ['expert', ['Gewicht von Teiltreffern', 'Weight of partial hits'], ['„Schuh“ in „Laufschuh“. Üblich: 50.', '“shoe” in “running shoes”. Usual: 50.']],
        'fuzzysearchmatchfactor' => ['expert', ['Gewicht unscharfer Treffer', 'Weight of vague hits'], ['Für Treffer in sehr kurzen Wörtern (bis 3 Zeichen). Üblich: 5.', 'For hits in very short words (up to 3 characters). Usual: 5.']],
        'fuzzysearchpartnamedistancen' => ['expert', ['Mindestanteil bei Teiltreffern (%)', 'Minimum share of partial hits (%)'], ['Das kürzere von Eingabe und gefundenem Wort muss mindestens so viel des längeren ausmachen. Üblich: 25.', 'The shorter of input and word found must be at least this share of the longer one. Usual: 25.']],
    ];

    public function describe(string $form, string $language): ?FormDescription
    {
        if ($form !== 'Search') {
            return null;
        }
        $index = str_starts_with($language, 'de') ? 0 : 1;
        $groups = [];
        foreach (self::GROUPS as $name => $group) {
            $groups[] = ['name' => $name, 'label' => $group[$index], 'help' => null, 'collapsed' => $group[2]];
        }
        $fields = [];
        foreach (self::FIELDS as $name => [$group, $label, $help]) {
            $fields[$name] = ['group' => $group, 'label' => $label[$index]] + ($help !== null ? ['help' => $help[$index]] : []);
        }

        return new FormDescription(null, $groups, $fields);
    }
}
