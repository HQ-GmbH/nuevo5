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
 * Message when a premium could not be added to the basket.
 *
 * Shopware_Controllers_Frontend_Checkout::addPremiumAction() showed "Please select a variant" whenever no premium
 * number arrived, even for premiums without variants. It now shows the snippet CheckoutPremiumNotAdded
 * (namespace frontend, snippets/frontend.ini) unless a premium with variant selection is offered. This migration
 * adds the snippet in German and English for existing shops. Existing snippets with the same name are kept
 * (INSERT IGNORE).
 */
class Migrations_Migration3015 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'frontend';

    public const SNIPPET_NAME = 'CheckoutPremiumNotAdded';

    /**
     * locale => value, identical to snippets/frontend.ini
     */
    public const VALUES = [
        'de_DE' => 'Die Prämie konnte nicht in den Warenkorb gelegt werden. Bitte wählen Sie die Prämie erneut aus.',
        'en_GB' => 'The premium could not be added to the shopping cart. Please select it again.',
    ];

    public function up($modus)
    {
        foreach (self::VALUES as $locale => $value) {
            $this->addSql(sprintf(
                'INSERT IGNORE INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)'
                . ' SELECT %s, 1, id, %s, %s, NOW(), NOW(), 0 FROM s_core_locales WHERE locale = %s',
                $this->connection->quote(self::SNIPPET_NAMESPACE),
                $this->connection->quote(self::SNIPPET_NAME),
                $this->connection->quote($value),
                $this->connection->quote($locale)
            ));
        }
    }
}
