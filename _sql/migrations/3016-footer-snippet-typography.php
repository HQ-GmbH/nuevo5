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
 * Typography of the footer snippets (namespace frontend/index/menu_footer).
 *
 * The opening hours in the service hotline were written "Mo-Fr, 09:00 - 17:00 Uhr" since Shopware 5. German
 * spelling abbreviates the weekdays with a full stop and uses an en dash for ranges: "Mo.–Fr. 09:00–17:00 Uhr".
 * The same applies to the English text and to compound words ("Service-Hotline", "Shop-Service",
 * "E-Mail-Adresse"). This migration updates existing shops, but only snippets that still contain the delivered
 * text and were not changed by the shop owner (dirty = 0).
 */
class Migrations_Migration3016 extends AbstractMigration
{
    public const SNIPPET_NAMESPACE = 'frontend/index/menu_footer';

    /**
     * Locale, name, delivered value, new value (new value identical to snippets/frontend/index/menu_footer.ini).
     */
    public const SNIPPETS = [
        [
            'de_DE',
            'sFooterServiceHotline',
            'Telefonische Unterst&uuml;tzung und Beratung unter:<br /><br /><a href="tel:+49180000000" class="footer--phone-link">0180 - 000000</a><br/>Mo-Fr, 09:00 - 17:00 Uhr',
            'Telefonische Unterst&uuml;tzung und Beratung unter:<br /><br /><a href="tel:+49180000000" class="footer--phone-link">0180 - 000000</a><br/>Mo.&ndash;Fr. 09:00&ndash;17:00 Uhr',
        ],
        [
            'en_GB',
            'sFooterServiceHotline',
            'Telephone support and counselling under:<br /><br /><a href="tel:+49180000000" class="footer--phone-link">0180 - 000000</a><br/>Mon-Fri, 9 am - 5 pm',
            'Telephone support and counselling under:<br /><br /><a href="tel:+49180000000" class="footer--phone-link">0180 - 000000</a><br/>Mon&ndash;Fri, 9 am&ndash;5 pm',
        ],
        ['de_DE', 'sFooterServiceHotlineHead', 'Service Hotline', 'Service-Hotline'],
        ['de_DE', 'sFooterShopNavi1', 'Shop Service', 'Shop-Service'],
        ['de_DE', 'IndexFooterNewsletterValue', 'Ihre E-Mail Adresse', 'Ihre E-Mail-Adresse'],
    ];

    public function up($modus)
    {
        foreach (self::SNIPPETS as [$locale, $name, $delivered, $new]) {
            $this->addSql(sprintf(
                'UPDATE s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID SET s.`value` = %s, s.updated = NOW()'
                . ' WHERE s.`namespace` = %s AND s.`name` = %s AND l.locale = %s AND s.`value` = %s AND (s.dirty = 0 OR s.dirty IS NULL)',
                $this->connection->quote($new),
                $this->connection->quote(self::SNIPPET_NAMESPACE),
                $this->connection->quote($name),
                $this->connection->quote($locale),
                $this->connection->quote($delivered)
            ));
        }
    }
}
