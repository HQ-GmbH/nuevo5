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
 * The remaining backend texts that named "Shopware" for the software itself (version notes, update wizard, plugin
 * compatibility messages, first run wizard) name nuevo5 or are phrased neutrally. Links for questions, help and the
 * forum lead to the GitHub Discussions of the project. Only the exactly delivered values (or the values set by
 * earlier nuevo5 migrations) are changed: snippets and menu entries changed by the shop operator stay untouched.
 */
class Migrations_Migration3013 extends AbstractMigration
{
    public const DISCUSSIONS_URL = 'https://github.com/HQ-GmbH/nuevo5/discussions';

    /**
     * Menu entry name and the onclick values set by the installation data or by migrations 3001 and 3011.
     */
    public const MENU_ONCLICK = [
        'Zum Forum' => "window.open('https://www.nuevo5.de/#mitwirken')",
        'Onlinehilfe aufrufen' => "window.open('https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems')",
    ];

    /**
     * Namespace, name, locale, delivered value, new value (same values as in the snippet files).
     */
    public const SNIPPETS = [
        [
            'backend/swag_update/main',
            'controller/check_license_nolicense',
            'en_GB',
            'You are using Shopware CE.',
            'You are using nuevo5, free software under the AGPL-3.0.',
        ],
        [
            'backend/swag_update/main',
            'controller/check_license_nolicense',
            'de_DE',
            'Sie benutzen die Shopware CE.',
            'Du nutzt nuevo5, freie Software unter der AGPL-3.0.',
        ],
        [
            'backend/config/view/core_license',
            'info/swVersion',
            'en_GB',
            'Shopware version',
            'Version',
        ],
        [
            'backend/config/view/core_license',
            'info/swRevision',
            'en_GB',
            'Shopware revision',
            'Revision',
        ],
        [
            'backend/config/view/core_license',
            'info/swVersion',
            'de_DE',
            'Shopware Version',
            'Version',
        ],
        [
            'backend/config/view/core_license',
            'info/swRevision',
            'de_DE',
            'Shopware Revision',
            'Revision',
        ],
        [
            'backend/customer/view/detail',
            'base/customer_number_help_text',
            'en_GB',
            'If the parameter sShopwareManagerCustomerNumbers is set to 1 in the Configuration, the field cannot be edited and the customer number will be generated automatically.',
            'If "Generate customer numbers automatically" is active in the basic settings, the field cannot be edited and the customer number will be generated automatically.',
        ],
        [
            'backend/customer/view/detail',
            'base/customer_number_help_text',
            'de_DE',
            'Wenn in der Konfiguration der Parameter sShopwareManagedCustomerNumbers auf 1 steht, ist das Feld Kundennummer nicht editierbar und die Kundennummer wird automatisch vergeben.',
            'Wenn in den Grundeinstellungen „Kundennummern automatisch vergeben“ aktiv ist, ist das Feld Kundennummer nicht editierbar und die Kundennummer wird automatisch vergeben.',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/tile/forum',
            'en_GB',
            'Shopware forum',
            'Questions and discussions',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/tile/forumDescription',
            'en_GB',
            'We are an open community. This means that you can chat with our global community about Shopware or e-commerce in general in our forum. There is an archive of thousands of posts, which is a treasure trove of information and answers to queries.',
            'Ask questions and share ideas with other users in the nuevo5 discussions on GitHub. Report bugs as issues; never report security vulnerabilities publicly (see SECURITY.md).',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/forum',
            'en_GB',
            'https://www.nuevo5.de/#mitwirken',
            'https://github.com/HQ-GmbH/nuevo5/discussions',
        ],
        [
            'backend/first_run_wizard/main',
            'demo_data/disclaimer/text',
            'en_GB',
            '<p><b>1. Limitation of liability</b><br/>The content, data, copyright-protected works and photographs (jointly referred to as "information") on our website and demo shop have been carefully researched. However, shopware AG (hereinafter referred to as "Shopware") cannot assume any liability for the correctness, completeness, up-to-dateness or (partial) transfer of usage rights of information already provided to third parties.<br/><br/><b>2. Copyright</b><br/>The information is predominantly protected by copyright. Any use not permitted under German copyright law requires the prior written consent of the creator or author. This applies in particular to the duplication, editing, storage, processing and distribution of information on the internet, in databases or on other electronic media. Duplication or distribution of information without permission is not permitted and may even be punishable. The creation of copies and downloads is only permitted for personal, private, non-commercial use. Information from demo environments must not be passed on to third parties or published on the internet.<br/><br/>The use of information by partners and/or customers is at their own risk. Shopware accepts no liability in the event of use by partners and/or customers.</p>',
            '<p>The demo data comes from its provider, whose terms of use apply. Use it for testing only, not in a live shop, and do not pass it on.</p>',
        ],
        [
            'backend/first_run_wizard/main',
            'pay_pal/start/main_paragraph',
            'en_GB',
            'The PayPal module integrated in Shopware offers you the most important and popular payment methods<span class="super">1</span> in Germany including PayPal Express Checkout, PayPal Express button as well as direct debit, credit card and Pay Upon Invoice.',
            'The PayPal module offers you the most important and popular payment methods<span class="super">1</span> in Germany including PayPal Express Checkout, PayPal Express button as well as direct debit, credit card and Pay Upon Invoice.',
        ],
        [
            'backend/first_run_wizard/main',
            'pay_pal/start/sub_paragraph',
            'en_GB',
            'Now pre-integrated in Shopware with even easier and faster activation',
            'Easy and fast to activate',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/tile/forum',
            'de_DE',
            'Shopware-Forum',
            'Fragen und Austausch',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/tile/forumDescription',
            'de_DE',
            'Wir leben eine offene Community. Deswegen kannst Du Dich in unserem Forum mit unserer weltweiten Community zu Shopware oder zu allgemeinen eCommerce-Themen austauschen. Ein Archiv von tausenden Beiträgen liefert Dir wertvolle Infos und Antworten auf Deine Fragen.',
            'Stelle Fragen und tausche Dich mit anderen in den nuevo5-Discussions auf GitHub aus. Fehler meldest Du als Issue; Sicherheitslücken nie öffentlich, sondern wie in SECURITY.md beschrieben.',
        ],
        [
            'backend/first_run_wizard/main',
            'finish/links/forum',
            'de_DE',
            'https://www.nuevo5.de/#mitwirken',
            'https://github.com/HQ-GmbH/nuevo5/discussions',
        ],
        [
            'backend/first_run_wizard/main',
            'demo_data/disclaimer/text',
            'de_DE',
            '<p><b>1. Haftungsbeschränkung</b><br/>Die Inhalte, Daten, urheberrechtliche geschützte Werke und Fotos (zusammenfassend "Informationen" genannt) unserer Internetseite und Demoshops werden sorgfältig recherchiert. Dennoch kann die shopware AG (nachfolgend "Shopware" genannt) keine Haftung für die Richtigkeit, Vollständigkeit, Aktualität und die (teilweise) Übertragung der Nutzungsrechte der bereit gestellten Informationen an Dritte übernehmen.<br/><br/><b>2. Urheberrecht</b><br/>Die Informationen sind überwiegend urheberrechtlich geschützt. Jede vom deutschen Urheberrecht nicht zugelassene Verwertung bedarf der vorherigen schriftlichen Zustimmung des jeweiligen Urhebers oder Autors. Dies gilt insbesondere für die Vervielfältigung, die Bearbeitung, die Einspeicherung, die Verarbeitung bzw. die Wiedergabe von Informationen im Internet, in Datenbanken oder in anderen elektronischen Medien. Die unerlaubte Vervielfältigung oder Weitergabe von Informationen ist nicht gestattet und unter Umständen strafbar. Lediglich die Herstellung von Kopien und Downloads für den persönlichen, privaten und nicht kommerziellen Gebrauch ist erlaubt. Informationen aus den Demo-Umgebungen dürfen nicht an Dritte weitergegeben oder im Internet veröffentlicht werden.<br/><br/>Die Nutzung der Informationen durch Partner und/oder Kunden erfolgt auf eigenes Risiko. Shopware übernimmt bei einer Nutzung durch Partner und/oder Kunden keine Haftung.</p>',
            '<p>Die Demodaten stammen vom jeweiligen Anbieter; es gelten dessen Nutzungsbedingungen. Verwende sie nur zum Testen, nicht in einem Live-Shop, und gib sie nicht weiter.</p>',
        ],
        [
            'backend/first_run_wizard/main',
            'pay_pal/start/main_paragraph',
            'de_DE',
            'Das in Shopware integrierte PayPal Modul bietet Ihnen mit PayPal Express Checkout, dem PayPal Express-Button sowie Lastschrift, Kreditkarte und Kauf auf Rechnung die wichtigsten und beliebtesten Zahlmethoden<span class="super">1</span> in Deutschland.',
            'Das PayPal-Modul bietet Ihnen mit PayPal Express Checkout, dem PayPal Express-Button sowie Lastschrift, Kreditkarte und Kauf auf Rechnung die wichtigsten und beliebtesten Zahlmethoden<span class="super">1</span> in Deutschland.',
        ],
        [
            'backend/first_run_wizard/main',
            'pay_pal/start/sub_paragraph',
            'de_DE',
            'Jetzt vorintegriert in Shopware mit noch einfacher und schneller Aktivierung',
            'Einfach und schnell aktiviert',
        ],
        [
            'backend/plugin_manager/exceptions',
            'shopware_version',
            'en_GB',
            'Your Shopware version couldn\'t be detected by the SBP server.',
            'Your version could not be detected by the store server.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'incompatible_version',
            'en_GB',
            'Your Shopware version is not compatible with the requested license.',
            'Your version is not compatible with the requested license.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'no_version_for_provided_shopware_version',
            'en_GB',
            'The plugin compatibility with your Shopware version is being verified. For more information please contact the plugin developer. <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" title="Further Infos provided in the Shopware documentation" target="_blank">Further Infos provided in the Shopware documentation</a>',
            'The plugin compatibility with your version is being verified. For more information please contact the plugin developer. <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" title="Further information in the documentation" target="_blank">Further information in the documentation</a>',
        ],
        [
            'backend/plugin_manager/exceptions',
            'shopware_version_blacklisted',
            'en_GB',
            'Shopware version %s is blacklisted by the plugin.',
            'Version %s is blocked by the plugin.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'plugin_min_shopware_version',
            'en_GB',
            'Plugin requires at least Shopware version %s.',
            'Plugin requires at least version %s.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'plugin_max_shopware_version',
            'en_GB',
            'Plugin is only compatible with Shopware version <= %s.',
            'Plugin is only compatible with version <= %s.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'shopware_version',
            'de_DE',
            'Ihre Shopware-Version wurde nicht richtig übermittelt oder ist in unserem System nicht bekannt.',
            'Deine Version wurde nicht richtig übermittelt oder ist dem Store nicht bekannt.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'incompatible_version',
            'de_DE',
            'Ihre Shopware-Version ist nicht kompatibel mit der angeforderten Lizenz.',
            'Deine Version ist nicht mit der angeforderten Lizenz kompatibel.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'no_version_for_provided_shopware_version',
            'de_DE',
            'Das Plugin wurde noch nicht für Ihre Shopware-Version freigegeben. Bitte wenden Sie sich für weitere Informationen an den Hersteller. <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" title="Mehr Infos in der Shopware Dokumentation" target="_blank">Weitere Infos findest Du in unserer Dokumentation</a>',
            'Das Plugin wurde noch nicht für Ihre Version freigegeben. Bitte wenden Sie sich für weitere Informationen an den Hersteller. <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" title="Mehr Infos in der Dokumentation" target="_blank">Weitere Infos findest Du in unserer Dokumentation</a>',
        ],
        [
            'backend/plugin_manager/exceptions',
            'shopware_version_blacklisted',
            'de_DE',
            'Shopware Version %s ist inkompatibel mit diesem Plugin.',
            'Version %s ist mit diesem Plugin nicht kompatibel.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'plugin_min_shopware_version',
            'de_DE',
            'Das Plugin benötigt mindestens Shopware Version %s.',
            'Das Plugin benötigt mindestens Version %s.',
        ],
        [
            'backend/plugin_manager/exceptions',
            'plugin_max_shopware_version',
            'de_DE',
            'Das Plugin ist nur kompatibel mit Shopware Version <= %s.',
            'Das Plugin ist nur mit Version <= %s kompatibel.',
        ],
        [
            'backend/plugin_manager/translation',
            'domainRegistration/validationFailed',
            'en_GB',
            '<p>You have logged in with your nuevo5 account, but the domain check failed.<br><p>Please click <a href=\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\' title=\'nuevo5 help\' target=\'_blank\'>here</a> to check the domain manually.</p>',
            '<p>You have logged in with your nuevo5 account, but the domain check failed.<br><p>Please click <a href=\'https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a\' title=\'nuevo5 help\' target=\'_blank\'>here</a> to check the domain manually.</p>',
        ],
        [
            'backend/plugin_manager/translation',
            'premium_plugins/headline',
            'en_GB',
            'Shopware Premium Plugins - Try 30 day for free',
            'Premium plugins',
        ],
        [
            'backend/plugin_manager/translation',
            'connect_introduction/title',
            'en_GB',
            'Shopware Connect',
            'Connect',
        ],
        [
            'backend/plugin_manager/translation',
            'connect_introduction/install_information',
            'en_GB',
            'You can install the plugin “Shopware Connect” through your Plugin Manager at any time.',
            'You can install the plugin "Connect" through the Plugin Manager at any time.',
        ],
        [
            'backend/plugin_manager/translation',
            'import_export_teaser/migration_description',
            'en_GB',
            'The migration plugin automatically transfers your existing data to your new Shopware 5 shop.',
            'The migration plugin automatically transfers your existing data to your new shop.',
        ],
        [
            'backend/plugin_manager/translation',
            'safemodepopup/warning',
            'en_GB',
            'Enabling the safe mode will deactivate all plugins, which are not from Shopware, this can severally limit the stability of your shop. When you disable the safe mode, all the automatically deactivated plugins will be activated agein. Would you like to enable the safe mode now?',
            'Enabling the safe mode will deactivate all plugins that are not included with nuevo5, this can severally limit the stability of your shop. When you disable the safe mode, all the automatically deactivated plugins will be activated agein. Would you like to enable the safe mode now?',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_popup/content',
            'en_GB',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Possible reasons:<ul><li>The trial period has ended and the plugin was not deleted.</li><li>The rental has ended and the plugin was not deleted.</li><li>An update was installed although the plugin subscription was not renewed.</li><li>The shop domain was changed, but the license was not moved.</li><li>The plugin is licensed for another domain.</li></ul></p><p>Clarify the license with the provider of the plugin to avoid license violations and legal consequences.</p><p>If you no longer use the plugin, delete it completely in the Plugin Manager.</p><p><strong>Find more help in our <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p>',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Possible reasons:<ul><li>The trial period has ended and the plugin was not deleted.</li><li>The rental has ended and the plugin was not deleted.</li><li>An update was installed although the plugin subscription was not renewed.</li><li>The shop domain was changed, but the license was not moved.</li><li>The plugin is licensed for another domain.</li></ul></p><p>Clarify the license with the provider of the plugin to avoid license violations and legal consequences.</p><p>If you no longer use the plugin, delete it completely in the Plugin Manager.</p><p><strong>Find more help in our <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">FAQ</a></strong></p>',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_stop/content',
            'en_GB',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Possible reasons:<ul><li>The trial period has ended and the plugin was not deleted.</li><li>The rental has ended and the plugin was not deleted.</li><li>An update was installed although the plugin subscription was not renewed.</li><li>The shop domain was changed, but the license was not moved.</li><li>The plugin is licensed for another domain.</li></ul></p><p>Clarify the license with the provider of the plugin to avoid license violations and legal consequences.</p><p>If you no longer use the plugin, delete it completely in the Plugin Manager.</p><p><strong>Find more help in our <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p>',
            '<h2>Warning!</h2><p>The right to use at least one of your plugins has expired. Possible reasons:<ul><li>The trial period has ended and the plugin was not deleted.</li><li>The rental has ended and the plugin was not deleted.</li><li>An update was installed although the plugin subscription was not renewed.</li><li>The shop domain was changed, but the license was not moved.</li><li>The plugin is licensed for another domain.</li></ul></p><p>Clarify the license with the provider of the plugin to avoid license violations and legal consequences.</p><p>If you no longer use the plugin, delete it completely in the Plugin Manager.</p><p><strong>Find more help in our <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">FAQ</a></strong></p>',
        ],
        [
            'backend/plugin_manager/translation',
            'domainRegistration/validationFailed',
            'de_DE',
            '<p>Du hast Dich mit Deinem nuevo5-Konto angemeldet, aber die Prüfung der Domain ist fehlgeschlagen:</p><br><br><pre>[0]</pre><br><br><p>Bitte klicke <a href=\'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems\' target=\'_blank\'>hier</a>, um die Domain manuell zu prüfen, oder klicke auf „Weiter“, um ohne Prüfung der Domain fortzufahren.</p>',
            '<p>Du hast Dich mit Deinem nuevo5-Konto angemeldet, aber die Prüfung der Domain ist fehlgeschlagen:</p><br><br><pre>[0]</pre><br><br><p>Bitte klicke <a href=\'https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a\' target=\'_blank\'>hier</a>, um die Domain manuell zu prüfen, oder klicke auf „Weiter“, um ohne Prüfung der Domain fortzufahren.</p>',
        ],
        [
            'backend/plugin_manager/translation',
            'premium_plugins/headline',
            'de_DE',
            'Shopware Premium Plugins - 30 Tage kostenlos testen',
            'Premium-Plugins',
        ],
        [
            'backend/plugin_manager/translation',
            'connect_introduction/title',
            'de_DE',
            'Shopware Connect',
            'Connect',
        ],
        [
            'backend/plugin_manager/translation',
            'connect_introduction/install_information',
            'de_DE',
            'Das Plugin "Shopware Connect" kann jederzeit wieder über den Plugin Manager installiert werden.',
            'Das Plugin „Connect“ kann jederzeit wieder über den Plugin-Manager installiert werden.',
        ],
        [
            'backend/plugin_manager/translation',
            'import_export_teaser/migration_description',
            'de_DE',
            'Mit dem Shopware Migrations-Plugin können Daten aus bestehenden Shopsystemen automatisch in Shopware 5 übernommen werden.',
            'Mit dem Migrations-Plugin können Daten aus bestehenden Shopsystemen automatisch übernommen werden.',
        ],
        [
            'backend/plugin_manager/translation',
            'safemodepopup/warning',
            'de_DE',
            'Beim Aktivieren des Sicherheitsmodus werden alle Plugins, die nicht von Shopware sind, deaktiviert, dies kann diverse Einschränkungen im Betrieb des Shops hervorrufen. Das deaktivieren des Sicherheitsmodus wird alle zuvor deaktivierten Plugins wieder aktivieren.<br>Möchten Sie den Sicherheitsmodus aktivieren?',
            'Beim Aktivieren des Sicherheitsmodus werden alle Plugins, die nicht mit nuevo5 ausgeliefert werden, deaktiviert, dies kann diverse Einschränkungen im Betrieb des Shops hervorrufen. Das deaktivieren des Sicherheitsmodus wird alle zuvor deaktivierten Plugins wieder aktivieren.<br>Möchten Sie den Sicherheitsmodus aktivieren?',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_popup/content',
            'de_DE',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner Plugins ist das Nutzungsrecht abgelaufen. Mögliche Gründe:<ul><li>Die Testphase ist abgelaufen und das Plugin wurde nicht gelöscht.</li><li>Die Miete ist beendet und das Plugin wurde nicht gelöscht.</li><li>Ein Update wurde installiert, obwohl die Plugin-Subscription nicht verlängert wurde.</li><li>Die Domain des Shops wurde geändert, die Lizenz aber nicht umgezogen.</li><li>Das Plugin ist für eine andere Domain lizenziert.</li></ul></p><p>Kläre die Lizenz mit dem Anbieter des Plugins, um Lizenzverstöße und rechtliche Folgen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollständig im Plugin-Manager.</p><p><strong>Weitere Hilfe findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p>',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner Plugins ist das Nutzungsrecht abgelaufen. Mögliche Gründe:<ul><li>Die Testphase ist abgelaufen und das Plugin wurde nicht gelöscht.</li><li>Die Miete ist beendet und das Plugin wurde nicht gelöscht.</li><li>Ein Update wurde installiert, obwohl die Plugin-Subscription nicht verlängert wurde.</li><li>Die Domain des Shops wurde geändert, die Lizenz aber nicht umgezogen.</li><li>Das Plugin ist für eine andere Domain lizenziert.</li></ul></p><p>Kläre die Lizenz mit dem Anbieter des Plugins, um Lizenzverstöße und rechtliche Folgen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollständig im Plugin-Manager.</p><p><strong>Weitere Hilfe findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">FAQ</a></strong></p>',
        ],
        [
            'backend/plugin_manager/translation',
            'expired_plugins_stop/content',
            'de_DE',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner Plugins ist das Nutzungsrecht abgelaufen. Mögliche Gründe:<ul><li>Die Testphase ist abgelaufen und das Plugin wurde nicht gelöscht.</li><li>Die Miete ist beendet und das Plugin wurde nicht gelöscht.</li><li>Ein Update wurde installiert, obwohl die Plugin-Subscription nicht verlängert wurde.</li><li>Die Domain des Shops wurde geändert, die Lizenz aber nicht umgezogen.</li><li>Das Plugin ist für eine andere Domain lizenziert.</li></ul></p><p>Kläre die Lizenz mit dem Anbieter des Plugins, um Lizenzverstöße und rechtliche Folgen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollständig im Plugin-Manager.</p><p><strong>Weitere Hilfe findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems" target="_blank">FAQ</a></strong></p>',
            '<h2>Warnung!</h2><p>Für mindestens eines Deiner Plugins ist das Nutzungsrecht abgelaufen. Mögliche Gründe:<ul><li>Die Testphase ist abgelaufen und das Plugin wurde nicht gelöscht.</li><li>Die Miete ist beendet und das Plugin wurde nicht gelöscht.</li><li>Ein Update wurde installiert, obwohl die Plugin-Subscription nicht verlängert wurde.</li><li>Die Domain des Shops wurde geändert, die Lizenz aber nicht umgezogen.</li><li>Das Plugin ist für eine andere Domain lizenziert.</li></ul></p><p>Kläre die Lizenz mit dem Anbieter des Plugins, um Lizenzverstöße und rechtliche Folgen zu vermeiden.</p><p>Nutzt Du das Plugin nicht mehr, dann lösche es vollständig im Plugin-Manager.</p><p><strong>Weitere Hilfe findest Du in unseren <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">FAQ</a></strong></p>',
        ],
        [
            'backend/update_wizard/translation',
            'start_headline',
            'en_GB',
            'New in Shopware 5',
            'New in version 5',
        ],
        [
            'backend/update_wizard/translation',
            'start_tour_label',
            'en_GB',
            'Shopware 5 product tour',
            'Product tour',
        ],
        [
            'backend/update_wizard/translation',
            'login_headline',
            'en_GB',
            'New in Shopware 5 - Licence update',
            'New in version 5 - Licence update',
        ],
        [
            'backend/update_wizard/translation',
            'plugins_headline',
            'en_GB',
            'New in Shopware 5 - Plugin state',
            'New in version 5 - Plugin state',
        ],
        [
            'backend/update_wizard/translation',
            'plugins_update_required',
            'en_GB',
            '[0] of [1] plugins must be updated to be compatible with Shopware 5.',
            '[0] of [1] plugins must be updated to be compatible with version 5.',
        ],
        [
            'backend/update_wizard/translation',
            'plugins_not_updatable',
            'en_GB',
            '[0] of [1] plugin(s) cannot be updated because thay are either custom plugins or because the plugin developer has not set Shopware 5 as compatible version:',
            '[0] of [1] plugin(s) cannot be updated because thay are either custom plugins or because the plugin developer has not set version 5 as compatible version:',
        ],
        [
            'backend/update_wizard/translation',
            'start_headline',
            'de_DE',
            'Neu bei Shopware 5',
            'Neu in Version 5',
        ],
        [
            'backend/update_wizard/translation',
            'start_tour_label',
            'de_DE',
            'Produkttour Shopware 5',
            'Produkttour',
        ],
        [
            'backend/update_wizard/translation',
            'login_headline',
            'de_DE',
            'Neu bei Shopware 5 - Lizenzupdate',
            'Neu in Version 5 - Lizenzupdate',
        ],
        [
            'backend/update_wizard/translation',
            'plugins_headline',
            'de_DE',
            'Neu bei Shopware 5 - Plugin-Status',
            'Neu in Version 5 - Plugin-Status',
        ],
        [
            'backend/update_wizard/translation',
            'plugins_update_required',
            'de_DE',
            '[0] von [1] Plugins müssen aktualisiert werden, um zu Shopware 5 kompatibel zu sein.',
            '[0] von [1] Plugins müssen aktualisiert werden, um zu Version 5 kompatibel zu sein.',
        ],
        [
            'backend/update_wizard/translation',
            'plugins_not_updatable',
            'de_DE',
            '[0] von [1] Plugins können nicht aktualisiert werden, da diese entweder selber entwickelt wurden oder aber weil der Plugin-Hersteller noch keine Shopware 5 kompatible Version eingestellt hat.',
            '[0] von [1] Plugins können nicht aktualisiert werden, da diese entweder selber entwickelt wurden oder aber weil der Plugin-Hersteller noch keine mit Version 5 kompatible Version eingestellt hat.',
        ],
        [
            'backend/first_run_wizard/main',
            'home/is_connected/text',
            'de_DE',
            'Connection to Shopware server available',
            'Verbindung zum nuevo5-Store verfügbar',
        ],
    ];

    public function up($modus)
    {
        foreach (self::SNIPPETS as [$namespace, $name, $locale, $delivered, $new]) {
            $this->addSql(sprintf(
                'UPDATE s_core_snippets SET `value` = %s WHERE `namespace` = %s AND `name` = %s AND `value` = %s'
                . ' AND localeID = (SELECT id FROM s_core_locales WHERE locale = %s) AND (`dirty` = 0 OR `dirty` IS NULL)',
                $this->connection->quote($new),
                $this->connection->quote($namespace),
                $this->connection->quote($name),
                $this->connection->quote($delivered),
                $this->connection->quote($locale)
            ));
        }

        foreach (self::MENU_ONCLICK as $menuName => $onclick) {
            $this->addSql(sprintf(
                'UPDATE s_core_menu SET onclick = %s WHERE `name` = %s AND onclick = %s',
                $this->connection->quote(sprintf("window.open('%s')", self::DISCUSSIONS_URL)),
                $this->connection->quote($menuName),
                $this->connection->quote($onclick)
            ));
        }
    }
}
