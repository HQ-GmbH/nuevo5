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
 * Shopping worlds, preview: daily cron job "Nuevo5EmotionPreviewCleanup" that deletes copies nobody closed
 * (Nuevo5\AdminApi\Emotion\EmotionPreviewCleanupSubscriber).
 */
class Migrations_Migration3231 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT 'Shopping worlds: delete old previews', 'Nuevo5EmotionPreviewCleanup', NULL, '', NOW(), NULL, 86400, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = 'Nuevo5EmotionPreviewCleanup')
SQL);
    }
}
