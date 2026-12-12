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
 * Visible texts in the backend no longer name Shopware: the product name becomes "nuevo5" (window titles, login,
 * menu "About nuevo5", first run wizard title and welcome, system info, update notices) or the text is rephrased
 * without a product name (performance module, help texts, labels of settings and core plugins).
 *
 * Not changed on purpose: texts of the plugin store, the shopware account, licenses and the update wizard; they
 * will be replaced by the own nuevo5 store. Technical names (snippet names, element names, shopware.php) stay.
 *
 * Every value is only changed while it still equals the delivered value. Snippets are bound to their locale,
 * because some delivered values are equal in en_GB and de_DE while the new values differ; snippets edited by the
 * shop operator (dirty = 1) stay untouched. SNIPPETS is generated from the changes of the .ini files.
 */
class Migrations_Migration3007 extends AbstractMigration
{
    /**
     * namespace, name, locale, delivered value, new value
     */
    public const SNIPPETS = [
        ['backend/swag_update/main', 'controller/plugin_not_compatible', 'en_GB', 'The author of the plugin did not yet mark the plugin as compatible with this Shopware version.', 'The author of the plugin did not yet mark the plugin as compatible with this version.'],
        ['backend/swag_update/main', 'growl/update/title', 'en_GB', 'A new version of Shopware is available!', 'A new version of nuevo5 is available!'],
        ['backend/swag_update/main', 'message', 'en_GB', 'Version [0] of Shopware is available. Please visit our homepage at [1]', 'Version [0] of nuevo5 is available. More information: [1]'],
        ['backend/swag_update/main', 'messageSticky', 'en_GB', 'Version [0] of Shopware is available.', 'Version [0] of nuevo5 is available.'],
        ['backend/swag_update/main', 'no_more_popups', 'en_GB', 'No more popups will be shown for Shopware version [0].', 'No more popups will be shown for version [0].'],
        ['backend/swag_update/main', 'no_update_available', 'en_GB', '<h1>There is no update available</h1><br><p>You have installed the latest Shopware version.</p>', '<h1>There is no update available</h1><br><p>You have installed the latest version of nuevo5.</p>'],
        ['backend/swag_update/main', 'tile', 'en_GB', 'A new Shopware version is available', 'A new version of nuevo5 is available'],
        ['backend/swag_update/main', 'plugin/update/update_after_upgrade', 'en_GB', 'After the Shopware update, an update is available for this plugin', 'After the update, an update is available for this plugin'],
        ['backend/swag_update/main', 'growl/update/error_title', 'en_GB', 'Shopware Updater Error', 'Updater error'],
        ['backend/swag_update/main', 'growl/update/openssl_message', 'en_GB', 'Shopware needs PHP extension OpenSSL to check for new versions', 'The updater needs the PHP extension OpenSSL to check for new versions'],
        ['backend/swag_update/main', 'controller/plugin_not_compatible', 'de_DE', 'Der Plugin-Autor hat das Plugin für diese Shopware Version noch nicht als kompatibel markiert.', 'Der Plugin-Autor hat das Plugin für diese Version noch nicht als kompatibel markiert.'],
        ['backend/swag_update/main', 'growl/update/title', 'de_DE', 'Eine neue Version von Shopware ist verfügbar!', 'Eine neue Version von nuevo5 ist verfügbar!'],
        ['backend/swag_update/main', 'message', 'de_DE', 'Shopware [0] ist verfügbar. Bitte besuchen Sie unsere Homepage unter [1]', 'nuevo5 [0] ist verfügbar. Weitere Informationen: [1]'],
        ['backend/swag_update/main', 'messageSticky', 'de_DE', 'Shopware [0] ist verfügbar.', 'nuevo5 [0] ist verfügbar.'],
        ['backend/swag_update/main', 'no_more_popups', 'de_DE', 'Es werden keine weiteren Meldungen für die Shopware Version [0] angezeigt.', 'Es werden keine weiteren Meldungen für die Version [0] angezeigt.'],
        ['backend/swag_update/main', 'no_update_available', 'de_DE', '<h1>Kein Update verfügbar</h1><br><p>Sie benutzen die aktuellste Shopware Version.</p>', '<h1>Kein Update verfügbar</h1><br><p>Sie benutzen die aktuellste Version von nuevo5.</p>'],
        ['backend/swag_update/main', 'tile', 'de_DE', 'Eine neue Shopware Version ist verfügbar', 'Eine neue Version von nuevo5 ist verfügbar'],
        ['backend/swag_update/main', 'plugin/update/update_after_upgrade', 'de_DE', 'Nach dem Shopware-Update steht für dieses Plugin ein Update zur Verfügung', 'Nach dem Update steht für dieses Plugin ein Update zur Verfügung'],
        ['backend/swag_update/main', 'growl/update/error_title', 'de_DE', 'Shopware Updater Fehler', 'Updater-Fehler'],
        ['backend/swag_update/main', 'growl/update/openssl_message', 'de_DE', 'Shopware braucht die PHP Extension OpenSSL um nach Updates zu suchen', 'Der Updater braucht die PHP-Erweiterung OpenSSL, um nach Updates zu suchen'],
        ['backend/article/view/main', 'window_invalid_plugin', 'en_GB', 'The plugin [0] is not compatible with Shopware 4.1. Please uninstall the plugin or contact the provider for a compatible version.', 'The plugin [0] is not compatible with this version. Please uninstall the plugin or contact the provider for a compatible version.'],
        ['backend/article/view/main', 'window_invalid_plugin', 'de_DE', 'Das Plugin [0] ist nicht Shopware 4.1 kompatibel. Bitte deinstalliere das Plugin oder kontaktiere den Anbieter bzgl. einer kompatiblen Version.', 'Das Plugin [0] ist mit dieser Version nicht kompatibel. Bitte deinstalliere das Plugin oder kontaktiere den Anbieter bzgl. einer kompatiblen Version.'],
        ['backend/banner/view/main', 'form_add/link_target/internal', 'en_GB', 'Shopware', 'Internal'],
        ['backend/banner/view/main', 'form_add/link_target/internal', 'de_DE', 'Shopware', 'Intern'],
        ['backend/base/component/Shopware.global.ErrorReporter', 'general/title', 'en_GB', 'Shopware Error Reporter', 'Error report'],
        ['backend/base/component/Shopware.global.ErrorReporter', 'general/title', 'de_DE', 'Shopware Fehler Reporter', 'Fehlerbericht'],
        ['backend/category/main', 'view/settings_default_settings_template_help', 'en_GB', 'The template selection is only available for Emotion templates (Shopware 4) and will be ignored for responsive themes.', 'The template selection is only available for older Emotion templates and will be ignored for responsive themes.'],
        ['backend/category/main', 'template_selection_help', 'en_GB', 'If the category contains an assigned shopping world, which restricted to specified Customer Streams, shopware loads every time the frontend/listing/customer_stream.tpl template.', 'If the category contains an assigned shopping world, which restricted to specified Customer Streams, the frontend/listing/customer_stream.tpl template is always loaded.'],
        ['backend/customer/view/detail', 'base/customer_number_help_text', 'de_DE', 'Wenn in der Shopware Konfiguration der Parameter sShopwareManagedCustomerNumbers auf 1 steht, ist das Feld Kundennummer nicht editierbar und Shopware generiert die Kundennummer automatisch.', 'Wenn in der Konfiguration der Parameter sShopwareManagedCustomerNumbers auf 1 steht, ist das Feld Kundennummer nicht editierbar und die Kundennummer wird automatisch vergeben.'],
        ['backend/emotion/view/components/blog', 'thumbnail_size_support', 'en_GB', 'Please note: this setting only affects the Emotion template of Shopware 4. Newer templates use responsive images.', 'Please note: this setting only affects older Emotion templates. Newer templates use responsive images.'],
        ['backend/first_run_wizard/main', 'window/title', 'en_GB', 'Shopware First Run Wizard', 'nuevo5 First Run Wizard'],
        ['backend/first_run_wizard/main', 'window/close/message', 'en_GB', 'Are you sure you want to close the First Run Wizard? You will not be able to call it again and will have to configure Shopware manually.', 'Are you sure you want to close the First Run Wizard? You will not be able to call it again and will have to configure nuevo5 manually.'],
        ['backend/first_run_wizard/main', 'home/content/message', 'en_GB', 'Welcome to your Shopware. This First Run Wizard will quickly take you through the most important settings and give you some helpful tips on configuration.', 'Welcome to your nuevo5 shop. This First Run Wizard will quickly take you through the most important settings and give you some helpful tips on configuration.'],
        ['backend/first_run_wizard/main', 'finish/tile/docs', 'en_GB', 'Shopware documentation', 'nuevo5 documentation'],
        ['backend/first_run_wizard/main', 'finish/tile/docsDescription', 'en_GB', 'From the installation and use of Shopware, to its development, adaptation and extension, you will find everything you need in the documentation for your day to day work with Shopware.', 'From the installation and use of nuevo5, to its development, adaptation and extension, you will find everything you need in the documentation for your day to day work with nuevo5.'],
        ['backend/first_run_wizard/main', 'window/title', 'de_DE', 'Shopware First Run Wizard', 'nuevo5 First Run Wizard'],
        ['backend/first_run_wizard/main', 'window/close/message', 'de_DE', 'Bist Du sicher, dass Du den First Run Wizard schließen möchten? Du kannst diesen nicht erneut aufrufen und musst Shopware manuell konfigurieren.', 'Bist Du sicher, dass Du den First Run Wizard schließen möchten? Du kannst diesen nicht erneut aufrufen und musst nuevo5 manuell konfigurieren.'],
        ['backend/first_run_wizard/main', 'home/content/message', 'de_DE', 'Herzlich willkommen in Deiner Shopware. Mit diesem First Run Wizard möchten wir Dich schnell bei den wichtigsten Einstellungen begleiten und Dir wertvolle Tipps zur Konfiguration geben.', 'Herzlich willkommen in Deinem nuevo5-Shop. Mit diesem First Run Wizard möchten wir Dich schnell bei den wichtigsten Einstellungen begleiten und Dir wertvolle Tipps zur Konfiguration geben.'],
        ['backend/first_run_wizard/main', 'finish/tile/docs', 'de_DE', 'Shopware-Dokumentation', 'nuevo5-Dokumentation'],
        ['backend/first_run_wizard/main', 'finish/tile/docsDescription', 'de_DE', 'Von der Installation über die Anwendung bis hin zur Entwicklung, Anpassung und Erweiterung von Shopware findest Du in der Doku alles, was Du für Deine tägliche Arbeit mit Shopware benötigst.', 'Von der Installation über die Anwendung bis hin zur Entwicklung, Anpassung und Erweiterung von nuevo5 findest Du in der Doku alles, was Du für Deine tägliche Arbeit mit nuevo5 benötigst.'],
        ['backend/index/view/detail', 'footer/notification/modal_content', 'en_GB', 'To not miss any notification when you\\\'re currently using another browser tab or app, Shopware can send incoming notifications to your desktop. To do so, it needs your permission to do so.<br><br>Ask for notification permission?', 'To not miss any notification when you\\\'re currently using another browser tab or app, the backend can send incoming notifications to your desktop. To do so, it needs your permission to do so.<br><br>Ask for notification permission?'],
        ['backend/index/view/detail', 'footer/notification/modal_content', 'de_DE', 'Damit Du keine Benachrichtigung verpasst wenn Du ggw. einen anderen Tab Deines Browser oder ein anderes Programm nutzt kann Shopware Dir eingehende Benachrichtigungen an den Desktop weiterleiten. Hierfür ist eine entsprechende Berechtigung nötig.<br><br>Jetzt nach der Berechtigung für Benachrichtigungen fragen?', 'Damit Du keine Benachrichtigung verpasst wenn Du ggw. einen anderen Tab Deines Browser oder ein anderes Programm nutzt kann das Backend Dir eingehende Benachrichtigungen an den Desktop weiterleiten. Hierfür ist eine entsprechende Berechtigung nötig.<br><br>Jetzt nach der Berechtigung für Benachrichtigungen fragen?'],
        ['backend/index/view/main', 'AboutShopware', 'en_GB', 'About Shopware', 'About nuevo5'],
        ['backend/index/view/main', 'AboutShopware', 'de_DE', 'Über Shopware', 'Über nuevo5'],
        ['backend/login/view/main', 'title/login', 'en_GB', 'Shopware Backend Login', 'nuevo5 Backend Login'],
        ['backend/login/view/main', 'title/login', 'de_DE', 'Shopware Backend Login', 'nuevo5 Backend-Login'],
        ['backend/performance/main', 'cache/info/text', 'en_GB', 'Learn more about the performance module in our <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'Shopware documentation\\\' target=\\\'_blank\\\'>documentation</a>.', 'Learn more about the performance module in our <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'Documentation\\\' target=\\\'_blank\\\'>documentation</a>.'],
        ['backend/performance/main', 'fieldset/cache/info', 'en_GB', 'With the HTTP cache, it is possible to save pages in the Shopware frontend, thus reducing the load on the system. Shopware uses an HTTP reverse proxy cache with ESI (Edge Side Includes) support.<br><br> Further information is avaialble in our <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'Shopware http-cache documentation\\\' target=\\\'_blank\\\'>documentation</a>.', 'With the HTTP cache, it is possible to save pages in the frontend, thus reducing the load on the system. The shop uses an HTTP reverse proxy cache with ESI (Edge Side Includes) support.<br><br> Further information is avaialble in our <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'HTTP cache documentation\\\' target=\\\'_blank\\\'>documentation</a>.'],
        ['backend/performance/main', 'fieldset/customers/info', 'en_GB', 'Here you can configure the recommendations Shopware provides to your customers.', 'Here you can configure the recommendations the shop provides to your customers.'],
        ['backend/performance/main', 'fieldset/main/information', 'en_GB', 'In this area, you can adjust various settings that affect the performance of your Shopware installation.<br><br>Also have a look at our general performance guide at <a target=\\\'blank\\\' href=\\\'https://github.com/shopware5/devdocs/blob/main/source/sysadmins-guide/shopware-5-performance-for-sysadmins/index.md\\\'>Performance Tips for Shopware</a>', 'In this area, you can adjust various settings that affect the performance of your installation.<br><br>Also have a look at the general performance guide at <a target=\\\'blank\\\' href=\\\'https://github.com/shopware5/devdocs/blob/main/source/sysadmins-guide/shopware-5-performance-for-sysadmins/index.md\\\'>Performance tips for sysadmins</a>'],
        ['backend/performance/main', 'fieldset/search/info', 'en_GB', 'The search index in Shopware is built gradually. This process can be activated manually and configured to run either in real time or via cronjob.', 'The search index is built gradually. This process can be activated manually and configured to run either in real time or via cronjob.'],
        ['backend/performance/main', 'fieldset/seo/info', 'en_GB', 'The SEO URLs in Shopware are updated periodically. The update can be activated manually and/or selected in live environment and done via cronjob. <br><br>Generating the SEO routes via cronjob is recommended for shops with high traffic.', 'The SEO URLs are updated periodically. The update can be activated manually and/or selected in live environment and done via cronjob. <br><br>Generating the SEO routes via cronjob is recommended for shops with high traffic.'],
        ['backend/performance/main', 'fieldset/sitemap/info', 'en_GB', 'The sitemap generation in Shopware is built gradually. This process can be run manually with the cli command sw:generate:sitemap and configured to run either in real time or via cronjob<br><br>If you have many products, it is recommended to generate the sitemap with a cronjob.', 'The sitemap generation is built gradually. This process can be run manually with the cli command sw:generate:sitemap and configured to run either in real time or via cronjob<br><br>If you have many products, it is recommended to generate the sitemap with a cronjob.'],
        ['backend/performance/main', 'fieldset/various/disableStats', 'en_GB', 'Deactivate Shopware statistics', 'Deactivate built-in statistics'],
        ['backend/performance/main', 'form/items/config', 'en_GB', 'Shopware configuration', 'Configuration'],
        ['backend/performance/main', 'cache/info/text', 'de_DE', 'Erfahre Genaueres über das Performance-Modul in unserer <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'Shopware Dokumentation\\\' target=\\\'_blank\\\'>Dokumentation</a>.', 'Erfahre Genaueres über das Performance-Modul in unserer <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'Dokumentation\\\' target=\\\'_blank\\\'>Dokumentation</a>.'],
        ['backend/performance/main', 'fieldset/cache/info', 'de_DE', 'Mit dem HTTP-Cache ist es möglich, ganze Seiten im Shopware-Frontend zwischen zu speichern und so die Last auf das System deutlich zu verringern. Als Technologie verwendet Shopware einen HTTP-Reverse-Proxy-Cache mit ESI (Edge Side Includes) Unterstützung.<br><br> Zur Einrichtung findest Du mehr Informationen in unserer <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'Shopware HTTP-Cache Dokumentation\\\' target=\\\'_blank\\\'>Dokumentation</a>.', 'Mit dem HTTP-Cache ist es möglich, ganze Seiten im Frontend zwischen zu speichern und so die Last auf das System deutlich zu verringern. Als Technologie dient ein HTTP-Reverse-Proxy-Cache mit ESI (Edge Side Includes) Unterstützung.<br><br> Zur Einrichtung findest Du mehr Informationen in unserer <a href=\\\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\\\' title=\\\'HTTP-Cache-Dokumentation\\\' target=\\\'_blank\\\'>Dokumentation</a>.'],
        ['backend/performance/main', 'fieldset/customers/info', 'de_DE', 'Konfiguriere hier in welchen Abständen die Daten für die in Shopware integrierten Empfehlungs-Funktionen neu erzeugt werden sollen.', 'Konfiguriere hier in welchen Abständen die Daten für die integrierten Empfehlungs-Funktionen neu erzeugt werden sollen.'],
        ['backend/performance/main', 'fieldset/main/information', 'de_DE', 'In diesem Bereich kannst Du verschiedene Einstellungen vornehmen, die die Performance deiner Shopware-Installation betreffen.<br><br>Bitte beachte auch unseren allgemeinen Performance-Guide unter <a target=\\\'blank\\\' href=\\\'https://github.com/shopware5/devdocs/blob/main/source/sysadmins-guide/shopware-5-performance-for-sysadmins/index.md\\\'>Performance Tipps für Shopware</a>', 'In diesem Bereich kannst Du verschiedene Einstellungen vornehmen, die die Performance Deiner Installation betreffen.<br><br>Bitte beachte auch den allgemeinen Performance-Guide unter <a target=\\\'blank\\\' href=\\\'https://github.com/shopware5/devdocs/blob/main/source/sysadmins-guide/shopware-5-performance-for-sysadmins/index.md\\\'>Performance-Tipps für Systemadministratoren</a>'],
        ['backend/performance/main', 'fieldset/search/info', 'de_DE', 'Der Such-Index in Shopware wird zeitversetzt aufgebaut. Du kannst diesen Prozess an dieser Stelle manuell auslösen und zusätzlich konfigurieren, ob der Such-Index in Echtzeit oder via Cronjob aktualisiert werden soll.', 'Der Such-Index wird zeitversetzt aufgebaut. Du kannst diesen Prozess an dieser Stelle manuell auslösen und zusätzlich konfigurieren, ob der Such-Index in Echtzeit oder via Cronjob aktualisiert werden soll.'],
        ['backend/performance/main', 'fieldset/seo/info', 'de_DE', 'Die SEO-Urls werden in bestimmten Abständen in Shopware aktualisiert. Du kannst die Aktualisierung manuell starten oder aber zwischen der Aktualisierung im Live-Betrieb und der Aktualisierung via Cronjob wählen. <br><br>Sofern Du viel Traffic hast, empfiehlt es sich die Generierung der SEO-Routen über einen Cronjob durchführen zu lassen.', 'Die SEO-Urls werden in bestimmten Abständen aktualisiert. Du kannst die Aktualisierung manuell starten oder aber zwischen der Aktualisierung im Live-Betrieb und der Aktualisierung via Cronjob wählen. <br><br>Sofern Du viel Traffic hast, empfiehlt es sich die Generierung der SEO-Routen über einen Cronjob durchführen zu lassen.'],
        ['backend/performance/main', 'fieldset/sitemap/info', 'de_DE', 'Die Sitemaps werden in bestimmten Abständen in Shopware aktualisiert. Du kannst die Aktualisierung manuell via Consolen Befehl sw:generate:sitemap starten oder aber zwischen der Aktualisierung im Live-Betrieb und der Aktualisierung via Cronjob wählen. <br><br>Sofern Du viele Produkte hast, empfiehlt es sich die Generierung der Sitemap über einen Cronjob durchführen zu lassen.', 'Die Sitemaps werden in bestimmten Abständen aktualisiert. Du kannst die Aktualisierung manuell via Consolen Befehl sw:generate:sitemap starten oder aber zwischen der Aktualisierung im Live-Betrieb und der Aktualisierung via Cronjob wählen. <br><br>Sofern Du viele Produkte hast, empfiehlt es sich die Generierung der Sitemap über einen Cronjob durchführen zu lassen.'],
        ['backend/performance/main', 'fieldset/various/disableStats', 'de_DE', 'Deaktiviert die Shopware eigenen Statistiken', 'Deaktiviert die eingebauten Statistiken'],
        ['backend/performance/main', 'form/items/config', 'de_DE', 'Shopware Konfiguration', 'Konfiguration'],
        ['backend/supplier/view/create', 'name_help', 'en_GB', 'Name of the manufacturer, e.g. shopware AG', 'Name of the manufacturer, e.g. Example Ltd.'],
        ['backend/supplier/view/create', 'name_support', 'en_GB', 'Name of the manufacturer, e.g. shopware AG', 'Name of the manufacturer, e.g. Example Ltd.'],
        ['backend/supplier/view/create', 'name_help', 'de_DE', 'Name des Hersteller, z.B. Shopware AG', 'Name des Herstellers, z. B. Muster GmbH'],
        ['backend/supplier/view/create', 'name_support', 'de_DE', 'Name des Hersteller, z.B. Shopware AG', 'Name des Herstellers, z. B. Muster GmbH'],
        ['backend/supplier/view/edit', 'name_help', 'en_GB', 'Name of the manufacturer, e.g. shopware AG', 'Name of the manufacturer, e.g. Example Ltd.'],
        ['backend/supplier/view/edit', 'name_support', 'en_GB', 'Name of the manufacturer, e.g. shopware AG', 'Name of the manufacturer, e.g. Example Ltd.'],
        ['backend/supplier/view/edit', 'name_help', 'de_DE', 'Name des Hersteller, z.B. shopware AG', 'Name des Herstellers, z. B. Muster GmbH'],
        ['backend/supplier/view/edit', 'name_support', 'de_DE', 'Name des Hersteller, z.B. shopware AG', 'Name des Herstellers, z. B. Muster GmbH'],
        ['backend/systeminfo/view', 'window/tabpanel/file_tab/title', 'en_GB', 'Shopware files', 'nuevo5 files'],
        ['backend/systeminfo/view', 'window/tabpanel/path_tab/title', 'en_GB', 'Shopware directories', 'nuevo5 directories'],
        ['backend/systeminfo/view', 'php_version_is_too_new_warning', 'en_GB', 'This Shopware version supports PHP up to version %s. The complete functionality with newer PHP versions cannot be guaranteed.', 'This version of nuevo5 supports PHP up to version %s. The complete functionality with newer PHP versions cannot be guaranteed.'],
        ['backend/systeminfo/view', 'window/tabpanel/file_tab/title', 'de_DE', 'Shopware-Dateien', 'nuevo5-Dateien'],
        ['backend/systeminfo/view', 'window/tabpanel/path_tab/title', 'de_DE', 'Shopware-Verzeichnisse', 'nuevo5-Verzeichnisse'],
        ['backend/systeminfo/view', 'php_version_is_too_new_warning', 'de_DE', 'Diese Version von Shopware unterstützt PHP bis Version %s. Die vollständige Funktion mit neueren PHP Versionen kann nicht garantiert werden.', 'Diese Version von nuevo5 unterstützt PHP bis Version %s. Die vollständige Funktion mit neueren PHP Versionen kann nicht garantiert werden.'],
        ['backend/theme/main', 'designed_for_shopware5', 'en_GB', 'Designed for Shopware 5', 'Available themes'],
        ['backend/theme/main', 'designed_for_shopware5', 'de_DE', 'Konzipiert für Shopware 5', 'Verfügbare Themes'],
    ];

