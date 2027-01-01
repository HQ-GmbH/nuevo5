<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 */

return [
    // Preselected in the basic settings; the shop itself comes in German and English
    'locale' => 'de_DE',
    'currency' => 'EUR',

    'menuitem_language-selection' => 'Start',
    'menuitem_requirements' => 'Systemvoraussetzungen',
    'menuitem_database-configuration' => 'Datenbank',
    'menuitem_database-import' => 'Installation',
    'menuitem_configuration' => 'Grundeinstellungen',
    'menuitem_finish' => 'Fertig',
    'menuitem_license' => 'Lizenz',

    'license_incorrect' => 'Der eingegebene Lizenzschlüssel scheint nicht gültig zu sein',
    'license_does_not_match' => 'Der eingegebene Lizenzschlüssel passt zu keiner kommerziellen Version',
    'license_domain_error' => 'Der eingegebene Lizenzschlüssel ist nicht gültig für die Domain: ',

    'version_text' => '<strong>Version:</strong>',
    'back' => 'Zurück',
    'forward' => 'Weiter',
    'start' => 'Starten',
    'start_installation' => 'Installation starten',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Sprache des Installers',
    'language-selection_header' => 'nuevo5 installieren',
    'language-selection_info_message' => 'Diese Sprache gilt nur für den Installer. Die Sprache deines Shops wählst du später.',
    'language-selection_welcome_message' => '
<p>
    Dieser Installer richtet deinen Shop in wenigen Schritten ein. Halte dafür die Zugangsdaten deiner Datenbank bereit.
</p>
<p>
    Fragen beantwortet die Community in den <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">Diskussionen auf GitHub</a>.
</p>
',
    'requirements_header' => 'Systemvoraussetzungen',
    'requirements_header_files' => 'Dateien und Verzeichnisse',
    'requirements_header_system' => 'System',
    'requirements_files_info' => 'Diese Dateien und Verzeichnisse müssen vorhanden und beschreibbar sein.',
    'requirements_tablefiles_colcheck' => 'Datei/Verzeichnis',
    'requirements_tablefiles_colstatus' => 'Status',
    'requirements_error' => '<h3 class="alert-heading">Es fehlt noch etwas</h3>Dein Server erfüllt nicht alle Voraussetzungen. Behebe die markierten Punkte und lade die Seite neu.',
    'requirements_success' => '<h3 class="alert-heading">Alles bereit</h3>Dein Server erfüllt alle Voraussetzungen.',
    'requirements_warning' => '<h3 class="alert-heading">Fast alles bereit</h3>Du kannst weitermachen. Einige Werte liegen aber unter der Empfehlung, sie sind unten markiert. Passe sie an, bevor der Shop in Betrieb geht.',
    'requirements_php_info' => 'Das braucht nuevo5 auf deinem Server.',
    'requirements_php_max_compatible_version' => 'Diese Version von nuevo5 ist bis PHP %s getestet. Mit einer neueren PHP-Version kann es zu Fehlern kommen.',
    'requirements_system_colcheck' => 'Voraussetzung',
    'requirements_system_colrequired' => 'Erforderlich',
    'requirements_system_colfound' => 'Dein System',
    'requirements_system_colstatus' => 'Status',
    'requirements_show_all' => '(alle anzeigen)',
    'requirements_hide_all' => '(alle ausblenden)',

    'license_agreement_header' => 'Lizenz',
    'license_agreement_info' => 'nuevo5 ist freie Software unter der GNU Affero General Public License, Version 3 (AGPL-3.0-only), mit einer Zusatzerlaubnis für Plugins nach § 7. Den vollständigen Text mit dem Ausschluss von Gewährleistung und Haftung findest du unten und in der Datei license.txt. Hinweise zu eingebetteten Bibliotheken stehen in THIRD-PARTY-NOTICES.md. Du musst der Lizenz nicht zustimmen, um nuevo5 zu installieren und zu nutzen (AGPLv3 § 9).',

    'database-configuration_header' => 'Datenbank verbinden',
    'database-configuration_field_host' => 'Datenbank-Server:',
    'database-configuration_advanced_settings' => 'Erweiterte Einstellungen anzeigen',
    'database-configuration_field_port' => 'Port:',
    'database-configuration_field_socket' => 'Socket (optional):',
    'database-configuration_field_user' => 'Benutzer:',
    'database-configuration_field_password' => 'Passwort:',
    'database-configuration_field_database' => 'Name der Datenbank:',
    'database-configuration_info' => 'Gib die Zugangsdaten deiner Datenbank ein. Du bekommst sie von deinem Hoster oder Administrator.',
    'database-configuration_version_error' => 'Dein Datenbank-Server (%1$s) ist zu alt. nuevo5 braucht mindestens MySQL %2$s oder MariaDB %3$s. Aktualisiere den Datenbank-Server oder wende dich an deinen Hoster.',
    'database-configuration_error_access' => 'Benutzer oder Passwort stimmt nicht.',
    'database-configuration_error_rights' => 'Der Benutzer darf diese Datenbank nicht benutzen. Prüfe den Namen der Datenbank und die Rechte des Benutzers.',
    'database-configuration_error_missing' => 'Diese Datenbank gibt es nicht. Prüfe den Namen oder lege sie zuerst an.',
    'database-configuration_error_connection' => 'Der Datenbank-Server antwortet nicht. Prüfe Server und Port.',
    'database-configuration_error_shop' => 'Diese Datenbank enthält schon Tabellen eines Shops. Der Installer ersetzt keinen Shop. Nimm eine leere Datenbank.',
    'database-configuration-create_new_database' => 'Neue Datenbank anlegen',

    'database-import_header' => 'Installation',
    'database-import_progress' => 'Fortschritt: ',
    'database-import-hint' => 'Die Datenbank muss leer sein. Einen vorhandenen Shop ersetzt der Installer nicht.',
    'database-import_error_empty' => 'Die Datenbank ist inzwischen leer. Lade die Seite neu, dann beginnt die Installation von vorn.',
    'migration_counter_text_migrations' => 'Datenbank wird eingerichtet',
    'migration_counter_text_snippets' => 'Textbausteine werden eingerichtet',
    'migration_update_success' => 'Die Datenbank ist eingerichtet.',

    'configuration_header' => 'Grundeinstellungen',
    'configuration_sconfig_text' => 'Fast geschafft: Es fehlen nur noch einige Angaben zu deinem Shop. Du kannst sie später im Backend ändern.',
    'configuration_examples' => 'Beispielangaben eintragen (nur für Testshops)',
    'configuration_examples_info' => 'Füllt leere Felder mit Beispielen. Was du schon eingegeben hast, bleibt. Das Passwort legst du immer selbst fest.',
    'configuration_sconfig_name' => 'Name des Shops:',
    'configuration_sconfig_name_info' => 'So heißt dein Shop für deine Kunden.',
    'configuration_sconfig_mail' => 'E-Mail-Adresse des Shops:',
    'configuration_sconfig_mail_info' => 'Von dieser Adresse verschickt der Shop seine E-Mails.',
    'configuration_sconfig_domain' => 'Shop-Domain:',
    'configuration_sconfig_language' => 'Hauptsprache:',
    'configuration_sconfig_currency' => 'Standardwährung:',
    'configuration_sconfig_currency_info' => 'In dieser Währung pflegst du deine Preise.',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'US-Dollar',
    'configuration_admin_currency_gbp' => 'Britisches Pfund',
    'configuration_admin_username' => 'Benutzername des Administrators:',
    'configuration_admin_mail' => 'E-Mail-Adresse des Administrators:',
    'configuration_admin_name' => 'Name des Administrators:',

    'configuration_admin_language_de' => 'Deutsch',
    'configuration_admin_language_en' => 'Englisch',
    'configuration_admin_password' => 'Passwort des Administrators:',
    'configuration_admin_password_length' => 'Das Passwort braucht mindestens %s Zeichen.',

    'finish_header' => 'Installation abgeschlossen',
    'finish_info' => 'nuevo5 ist installiert.',
    'finish_info_heading' => 'Geschafft!',
    'finish_first_steps' => 'Erste Schritte',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.md#erste-schritte',
    'finish_frontend' => 'Shop öffnen',
    'finish_admin' => 'Neues Backend öffnen',
    'finish_backend' => 'Klassisches Backend öffnen',
    'finish_demo_data' => 'Zum Ausprobieren gibt es Beispieldaten: Artikel, Kategorien und eine Einkaufswelt. Du legst sie bei Bedarf im <a href="%s" target="_blank">neuen Backend unter „Einrichtung“</a> an und entfernst sie dort auch wieder.',
    'finish_message' => '
<p>
    Melde dich im Backend an, um deinen Shop weiter einzurichten. Neu bei nuevo5? Dann beginne mit den <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.md#erste-schritte" target="_blank">ersten Schritten</a>.
</p>
<p>Viel Erfolg mit deinem Shop!</p>',

    'error_required_fields' => 'Fülle bitte alle Felder aus.',
    'error_title' => 'Die Installation wurde angehalten',
    'error_hint' => 'Behebe die Ursache und starte die Installation dann erneut.',
    'error_details' => 'Technische Einzelheiten',
    'leave_warning' => 'Die Installation läuft noch.',
];
