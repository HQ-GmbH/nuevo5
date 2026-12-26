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
 * Basic setting "nuevo5PageHeadline" in the form "Frontend100" (SEO): pages without a heading of their own get their name
 * as an H1 that is not visible. On for new shops. Off for existing shops, because a theme or a shopping world may already
 * bring its own H1. Repeating the migration changes nothing.
 */
class Migrations_Migration3340 extends AbstractMigration
{
    public const SETTING = 'nuevo5PageHeadline';

    public const LABEL_DE = 'Name der Seite als Überschrift (H1), wenn eine fehlt';

    public const DESCRIPTION_DE = 'Für Startseite, Landingpages, Blog-Übersichten und Kategorien ohne eigene Überschrift. Sichtbar ändert sich nichts, nur Suchmaschinen und Vorlesegeräte erhalten die Überschrift. Ausgeschaltet lassen, wenn deine Einkaufswelten oder dein Theme schon eine H1 enthalten.';

    public const LABEL_EN = 'Name of the page as heading (H1) if there is none';

    public const DESCRIPTION_EN = 'For the home page, landing pages, blog overviews and categories without a headline of their own. Nothing changes visibly, only search engines and screen readers get the heading. Leave it off if your shopping worlds or your theme already contain an H1.';

    public function up($modus)
    {
        $setting = $this->connection->quote(self::SETTING);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, %2$s, %3$s, %4$s, 'boolean', 0, 0, 1, NULL
FROM `s_core_config_forms` f
WHERE f.`name` = 'Frontend100'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
LIMIT 1
SQL,
            $setting,
            $this->connection->quote(serialize($modus === self::MODUS_INSTALL)),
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