    /**
     * Menu entry of the dialog "About ..." (s_core_menu.controller => [delivered name => new name]).
     * The visible text comes from the snippet AboutShopware; the name is the fallback.
     */
    public const MENU = [
        'AboutShopware' => ['Über Shopware' => 'Über nuevo5'],
    ];

    /**
     * Core plugins (s_core_plugins.name => column => [delivered value => new value]). After a plugin refresh the
     * label is read from getLabel() and the description from getInfo() of the bootstrap, which now give the new
     * values as well.
     */
    public const PLUGINS = [
        'MarketingAggregate' => [
            'label' => ['Shopware Marketing Aggregat Funktionen' => 'Marketing-Aggregatfunktionen'],
        ],
        'RebuildIndex' => [
            'label' => ['Shopware Such- und SEO-Index' => 'Such- und SEO-Index'],
        ],
        'SwagUpdate' => [
            'label' => [
                'Shopware Auto Update' => 'Auto-Update',
                'Shopware Update' => 'Auto-Update',
            ],
        ],
        'PaymentMethods' => [
            'description' => [
                'Shopware Payment Methods handling. This plugin is required to handle payment methods, and should not be deactivated' => 'Payment methods handling. This plugin is required to handle payment methods, and should not be deactivated.',
                'Shopware Payment Methods handling. This plugin is required to handle payment methods, and should not be deactivated.' => 'Payment methods handling. This plugin is required to handle payment methods, and should not be deactivated.',
            ],
        ],
    ];

