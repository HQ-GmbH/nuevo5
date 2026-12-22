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

use Nuevo5\AdminApi\Settings\SettingsPage;
use Nuevo5\AdminApi\Settings\SettingsPageProvider;

/**
 * Performance and sitemap in the tree of the settings, so that the search finds them.
 */
final class PerformanceSettingsPages implements SettingsPageProvider
{
    public function pages(): iterable
    {
        yield new SettingsPage(
            name: 'Performance',
            label: ['de' => 'Performance', 'en' => 'Performance'],
            description: ['de' => 'Seiten-Cache, Suchindex, SEO-URLs, Topseller und alles, was den Shop schneller macht.', 'en' => 'Page cache, search index, SEO URLs, top sellers and everything that makes the shop faster.'],
            group: 'Core',
            keywords: ['de' => 'Geschwindigkeit Cache HTTP-Cache Cachezeit Produktivmodus Cronjob', 'en' => 'speed cache HTTP cache cache time production mode cron job'],
            rights: [['performance', 'read']],
        );
        yield new SettingsPage(
            name: 'Sitemap',
            label: ['de' => 'Sitemap', 'en' => 'Sitemap'],
            description: ['de' => 'Liste aller Seiten für Suchmaschinen: eigene Adressen, Ausschlüsse und Aktualisierung.', 'en' => 'List of all pages for search engines: own addresses, exclusions and updates.'],
            group: 'Frontend',
            keywords: ['de' => 'Google Suchmaschine sitemap.xml', 'en' => 'Google search engine sitemap.xml'],
            rights: [['performance', 'read']],
        );
    }
}
