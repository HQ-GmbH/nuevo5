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
    'locale' => 'en_GB',
    'currency' => 'EUR',

    'menuitem_language-selection' => 'Start',
    'menuitem_requirements' => 'Requisiti del sistema',
    'menuitem_database-configuration' => 'Configurazione banca dati',
    'menuitem_database-import' => 'Installazione',
    'menuitem_configuration' => 'Configurazione',
    'menuitem_finish' => 'Pronto',
    'menuitem_license' => 'Licenza',

    'license_incorrect' => 'Il codice di licenza immesso sembra non essere valido',
    'license_does_not_match' => 'Il codice di licenza immesso non corrisponde a nessuna versione commerciale',
    'license_domain_error' => 'Il codice di licenza immesso non è valido per il dominio: ',

    'version_text' => '<strong>Versione:</strong>',
    'back' => 'Indietro',
    'forward' => 'Avanti',
    'start' => 'Avvia',
    'start_installation' => 'Avvia installazione',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Assistente installazione lingua',
    'language-selection_header' => 'Installazione del tuo nuevo5',
    'language-selection_info_message' => 'La lingua da selezionare qui si riferisce soltanto all\'assistente all\'installazione; la lingua dello Shop potrà essere definita successivamente.',
    'language-selection_welcome_message' => <<<EOT
<p>
    Siamo lieti che tu voglia entrare a far parte della nostra grande nuevo5-Community mondiale.
</p>
<p>
    Ti accompagniamo ora passo passo nel processo di installazione. Per qualsiasi domanda, scrivila nelle <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">discussioni di nuevo5 su GitHub</a>.
</p>
<p>
    <strong>Si parte</strong>