    /**
     * Basic settings (s_core_config_elements.name => column => [delivered value => new value]).
     */
    public const CONFIG_ELEMENTS = [
        'similarlimit' => [
            'description' => [
                'Wenn keine ähnlichen Produkte gefunden wurden, kann Shopware automatisch alternative Vorschläge generieren. Du kannst die automatischen Vorschläge aktivieren, indem du einen Wert größer als 0 einträgst. Das Aktivieren kann sich negativ auf die Performance des Shops auswirken.' => 'Wenn keine ähnlichen Produkte gefunden wurden, können automatisch alternative Vorschläge erzeugt werden. Du kannst die automatischen Vorschläge aktivieren, indem du einen Wert größer als 0 einträgst. Das Aktivieren kann sich negativ auf die Performance des Shops auswirken.',
            ],
        ],
        'shopwaremanagedcustomernumbers' => [
            'label' => ['Shopware generiert Kundennummern' => 'Kundennummern automatisch vergeben'],
        ],
        'preferBasePath' => [
            'label' => ['Shopware-Kernel aus URL entfernen ' => 'shopware.php aus URL entfernen'],
        ],
        'showZipBeforeCity' => [
            'description' => [
                'Legt fest ob die PLZ vor oder nach der Stadt angezeigt werden soll. Nur für Shopware 5 Themes.' => 'Legt fest ob die PLZ vor oder nach der Stadt angezeigt werden soll. Nur für Themes, die auf dem Theme Bare aufbauen.',
            ],
        ],
        'useSltCookie' => [
            'label' => ['Shopware Login Cookie erstellen' => 'Login-Cookie (SLT) erstellen'],
        ],
    ];

