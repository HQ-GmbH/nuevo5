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

use Nuevo5\AdminApi\Settings\SettingsPage;
use Nuevo5\AdminApi\Settings\SettingsPageProvider;

/**
 * Search, filters and sortings in the settings tree, instead of the masks of the classic backend.
 */
final class SearchSettingsPages implements SettingsPageProvider
{
    public function pages(): iterable
    {
        yield new SettingsPage(
            'Search',
            ['de' => 'Suche', 'en' => 'Search'],
            ['de' => 'Wo die Suche nachsieht, was Treffer nach oben bringt und wie die Ergebnisseite aussieht.', 'en' => 'Where the search looks, what moves hits to the top and what the result page looks like.'],
            'Frontend',
            ['de' => 'Relevanz Suchindex Suchfelder Livesuche Suchvorschläge', 'en' => 'relevance search index search fields live search suggestions'],
            [['config', 'read']]
        );
        yield new SettingsPage(
            'CustomSearch',
            ['de' => 'Filter und Sortierungen', 'en' => 'Filters and sortings'],
            ['de' => 'Filter und Sortierungen für Kategorien und Suche: Reihenfolge, Namen, eigene Filter.', 'en' => 'Filters and sortings for categories and the search: order, names, filters of your own.'],
            'Frontend',
            ['de' => 'Facetten Freitextfeld-Filter kombinierter Filter Variantenfilter Preisfilter Sortierung', 'en' => 'facets free text filter combined filter variant filter price filter sorting'],
            [['config', 'read']]
        );
    }
}
