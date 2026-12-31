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
 * New shops protect their forms with a field that is not visible (honeypot) instead of a picture with characters, which
 * blind customers cannot solve. Existing shops, also those coming from Shopware 5, keep their settings. Repeating the
 * migration changes nothing.
 */
class Migrations_Migration3346 extends AbstractMigration
{
    /**
     * Delivered value by setting: reviews, blog comments, recommendations and forms; registration; newsletter; forgotten
     * password; notification when an article is available
     */
    public const SETTINGS = [
        'captchaMethod' => 'default',
        'registerCaptcha' => 'nocaptcha',
        'newsletterCaptcha' => 'nocaptcha',
        'passwordResetCaptcha' => 'nocaptcha',
        'notificationCaptchaConfig' => 'nocaptcha',
    ];

    public function up($modus)
    {
        if ($modus !== self::MODUS_INSTALL) {
            return;
        }
        foreach (self::SETTINGS as $name => $delivered) {
            $this->addSql(sprintf(
                'UPDATE `s_core_config_elements` SET `value` = %s WHERE `name` = %s AND `value` = %s',
                $this->connection->quote(serialize('honeypot')),
                $this->connection->quote($name),
                $this->connection->quote(serialize($delivered))
            ));
        }
    }
}
