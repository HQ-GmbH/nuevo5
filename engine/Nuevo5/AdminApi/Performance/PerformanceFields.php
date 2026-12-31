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

namespace Nuevo5\AdminApi\Performance;

/**
 * Settings that influence the speed of the shop, collected from several forms of the settings: groups, texts and
 * limits, each text as [German, English]. Names are those of s_core_config_elements; keys of a field: see
 * Nuevo5\AdminApi\Settings\FormDescription, "choices" are options as [value, [German, English]].
 */
final class PerformanceFields
{
    public const HTTP_CACHE_TIMES = 'cacheControllers';

    public const HTTP_CACHE_EXCEPTIONS = 'noCacheControllers';

    private const TEXT_KEYS = ['label', 'help', 'confirm'];

    private const GROUPS = [
        'httpCache' => [
            'label' => ['Seiten-Cache', 'Page cache'],
            'help' => ['Der Shop merkt sich fertige Seiten und liefert sie sofort aus. Das wirkt nur im Produktivmodus.', 'The shop keeps finished pages and delivers them at once. This only works in production mode.'],
        ],
        'categories' => [
            'label' => ['Kategorieseiten und Filter', 'Category pages and filters'],
            'help' => ['Wie viele Artikel auf einmal geladen werden und wie Filter reagieren.', 'How many products are loaded at once and how filters react.'],
        ],
        'topSeller' => [
            'label' => ['Topseller', 'Top sellers'],
            'help' => ['Für Topseller wertet der Shop viele Bestellungen aus. In großen Shops ist „Per Cronjob“ die richtige Wahl.', 'For top sellers the shop evaluates many orders. In large shops "By cron job" is the right choice.'],
        ],
        'recommendations' => [
            'label' => ['Empfehlungen auf der Artikelseite', 'Recommendations on the product page'],
            'help' => ['„Kunden kauften auch“ und „Kunden haben sich ebenfalls angesehen“.', '"Customers also bought" and "Customers also viewed".'],
        ],
        'search' => [
            'label' => ['Suche', 'Search'],
            'help' => ['Die Suche arbeitet mit einem Verzeichnis aller Suchwörter, dem Suchindex.', 'The search uses a directory of all search words, the search index.'],
        ],
        'seo' => [
            'label' => ['SEO-URLs', 'SEO URLs'],
            'help' => ['Lesbare Adressen wie /schuhe/sneaker statt /cat?id=5.', 'Readable addresses such as /shoes/sneakers instead of /cat?id=5.'],
        ],
        'display' => [
            'label' => ['Weitere Funktionen im Shop', 'More functions in the shop'],
            'help' => ['Funktionen, die bei jedem Seitenaufruf etwas Zeit kosten.', 'Functions that cost a little time with every page view.'],
        ],
        'sitemap' => [
            'label' => ['Sitemap erzeugen', 'Generating the sitemap'],
            'help' => ['Die Sitemap ist eine Liste aller Seiten für Suchmaschinen.', 'The sitemap is a list of all pages for search engines.'],
        ],
    ];

