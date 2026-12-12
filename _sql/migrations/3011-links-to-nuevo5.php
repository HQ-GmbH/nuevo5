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
 * Links to websites of shopware AG (forum, wiki, store, account, GTC, update API) point to the project website
 * www.nuevo5.de instead, or are removed where they belong to a disabled function (store, account, update).
 * Only the exactly delivered values are changed: snippets changed by the shop operator (dirty = 1), own menu
 * entries, own plugins and configuration values saved by the operator stay untouched.
 */
class Migrations_Migration3011 extends AbstractMigration
{
    public const PROJECT_URL = 'https://www.nuevo5.de/';

    public const QUESTIONS_URL = 'https://www.nuevo5.de/#mitwirken';

    /**
     * Namespace, name, delivered value, new value (same values as in the snippet files).
     */
    public const SNIPPETS = [
        [
            'backend/first_run_wizard/main',
            'finish/content/message',
            'Now create your own <a href="https://account.shopware.com/">Shopware account</a>. You need this to log in to various Shopware platforms. An overview of the main Shopware platforms and their benefits is available here:',
            'Now create your own Shopware account. You need this to log in to various Shopware platforms. An overview of the main Shopware platforms and their benefits is available here:',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/forum',
            'https://forum.shopware.com/?locale=en-CA',
            'https://www.nuevo5.de/#mitwirken',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/account',
            'https://account.shopware.com/#/?lang=en',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/store',
            'https://store.shopware.com/en',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/content/message',
            'Erstelle Dir jetzt Deinen eigenen <a href="https://account.shopware.com/">Shopware-Account</a>. Diesen benötigst Du, um Dich anschließend auf verschiedenen Shopware-Plattformen einzuloggen. Eine Übersicht der wichtigsten Shopware-Plattformen und deren Vorteile für Dich findest Du hier:',
            'Erstelle Dir jetzt Deinen eigenen Shopware-Account. Diesen benötigst Du, um Dich anschließend auf verschiedenen Shopware-Plattformen einzuloggen. Eine Übersicht der wichtigsten Shopware-Plattformen und deren Vorteile für Dich findest Du hier:',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/forum',
            'https://forum.shopware.com/?locale=de',
            'https://www.nuevo5.de/#mitwirken',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/account',
            'https://account.shopware.com/',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/store',
            'https://store.shopware.com/',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/plugin_manager/translation',
            'gtc_accept',
            'I have read and agree with the <a href="https://en.shopware.com/gtc" target="_blank">GTC</a> of your shop.',
            'I have read and agree with the GTC of your shop.',
        ],
        [
            'backend/plugin_manager/translation',
            'contact_link',
            'http://store.shopware.com/en/contact-producer',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/plugin_manager/translation',
            'account/login/forgotPasswordLink',
            'https://account.shopware.com/#/forgotPassword',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/plugin_manager/translation',
            'subscriptionUpdate',
            'Your plugin subscription has expired and does not allow any further updates. To update to the latest version please choose your shop in the account and <a target="_blank" href="https://account.shopware.com">renew</a> your plugin subscription',
            'Your plugin subscription has expired and does not allow any further updates. To update to the latest version please choose your shop in the account and renew your plugin subscription',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_popup/content',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Reasons can be:<ul><li>Expiry of plugin test phase (30 days), the plugin not deleted from Plugin Manager</li><li>Plugin rental ended, the plugin not deleted from Plugin Manager</li><li>Plugin subscription not renewed, still installed an update of the plugin</li><li>Change of the domain in the backend without domain transfer in the Shopware account</li><li>Plugin registered on another domain in your Shopware account</li></ul></p><p>Purchase/rent plugins over your <a href="https://account.shopware.com/shops/shops" target="_blank">Shopware Account</a> to fix existing license violations and to avoid legal consequences.</p><p>If you no longer use the plugin, delete it completely from the Plugin Manager. Shopware reserves the right to charge for installed plugins.</p><p><strong>Find more support in our <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Your Shopware team</p>',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Reasons can be:<ul><li>Expiry of plugin test phase (30 days), the plugin not deleted from Plugin Manager</li><li>Plugin rental ended, the plugin not deleted from Plugin Manager</li><li>Plugin subscription not renewed, still installed an update of the plugin</li><li>Change of the domain in the backend without domain transfer in the Shopware account</li><li>Plugin registered on another domain in your Shopware account</li></ul></p><p>Purchase/rent plugins over your Shopware Account to fix existing license violations and to avoid legal consequences.</p><p>If you no longer use the plugin, delete it completely from the Plugin Manager. Shopware reserves the right to charge for installed plugins.</p><p><strong>Find more support in our <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Your Shopware team</p>',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_stop/content',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Reasons can be:<ul><li>Expiry of plugin test phase (30 days), the plugin not deleted from Plugin Manager</li><li>Plugin rental ended, the plugin not deleted from Plugin Manager</li><li>Plugin subscription not renewed, still installed an update of the plugin</li><li>Change of the domain in the backend without domain transfer in the Shopware account</li><li>Plugin registered on another domain in your Shopware account</li></ul></p><p>Purchase/rent plugins over your <a href="https://account.shopware.com/shops/shops" target="_blank">Shopware Account</a> to fix existing license violations and to avoid legal consequences.</p><p>If you no longer use the plugin, delete it completely from the Plugin Manager. Shopware reserves the right to charge for installed plugins.</p><p><strong>Find more support in our <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Your Shopware team</p>',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Reasons can be:<ul><li>Expiry of plugin test phase (30 days), the plugin not deleted from Plugin Manager</li><li>Plugin rental ended, the plugin not deleted from Plugin Manager</li><li>Plugin subscription not renewed, still installed an update of the plugin</li><li>Change of the domain in the backend without domain transfer in the Shopware account</li><li>Plugin registered on another domain in your Shopware account</li></ul></p><p>Purchase/rent plugins over your Shopware Account to fix existing license violations and to avoid legal consequences.</p><p>If you no longer use the plugin, delete it completely from the Plugin Manager. Shopware reserves the right to charge for installed plugins.</p><p><strong>Find more support in our <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Your Shopware team</p>',
        ],
        [
            'backend/plugin_manager/translation',
            'gtc_accept',
            'Ich habe die <a target="_blank" href="https://de.shopware.com/gtc">AGB</a> Ihres Shops gelesen und bin mit deren Geltung einverstanden.',
            'Ich habe die AGB Ihres Shops gelesen und bin mit deren Geltung einverstanden.',
        ],
        [
            'backend/plugin_manager/translation',
            'contact_link',
            'http://store.shopware.com/hersteller-kontaktieren/',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/plugin_manager/translation',
            'account/login/forgotPasswordLink',
            'https://account.shopware.com/#/forgotPassword',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/plugin_manager/translation',
            'subscriptionUpdate',
            'Deine Plugin-Subscription ist abgelaufen und erlaubt keine weiteren Updates. Um auf die aktuellste Version updaten zu können, wähle im Account deinen Shop aus und <a target="_blank" href="https://account.shopware.com/shops/shops">verlängere bitte Deine Lizenz</a>',
            'Deine Plugin-Subscription ist abgelaufen und erlaubt keine weiteren Updates. Um auf die aktuellste Version updaten zu können, wähle im Account deinen Shop aus und verlängere bitte Deine Lizenz',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_popup/content',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner eingesetzten Plugins ist das Nutzungsrecht abgelaufen. Hintergrund kann sein:<ul><li>Ablauf der Plugin-Testphase (30 Tage), Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Miete beendet, Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Subscription nicht verlängert, dennoch ein Update des Plugins installiert</li><li>Änderung der Domain im Backend ohne Domain-Umzug im Shopware-Account</li><li>Plugin auf einer anderen Domain in Deinem Shopware Account registriert</li></ul></p><p>Kaufe/Miete betreffende Plugins über Deinen <a href="https://account.shopware.com/shops/shops" target="_blank">Shopware Account</a> um bestehende Lizenzverletzungen zu beheben und rechtliche Konsequenzen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollstândig aus dem Plugin-Manager. Shopware behält sich vor, installierte Plugins zu berechnen.</p><p><strong>Weitere Unterstützung findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Dein Shopware-Team</p>',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner eingesetzten Plugins ist das Nutzungsrecht abgelaufen. Hintergrund kann sein:<ul><li>Ablauf der Plugin-Testphase (30 Tage), Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Miete beendet, Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Subscription nicht verlängert, dennoch ein Update des Plugins installiert</li><li>Änderung der Domain im Backend ohne Domain-Umzug im Shopware-Account</li><li>Plugin auf einer anderen Domain in Deinem Shopware Account registriert</li></ul></p><p>Kaufe/Miete betreffende Plugins über Deinen Shopware Account um bestehende Lizenzverletzungen zu beheben und rechtliche Konsequenzen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollstândig aus dem Plugin-Manager. Shopware behält sich vor, installierte Plugins zu berechnen.</p><p><strong>Weitere Unterstützung findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Dein Shopware-Team</p>',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_stop/content',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner eingesetzten Plugins ist das Nutzungsrecht abgelaufen. Hintergrund kann sein:<ul><li>Ablauf der Plugin-Testphase (30 Tage), Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Miete beendet, Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Subscription nicht verlängert, dennoch ein Update des Plugins installiert</li><li>Änderung der Domain im Backend ohne Domain-Umzug im Shopware-Account</li><li>Plugin auf einer anderen Domain in Deinem Shopware Account registriert</li></ul></p><p>Kaufe/Miete betreffende Plugins über Deinen <a href="https://account.shopware.com/shops/shops" target="_blank">Shopware Account</a> um bestehende Lizenzverletzungen zu beheben und rechtliche Konsequenzen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollstândig aus dem Plugin-Manager. Shopware behält sich vor, installierte Plugins zu berechnen.</p><p><strong>Weitere Unterstützung findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Dein Shopware-Team</p>',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner eingesetzten Plugins ist das Nutzungsrecht abgelaufen. Hintergrund kann sein:<ul><li>Ablauf der Plugin-Testphase (30 Tage), Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Miete beendet, Plugin nicht aus dem Plugin-Manager gelöscht</li><li>Plugin-Subscription nicht verlängert, dennoch ein Update des Plugins installiert</li><li>Änderung der Domain im Backend ohne Domain-Umzug im Shopware-Account</li><li>Plugin auf einer anderen Domain in Deinem Shopware Account registriert</li></ul></p><p>Kaufe/Miete betreffende Plugins über Deinen Shopware Account um bestehende Lizenzverletzungen zu beheben und rechtliche Konsequenzen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollstândig aus dem Plugin-Manager. Shopware behält sich vor, installierte Plugins zu berechnen.</p><p><strong>Weitere Unterstützung findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p><p>Dein Shopware-Team</p>',
        ],
        [
            'backend/plugin_manager/exceptions',
            'no_version_for_subscription',
            'The plugin can not be downloaded or updated due to an expired plugin-subscription. Please purchase a valid subscription via your <a href="https://account.shopware.com" title="Shopware account" target="_blank">Shopware account</a>.',
            'The plugin can not be downloaded or updated due to an expired plugin-subscription. Please purchase a valid subscription via your Shopware account.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'no_version_for_subscription',
            'Das Plugin kann aufgrund einer abgelaufenen Subscription nicht heruntergeladen bzw. aktualisiert werden. Bitte erwerben Sie eine gültige Subscription über Ihren <a href="https://account.shopware.com" title="Shopware Account" target="_blank">Shopware Account</a>.',
            'Das Plugin kann aufgrund einer abgelaufenen Subscription nicht heruntergeladen bzw. aktualisiert werden. Bitte erwerben Sie eine gültige Subscription über Ihren Shopware Account.',
        ],
        [
            'backend/update_wizard/translation',
            'start_tour_link',
            'http://www.shopware.com/',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/update_wizard/translation',
            'start_tour_link',
            'http://www.shopware.de/',
            'https://www.nuevo5.de/',
        ],
        [
            'backend/swag_update/main',
            'controller/check_license_failure',
            'No active Shopware subscription could be found for your shop.<br>The automatic update cannot be performed.<br>You can purchase a Shopware Subscription in the <a target="_blank" href="https://account.shopware.com">Shopware account page</a>.',
            'No active Shopware subscription could be found for your shop.<br>The automatic update cannot be performed.<br>You can purchase a Shopware Subscription in the Shopware account page.',
        ],
        [
            'backend/swag_update/main',
            'security_update_window/text',
            '<h2>Warning!</h2>A new security update is available. To ensure the security of your installation, we strongly recommend that you update your instance or alternatively install our <a href="https://store.shopware.com/en/swag575294366635f/shopware-security-plugin.html" target="_blank" rel="noopener">security plugin</a>.<br><br><ul><li><a href="[0]" target="_blank" rel="noopener">View changelog</a></li></ul>',
            '<h2>Warning!</h2>A new security update is available. To ensure the security of your installation, we strongly recommend that you update your instance or alternatively install our security plugin.<br><br><ul><li><a href="[0]" target="_blank" rel="noopener">View changelog</a></li></ul>',
        ],
        [
            'backend/swag_update/main',
            'controller/check_license_failure',
            'Für ihre eingesetzte Shopware Version konnte keine aktive Software-Subscription ermittelt werden.<br>Das Auto-Update kann aktuell nicht durchgeführt werden.<br>Eine Shopware Software-Subscription können Sie bequem über den <a href="https://account.shopware.com" target="_blank">Shopware Account buchen.</a>',
            'Für ihre eingesetzte Shopware Version konnte keine aktive Software-Subscription ermittelt werden.<br>Das Auto-Update kann aktuell nicht durchgeführt werden.<br>Eine Shopware Software-Subscription können Sie bequem über den Shopware Account buchen.',
        ],
        [
            'backend/swag_update/main',
            'security_update_window/text',
            '<h2>Achtung!</h2>Ein neues Sicherheitsupdate ist verfügbar. Um die Sicherheit Deiner Installation zu gewährleisten, empfehlen wir Dir schnellstmöglich ein Update durchzuführen oder alternativ unser <a href="https://store.shopware.com/swag575294366635f/shopware-sicherheits-plugin.html" target="_blank" rel="noopener">Sicherheits-Plugin</a> zu installieren.<br><br><ul><li><a href="[0]" target="_blank" rel="noopener">Changelog ansehen</a></li></ul>',
            '<h2>Achtung!</h2>Ein neues Sicherheitsupdate ist verfügbar. Um die Sicherheit Deiner Installation zu gewährleisten, empfehlen wir Dir schnellstmöglich ein Update durchzuführen oder alternativ unser Sicherheits-Plugin zu installieren.<br><br><ul><li><a href="[0]" target="_blank" rel="noopener">Changelog ansehen</a></li></ul>',
        ],
    ];

