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
    'title' => 'nuevo5-updater',
    'meta_text' => '<strong>nuevo5-Update:</strong>',

    'tab_start' => 'Actualisatie starten',
    'tab_check' => 'Systeemvereisten',
    'tab_migration' => 'Database migratie',
    'tab_cleanup' => 'Opruimen',
    'tab_done' => 'Gereed',

    'start_update' => 'Actualisatie uitvoeren',
    'start_info' => 'Maak eerst een back-up van de bestanden en de database. Alleen daarmee kunt u terug naar de vorige versie.',
    'configuration' => 'Configuratie',

    'back' => 'Terug',
    'forward' => 'Verder',
    'start' => 'Starten',

    'select_language' => 'Selecteer taal',
    'select_language_choose' => 'Kies taal',
    'select_language_de' => 'Duits',
    'select_language_en' => 'Engels',

    'access_title' => 'Toegangscode voor de update',
    'access_info' => 'Zodat alleen u de update uitvoert, staat er een toegangscode op de server. Open in de map van de shop het bestand %s, bijvoorbeeld via FTP of in het bestandsbeheer van uw hostingprovider, en voer de code hier in.',
    'access_create' => 'Zodat alleen u de update uitvoert, is een toegangscode nodig. De updater kon het bestand daarvoor niet aanmaken. Maak in de map van de shop het bestand %s aan met de volgende inhoud, met een eigen code van minstens %s tekens zonder spaties. Laad daarna deze pagina opnieuw.',
    'access_example' => 'UW EIGEN CODE',
    'access_label' => 'Toegangscode',
    'access_wrong' => 'De toegangscode klopt niet. Let op hoofdletters en kleine letters en voer ook de streepjes in.',
    'access_submit' => 'Verder met de update',
    'access_console' => 'Zonder toegangscode kan het via de console van de server, in de map van de shop:',
    'noaccess_title' => 'Toegang geweigerd',
    'noaccess_info' => 'Voeg alstublieft uw IP adres toe "<strong>%s</strong>" de data <strong>%s</strong>',

    'step2_header_files' => 'Bestanden en Folders',
    'step2_files_info' => 'De volgende Bestanden en Folders moeten beschikbaar zijn en de juiste rechten bezitten',
    'step2_files_delete_info' => 'De volgende Folders moeten <strong>verwijderd</strong> worden.',
    'step2_error' => 'Sommige vereisten zijn niet vervuld',
    'step2_database_error' => 'Uw databaseserver (%1$s) is te oud. nuevo5 vereist minimaal MySQL %2$s of MariaDB %3$s. Werk de databaseserver bij of neem contact op met uw hostingprovider. De database is niet gewijzigd.',
    'step2_downgrade_error' => 'De database van deze shop hoort bij een nieuwere versie van nuevo5 dan dit pakket (stap %1$s, het pakket eindigt bij %2$s). Terug naar een oudere versie kan alleen met uw back-up: zet de bestanden en de database volledig terug.',
    'step2_php_info' => 'Uw server moet de volgende systeemvereisten vervullen, voordat nuevo5 uit te voeren is.',
    'step2_system_colcheck' => 'Voorwaarde',
    'step2_system_colrequired' => 'Vereiste',
    'step2_system_colfound' => 'Uw Systeem',
    'step2_system_colstatus' => 'Status',

    'migration_progress_text' => 'Start u alstublieft uw Database-update met een klik op de knop "Starten"',
    'migration_header' => 'Database Update uitvoeren',
    'migration_counter_text_migrations' => 'Database Update word uitgevoerd',
    'migration_counter_text_snippets' => 'Tekstblokken worden geactualiseerd',
    'migration_counter_text_unpack' => 'Bestanden worden uitgepakt',
    'migration_update_success' => 'De update is succesvol uitgevoerd',
    'step_open' => 'De update is nog niet klaar. %s Klik op "Starten", dan gaat de updater daar verder. Verschijnt deze melding daarna opnieuw, voltooi de update dan op de console van de server, in de map van de shop: <code>php recovery/update/index.php</code>',
    'step_open_files' => 'Nog niet alle bestanden zijn vervangen.',
    'step_open_migrations' => 'De database is nog niet volledig bijgewerkt.',
    'step_open_snippets' => 'De actualisatie van de tekstblokken is nog niet bevestigd.',
    'scripts_missing' => 'De scripts van de updater zijn niet geladen, zonder deze kan het hier niet verdergaan. Schakel JavaScript in, schakel adblockers voor deze pagina uit en laad de pagina opnieuw. Zonder JavaScript kan het via de console van de server, in de map van de shop: <code>php recovery/update/index.php</code>',

    'cleanup_header' => 'Opruimen',
    'cleanup_disclaimer' => 'De volgende bestanden behoren tot een oudere versie en zijn na deze update niet langer nodig. Klik op "Verder" om de bestanden automatisch te verwijderen en de update te voltooien.<br /><strong>Afhankelijk van het aantal bestanden kan dit enige tijd duren.</strong>',
    'cleanup_list' => 'Lijst bekijken (%d items)',
    'cleanup_error' => 'De volgende bestanden kunnen niet verwijderd worden. U kunt deze manueel verwijderen, of zorg ervoor dat uw webserver genoeg rechten bezit om deze bestanden te verwijderen. Klik op de knop "Verder" om de update voort te zetten.',

    'done_title' => 'Actualisatie uitgevoerd ',
    'done_info' => 'De actualisatie werd succesvol afgesloten.',
    'done_closed' => 'De shop is nog gesloten. Klik op "Naar het Shop-Backend (Administratie)" of "Naar het Shop-Frontend" om hem weer te openen.',
    'done_delete' => 'Uw shop bevindt zich nog in de onderhoudsmodus.<br/>Verwijder nu de map <strong>update-assets</strong> uit de map van de shop, bijvoorbeeld via FTP. Daarna is de shop weer open.',
    'done_frontend' => 'Naar het Shop-Frontend',
    'done_backend' => 'Naar het Shop-Backend (Administratie)',
    'done_template_changed' => '<b>Thema gewijzigd</b><br/>Minstens één shop gebruikte nog een oud Emotion-template. nuevo5 ondersteunt deze templates niet. Deze shops gebruiken nu een meegeleverd thema.',
    'deleted_files' => '&nbsp;verwijderd bestanden',
    'cache_clear_error' => 'Fout opgetreden. De cache moet na het update handmatig worden vernieuwd.',

    'error_title' => 'De update is gestopt',
    'error_hint' => 'Los de oorzaak op en open de updater daarna opnieuw. De update wordt dan voortgezet.',
    'error_details' => 'Technische details',
    'leave_warning' => 'De update is nog bezig.',
];
