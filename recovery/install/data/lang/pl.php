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
    'menuitem_requirements' => 'Wymagania systemowe',
    'menuitem_database-configuration' => 'Konfiguracja bazy danych',
    'menuitem_database-import' => 'Instalacja',
    'menuitem_configuration' => 'Konfiguracja',
    'menuitem_finish' => 'Koniec',
    'menuitem_license' => 'Licencja',

    'license_incorrect' => 'The licence key entered does not appear to be valid',
    'license_does_not_match' => 'The licence key entered does not match a commercial version',
    'license_domain_error' => 'The licence key entered is not valid for the domain: ',

    'version_text' => '<strong>Wersja:</strong>',
    'back' => 'Wstecz',
    'forward' => 'Dalej',
    'start' => 'Start',
    'start_installation' => 'Rozpocznij instalację',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Język kreatora instalacji',
    'language-selection_header' => 'Twoja instalacja nuevo5',
    'language-selection_info_message' => 'Wybrany tutaj język dotyczy tylko kreatora instalacji. Możesz później określić język swojego sklepu.',
    'language-selection_welcome_message' => <<<'EOT'
<p>
    Cieszymy się, że chcesz dołączyć do naszej fantastycznej, globalnej społeczności nuevo5.
</p>
<p>
    Teraz krok po kroku przeprowadzimy Cię przez proces instalacji. Jeśli masz pytania, zadaj je w <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">dyskusjach nuevo5 na GitHubie</a>.
</p>
<p>
    <strong>Zaczynajmy</strong>