    public const FORUM_MENU_ONCLICK = "window.open('https://forum.shopware.com')";

    public const PLUGIN_SUPPORT_URLS = ['http://www.shopware.de/wiki/', 'http://wiki.shopware.de'];

    public const PLUGIN_LINK = 'http://www.shopware.de/';

    public const BACKLINK_WHITELIST = "www.shopware.de,\r\nwww.shopware.ag,\r\nwww.shopware-ag.de";

    public const UPDATE_API_ENDPOINTS = [
        'http://update-api.shopware.com/v1/',
        'https://update-api.shopware.com/v1/',
        'http://feedback.update-api.shopware.com/v1/',
        'https://feedback.update-api.shopware.com/v1/',
    ];

    public function up($modus)
    {
        foreach (self::SNIPPETS as [$namespace, $name, $delivered, $new]) {
            $this->addSql(sprintf(
                'UPDATE s_core_snippets SET `value` = %s WHERE `namespace` = %s AND `name` = %s AND `value` = %s AND (`dirty` = 0 OR `dirty` IS NULL)',
                $this->connection->quote($new),
                $this->connection->quote($namespace),
                $this->connection->quote($name),
                $this->connection->quote($delivered)
            ));
        }

        $this->addSql(sprintf(
            "UPDATE s_core_menu SET onclick = %s WHERE `name` = 'Zum Forum' AND onclick = %s",
            $this->connection->quote(sprintf("window.open('%s')", self::QUESTIONS_URL)),
            $this->connection->quote(self::FORUM_MENU_ONCLICK)
        ));

        $supportUrls = implode(', ', array_map([$this->connection, 'quote'], self::PLUGIN_SUPPORT_URLS));
        $this->addSql(sprintf(
            "UPDATE s_core_plugins SET support = %s WHERE author = 'shopware AG' AND support IN (%s)",
            $this->connection->quote(self::PROJECT_URL),
            $supportUrls
        ));
        $this->addSql(sprintf(
            "UPDATE s_core_plugins SET link = %s WHERE author = 'shopware AG' AND link = %s",
            $this->connection->quote(self::PROJECT_URL),
            $this->connection->quote(self::PLUGIN_LINK)
        ));

        $this->addSql(sprintf(
            "UPDATE s_core_config_elements SET `value` = %s WHERE `name` = 'seobacklinkwhitelist' AND `value` = %s",
            $this->connection->quote(serialize('www.nuevo5.de')),
            $this->connection->quote(serialize(self::BACKLINK_WHITELIST))
        ));

        $endpoints = implode(', ', array_map(function (string $url): string {
            return (string) $this->connection->quote(serialize($url));
        }, self::UPDATE_API_ENDPOINTS));
        $this->addSql(sprintf(
            "UPDATE s_core_config_elements SET `value` = %s WHERE `name` IN ('update-api-endpoint', 'update-feedback-api-endpoint') AND `value` IN (%s)",
            $this->connection->quote(serialize('')),
            $endpoints
        ));
    }
}
