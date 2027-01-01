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
    'menuitem_requirements' => 'System requirements',
    'menuitem_database-configuration' => 'Database',
    'menuitem_database-import' => 'Installation',
    'menuitem_configuration' => 'Basic settings',
    'menuitem_finish' => 'Done',
    'menuitem_license' => 'License',

    'license_incorrect' => 'The license key entered does not appear to be valid',
    'license_does_not_match' => 'The license key entered does not match a commercial version',
    'license_domain_error' => 'The license key entered is not valid for the domain: ',

    'version_text' => '<strong>Version:</strong>',
    'back' => 'Back',
    'forward' => 'Next',
    'start' => 'Start',
    'start_installation' => 'Start installation',

    'select_language_de' => 'Deutsch',
    'select_language_en' => 'English',
    'select_language_nl' => 'Nederlands',
    'select_language_it' => 'Italiano',
    'select_language_fr' => 'Français',
    'select_language_es' => 'Español',
    'select_language_pt' => 'Português',
    'select_language_pl' => 'Polski',

    'language-selection_select_language' => 'Language of the installer',
    'language-selection_header' => 'Install nuevo5',
    'language-selection_info_message' => 'This language only applies to the installer. You choose the language of your shop later.',
    'language-selection_welcome_message' => '
<p>
    This installer sets up your shop in a few steps. Have the access data of your database ready.
</p>
<p>
    The community answers questions in the <a href="https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a" target="_blank">discussions on GitHub</a>.
</p>
',
    'requirements_header' => 'System requirements',
    'requirements_header_files' => 'Files and directories',
    'requirements_header_system' => 'System',
    'requirements_files_info' => 'These files and directories must exist and be writable.',
    'requirements_tablefiles_colcheck' => 'File/directory',
    'requirements_tablefiles_colstatus' => 'Status',
    'requirements_error' => '<h3 class="alert-heading">Something is missing</h3>Your server does not meet all requirements. Fix the marked items and reload the page.',
    'requirements_success' => '<h3 class="alert-heading">Everything is ready</h3>Your server meets all requirements.',
    'requirements_warning' => '<h3 class="alert-heading">Almost ready</h3>You can go on. Some values are below the recommendation, they are marked below. Adjust them before the shop goes live.',
    'requirements_php_info' => 'nuevo5 needs this on your server.',
    'requirements_php_max_compatible_version' => 'This version of nuevo5 is tested up to PHP %s. Errors can occur with a newer PHP version.',
    'requirements_system_colcheck' => 'Requirement',
    'requirements_system_colrequired' => 'Required',
    'requirements_system_colfound' => 'Your system',
    'requirements_system_colstatus' => 'Status',
    'requirements_show_all' => '(show all)',
    'requirements_hide_all' => '(hide all)',

    'license_agreement_header' => 'License',
    'license_agreement_info' => 'nuevo5 is free software under the GNU Affero General Public License, version 3 (AGPL-3.0-only), with an additional permission for plugins under section 7. The full text, including the disclaimer of warranty and liability, is shown below and in the file license.txt. Notices for embedded libraries are in THIRD-PARTY-NOTICES.md. You do not need to accept the license to install and use nuevo5 (AGPLv3 section 9).',

    'database-configuration_header' => 'Connect the database',
    'database-configuration_field_host' => 'Database server:',
    'database-configuration_advanced_settings' => 'Show advanced settings',
    'database-configuration_field_port' => 'Port:',
    'database-configuration_field_socket' => 'Socket (optional):',
    'database-configuration_field_user' => 'User:',
    'database-configuration_field_password' => 'Password:',
    'database-configuration_field_database' => 'Name of the database:',
    'database-configuration_info' => 'Enter the access data of your database. You get it from your hosting provider or administrator.',
    'database-configuration_version_error' => 'Your database server (%1$s) is too old. nuevo5 needs at least MySQL %2$s or MariaDB %3$s. Update the database server or contact your hosting provider.',
    'database-configuration_error_access' => 'User or password is wrong.',
    'database-configuration_error_rights' => 'The user may not use this database. Check the name of the database and the rights of the user.',
    'database-configuration_error_missing' => 'This database does not exist. Check the name or create it first.',
    'database-configuration_error_connection' => 'The database server does not answer. Check server and port.',
    'database-configuration_error_shop' => 'This database already contains tables of a shop. The installer never replaces a shop. Please use an empty database.',
    'database-configuration-create_new_database' => 'Create new database',

    'database-import_header' => 'Installation',
    'database-import_progress' => 'Progress: ',
    'database-import-hint' => 'The database must be empty. The installer never replaces an existing shop.',
    'database-import_error_empty' => 'The database has been emptied in the meantime. Reload the page to start the installation again.',
    'migration_counter_text_migrations' => 'Setting up the database',
    'migration_counter_text_snippets' => 'Setting up the text snippets',
    'migration_update_success' => 'The database is set up.',

    'configuration_header' => 'Basic settings',
    'configuration_sconfig_text' => 'Almost done: only a few details about your shop are missing. You can change them later in the backend.',
    'configuration_examples' => 'Fill in example details (for test shops only)',
    'configuration_examples_info' => 'Fills empty fields with examples. What you have already entered stays. You always choose the password yourself.',
    'configuration_sconfig_name' => 'Name of the shop:',
    'configuration_sconfig_name_info' => 'This is what your customers see as the name of your shop.',
    'configuration_sconfig_mail' => 'Email address of the shop:',
    'configuration_sconfig_mail_info' => 'The shop sends its emails from this address.',
    'configuration_sconfig_domain' => 'Shop domain:',
    'configuration_sconfig_language' => 'Main language:',
    'configuration_sconfig_currency' => 'Default currency:',
    'configuration_sconfig_currency_info' => 'You maintain your prices in this currency.',
    'configuration_admin_currency_eur' => 'Euro',
    'configuration_admin_currency_usd' => 'US dollar',
    'configuration_admin_currency_gbp' => 'Pound sterling',
    'configuration_admin_username' => 'Username of the administrator:',
    'configuration_admin_mail' => 'Email address of the administrator:',
    'configuration_admin_name' => 'Name of the administrator:',

    'configuration_admin_language_de' => 'German',
    'configuration_admin_language_en' => 'English',
    'configuration_admin_password' => 'Password of the administrator:',
    'configuration_admin_password_length' => 'The password needs at least %s characters.',

    'finish_header' => 'Installation complete',
    'finish_info' => 'nuevo5 is installed.',
    'finish_info_heading' => 'Done!',
    'finish_first_steps' => 'First steps',
    'finish_first_steps_url' => 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps',
    'finish_frontend' => 'Open the shop',
    'finish_admin' => 'Open the new backend',
    'finish_backend' => 'Open the classic backend',
    'finish_demo_data' => 'There are sample data to try things out: articles, categories and a shopping world. If you want them, create them in the <a href="%s" target="_blank">new backend under “Setup”</a>; you can remove them there as well.',
    'finish_message' => '
<p>
    Log in to the backend to continue setting up your shop. New to nuevo5? Then start with the <a href="https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md#first-steps" target="_blank">first steps</a>.
</p>
<p>Good luck with your shop!</p>',

    'error_required_fields' => 'Please fill in all fields.',
    'error_title' => 'The installation has stopped',
    'error_hint' => 'Fix the cause and then start the installation again.',
    'error_details' => 'Technical details',
    'leave_warning' => 'The installation is still running.',
];
