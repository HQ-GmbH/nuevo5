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
 * In new shops the mail "sCANCELEDVOUCHER" says until when the chosen voucher is valid, instead of always "2 months". It
 * says nothing about it if the voucher has no end. The English text is in recovery/install/data/sql/en.sql. Existing
 * shops, also those coming from Shopware 5, keep their text. Repeating the migration changes nothing.
 */
class Migrations_Migration3347 extends AbstractMigration
{
    public const DELIVERED = 'Ihr Gutschein ist 2 Monate gültig und kann mit dem Code';

    public const TEXT = 'Ihr Gutschein {if $sVouchervalidto}ist bis einschließlich {$sVouchervalidto|date_format:"%d.%m.%Y"} gültig und {/if}kann mit dem Code';

    public function up($modus)
    {
        if ($modus !== self::MODUS_INSTALL) {
            return;
        }
        $this->addSql(sprintf(
            'UPDATE `s_core_config_mails` SET `content` = REPLACE(`content`, %1$s, %2$s), `contentHTML` = REPLACE(`contentHTML`, %1$s, %2$s) WHERE `name` = \'sCANCELEDVOUCHER\'',
            $this->connection->quote(self::DELIVERED),
            $this->connection->quote(self::TEXT)
        ));
    }
}