    private const FIELDS = [
        'proxyPrune' => ['group' => 'httpCache', 'type' => 'boolean', 'label' => ['Geänderte Seiten automatisch erneuern', 'Renew changed pages automatically'], 'help' => ['Empfohlen. Nach dem Speichern eines Artikels oder einer Kategorie entfernt der Shop die betroffenen Seiten aus dem Cache. Ohne die Automatik sehen Besucher Änderungen erst, wenn die Cachezeit abgelaufen ist.', 'Recommended. After saving a product or a category, the shop removes the pages concerned from the cache. Without this, visitors see changes only after the cache time has passed.']],
        'admin' => ['group' => 'httpCache', 'type' => 'boolean', 'label' => ['Cache umgehen, solange du aus dem Backend heraus im Shop unterwegs bist', 'Bypass the cache while you use the shop from the backend'], 'help' => ['Artikelvorschau und Bestellung im Namen eines Kunden zeigen dann immer den aktuellen Stand.', 'The product preview and orders on behalf of a customer then always show the current state.']],
        'proxy' => ['group' => 'httpCache', 'type' => 'text', 'maxLength' => 1000, 'label' => ['Adresse eines vorgeschalteten Cache-Servers', 'Address of a cache server in front of the shop'], 'help' => ['Nur für einen eigenen Cache-Server wie Varnish, z. B. http://127.0.0.1:6081. Trage die Adresse des Cache-Servers selbst ein, nicht die des Shops. Ob er antwortet, zeigt die Systemprüfung. Trenne mehrere Adressen mit Komma. Lass das Feld sonst leer.', 'Only for a separate cache server such as Varnish run by your hosting provider, e.g. http://127.0.0.1:6081. Enter the address of the cache server itself, not that of the shop. The system check shows whether it answers. Separate several addresses with commas. Otherwise leave empty.']],

        'articlesperpage' => ['group' => 'categories', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 500, 'label' => ['Artikel pro Seite', 'Products per page'], 'help' => ['Je mehr Artikel, desto länger lädt die Seite. Üblich sind 12 bis 48.', 'The more products, the longer the page takes to load. 12 to 48 are common.']],
        'listingMode' => ['group' => 'categories', 'type' => 'select', 'label' => ['Wenn ein Kunde filtert', 'When a customer uses a filter'], 'choices' => [
            ['full_page_reload', ['Ganze Seite neu laden (braucht am wenigsten Leistung)', 'Reload the whole page (needs the least power)']],
            ['product_ajax_reload', ['Nur die Artikel neu laden', 'Reload only the products']],
            ['filter_ajax_reload', ['Artikel und Filter neu laden (braucht am meisten Leistung)', 'Reload products and filters (needs the most power)']],
        ], 'help' => ['Bei der letzten Möglichkeit verschwinden Filter, die zu keinem Artikel mehr passen.', 'With the last option, filters that no longer match any product disappear.']],
        'moveBatchModeEnabled' => ['group' => 'categories', 'type' => 'boolean', 'label' => ['Kategorien im klassischen Modul ohne sofortige Neuberechnung verschieben', 'Move categories in the classic module without immediate recalculation'], 'help' => ['Nur für sehr große Kategoriebäume. Danach muss der Kategoriebaum im klassischen Modul neu aufgebaut werden, sonst fehlen Artikel in Kategorien.', 'Only for very large category trees. Afterwards the category tree has to be rebuilt in the classic module, otherwise products are missing from categories.']],

        'topSellerActive' => ['group' => 'topSeller', 'type' => 'boolean', 'label' => ['Topseller im Shop anzeigen', 'Show top sellers in the shop']],
        'topSellerPseudoSales' => ['group' => 'topSeller', 'type' => 'boolean', 'visibleWhen' => self::TOP_SELLER, 'label' => ['Pseudo-Verkäufe mitzählen', 'Count pseudo sales'], 'help' => ['Rechnet die am Artikel eingetragenen Pseudo-Verkäufe dazu.', 'Adds the pseudo sales entered in the product.']],
        'chartinterval' => ['group' => 'topSeller', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 3650, 'visibleWhen' => self::TOP_SELLER, 'label' => ['Bestellungen der letzten Tage berücksichtigen', 'Consider the orders of the last days'], 'help' => ['Anzahl der Tage, z. B. 90.', 'Number of days, e.g. 90.']],
        'topSellerValidationTime' => ['group' => 'topSeller', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 365, 'visibleWhen' => self::TOP_SELLER, 'label' => ['Verkaufszahlen neu berechnen nach (Tagen)', 'Recalculate the sales figures after (days)']],
        'topSellerRefreshStrategy' => ['group' => 'topSeller', 'visibleWhen' => self::TOP_SELLER, 'label' => ['Verkaufszahlen aktualisieren', 'Update the sales figures']] + self::STRATEGY,

        'alsoBoughtShow' => ['group' => 'recommendations', 'type' => 'boolean', 'label' => ['„Kunden kauften auch“ anzeigen', 'Show "customers also bought"']],
        'similarViewedShow' => ['group' => 'recommendations', 'type' => 'boolean', 'label' => ['„Kunden haben sich ebenfalls angesehen“ anzeigen', 'Show "customers also viewed"']],
        'similarActive' => ['group' => 'recommendations', 'type' => 'boolean', 'label' => ['Gemeinsam angesehene Artikel auswerten', 'Evaluate products viewed together'], 'help' => ['Grundlage für „Kunden haben sich ebenfalls angesehen“. Ausschalten spart Leistung, die Empfehlungen veralten dann.', 'Basis for "customers also viewed". Switching it off saves power, but the recommendations become outdated.']],
        'similarValidationTime' => ['group' => 'recommendations', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 365, 'visibleWhen' => self::SIMILAR, 'label' => ['Auswertung erneuern nach (Tagen)', 'Renew the evaluation after (days)']],
        'similarRefreshStrategy' => ['group' => 'recommendations', 'visibleWhen' => self::SIMILAR, 'label' => ['Auswertung aktualisieren', 'Update the evaluation']] + self::STRATEGY,

        'searchRefreshStrategy' => ['group' => 'search', 'label' => ['Suchindex aktualisieren', 'Update the search index'], 'choices' => [
            [3, ['Sofort nach jeder Änderung (empfohlen)', 'At once after every change (recommended)']],
            [2, ['Nur per Cronjob', 'Only by cron job']],
            [1, ['Nur von Hand', 'Only by hand']],
        ], 'help' => [
            '„Sofort“ findet neue und geänderte Artikel gleich nach dem Speichern. „Per Cronjob“ und „von Hand“ zeigen sie erst nach dem nächsten Neuaufbau.',
            '"At once" finds new and changed products right after saving. "By cron job" and "by hand" show them only after the next rebuild.',
        ]] + self::STRATEGY,
        'cachesearch' => ['group' => 'search', 'type' => 'interval', 'min' => 3600, 'label' => ['Suchindex erneuern nach', 'Renew the search index after'], 'help' => ['Mit „Sofort“ baut der Shop den Index nach dieser Zeit einmal ganz neu, in großen Shops im Hintergrund. Mindestens eine Stunde.', 'With "at once" the shop rebuilds the whole index after this time, in large shops in the background. At least one hour.']],
        'traceSearch' => ['group' => 'search', 'type' => 'boolean', 'label' => ['Suchbegriffe für die Statistik speichern', 'Store search terms for the statistics'], 'help' => ['Grundlage der Auswertung „Beliebte Suchbegriffe“.', 'Basis of the report "popular search terms".']],

        'seoRefreshStrategy' => ['group' => 'seo', 'label' => ['SEO-URLs aktualisieren', 'Update the SEO URLs']] + self::STRATEGY,
        'routercache' => ['group' => 'seo', 'type' => 'interval', 'min' => 3600, 'label' => ['SEO-URLs erneuern nach', 'Renew the SEO URLs after'], 'help' => ['Mindestens eine Stunde, üblich ist ein Tag.', 'At least one hour, one day is common.']],

        'lastarticles_show' => ['group' => 'display', 'type' => 'boolean', 'label' => ['Zuletzt angesehene Artikel anzeigen', 'Show recently viewed products']],
        'lastarticlestoshow' => ['group' => 'display', 'type' => 'number', 'options' => self::WHOLE_NUMBER, 'min' => 1, 'max' => 100, 'visibleWhen' => [['field' => 'lastarticles_show', 'op' => 'eq', 'value' => true]], 'label' => ['Anzahl zuletzt angesehener Artikel', 'Number of recently viewed products']],
        'disableArticleNavigation' => ['group' => 'display', 'type' => 'boolean', 'label' => ['Pfeile zum vorigen und nächsten Artikel ausblenden', 'Hide the arrows to the previous and next product'], 'help' => ['Spart auf der Artikelseite eine aufwendige Abfrage.', 'Saves an expensive query on the product page.']],
        'disableShopwareStatistics' => ['group' => 'display', 'type' => 'boolean', 'label' => ['Eingebaute Besucherstatistik ausschalten', 'Switch off the built-in visitor statistics'], 'help' => ['Auswertungen zu Besuchern und Seitenaufrufen bleiben dann leer, und zuletzt angesehene Artikel werden nicht mehr gespeichert.', 'Reports about visitors and page views then stay empty, and recently viewed products are no longer stored.'], 'confirm' => ['Ab dann fehlen in den Auswertungen die Besucherzahlen. Sie lassen sich nicht nachträglich ermitteln.', 'From then on the visitor numbers are missing from the reports. They cannot be determined afterwards.'], 'confirmValue' => true],
        'minifyHtml' => ['group' => 'display', 'type' => 'boolean', 'label' => ['Leerzeichen aus dem HTML entfernen', 'Remove white space from the HTML'], 'help' => ['Seiten werden etwas kleiner, das Erzeugen dauert etwas länger. Lohnt sich nur zusammen mit dem Seiten-Cache.', 'Pages become slightly smaller, creating them takes slightly longer. Only worthwhile together with the page cache.']],
        'http2Push' => ['group' => 'display', 'type' => 'boolean', 'label' => ['CSS und JavaScript vorab ankündigen (HTTP/2 Push)', 'Announce CSS and JavaScript in advance (HTTP/2 push)'], 'help' => ['Hängt vom Webserver ab. Heutige Browser nutzen es kaum noch.', 'Depends on the web server. Current browsers hardly use it any more.']],

        'sitemapRefreshStrategy' => ['group' => 'sitemap', 'label' => ['Sitemap aktualisieren', 'Update the sitemap']] + self::STRATEGY,
        'sitemapRefreshTime' => ['group' => 'sitemap', 'type' => 'interval', 'min' => 3600, 'label' => ['Sitemap erneuern nach', 'Renew the sitemap after'], 'help' => ['Mindestens eine Stunde, üblich ist ein Tag.', 'At least one hour, one day is common.']],

        self::HTTP_CACHE_TIMES => [],
        self::HTTP_CACHE_EXCEPTIONS => [],
    ];