</p>
EOT
    ,
    'requirements_header' => 'Requisiti del sistema',
    'requirements_header_files' => 'File e directory',
    'requirements_header_system' => 'Sistema',
    'requirements_files_info' => 'I file e le directory seguenti devono essere presenti e con diritto di scrittura',
    'requirements_tablefiles_colcheck' => 'File/Direcoty',
    'requirements_tablefiles_colstatus' => 'Stato',
    'requirements_error' => '<h3 class="alert-heading">Attenzione!</h3>Non tutti i requisiti per l\'installazione sono soddisfatti',
    'requirements_success' => '<h3 class="alert-heading">Esito positivo!</h3>Tutti i requisiti per l\'installazione sono soddisfatti',
    'requirements_warning' => '<h3 class="alert-heading">Quasi pronto</h3>Puoi continuare. Alcuni valori sono inferiori a quelli consigliati e sono evidenziati sotto. Correggili prima di mettere online il negozio.',
    'requirements_php_info' => 'Per consentire l\'utilizzo di nuevo5, il tuo server deve soddisfare i requisiti di sistema seguenti.',
    'requirements_php_max_compatible_version' => 'Questa versione di nuevo5 supporta PHP fino alla versione %s. Non è possibile garantire la piena funzionalità con le versioni più recenti di PHP.',
    'requirements_system_colcheck' => 'Requisito',
    'requirements_system_colrequired' => 'Obbligatorio',
    'requirements_system_colfound' => 'Il tuo sistema',
    'requirements_system_colstatus' => 'Stato',
    'requirements_show_all' => '(mostra tutto)',
    'requirements_hide_all' => '(nascondi tutto)',

    'license_agreement_header' => 'Licenza',
    'license_agreement_info' => 'Questo programma è software libero distribuito con la GNU Affero General Public License, versione 3 (AGPL-3.0-only), con un permesso aggiuntivo per i plugin ai sensi della sezione 7. Il testo completo della licenza, compresa l\'esclusione di garanzia e responsabilità, è riportato qui sotto e nel file license.txt; le informazioni sulle librerie incluse si trovano in THIRD-PARTY-NOTICES.md. Per installare e usare il programma non è necessario accettare la licenza (AGPLv3 sezione 9).',

    'database-configuration_header' => 'Configura banca dati',
    'database-configuration_field_host' => 'Server banca dati:',
    'database-configuration_advanced_settings' => 'Mostra impostazioni avanzate',
    'database-configuration_field_port' => 'Porta banca dati:',
    'database-configuration_field_socket' => 'Socket banca dati (facoltativo):',
    'database-configuration_field_user' => 'Utente banca dati:',
    'database-configuration_field_password' => 'Password banca dati:',
    'database-configuration_field_database' => 'Nome banca dati:',
    'database-configuration_info' => 'Per installare nuevo5 sul tuo sistema, devi immettere i dati di accesso alla banca dati. Se non sei sicuro dei dati da immettere, contatta il tuo amministratore / provider di servizi di hosting.',
    'database-configuration_version_error' => 'Il tuo server banca dati (%1$s) è troppo vecchio. nuevo5 richiede almeno MySQL %2$s o MariaDB %3$s. Aggiorna il server banca dati o contatta il tuo provider di servizi di hosting.',
    'database-configuration_error_access' => 'L\'utente o la password non è corretta.',
    'database-configuration_error_rights' => 'L\'utente non può usare questo database. Controlla il nome del database e i permessi dell\'utente.',
    'database-configuration_error_missing' => 'Questo database non esiste. Controlla il nome o crealo prima.',
    'database-configuration_error_connection' => 'Il server del database non risponde. Controlla server e porta.',
    'database-configuration_error_shop' => 'Questo database contiene già tabelle di un negozio. Il programma di installazione non sostituisce nessun negozio. Usa un database vuoto.',
    'database-configuration-create_new_database' => 'Crea nuova banca dati',

    'database-import_header' => 'Installazione',
    'database-import_progress' => 'Stato: ',
    'database-import-hint' => 'Il database deve essere vuoto. Il programma di installazione non sostituisce un negozio esistente.',
    'database-import_error_empty' => 'Nel frattempo il database è stato svuotato. Ricarica la pagina per ricominciare l’installazione.',
    'migration_counter_text_migrations' => 'Aggiornamento banca dati eseguito',
    'migration_counter_text_snippets' => 'Aggiornamento testi automatici in corso',
    'migration_update_success' => 'Importazione della banca dati riuscita!',

    'configuration_header' => 'Configurazione base Shop',
    'configuration_sconfig_text' => 'Quasi fatto! Per concludere l\'installazione, devi ancora definire soltanto alcune impostazioni base per il tuo Shop. Ovviamente potrai modificare successivamente tutto quello che immetti qui.',
    'configuration_examples' => 'Inserisci dati di esempio (solo per negozi di prova)',
    'configuration_examples_info' => 'Compila i campi vuoti con esempi. Ciò che hai già inserito rimane. La password la scegli sempre tu.',
    'configuration_sconfig_name' => 'Nome del tuo Shop:',
    'configuration_sconfig_name_info' => 'Indica il nome del tuo Shop',
    'configuration_sconfig_mail' => 'Indirizzo e-mail dello Shop:',
    'configuration_sconfig_mail_info' => 'Indica un indirizzo e-mail per la posta in uscita',
    'configuration_sconfig_domain' => 'Dominio Shop:',
    'configuration_sconfig_language' => 'Lingua principale:',
    'configuration_sconfig_currency' => 'Valuta standard:',
    'configuration_sconfig_currency_info' => 'Questa è la valuta standard utilizzata per definire i prezzi degli articoli',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'Dollaro (US)',
    'configuration_admin_currency_gbp' => 'Sterlina britannica (GB)',
    'configuration_admin_username' => 'Nome login amministratore:',
    'configuration_admin_mail' => 'e-mail amministratore:',
    'configuration_admin_name' => 'Nome amministratore:',

    'configuration_admin_language_de' => 'Tedesco',
    'configuration_admin_language_en' => 'Inglese',
    'configuration_admin_password' => 'Password amministratore:',
    'configuration_admin_password_length' => 'La password deve contenere almeno %s caratteri.',

    'finish_header' => 'Installazione conclusa',
    'finish_info' => 'nuevo5 è stato installato con successo!',
    'finish_info_heading' => 'Evviva!',
    'finish_first_steps' => 'Guida "Primi passi"',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps',
    'finish_frontend' => 'Vai a Shop Front-end',
    'finish_admin' => 'Apri il nuovo back-end',
    'finish_backend' => 'Apri il back-end classico',
    'finish_demo_data' => 'Per fare delle prove sono disponibili dati di esempio: articoli, categorie e un mondo di acquisti. Se ti servono, puoi crearli nel <a href="%s" target="_blank">nuovo backend alla voce “Setup”</a> e lì anche rimuoverli.',
    'finish_message' => '
<p>
    <strong>Benvenuto in nuevo5,</strong>
</p>
<p>
    siamo lieti di darti il benvenuto nella nostra Community. nuevo5 è stato installato con successo.
<p>Il tuo Shop ora è pronto all\'uso. Se sei nuovo in nuevo5, ti suggeriamo di leggere la guida <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps" target="_blank">"Primi passi in nuevo5"</a>. Se stai effettuando il primo accesso allo Shop Backend, la nostra procedura guidata "First Run" ti spiega i passaggi principali da compiere.</p>
<p>Buon divertimento con il tuo nuovo Onlineshop!</p>',

    'error_required_fields' => 'Compila tutti i campi.',
    'error_title' => 'L\'installazione si è interrotta',
    'error_hint' => 'Risolvi la causa e avvia di nuovo l\'installazione.',
    'error_details' => 'Dettagli tecnici',
    'leave_warning' => 'L\'installazione è ancora in corso.',
];
