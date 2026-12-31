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
 * Basic setting "nuevo5DocumentLogoText" in the form "Document": what a screen reader reads for the logo of the PDF
 * documents (docs/backend/document-settings.md). Empty in all shops, new and existing: then it is the name of the shop.
 * Documents look the same, and those that exist are files and stay. Repeating the migration changes nothing.
 */
class Migrations_Migration3360 extends AbstractMigration
{
    public const SETTING = 'nuevo5DocumentLogoText';

    /**
     * [label (de), description (de), label (en), description (en)]
     */
    public const TEXTS = [
        'Text für das Logo',
        'Lesen Screenreader anstelle des Logos auf PDF-Belegen vor. Leer: Name des Shops. Hat das Logo einen eigenen Alternativtext, gilt dieser.',
        'Text for the logo',
        'Read by screen readers in place of the logo on PDF documents. Empty: the name of the shop. If the logo has an alternative text of its own, that one applies.',
    ];

    public function up($modus)
    {
        $setting = $this->connection->quote(self::SETTING);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, 's:0:"";', %2$s, %3$s, 'text', 0, 0, 1, NULL
FROM `s_core_config_forms` f
WHERE f.`name` = 'Document'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
LIMIT 1
SQL,
            $setting,
            $this->connection->quote(self::TEXTS[0]),
            $this->connection->quote(self::TEXTS[1])
        ));
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, l.`id`, %2$s, %3$s FROM `s_core_config_elements` e, `s_core_locales` l
WHERE e.`name` = %1$s AND l.`locale` = 'en_GB'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = l.`id`)
SQL,
            $setting,
            $this->connection->quote(self::TEXTS[2]),
            $this->connection->quote(self::TEXTS[3])
        ));
    }
}
