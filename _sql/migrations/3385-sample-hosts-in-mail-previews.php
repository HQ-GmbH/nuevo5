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
 * The sample data of the mail templates (s_core_config_mails.context) names sample hosts of the project on
 * example.com. It is only used for the preview and the test mail in the backend, so it is replaced in new
 * installations only; existing shops keep their data.
 *
 * The context is a serialized PHP array. Each new host has the same length as the old one, so the string lengths
 * in it stay correct.
 */
class Migrations_Migration3385 extends AbstractMigration
{
    public const HOSTS = [
        'shopware.example' => 'shop.example.com',
        'shopware.dev.localhost' => 'nuevo5.dev.example.com',
        'shopware.localhost' => 'nuevo5.example.com',
    ];

    public function up($modus)
    {
        if ($modus !== self::MODUS_INSTALL) {
            return;
        }

        foreach (self::HOSTS as $old => $new) {
            $this->addSql(sprintf(
                "UPDATE `s_core_config_mails` SET `context` = REPLACE(`context`, '%s', '%s') WHERE `context` LIKE '%%%s%%'",
                $old,
                $new,
                $old
            ));
        }
    }
}
