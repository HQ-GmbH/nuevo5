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
 * The footer of the mails of a new shop names the bank account only if there is one, and not in the order confirmation
 * for prepayment, which names it itself (migration 3380). {$sConfig...} instead of {config ...}, whose value stays in
 * the compiled template until the cache is cleared. Existing shops keep their footer. recovery/install/data/sql/en.sql
 * sets the English text for new English shops.
 */
class Migrations_Migration3382 extends AbstractMigration
{
    public const PLAIN_SHIPPED = "Mit freundlichen Grüßen\n\nIhr Team von {config name=shopName}\n\n{config name=address}\n\nBankverbindung:\n{config name=bankAccount}";

    public const HTML_SHIPPED = "<br/>\nMit freundlichen Grüßen<br/><br/>\nIhr Team von {config name=shopName}</div>\n\n{{config name=address}|nl2br}<br/><br/>\nBankverbindung:<br/>\n{{config name=bankAccount}|nl2br}";

    public const PLAIN = <<<'TEXT'
Mit freundlichen Grüßen

Ihr Team von {$sConfig.shopName}

{$sConfig.address}
{if $sConfig.bankAccount && (!isset($additional.payment.name) || $additional.payment.name != "prepayment")}

Bankverbindung:
{$sConfig.bankAccount}
{/if}
TEXT;

    public const HTML = <<<'TEXT'
<br/>
Mit freundlichen Grüßen<br/><br/>
Ihr Team von {$sConfig.shopName}</div>

{$sConfig.address|escape|nl2br}<br/>
{if $sConfig.bankAccount && (!isset($additional.payment.name) || $additional.payment.name != "prepayment")}<br/>
Bankverbindung:<br/>
{$sConfig.bankAccount|escape|nl2br}
{/if}
TEXT;

    public function up($modus)
    {
        if ($modus !== self::MODUS_INSTALL) {
            return;
        }

        $this->replace('emailfooterplain', self::PLAIN_SHIPPED, self::PLAIN);
        $this->replace('emailfooterhtml', self::HTML_SHIPPED, self::HTML);
    }

    private function replace(string $name, string $old, string $new): void
    {
        // CAST: the collation of the column ignores case and accents
        $this->addSql(sprintf(
            'UPDATE `s_core_config_elements` SET `value` = %s WHERE `name` = %s AND CAST(`value` AS BINARY) = CAST(%s AS BINARY)',
            $this->connection->quote(serialize($new)),
            $this->connection->quote($name),
            $this->connection->quote(serialize($old))
        ));
    }
}
