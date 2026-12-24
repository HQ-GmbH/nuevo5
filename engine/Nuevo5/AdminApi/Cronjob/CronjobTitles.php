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

namespace Nuevo5\AdminApi\Cronjob;

use Doctrine\DBAL\Connection;

/**
 * Names of the cron jobs of the shop in the language of the user. The names in the database are a mix of German and
 * English. Here and not in the texts of the page, because the list sorts and searches by them.
 *
 * @phpstan-import-type CronjobRow from CronjobRepository
 */
final class CronjobTitles
{
    /**
     * By action as in key()
     */
    public const TITLES = [
        'nuevo5cronwatch' => ['de' => 'Aufsicht über die Cronjobs', 'en' => 'Watching the cron jobs'],
        'nuevo5systemchecks' => ['de' => 'Systemprüfung', 'en' => 'System check'],
        'nuevo5updatesearch' => ['de' => 'Suche nach Updates', 'en' => 'Search for updates'],
        'birthday' => ['de' => 'Geburtstagsgruß', 'en' => 'Birthday greeting'],
        'clearing' => ['de' => 'Aufräumen', 'en' => 'Clean up'],
        'articlestock' => ['de' => 'Lagerbestand-Warnung', 'en' => 'Stock warning'],
        'search' => ['de' => 'Suchindex neu aufbauen', 'en' => 'Rebuild the search index'],
        'refreshsearchindex' => ['de' => 'Suchindex auffrischen', 'en' => 'Refresh the search index'],
        'notification' => ['de' => 'Verfügbarkeits-Benachrichtigung', 'en' => 'Availability notification'],
        'articlecomment' => ['de' => 'Bitte um Bewertung', 'en' => 'Request for a review'],
        'refreshtopseller' => ['de' => 'Topseller auffrischen', 'en' => 'Refresh the top sellers'],
        'refreshsimilarshown' => ['de' => '„Ebenfalls angesehen“ auffrischen', 'en' => 'Refresh “also viewed”'],
        'refreshseoindex' => ['de' => 'SEO-URLs auffrischen', 'en' => 'Refresh the SEO URLs'],
        'clearhttpcache' => ['de' => 'Seiten-Cache leeren', 'en' => 'Clear the page cache'],
        'mediacrawler' => ['de' => 'Unbenutzte Medien suchen', 'en' => 'Find unused media'],
        'cleanupsignatures' => ['de' => 'Warenkorb-Prüfdaten aufräumen', 'en' => 'Clean up basket signatures'],
        'refreshcustomerstreams' => ['de' => 'Customer Streams auffrischen', 'en' => 'Refresh the customer streams'],
        'cleanupcancelledbaskets' => ['de' => 'Abgebrochene Bestellungen aufräumen', 'en' => 'Clean up cancelled orders'],
        'cleanupguestcustomers' => ['de' => 'Gastkonten aufräumen', 'en' => 'Clean up guest accounts'],
        'optincleanup' => ['de' => 'Unbestätigte Vorgänge aufräumen', 'en' => 'Clean up unconfirmed actions'],
        'registrationcleanup' => ['de' => 'Unbestätigte Kundenkonten löschen', 'en' => 'Delete unconfirmed customer accounts'],
        'sitemapgeneration' => ['de' => 'Sitemap erzeugen', 'en' => 'Create the sitemap'],
        'maillogcleanup' => ['de' => 'E-Mail-Protokoll aufräumen', 'en' => 'Clean up the e-mail log'],
        'productexport' => ['de' => 'Produktexporte', 'en' => 'Product exports'],
        'nuevo5backgroundruns' => ['de' => 'Hintergrundverarbeitung', 'en' => 'Background processing'],
        'nuevo5pricehistory' => ['de' => 'Preisverlauf', 'en' => 'Price history'],
        'nuevo5masseditcleanup' => ['de' => 'Alte Läufe aufräumen', 'en' => 'Clean up old runs'],
        'nuevo5datevcleanup' => ['de' => 'DATEV-Exporte aufräumen', 'en' => 'Clean up DATEV exports'],
        'nuevo5notfoundcleanup' => ['de' => 'Nicht gefundene Seiten aufräumen', 'en' => 'Clean up pages not found'],
        'nuevo5emotionimportcleanup' => ['de' => 'Importe von Einkaufswelten aufräumen', 'en' => 'Clean up shopping world imports'],
        'nuevo5emotionpreviewcleanup' => ['de' => 'Alte Vorschauen von Einkaufswelten löschen', 'en' => 'Delete old previews of shopping worlds'],
    ];

    /**
     * Jobs created by hand and those of plugins keep their own name.
     *
     * @param CronjobRow $row
     * @param string     $language "de" or "en"
     */
    public static function title(array $row, string $language): string
    {
        $titles = CronjobRepository::origin($row) !== 'own' ? self::TITLES[self::key($row['action'])] ?? null : null;

        return $titles[$language === 'de' ? 'de' : 'en'] ?? $row['name'];
    }

    /**
     * SQL of title() for CronjobRepository::query().
     *
     * @param string $language "de" or "en"
     */
    public static function sql(Connection $connection, string $language): string
    {
        $key = "REPLACE(REPLACE(LOWER(c.action), '_', ''), 'shopwarecronjob', '')";
        $core = implode(', ', array_map($connection->quote(...), CronjobRepository::CORE_ACTIONS));
        $cases = '';
        foreach (self::TITLES as $action => $titles) {
            $cases .= sprintf(' WHEN %s THEN %s', $connection->quote($action), $connection->quote($titles[$language === 'de' ? 'de' : 'en']));
        }

        return sprintf('CASE WHEN c.pluginID = 0 AND %1$s NOT IN (%2$s) THEN c.name ELSE CASE %1$s%3$s ELSE c.name END END', $key, $core, $cases);
    }

    /**
     * "article_stock" and "Shopware_CronJob_ArticleStock" are the same job: "articlestock".
     */
    private static function key(string $action): string
    {
        return str_replace(['_', 'shopwarecronjob'], '', strtolower($action));
    }
}
