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
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

return [
    'title' => 'nuevo5-Updater',
    'meta_text' => '<strong>nuevo5-Update:</strong>',

    'tab_start' => 'Update starten',
    'tab_check' => 'Systemvoraussetzungen',
    'tab_migration' => 'Dateien und Datenbank',
    'tab_cleanup' => 'Aufräumen',
    'tab_done' => 'Fertig',

    'start_update' => 'Update starten',
    'start_info' => 'Lege zuerst eine Sicherung von Dateien und Datenbank an. Nur damit kannst du zur bisherigen Version zurück.',
    'configuration' => 'Konfiguration',

    'back' => 'Zurück',
    'forward' => 'Weiter',
    'start' => 'Starten',

    'select_language' => 'Sprache wählen',
    'select_language_choose' => 'Bitte wählen',
    'select_language_de' => 'Deutsch',
    'select_language_en' => 'Englisch',

    'access_title' => 'Zugangscode für das Update',
    'access_info' => 'Damit nur Du das Update ausführst, liegt ein Zugangscode auf dem Server. Öffne im Verzeichnis des Shops die Datei %s, zum Beispiel per FTP oder im Dateimanager Deines Hosters, und gib den Code hier ein.',
    'access_create' => 'Damit nur Du das Update ausführst, ist ein Zugangscode nötig. Der Updater konnte die Datei dafür nicht anlegen. Lege im Verzeichnis des Shops die Datei %s mit folgendem Inhalt an, mit einem eigenen Code aus mindestens %s Zeichen ohne Leerzeichen. Lade dann diese Seite neu.',
    'access_example' => 'DEIN EIGENER CODE',
    'access_label' => 'Zugangscode',
    'access_wrong' => 'Der Zugangscode stimmt nicht. Achte auf Groß- und Kleinschreibung und gib auch die Bindestriche ein.',
    'access_submit' => 'Weiter zum Update',
    'access_console' => 'Ohne Zugangscode geht es auf der Konsole des Servers, im Verzeichnis des Shops:',
    'noaccess_title' => 'Zugriff verweigert',
    'noaccess_info' => 'Trage deine IP-Adresse „<strong>%s</strong>“ in die Datei <strong>%s</strong> ein.',

    'step2_header_files' => 'Dateien und Verzeichnisse',
    'step2_files_info' => 'Diese Dateien und Verzeichnisse müssen vorhanden und beschreibbar sein:',
    'step2_files_delete_info' => 'Diese Verzeichnisse müssen <strong>gelöscht</strong> sein:',
    'step2_error' => 'Einige Voraussetzungen sind nicht erfüllt.',
    'step2_database_error' => 'Dein Datenbank-Server (%1$s) ist zu alt. nuevo5 benötigt mindestens MySQL %2$s oder MariaDB %3$s. Aktualisiere den Datenbank-Server oder wende dich an deinen Hoster. Die Datenbank wurde nicht verändert.',
    'step2_downgrade_error' => 'Die Datenbank dieses Shops gehört zu einer neueren Version von nuevo5 als dieses Paket (Schritt %1$s, das Paket endet bei %2$s). Zurück zu einer älteren Version geht es nur mit deiner Sicherung: Stelle die Dateien und die Datenbank vollständig wieder her.',
    'step2_php_info' => 'Dein Server muss diese Voraussetzungen erfüllen, damit nuevo5 läuft:',
    'step2_system_colcheck' => 'Voraussetzung',
    'step2_system_colrequired' => 'Erforderlich',
    'step2_system_colfound' => 'Dein System',
    'step2_system_colstatus' => 'Status',

    'migration_progress_text' => 'Klicke auf „Starten“, um das Update der Datenbank zu beginnen. Schließe diese Seite nicht, bis es fertig ist.',
    'migration_header' => 'Dateien und Datenbank aktualisieren',
    'migration_counter_text_migrations' => 'Datenbank wird aktualisiert',
    'migration_counter_text_snippets' => 'Textbausteine werden aktualisiert',
    'migration_counter_text_unpack' => 'Dateien werden ersetzt',
    'migration_update_success' => 'Dateien und Datenbank sind aktualisiert',
    'step_open' => 'Das Update ist noch nicht fertig. %s Klicke auf „Starten“, dann macht der Updater dort weiter. Kommt diese Meldung danach wieder, beende das Update auf der Konsole des Servers, im Verzeichnis des Shops: <code>php recovery/update/index.php</code>',
    'step_open_files' => 'Es sind noch nicht alle Dateien ersetzt.',
    'step_open_migrations' => 'Die Datenbank ist noch nicht vollständig aktualisiert.',
    'step_open_snippets' => 'Die Textbausteine sind noch nicht als aktualisiert bestätigt.',
    'scripts_missing' => 'Die Skripte des Updaters wurden nicht geladen, ohne sie geht es hier nicht weiter. Schalte JavaScript ein, schalte Werbeblocker für diese Seite aus und lade sie neu. Ohne JavaScript geht es auf der Konsole des Servers, im Verzeichnis des Shops: <code>php recovery/update/index.php</code>',

    'cleanup_header' => 'Aufräumen',
    'cleanup_disclaimer' => 'Diese Dateien und Verzeichnisse gehören zur bisherigen Version oder sind Zwischenspeicher. Nach dem Update werden sie nicht mehr gebraucht. Mit „Weiter“ löschst du sie und schließt das Update ab.<br /><strong>Bei vielen Dateien kann das einige Zeit dauern.</strong>',
    'cleanup_list' => 'Liste ansehen (%d Einträge)',
    'cleanup_error' => 'Diese Dateien konnten nicht gelöscht werden. Lösche sie von Hand oder gib dem Webserver die nötigen Rechte. Mit „Weiter“ setzt du das Update fort.',

    'done_title' => 'Update abgeschlossen',
    'done_info' => 'Das Update ist abgeschlossen.',
    'done_closed' => 'Dein Shop ist noch geschlossen. Mit einem Klick auf „Zum Backend“ oder „Zum Shop“ öffnest du ihn wieder.',
    'done_delete' => 'Dein Shop ist noch im Wartungsmodus.<br/>Lösche jetzt das Verzeichnis <strong>update-assets</strong> im Verzeichnis des Shops, zum Beispiel per FTP. Danach ist der Shop wieder offen.',
    'done_frontend' => 'Zum Shop',
    'done_backend' => 'Zum Backend',
    'done_template_changed' => '<b>Theme umgestellt</b><br/>Mindestens ein Shop nutzte für Seiten oder Belege noch ein altes Emotion-Template. nuevo5 unterstützt diese Templates nicht. Diese Shops nutzen jetzt ein mitgeliefertes Theme. Prüfe die Auswahl im Theme-Manager.',
    'deleted_files' => '&nbsp;gelöschte Dateien',
    'cache_clear_error' => 'Der Cache ließ sich nicht vollständig leeren. Leere ihn nach dem Update von Hand.',

    'error_title' => 'Das Update wurde angehalten',
    'error_hint' => 'Behebe die Ursache und öffne den Updater dann erneut. Er setzt das Update fort.',
    'error_details' => 'Technische Einzelheiten',
    'leave_warning' => 'Das Update läuft noch.',
];
