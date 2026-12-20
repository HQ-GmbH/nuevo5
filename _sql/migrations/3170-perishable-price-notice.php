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
 * Exception of § 11 Abs. 4 Nr. 2 PAngV for perishable goods and goods with a short shelf life (docs/ROADMAP.md R7):
 * free text field "nuevo5_perishable_notice" of the article (variant). If it is filled, the price was reduced because
 * the goods are about to spoil or reach the end of their shelf life; the shop shows this notice instead of the lowest
 * price of the last 30 days. The notice is shown to consumers and is therefore translatable.
 */
class Migrations_Migration3170 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_attributes` ADD COLUMN `nuevo5_perishable_notice` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_attributes', 'nuevo5_perishable_notice', 'string', 105, 1, 1, 0, 'Nur ausfüllen, wenn der Preis wegen drohenden Verderbs oder drohenden Ablaufs der Haltbarkeit gesenkt ist (§ 11 Abs. 4 Nr. 2 PAngV). Der Text erscheint statt des niedrigsten Preises der letzten 30 Tage beim Preis, z. B. „Reduziert wegen kurzer Haltbarkeit“. Nach Ende der Aktion leeren.', '', 'Preisermäßigung wegen Verderb oder Haltbarkeit: Hinweis', NULL)
SQL);
    }
}
