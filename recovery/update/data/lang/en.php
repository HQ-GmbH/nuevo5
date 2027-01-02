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
    'title' => 'nuevo5 updater',
    'meta_text' => '<strong>nuevo5 update:</strong>',

    'tab_start' => 'Start update',
    'tab_check' => 'System requirements',
    'tab_migration' => 'Files and database',
    'tab_cleanup' => 'Cleanup',
    'tab_done' => 'Done',

    'start_update' => 'Start update',
    'start_info' => 'Back up the files and the database first. Only a backup takes you back to the previous version.',
    'configuration' => 'Configuration',

    'back' => 'Back',
    'forward' => 'Forward',
    'start' => 'Start',

    'select_language' => 'Select language',
    'select_language_choose' => 'Please choose',
    'select_language_de' => 'German',
    'select_language_en' => 'English',

    'access_title' => 'Access code for the update',
    'access_info' => 'To make sure that only you run the update, there is an access code on the server. In the directory of the shop, open the file %s, for example via FTP or in the file manager of your hosting provider, and enter the code here.',
    'access_create' => 'To make sure that only you run the update, an access code is needed. The updater could not create the file for it. In the directory of the shop, create the file %s with the following content, with a code of your own of at least %s characters without spaces. Then reload this page.',
    'access_example' => 'YOUR OWN CODE',
    'access_label' => 'Access code',
    'access_wrong' => 'The access code is not correct. Mind upper and lower case and enter the hyphens as well.',
    'access_submit' => 'Continue with the update',
    'access_console' => 'Without an access code, use the console of the server, in the directory of the shop:',
    'noaccess_title' => 'Access denied',
    'noaccess_info' => 'Add your IP address "<strong>%s</strong>" to the file <strong>%s</strong>.',

    'step2_header_files' => 'File & directory permissions',
    'step2_files_info' => 'These files and directories must exist and be writable:',
    'step2_files_delete_info' => 'These directories must be <strong>deleted</strong>:',
    'step2_error' => 'Some requirements are not met.',
    'step2_database_error' => 'Your database server (%1$s) is too old. nuevo5 requires at least MySQL %2$s or MariaDB %3$s. Please update the database server or contact your hosting provider. The database has not been changed.',
    'step2_downgrade_error' => 'The database of this shop belongs to a newer version of nuevo5 than this package (step %1$s, the package ends at %2$s). A way back to an older version is only possible with your backup: restore the files and the database completely.',
    'step2_php_info' => 'Your server must meet the following requirements in order to run nuevo5',
    'step2_system_colcheck' => 'Check',
    'step2_system_colrequired' => 'Required',
    'step2_system_colfound' => 'Found',
    'step2_system_colstatus' => 'Status',

    'migration_progress_text' => 'Click "Start" to begin the update of the database. Do not close this page before it is finished.',
    'migration_header' => 'Update files and database',
    'migration_counter_text_migrations' => 'Updating the database',
    'migration_counter_text_snippets' => 'Updating the snippets',
    'migration_counter_text_unpack' => 'Replacing the files',
    'migration_update_success' => 'Files and database are up to date',
    'step_open' => 'The update is not finished yet. %s Click “Start” and the updater continues there. If this message appears again afterwards, finish the update on the console of the server, in the directory of the shop: <code>php recovery/update/index.php</code>',
    'step_open_files' => 'Not all files have been replaced yet.',
    'step_open_migrations' => 'The database is not completely up to date yet.',
    'step_open_snippets' => 'The update of the snippets has not been confirmed yet.',
    'scripts_missing' => 'The scripts of the updater were not loaded, and it cannot go on here without them. Switch on JavaScript, switch off ad blockers for this page and reload it. Without JavaScript, use the console of the server, in the directory of the shop: <code>php recovery/update/index.php</code>',

    'cleanup_header' => 'File cleanup',
    'cleanup_disclaimer' => 'These files and directories belong to the previous version or are caches. They are no longer needed after the update. Click "Forward" to delete them and finish the update.<br /><strong>This can take some time if there are many files.</strong>',
    'cleanup_list' => 'Show the list (%d entries)',
    'cleanup_error' => 'These files could not be deleted. Delete them by hand or give the web server the necessary permissions. Click "Forward" to continue the update.',

    'done_title' => 'Update finished',
    'done_info' => 'The update is finished.',
    'done_closed' => 'Your shop is still closed. Click "Open the backend" or "Open the shop" to open it again.',
    'done_delete' => 'Your shop is still in maintenance mode.<br/>Now delete the directory <strong>update-assets</strong> in the directory of the shop, for example via FTP. After that the shop is open again.',
    'done_frontend' => 'Open the shop',
    'done_backend' => 'Open the backend',
    'done_template_changed' => '<b>Theme changed</b><br/>At least one shop still used an old Emotion template for its pages or documents. nuevo5 does not support these templates. These shops now use a theme that comes with nuevo5. Check the selection in the theme manager.',
    'deleted_files' => '&nbsp;deleted files',
    'cache_clear_error' => 'The cache could not be cleared completely. Clear it by hand after the update.',

    'error_title' => 'The update has stopped',
    'error_hint' => 'Fix the cause and then open the updater again. It continues the update.',
    'error_details' => 'Technical details',
    'leave_warning' => 'The update is still running.',
];