    /**
     * Translations of basic settings (element name => locale => column => [delivered value => new value]).
     * "Create shopware login cookie" is the value of shops that got the setting with migration 931.
     */
    public const CONFIG_ELEMENT_TRANSLATIONS = [
        'similarlimit' => [
            'en_GB' => [
                'description' => [
                    'If no similar articles are found, Shopware can automatically generates alternative suggestions. You can activate these suggestions if you enter a number greater than 0. May decrease performance when loading these articles.' => 'If no similar articles are found, alternative suggestions can be generated automatically. You can activate these suggestions if you enter a number greater than 0. May decrease performance when loading these articles.',
                ],
            ],
        ],
        'preferBasePath' => [
            'en_GB' => [
                'label' => ['Remove "Shopware" from URLs' => 'Remove "shopware.php" from URLs'],
            ],
        ],
        'showZipBeforeCity' => [
            'en_GB' => [
                'description' => [
                    'Determines if the zip code field should be shown before or after the the city field. Only applicable for Shopware 5 themes' => 'Determines if the zip code field should be shown before or after the the city field. Only applicable for themes based on the theme Bare',
                ],
            ],
        ],
        'useSltCookie' => [
            'en_GB' => [
                'label' => [
                    'Create Shopware Login Cookie' => 'Create login cookie (SLT)',
                    'Create shopware login cookie' => 'Create login cookie (SLT)',
                ],
            ],
        ],
    ];

