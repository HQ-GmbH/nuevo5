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
 * The order confirmation of a new shop names the bank account of the basic settings for prepayment instead of "###", and
 * nothing as long as there is none. Existing shops keep their text; the setup checklist of the new backend names the
 * placeholder there. {$sConfig...} instead of {config ...}, whose value stays in the compiled template until the cache is
 * cleared. Not in _sql/install/latest.sql, because migration 3251 recognizes the delivered text.
 */
class Migrations_Migration3380 extends AbstractMigration
{
    private const CONDITION = '{if $additional.payment.name == "prepayment"}';

    public function up($modus)
    {
        if ($modus !== self::MODUS_INSTALL) {
            return;
        }

        $plain = "\n\nUnsere Bankverbindung:\n";
        $indent = "\n                ";
        $html = $indent . 'Unsere Bankverbindung:<br/>' . $indent;
        $this->replace('content', $plain . "Konto: ###\nBLZ: ###\n{/if}", $plain . "{\$sConfig.bankAccount}\n{/if}{/if}");
        $this->replace('contentHTML', $html . 'Konto: ###<br/>' . $indent . 'BLZ: ###<br/>' . $indent . '{/if}', $html . '{$sConfig.bankAccount|escape|nl2br}<br/>' . $indent . '{/if}{/if}');
    }

    private function replace(string $column, string $old, string $new): void
    {
        $this->addSql(sprintf(
            "UPDATE `s_core_config_mails` SET `%1\$s` = REPLACE(`%1\$s`, %2\$s, %3\$s) WHERE `name` = 'sORDER' AND `dirty` = 0",
            $column,
            $this->connection->quote(self::CONDITION . $old),
            $this->connection->quote(self::CONDITION . '{if $sConfig.bankAccount}' . $new)
        ));
    }
}
