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
 * Store of shopware AG disabled (stage E0 of the store concept): the backend no longer offers store, account and
 * license functions that cannot work.
 *
 * - Snippets for the notice "nuevo5 store coming soon" in the plugin manager, the demo data hint of the first run
 *   wizard and the skipped license check of the updater are added (INSERT IGNORE: existing snippets stay).
 * - The loading text of the plugin manager no longer names the store of shopware AG (only the delivered value,
 *   snippets edited by the shop operator stay).
 * - Menu entries "Premium Plugins" and "Import/Export" (both store teasers of the plugin manager) are hidden
 *   (active = 0), only with their delivered values. A menu entry of an installed import/export plugin is not touched.
 * - The settings form "Shopware-Lizenz" (CoreLicense) is removed, only with its delivered values and only while no
 *   setting belongs to it. Licenses in s_core_licenses stay.
 * - The update wizard Shopware 4 to 5 starts when the setting "updateWizardStarted" is missing (installations
 *   upgraded from Shopware 4). The setting is added, so the wizard never starts; its files stay until the ExtJS
 *   backend is removed.
 */
class Migrations_Migration3009 extends AbstractMigration
{
    /**
     * namespace, name, German, English
     */
    public const NEW_SNIPPETS = [
        ['backend/plugin_manager/translation', 'nuevo5_store/coming_soon_title', 'nuevo5-Store folgt bald', 'nuevo5 store coming soon'],
        ['backend/plugin_manager/translation', 'nuevo5_store/coming_soon_text', 'Bis dahin installierst Du Plugins als ZIP-Datei über „Plugin hochladen“.', 'Until then, install plugins as a ZIP file via “Upload plugin”.'],
        ['backend/first_run_wizard/main', 'demo_data/nuevo5/command_text', 'Demodaten installierst Du auf der Kommandozeile im Verzeichnis des Shops mit <code>bin/console nuevo5:demodata:install</code>. Mit <code>bin/console nuevo5:demodata:install --remove</code> entfernst Du sie wieder.', 'Install the demo data on the command line in the directory of the shop with <code>bin/console nuevo5:demodata:install</code>. <code>bin/console nuevo5:demodata:install --remove</code> removes them again.'],
        ['backend/swag_update/main', 'controller/check_license_skipped', 'Lizenzprüfung übersprungen: Der Store ist abgeschaltet.', 'License check skipped: the store is disabled.'],
    ];

    /**
     * namespace, name, locale, delivered value, new value
     */
    public const CHANGED_SNIPPETS = [
        ['backend/plugin_manager/translation', 'checking_sbp', 'en_GB', 'Checking Shopware store...', 'Loading plugin manager...'],
        ['backend/plugin_manager/translation', 'checking_sbp', 'de_DE', 'Prüfe Shopware Store...', 'Plugin Manager wird geladen ...'],
    ];

    /**
     * Menu entries hidden: name, controller, action (delivered values)
     */
    public const HIDDEN_MENU_ENTRIES = [
        ['Premium Plugins', 'PluginManager', 'PremiumPlugins'],
        ['Import/Export', 'PluginManager', 'ImportExport'],
    ];

    public function up($modus)
    {
        foreach (self::NEW_SNIPPETS as [$namespace, $name, $german, $english]) {
            foreach (['de_DE' => $german, 'en_GB' => $english] as $locale => $value) {
                $this->addSql(sprintf(
                    'INSERT IGNORE INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)'
                    . ' SELECT %s, 1, id, %s, %s, NOW(), NOW(), 0 FROM s_core_locales WHERE locale = %s',
                    $this->connection->quote($namespace),
                    $this->connection->quote($name),
                    $this->connection->quote($value),
                    $this->connection->quote($locale)
                ));
            }
        }

        foreach (self::CHANGED_SNIPPETS as [$namespace, $name, $locale, $old, $new]) {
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

        foreach (self::HIDDEN_MENU_ENTRIES as [$name, $controller, $action]) {
            $this->addSql(sprintf(
                'UPDATE s_core_menu SET active = 0 WHERE `name` = %s AND controller = %s AND `action` = %s',
                $this->connection->quote($name),
                $this->connection->quote($controller),
                $this->connection->quote($action)
            ));
        }

        $sql = <<<'SQL'
SET @coreLicenseFormId = (
    SELECT f.id FROM s_core_config_forms f
    WHERE f.`name` = 'CoreLicense' AND f.label = 'Shopware-Lizenz' AND f.plugin_id IS NULL
      AND NOT EXISTS (SELECT 1 FROM s_core_config_elements e WHERE e.form_id = f.id)
    LIMIT 1
);
DELETE FROM s_core_config_form_translations WHERE form_id = @coreLicenseFormId;
DELETE FROM s_core_config_forms WHERE id = @coreLicenseFormId;

INSERT IGNORE INTO s_core_config_elements (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`)
VALUES (0, 'updateWizardStarted', 'b:1;', '', '', 'checkbox', 0, 0, 1);
SQL;
        $this->addSql($sql);
    }
}