    public function up($modus)
    {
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

        foreach (self::MENU as $controller => $names) {
            foreach ($names as $old => $new) {
                $this->addSql(sprintf(
                    'UPDATE s_core_menu SET `name` = %s WHERE controller = %s AND `name` = %s',
                    $this->connection->quote($new),
                    $this->connection->quote($controller),
                    $this->connection->quote($old)
                ));
            }
        }

        foreach (self::PLUGINS as $plugin => $columns) {
            foreach ($columns as $column => $values) {
                foreach ($values as $old => $new) {
                    $this->addSql(sprintf(
                        "UPDATE s_core_plugins SET `%s` = %s WHERE `name` = %s AND `source` = 'Default' AND `%s` = %s",
                        $column,
                        $this->connection->quote($new),
                        $this->connection->quote($plugin),
                        $column,
                        $this->connection->quote($old)
                    ));
                }
            }
        }

        foreach (self::CONFIG_ELEMENTS as $element => $columns) {
            foreach ($columns as $column => $values) {
                foreach ($values as $old => $new) {
                    $this->addSql(sprintf(
                        'UPDATE s_core_config_elements SET `%s` = %s WHERE `name` = %s AND `%s` = %s',
                        $column,
                        $this->connection->quote($new),
                        $this->connection->quote($element),
                        $column,
                        $this->connection->quote($old)
                    ));
                }
            }
        }

        foreach (self::CONFIG_ELEMENT_TRANSLATIONS as $element => $locales) {
            foreach ($locales as $locale => $columns) {
                foreach ($columns as $column => $values) {
                    foreach ($values as $old => $new) {
                        $this->addSql(sprintf(
                            'UPDATE s_core_config_element_translations SET `%s` = %s WHERE `%s` = %s'
                            . ' AND element_id IN (SELECT id FROM s_core_config_elements WHERE `name` = %s)'
                            . ' AND locale_id = (SELECT id FROM s_core_locales WHERE locale = %s)',
                            $column,
                            $this->connection->quote($new),
                            $column,
                            $this->connection->quote($old),
                            $this->connection->quote($element),
                            $this->connection->quote($locale)
                        ));
                    }
                }
            }
        }
    }
}
