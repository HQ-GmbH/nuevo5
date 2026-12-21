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
 * WCAG 1.4.3: text in fields with an error of the theme "Responsive" ("input-error-color" on "input-error-bg") reached
 * 3.49:1 with the default colours of migration 3093; the new default darken(@highlight-error, 10%) reaches 5.0:1.
 * Found by the contrast check of the theme manager (Nuevo5\Components\Theme\ContrastCheck).
 *
 * Existing shops: like migration 3093, a stored value is only changed if it is still the delivered value and the
 * setting belongs to a theme other than "nuevo5" (white field background there, 6.57:1). Values changed by the shop
 * owner are kept. The theme cache has to be compiled again afterwards (the updater clears the cache).
 */
class Migrations_Migration3194 extends AbstractMigration
{
    public const DELIVERED = '@highlight-error';
    public const NEW_VALUE = 'darken(@highlight-error, 10%)';

    public function up($modus)
    {
        $name = $this->connection->quote('input-error-color');
        $delivered = $this->connection->quote(serialize(self::DELIVERED));
        $new = $this->connection->quote(serialize(self::NEW_VALUE));
        $theme = $this->connection->quote('Nuevo5');

        $this->addSql(
            'UPDATE s_core_templates_config_values v'
            . ' JOIN s_core_templates_config_elements e ON e.id = v.element_id'
            . ' JOIN s_core_templates t ON t.id = e.template_id'
            . " SET v.`value` = $new"
            . " WHERE e.`name` = $name AND v.`value` = $delivered AND e.default_value IN ($delivered, $new)"
            . " AND t.template <> $theme"
        );

        $this->addSql(
            'UPDATE s_core_templates_config_elements e'
            . ' JOIN s_core_templates t ON t.id = e.template_id'
            . " SET e.default_value = $new"
            . " WHERE e.`name` = $name AND e.default_value = $delivered AND t.template <> $theme"
        );
    }
}
