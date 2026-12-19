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
 * Roadmap R5 (WCAG 1.4.3 and 1.4.11): new default colours of the theme "Responsive" (themes/Frontend/Responsive/
 * Theme.php), so that text, prices, delivery status, badges, buttons and field borders reach the required
 * contrast.
 *
 * Existing shops: a stored theme setting (s_core_templates_config_values) is only changed if it still has the
 * delivered value of Shopware 5 and belongs to a theme whose default for this setting is the Responsive default,
 * i.e. "Responsive" itself and themes that inherit the colour without an own default. Values changed by the shop
 * owner and themes with own defaults (e.g. "nuevo5") are kept. The defaults of the settings
 * (s_core_templates_config_elements) follow on the next theme synchronisation and are set here as well.
 * The theme cache has to be compiled again afterwards (the updater clears the cache).
 */
class Migrations_Migration3093 extends AbstractMigration
{
    /**
     * Setting => [delivered values of Shopware 5 (spellings), new value]; new values identical to Theme.php.
     */
    public const COLORS = [
        'brand-primary' => [['#D9400B', '#d9400b'], '#B93709'],
        'brand-primary-light' => [['saturate(lighten(@brand-primary,12%), 5%)'], 'saturate(lighten(@brand-primary, 5%), 5%)'],
        'brand-secondary' => [['#5F7285', '#5f7285'], '#526477'],
        'highlight-success' => [['#2ECC71', '#2ecc71'], '#1A7F43'],
        'highlight-error' => [['#E74C3C', '#e74c3c'], '#C0392B'],
        'highlight-notice' => [['#F1C40F', '#f1c40f'], '#8C6A00'],
        'highlight-info' => [['#4AA3DF', '#4aa3df'], '#1D6FA5'],
        'input-placeholder-color' => [['lighten(@text-color, 15%)'], '@text-color'],
        'input-border' => [['@border-color'], '#7E8799'],
    ];

    public function up($modus)
    {
        foreach (self::COLORS as $name => [$delivered, $new]) {
            // Values are stored serialized (Doctrine type "array").
            $deliveredSerialized = array_map(static function (string $value): string {
                return serialize($value);
            }, $delivered);
            $defaults = array_merge($deliveredSerialized, [serialize($new)]);

            $this->addSql(sprintf(
                'UPDATE s_core_templates_config_values v'
                . ' JOIN s_core_templates_config_elements e ON e.id = v.element_id'
                . ' SET v.`value` = %s'
                . ' WHERE e.`name` = %s AND v.`value` IN (%s) AND e.default_value IN (%s)',
                $this->connection->quote(serialize($new)),
                $this->connection->quote($name),
                $this->quoteList($deliveredSerialized),
                $this->quoteList($defaults)
            ));

            $this->addSql(sprintf(
                'UPDATE s_core_templates_config_elements e SET e.default_value = %s'
                . ' WHERE e.`name` = %s AND e.default_value IN (%s)',
                $this->connection->quote(serialize($new)),
                $this->connection->quote($name),
                $this->quoteList($deliveredSerialized)
            ));
        }
    }

    /**
     * @param array<string> $values
     */
    private function quoteList(array $values): string
    {
        return implode(', ', array_map(function (string $value): string {
            return (string) $this->connection->quote($value);
        }, $values));
    }
}
