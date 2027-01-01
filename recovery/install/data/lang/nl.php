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
    'menuitem_requirements' => 'Systeemvereisten',
    'menuitem_database-configuration' => 'Databaseconfiguratie',
    'menuitem_database-import' => 'Installatie',
    'menuitem_configuration' => 'Configuratie',
    'menuitem_finish' => 'Gereed',
    'menuitem_license' => 'Licentie',

    'license_incorrect' => 'De ingevoerde licentiesleutel lijkt niet geldig te zijn',
    'license_does_not_match' => 'De ingevoerde licentiesleutel hoort bij geen enkele commerciële versie',
    'license_domain_error' => 'De ingevoerde licentiesleutel is niet geldig voor het domein: ',

    'version_text' => '<strong>Versie:</strong>',
    'back' => 'Terug',
    'forward' => 'Volgende',
    'start' => 'Starten',
    'start_installation' => 'Installatie starten',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Taal van installatiewizard',
    'language-selection_header' => 'Jouw nuevo5-installatie',
    'language-selection_info_message' => 'De taal die je hier selecteert, geldt alleen voor de installatiewizard. De taal voor je winkel kun je later instellen.',
    'language-selection_welcome_message' => <<<EOT
<p>
    We vinden het ontzettend fijn dat je je bij onze geweldige wereldwijde nuevo5-community wilt aansluiten.
</p>
<p>
    We begeleiden je nu stapsgewijs door het installatieproces. Heb je vragen, stel ze dan in de <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">nuevo5-discussies op GitHub</a>.
</p>
<p>
    <strong>Daar gaan we</strong>
