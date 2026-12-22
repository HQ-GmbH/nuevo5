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
 * Mail log and availability notifications in the new backend (docs/backend/mail-log.md, docs/backend/stock-notifications.md):
 *
 * - Indexes for the list of the mail log (newest first) and for looking up an address when a mail is logged.
 * - s_articles_notification.sent_at: when the customer got the mail. Mails sent before the update count as sent today.
 * - Setting "nuevo5NotificationRetentionDays": how long registrations are kept after the mail was sent. New shops
 *   delete them after 30 days, existing shops keep them until the operator decides (0).
 * - New shops clean up the mail log: its cron job is switched on. The log itself stays switched off.
 */
class Migrations_Migration3211 extends AbstractMigration
{
    public const SETTING = 'nuevo5NotificationRetentionDays';

    public function up($modus)
    {
        $install = $modus === self::MODUS_INSTALL;
        $this->addSql('ALTER TABLE `s_mail_log` ADD INDEX `nuevo5_mail_log_sent_at` (`sent_at`)');
        $this->addSql('ALTER TABLE `s_mail_log_contact` ADD INDEX `nuevo5_mail_log_contact_address` (`mail_address`)');
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_notification`
    ADD COLUMN `sent_at` DATETIME NULL DEFAULT NULL,
    ADD INDEX `nuevo5_notification_article` (`ordernumber`),
    ADD INDEX `nuevo5_notification_send` (`send`)
SQL);
        $this->addSql('UPDATE `s_articles_notification` SET `sent_at` = NOW() WHERE `send` = 1');
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT 0, %1$s, %2$s, 'Keep availability notifications (days)', 'Registrations are deleted so many days after the mail was sent. 0 = never.', 'number', 0, 0, 0, NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
SQL,
            $this->connection->quote(self::SETTING),
            $this->connection->quote(serialize($install ? 30 : 0))
        ));
        if ($install) {
            $this->addSql("UPDATE `s_crontab` SET `active` = 1 WHERE `action` = 'MailLogCleanup'");
        }
    }
}
