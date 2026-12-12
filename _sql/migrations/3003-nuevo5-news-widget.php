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
 * Dashboard widget "nuevo5 News" instead of "shopware News":
 * - The widget no longer fetches the news feed of shopware AG; it shows the news of this project
 *   (see Shopware\Components\News\NewsProvider). Its technical name stays, so existing dashboards keep it.
 * - Label and snippets are changed only if they still have the shipped value (snippets: dirty = 0).
 * - New setting "nuevo5NewsFetch" (Basic settings > System > Backend), enabled by default: fetch the feed of
 *   nuevo5.de at most every 8 hours. Disabled, the widget shows only the news bundled with the release.
 */
class Migrations_Migration3003 extends AbstractMigration
{
    /**
     * namespace, name, locale, old value, new value
     */
    private const SNIPPETS = [
        ['backend/index/view/widgets', 'news/title', 'de_DE', 'Shopware News', 'nuevo5 News'],
        ['backend/index/view/widgets', 'news/title', 'en_GB', 'Shopware News', 'nuevo5 News'],
        ['backend/index/view/widgets', 'news/offline_msg', 'de_DE', 'Wir können leider keine Verbindung zum Shopware Server aufbauen. Bitte prüfe Deine Internet-Verbindung und probiere es erneut.', 'Zurzeit liegen keine News vor.'],
        ['backend/index/view/widgets', 'news/offline_msg', 'en_GB', "We can't establish a connection to the Shopware server. Please check your connection and try again later.", 'No news available at the moment.'],
        ['backend/widget/labels', 'swag-shopware-news-widget', 'de_DE', 'shopware News', 'nuevo5 News'],
        ['backend/widget/labels', 'swag-shopware-news-widget', 'en_GB', 'shopware News', 'nuevo5 News'],
    ];

    public function up($modus)
    {
        $this->addSql("UPDATE s_core_widgets SET label = 'nuevo5 News' WHERE `name` = 'swag-shopware-news-widget' AND label = 'shopware News'");

        foreach (self::SNIPPETS as [$namespace, $name, $locale, $old, $new]) {
            $this->addSql(sprintf(
                'UPDATE s_core_snippets SET `value` = %s WHERE `namespace` = %s AND `name` = %s AND `value` = %s'
                . ' AND localeID = (SELECT id FROM s_core_locales WHERE locale = %s) AND (`dirty` = 0 OR `dirty` IS NULL)',
                $this->connection->quote($new),
                $this->connection->quote($namespace),
                $this->connection->quote($name),
                $this->connection->quote($old),
                $this->connection->quote($locale)
            ));
        }

        $sql = <<<'SQL'
SET @formId = (SELECT id FROM s_core_config_forms WHERE `name` = 'Auth' LIMIT 1);

INSERT IGNORE INTO s_core_config_elements (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5NewsFetch', 'b:1;', 'nuevo5-News von nuevo5.de abrufen',
    'Das Dashboard-Widget „nuevo5 News“ ruft höchstens alle 8 Stunden die News von nuevo5.de ab, nur wenn jemand das Dashboard öffnet. Dabei erhält nuevo5.de die IP-Adresse des Servers. Ausgeschaltet zeigt das Widget nur die mit dem Release gelieferten News.',
    'boolean', 0, 100, 0, NULL);

SET @elementId = (SELECT id FROM s_core_config_elements WHERE `name` = 'nuevo5NewsFetch' LIMIT 1);
INSERT IGNORE INTO s_core_config_element_translations (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, (SELECT id FROM s_core_locales WHERE locale = 'en_GB'), 'Fetch nuevo5 news from nuevo5.de',
    'The dashboard widget "nuevo5 News" fetches the news of nuevo5.de at most every 8 hours, only when someone opens the dashboard. nuevo5.de receives the IP address of the server. Disabled, the widget shows only the news shipped with the release.');
SQL;
        $this->addSql($sql);
    }
}