</p>
EOT
    ,
    'requirements_header' => 'Wymagania systemowe',
    'requirements_header_files' => 'Pliki i katalogi',
    'requirements_header_system' => 'System',
    'requirements_files_info' => 'Następujące pliki i katalogi muszą istnieć na serwerze i mieć uprawnienia do zapisu',
    'requirements_tablefiles_colcheck' => 'Plik/katalog',
    'requirements_tablefiles_colstatus' => 'Status',
    'requirements_error' => '<h3 class="alert-heading">Uwaga!</h3>Nie wszystkie wymagania zostały spełnione',
    'requirements_success' => '<h3 class="alert-heading">Gratulacje!</h3>Wszystkie wymagania zostały spełnione',
    'requirements_warning' => '<h3 class="alert-heading">Prawie gotowe</h3>Możesz kontynuować. Niektóre wartości są niższe od zalecanych, zaznaczono je poniżej. Popraw je przed uruchomieniem sklepu.',
    'requirements_php_info' => 'Twój serwer musi spełniać następujące wymagania systemowe, aby móc uruchomić nuevo5',
    'requirements_php_max_compatible_version' => 'Ta wersja nuevo5 obsługuje PHP do wersji %s. Pełna funkcjonalność z nowszymi wersjami PHP nie może być zagwarantowana.',
    'requirements_system_colcheck' => 'Zelażność',
    'requirements_system_colrequired' => 'Wymagane',
    'requirements_system_colfound' => 'Obecnie',
    'requirements_system_colstatus' => 'Status',
    'requirements_show_all' => '(pokaż wszystkie)',
    'requirements_hide_all' => '(ukryj wszystkie)',

    'license_agreement_header' => 'Licencja',
    'license_agreement_info' => 'Ten program jest wolnym oprogramowaniem na licencji GNU Affero General Public License, wersja 3 (AGPL-3.0-only), z dodatkowym zezwoleniem dla wtyczek zgodnie z sekcją 7. Pełny tekst licencji, w tym wyłączenie gwarancji i odpowiedzialności, znajduje się poniżej oraz w pliku license.txt; informacje o dołączonych bibliotekach znajdują się w THIRD-PARTY-NOTICES.md. Do instalacji i korzystania z programu akceptacja licencji nie jest wymagana (AGPLv3 sekcja 9).',

    'database-configuration_header' => 'Konfiguracja bazy danych',
    'database-configuration_field_host' => 'Serwer bazy danych:',
    'database-configuration_advanced_settings' => 'Pokaż opcje zaawansowane',
    'database-configuration_field_port' => 'Port:',
    'database-configuration_field_socket' => 'Socket (opcjonalnie):',
    'database-configuration_field_user' => 'Użytkownik bazy danych:',
    'database-configuration_field_password' => 'Hasło:',
    'database-configuration_field_database' => 'Nazwa bazy danych:',
    'database-configuration_info' => 'Dane dostępu do bazy danych są wymagane w celu zainstalowania nuevo5 w twoim systemie. Jeśli nie masz pewności, co wpisać, skontaktuj się z administratorem / dostawcą usług hostingowych.',
    'database-configuration_version_error' => 'Twój serwer bazy danych (%1$s) jest za stary. nuevo5 wymaga co najmniej MySQL %2$s lub MariaDB %3$s. Zaktualizuj serwer bazy danych lub skontaktuj się z dostawcą usług hostingowych.',
    'database-configuration_error_access' => 'Użytkownik lub hasło jest nieprawidłowe.',
    'database-configuration_error_rights' => 'Użytkownik nie może korzystać z tej bazy danych. Sprawdź nazwę bazy danych i uprawnienia użytkownika.',
    'database-configuration_error_missing' => 'Ta baza danych nie istnieje. Sprawdź nazwę lub najpierw ją utwórz.',
    'database-configuration_error_connection' => 'Serwer bazy danych nie odpowiada. Sprawdź serwer i port.',
    'database-configuration_error_shop' => 'Ta baza danych zawiera już tabele sklepu. Instalator nie zastępuje żadnego sklepu. Użyj pustej bazy danych.',
    'database-configuration-create_new_database' => 'Utwórz nową bazę danych',

    'database-import_header' => 'Instalacja',
    'database-import_progress' => 'Postęp: ',
    'database-import-hint' => 'Baza danych musi być pusta. Instalator nie zastępuje istniejącego sklepu.',
    'database-import_error_empty' => 'Baza danych została w międzyczasie opróżniona. Odśwież stronę, aby rozpocząć instalację od nowa.',
    'migration_counter_text_migrations' => 'Aktualizacja bazy danych',
    'migration_counter_text_snippets' => 'Aktualizowanie modułów tekstowych',
    'migration_update_success' => 'Baza danych pomyślnie zaimportowana!',

    'configuration_header' => 'Podstawowa konfiguracja sklepu',
    'configuration_sconfig_text' => 'Prawie skończone! Teraz wystarczy wprowadzić kilka podstawowych ustawień dla swojego sklepu, a instalacja zostanie zakończona. Wszystko, co tu wpiszesz, może zostać później zmienione.',
    'configuration_examples' => 'Wpisz przykładowe dane (tylko dla sklepów testowych)',
    'configuration_examples_info' => 'Wypełnia puste pola przykładami. To, co już wpisano, pozostaje. Hasło zawsze ustalasz samodzielnie.',
    'configuration_sconfig_name' => 'Nazwa Twojego sklepu:',
    'configuration_sconfig_name_info' => 'Proszę wpisać naswę swojego sklepu',
    'configuration_sconfig_mail' => 'Adres E-mail sklepu:',
    'configuration_sconfig_mail_info' => 'Proszę podać adres email dla wychodzących wiadomości',
    'configuration_sconfig_domain' => 'Domena sklepu:',
    'configuration_sconfig_language' => 'Główny język:',
    'configuration_sconfig_currency' => 'Standardowa waluta:',
    'configuration_sconfig_currency_info' => 'Ta waluta będzie używana jako standardowa przy ustalaniu cen produktów',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'Dolar (US)',
    'configuration_admin_currency_gbp' => 'Szterling (UK)',
    'configuration_admin_username' => 'Login administratora:',
    'configuration_admin_mail' => 'E-mail administratora:',
    'configuration_admin_name' => 'Nazwa administratora:',

    'configuration_admin_language_de' => 'Niemiecki',
    'configuration_admin_language_en' => 'Angielski',
    'configuration_admin_password' => 'Hasło administratora:',
    'configuration_admin_password_length' => 'Hasło musi mieć co najmniej %s znaków.',

    'finish_header' => 'Instalacja zakończona',
    'finish_info' => 'Pomyślnie zainstalowałeś nuevo5!',
    'finish_info_heading' => 'Hurra!',
    'finish_first_steps' => '"Przewodnik "Pierwsze kroki"',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps',
    'finish_frontend' => 'Idź do frontendu sklepu',
    'finish_admin' => 'Otwórz nowy backend',
    'finish_backend' => 'Otwórz klasyczny backend',
    'finish_demo_data' => 'Do wypróbowania sklepu dostępne są dane przykładowe: artykuły, kategorie i świat zakupów. W razie potrzeby utworzysz je w <a href="%s" target="_blank">nowym backendzie w sekcji „Setup”</a>; tam też możesz je usunąć.',
    'finish_message' => '
<p>
    <strong>Witamy w nuevo5,</strong>
</p>
<p>
    Z radością witamy Cię w naszej społeczności. Pomyślnie zainstalowałeś nuevo5.
<p>Twój sklep jest gotowy do użycia. Jeśli jesteś nowym użytkownikiem nuevo5, zalecamy zapoznanie się z przewodnikiem <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps" target="_blank">"Pierwsze kroki w nuevo5"</a>. Kiedy zalogujesz się do sklepu po raz pierwszy, nasz "Kreator pierwszego uruchomienia" poprowadzi cię przez kolejne podstawowe ustawienia.</p>
<p>Ciesz się swoim nowym sklepem internetowym!</p>',

    'error_required_fields' => 'Wypełnij wszystkie pola.',
    'error_title' => 'Instalacja została zatrzymana',
    'error_hint' => 'Usuń przyczynę i uruchom instalację ponownie.',
    'error_details' => 'Szczegóły techniczne',
    'leave_warning' => 'Instalacja jeszcze trwa.',
];