    private const WHOLE_NUMBER = ['allowDecimals' => false];

    private const TOP_SELLER = [['field' => 'topSellerActive', 'op' => 'eq', 'value' => true]];

    private const SIMILAR = [['field' => 'similarActive', 'op' => 'eq', 'value' => true]];

    /**
     * How data is renewed that the shop calculates in advance
     */
    private const STRATEGY = [
        'type' => 'select',
        'choices' => [
            [2, ['Per Cronjob, im Hintergrund (empfohlen)', 'By cron job, in the background (recommended)']],
            [3, ['Sofort, während Kunden den Shop nutzen', 'At once, while customers use the shop']],
            [1, ['Nur von Hand', 'Only by hand']],
        ],
        'help' => [
            '„Per Cronjob“ setzt voraus, dass auf dem Server der Cronjob des Shops eingerichtet ist. „Sofort“ kann einzelne Seitenaufrufe stark bremsen.',
            '"By cron job" requires that the cron job of the shop is set up on the server. "At once" can slow down single page views considerably.',
        ],
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::FIELDS);
    }

    /**
     * @return list<array{name: string, label: string, help: string, collapsed: bool}>
     */
    public static function groups(string $language): array
    {
        $index = self::index($language);
        $groups = [];
        foreach (self::GROUPS as $name => $group) {
            $groups[] = ['name' => $name, 'label' => $group['label'][$index], 'help' => $group['help'][$index], 'collapsed' => false];
        }

        return $groups;
    }

    /**
     * Description of a field for SettingsFieldFactory.
     *
     * @return array<string, mixed>
     */
    public static function describe(string $name, string $language): array
    {
        $index = self::index($language);
        $field = self::field($name);
        foreach (self::TEXT_KEYS as $key) {
            if (\is_array($field[$key] ?? null)) {
                $field[$key] = $field[$key][$index];
            }
        }
        if (\is_array($field['choices'] ?? null)) {
            $field['options'] = ['store' => array_map(static fn (array $choice): array => [$choice[0], $choice[1][$index]], $field['choices'])];
            unset($field['choices']);
        }

        return $field;
    }

    /**
     * @return array<string, mixed>
     */
    private static function field(string $name): array
    {
        return self::FIELDS[$name];
    }

    private static function index(string $language): int
    {
        return str_starts_with($language, 'de') ? 0 : 1;
    }
}
