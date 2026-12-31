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

declare(strict_types=1);

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Basic setting "nuevo5PartnerPermanent" in the form "Frontend33" (sign-in and registration): new customers who came with
 * the link of a partner belong to that partner for good. Off for all shops, because it can raise commissions. Repeating
 * the migration changes nothing.
 */
class Migrations_Migration3355 extends AbstractMigration
{
    public const SETTING = 'nuevo5PartnerPermanent';

    public const LABEL_DE = 'Geworbene Kunden dauerhaft dem Partner zuordnen';

    public const DESCRIPTION_DE = 'Registriert sich jemand nach dem Klick auf einen Partnerlink, zählen auch seine späteren Bestellungen für diesen Partner, ohne neuen Klick und ohne zeitliche Grenze. Achtung: Du zahlst dadurch mehr Provision. Bestellt der Kunde über den Link eines anderen Partners, zählt diese Bestellung für den anderen. Die Einstellung gilt nur für Kunden, die sich nach dem Einschalten registrieren. Schaltest du sie wieder aus, bleiben bereits zugeordnete Kunden zugeordnet. Partner, deren Code nur aus Ziffern besteht, bekommen ihre Kunden wie bisher auch ohne diese Einstellung dauerhaft.';

    public const LABEL_EN = 'Assign referred customers to the partner permanently';

    public const DESCRIPTION_EN = 'If somebody registers after opening the link of a partner, their later orders count for this partner as well, without another click and without a time limit. Note: you pay more commission this way. If the customer orders with the link of another partner, that order counts for the other one. The setting applies only to customers who register after you switch it on. If you switch it off again, customers already assigned stay assigned. Partners whose code consists of digits only get their customers permanently even without this setting, as before.';

    public function up($modus)
    {
        $setting = $this->connection->quote(self::SETTING);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, 'b:0;', %2$s, %3$s, 'boolean', 0, 0, 1, NULL
FROM `s_core_config_forms` f
WHERE f.`name` = 'Frontend33'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
LIMIT 1
SQL,
            $setting,
            $this->connection->quote(self::LABEL_DE),
            $this->connection->quote(self::DESCRIPTION_DE)
        ));
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, l.`id`, %2$s, %3$s FROM `s_core_config_elements` e, `s_core_locales` l
WHERE e.`name` = %1$s AND l.`locale` = 'en_GB'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = l.`id`)
SQL,
            $setting,
            $this->connection->quote(self::LABEL_EN),
            $this->connection->quote(self::DESCRIPTION_EN)
        ));
    }
}