</p>
EOT
    ,
    'requirements_header' => 'Systeemvereisten',
    'requirements_header_files' => 'Bestanden en mappen',
    'requirements_header_system' => 'Systeem',
    'requirements_files_info' => 'De volgende bestanden en mappen moeten aanwezig zijn en je moet schrijfrechten hebben',
    'requirements_tablefiles_colcheck' => 'Bestand/map',
    'requirements_tablefiles_colstatus' => 'Status',
    'requirements_error' => '<h3 class="alert-heading">Let op!</h3>Er is niet aan alle vereisten voor een geslaagde installatie voldaan',
    'requirements_success' => '<h3 class="alert-heading">Gefeliciteerd</h3>Er is aan alle vereisten voor een geslaagde installatie voldaan',
    'requirements_warning' => '<h3 class="alert-heading">Bijna klaar</h3>Je kunt doorgaan. Sommige waarden liggen onder de aanbeveling, ze zijn hieronder gemarkeerd. Pas ze aan voordat de shop live gaat.',
    'requirements_php_info' => 'Je server moet aan de volgende systeemvereisten voldoen om nuevo5 te kunnen gebruiken',
    'requirements_php_max_compatible_version' => 'Deze versie van nuevo5 ondersteunt PHP tot en met versie %s. Volledige functionaliteit met nieuwere PHP-versies kan niet worden gegarandeerd.',
    'requirements_system_colcheck' => 'Vereiste',
    'requirements_system_colrequired' => 'Vereist',
    'requirements_system_colfound' => 'Jouw systeem',
    'requirements_system_colstatus' => 'Status',
    'requirements_show_all' => '(alles weergeven)',
    'requirements_hide_all' => '(alles verbergen)',

    'license_agreement_header' => 'Licentie',
    'license_agreement_info' => 'Dit programma is vrije software onder de GNU Affero General Public License, versie 3 (AGPL-3.0-only), met een aanvullende toestemming voor plug-ins volgens sectie 7. De volledige licentietekst, inclusief de uitsluiting van garantie en aansprakelijkheid, staat hieronder en in het bestand license.txt; informatie over ingebedde bibliotheken staat in THIRD-PARTY-NOTICES.md. Voor installatie en gebruik hoef je de licentie niet te accepteren (AGPLv3 sectie 9).',

    'database-configuration_header' => 'Database configureren',
    'database-configuration_field_host' => 'Databaseserver:',
    'database-configuration_advanced_settings' => 'Geavanceerde instellingen weergeven',
    'database-configuration_field_port' => 'Databasepoort:',
    'database-configuration_field_socket' => 'Databasesocket (optioneel):',
    'database-configuration_field_user' => 'Databasegebruiker:',
    'database-configuration_field_password' => 'Databasewachtwoord:',
    'database-configuration_field_database' => 'Databasenaam:',
    'database-configuration_info' => 'De toegangsgegevens van de database zijn vereist om nuevo5 op je systeem te installeren. Als je niet zeker weet wat je moet invoeren, neem je contact op met je beheerder/host.',
    'database-configuration_version_error' => 'Je databaseserver (%1$s) is te oud. nuevo5 vereist minimaal MySQL %2$s of MariaDB %3$s. Werk de databaseserver bij of neem contact op met je host.',
    'database-configuration_error_access' => 'Gebruiker of wachtwoord is niet juist.',
    'database-configuration_error_rights' => 'De gebruiker mag deze database niet gebruiken. Controleer de naam van de database en de rechten van de gebruiker.',
    'database-configuration_error_missing' => 'Deze database bestaat niet. Controleer de naam of maak de database eerst aan.',
    'database-configuration_error_connection' => 'De databaseserver antwoordt niet. Controleer server en poort.',
    'database-configuration_error_shop' => 'Deze database bevat al tabellen van een shop. Het installatieprogramma vervangt geen shop. Gebruik een lege database.',
    'database-configuration-create_new_database' => 'Nieuwe database maken',

    'database-import_header' => 'Installatie',
    'database-import_progress' => 'Voortgang: ',
    'database-import-hint' => 'De database moet leeg zijn. Het installatieprogramma vervangt geen bestaande shop.',
    'database-import_error_empty' => 'De database is intussen leeg. Laad de pagina opnieuw om de installatie opnieuw te beginnen.',
    'migration_counter_text_migrations' => 'Database wordt bijgewerkt',
    'migration_counter_text_snippets' => 'Sjablonen worden bijgewerkt',
    'migration_update_success' => 'Database is geïmporteerd!',

    'configuration_header' => 'Basisinrichting van winkel',
    'configuration_sconfig_text' => 'Bijna klaar! Je moet alleen nog een paar basisinstellingen voor je winkel selecteren en dan is de installatie voltooid. Alles wat je hier invoert, kun je later gewoon weer veranderen!',
    'configuration_examples' => 'Voorbeeldgegevens invullen (alleen voor testshops)',
    'configuration_examples_info' => 'Vult lege velden met voorbeelden. Wat je al hebt ingevuld, blijft staan. Het wachtwoord kies je altijd zelf.',
    'configuration_sconfig_name' => 'Naam van je winkel:',
    'configuration_sconfig_name_info' => 'Voer de naam van je winkel in',
    'configuration_sconfig_mail' => 'E-mail adres van je winkel:',
    'configuration_sconfig_mail_info' => 'Geef je adres voor uitgaande e-mails op',
    'configuration_sconfig_domain' => 'Winkeldomein:',
    'configuration_sconfig_language' => 'Primaire taal:',
    'configuration_sconfig_currency' => 'Standaardvaluta:',
    'configuration_sconfig_currency_info' => 'Deze valuta wordt standaard gebruikt wanneer de prijzen van artikelen worden ingevoerd',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'Dollar (VS)',
    'configuration_admin_currency_gbp' => 'Britse pond (VK)',
    'configuration_admin_username' => 'Aanmeldingsnaam van beheerder:',
    'configuration_admin_mail' => 'E-mail van beheerder:',
    'configuration_admin_name' => 'Naam van beheerder:',

    'configuration_admin_language_de' => 'Deutsch',
    'configuration_admin_language_en' => 'English',
    'configuration_admin_password' => 'Beheerderswachtwoord:',
    'configuration_admin_password_length' => 'Het wachtwoord moet minstens %s tekens lang zijn.',

    'finish_header' => 'Installatie afgesloten',
    'finish_info' => 'nuevo5 is geïnstalleerd!',
    'finish_info_heading' => 'Jippie!',
    'finish_first_steps' => '"Eerste stappen" - gids',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps',
    'finish_frontend' => 'Naar Shop-frontend',
    'finish_admin' => 'Nieuwe backend openen',
    'finish_backend' => 'Klassieke backend openen',
    'finish_demo_data' => 'Om iets uit te proberen zijn er voorbeeldgegevens: artikelen, categorieën en een winkelwereld. Als je ze nodig hebt, maak je ze aan in de <a href="%s" target="_blank">nieuwe backend onder “Setup”</a>; daar verwijder je ze ook weer.',
    'finish_message' => '
<p>
    <strong>Hartelijk welkom bij nuevo5,</strong>
</p>
<p>
    Fijn dat je je bij onze community hebt aangesloten. Je hebt nuevo5 geïnstalleerd.
<p>Je winkel is nu gebruiksklaar. Als je nuevo5 nog niet eerder hebt gebruikt, raden we je aan de gids <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps" target="_blank">"Eerste stappen in nuevo5"</a> eens door te lezen. Wanneer je je voor het eerst bij de Shop-backend aanmeldt, leidt onze "First Run Wizard" je verder door de basisinrichting.</p>
<p>Veel plezier met je nieuwe online winkel!</p>',

    'error_required_fields' => 'Vul alle velden in.',
    'error_title' => 'De installatie is gestopt',
    'error_hint' => 'Los de oorzaak op en start de installatie daarna opnieuw.',
    'error_details' => 'Technische details',
    'leave_warning' => 'De installatie is nog bezig.',
];
