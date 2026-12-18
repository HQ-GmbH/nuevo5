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
 * Electronic withdrawal function (docs/ROADMAP.md, R1; § 356a BGB, Art. 11a of directive 2011/83/EU):
 * - table s_nuevo5_withdrawal with the withdrawal declarations sent through the function
 * - setting "nuevo5WithdrawalFunction" (Basic settings > Storefront > Checkout), enabled by default
 * - mail templates sNUEVO5WITHDRAWAL (acknowledgement of receipt to the consumer) and sNUEVO5WITHDRAWALSHOP
 *   (notice to the shop), German with English translation for the shop with id 2
 */
class Migrations_Migration3031 extends AbstractMigration
{
    private const RECEIPT_SUBJECT_DE = 'Eingangsbestätigung Ihres Widerrufs ({$withdrawal.orderNumber})';

    private const RECEIPT_CONTENT_DE = <<<'TEXT'
{include file="string:{config name=emailheaderplain}"}

Hallo {$withdrawal.name},

wir haben Ihre Widerrufserklärung erhalten, die Sie über die Widerrufsfunktion unseres Online-Shops abgegeben haben.

Eingegangen am {$withdrawal.receivedDate} um {$withdrawal.receivedTime} Uhr.

Inhalt Ihrer Widerrufserklärung:
Hiermit widerrufe ich den von mir abgeschlossenen Vertrag{if $withdrawal.positions || $withdrawal.scope} in folgendem Umfang{/if}.
Name: {$withdrawal.name}
Bestellnummer: {$withdrawal.orderNumber}
Umfang: {if $withdrawal.positions}{foreach $withdrawal.positions as $position}
- {$position.quantity} x {$position.name} ({$position.number}){/foreach}{elseif $withdrawal.scope}{$withdrawal.scope}{else}gesamte Bestellung{/if}

E-Mail-Adresse für diese Eingangsbestätigung: {$withdrawal.email}

Diese E-Mail bestätigt nur den Eingang Ihrer Erklärung. Wir prüfen den Widerruf und melden uns bei Ihnen.

{include file="string:{config name=emailfooterplain}"}
TEXT;

    private const RECEIPT_SUBJECT_EN = 'Acknowledgement of receipt of your withdrawal ({$withdrawal.orderNumber})';

    private const RECEIPT_CONTENT_EN = <<<'TEXT'
{include file="string:{config name=emailheaderplain}"}

Hello {$withdrawal.name},

we have received the notice of withdrawal you sent through the withdrawal function of our online shop.

Received on {$withdrawal.receivedDate} at {$withdrawal.receivedTime}.

Content of your notice of withdrawal:
I hereby withdraw from the contract concluded by me{if $withdrawal.positions || $withdrawal.scope} to the following extent{/if}.
Name: {$withdrawal.name}
Order number: {$withdrawal.orderNumber}
Extent: {if $withdrawal.positions}{foreach $withdrawal.positions as $position}
- {$position.quantity} x {$position.name} ({$position.number}){/foreach}{elseif $withdrawal.scope}{$withdrawal.scope}{else}entire order{/if}

Email address for this acknowledgement: {$withdrawal.email}

This email only confirms the receipt of your notice. We will review the withdrawal and get back to you.

{include file="string:{config name=emailfooterplain}"}
TEXT;

    private const SHOP_SUBJECT_DE = 'Widerruf über die Widerrufsfunktion: Bestellung {$withdrawal.orderNumber}';

    private const SHOP_CONTENT_DE = <<<'TEXT'
Über die Widerrufsfunktion des Shops ist ein Widerruf eingegangen.

Eingegangen am {$withdrawal.receivedDate} um {$withdrawal.receivedTime} Uhr
Name: {$withdrawal.name}
E-Mail-Adresse: {$withdrawal.email}
Bestellnummer: {$withdrawal.orderNumber}
Umfang: {if $withdrawal.positions}{foreach $withdrawal.positions as $position}
- {$position.quantity} x {$position.name} ({$position.number}){/foreach}{elseif $withdrawal.scope}{$withdrawal.scope}{else}gesamte Bestellung{/if}

{if $withdrawal.orderId}Die Erklärung ist der Bestellung zugeordnet (interner Kommentar der Bestellung).{else}Die Angaben passen zu keiner Bestellung. Bitte die Erklärung von Hand zuordnen.{/if}
Eingangsbestätigung an den Kunden: {if $withdrawal.receiptSent}versendet{else}noch nicht versendet{/if}
TEXT;

    private const SHOP_SUBJECT_EN = 'Withdrawal through the withdrawal function: order {$withdrawal.orderNumber}';

    private const SHOP_CONTENT_EN = <<<'TEXT'
A withdrawal was received through the withdrawal function of the shop.

Received on {$withdrawal.receivedDate} at {$withdrawal.receivedTime}
Name: {$withdrawal.name}
Email address: {$withdrawal.email}
Order number: {$withdrawal.orderNumber}
Extent: {if $withdrawal.positions}{foreach $withdrawal.positions as $position}
- {$position.quantity} x {$position.name} ({$position.number}){/foreach}{elseif $withdrawal.scope}{$withdrawal.scope}{else}entire order{/if}

{if $withdrawal.orderId}The notice is assigned to the order (internal comment of the order).{else}The details match no order. Please assign the notice manually.{/if}
Acknowledgement to the customer: {if $withdrawal.receiptSent}sent{else}not sent yet{/if}
TEXT;

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_withdrawal` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `shop_id` int(11) unsigned DEFAULT NULL,
  `order_id` int(11) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `order_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(254) COLLATE utf8mb4_unicode_ci NOT NULL,
  `scope` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `positions` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `received_at` datetime NOT NULL,
  `receipt_sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `customer_id` (`customer_id`),
  KEY `email_received` (`email`, `received_at`),
  CONSTRAINT `s_nuevo5_withdrawal_order` FOREIGN KEY (`order_id`) REFERENCES `s_order` (`id`) ON DELETE SET NULL,
  CONSTRAINT `s_nuevo5_withdrawal_customer` FOREIGN KEY (`customer_id`) REFERENCES `s_user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
SET @formId = (SELECT id FROM s_core_config_forms WHERE `name` = 'Checkout' LIMIT 1);

INSERT IGNORE INTO s_core_config_elements (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5WithdrawalFunction', 'b:1;', 'Widerrufsfunktion „Vertrag widerrufen“ anzeigen',
    'Elektronische Widerrufsfunktion nach § 356a BGB: Schaltfläche „Vertrag widerrufen“ im Fußbereich jeder Seite und im Kundenkonto, Formular ohne Anmeldung, Eingangsbestätigung per E-Mail. Für Shops, die Fernabsatzverträge mit Verbrauchern schließen, gesetzlich vorgeschrieben (seit 19.06.2026). Nur ausschalten, wenn der Shop (Subshop) ausschließlich an Unternehmer verkauft oder für keine angebotene Leistung ein Widerrufsrecht besteht.',
    'boolean', 0, 100, 1, NULL);

SET @elementId = (SELECT id FROM s_core_config_elements WHERE `name` = 'nuevo5WithdrawalFunction' LIMIT 1);
INSERT IGNORE INTO s_core_config_element_translations (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, (SELECT id FROM s_core_locales WHERE locale = 'en_GB'), 'Show withdrawal function "Withdraw from contract"',
    'Electronic withdrawal function according to section 356a BGB (Article 11a of directive 2011/83/EU): button "Withdraw from contract" in the footer of every page and in the customer account, form without login, acknowledgement of receipt by email. Required by law for shops that conclude distance contracts with consumers (since 19 June 2026). Only disable it if the shop (subshop) sells to businesses only or no offered service carries a right of withdrawal.');
SQL);

        $this->addMail('sNUEVO5WITHDRAWAL', self::RECEIPT_SUBJECT_DE, self::RECEIPT_CONTENT_DE, self::RECEIPT_SUBJECT_EN, self::RECEIPT_CONTENT_EN);
        $this->addMail('sNUEVO5WITHDRAWALSHOP', self::SHOP_SUBJECT_DE, self::SHOP_CONTENT_DE, self::SHOP_SUBJECT_EN, self::SHOP_CONTENT_EN);
    }

    private function addMail(string $name, string $subjectDe, string $contentDe, string $subjectEn, string $contentEn): void
    {
        $this->addSql(sprintf(
            'INSERT IGNORE INTO s_core_config_mails (`stateId`, `name`, `frommail`, `fromname`, `subject`, `content`, `contentHTML`, `ishtml`, `attachment`, `mailtype`, `context`, `dirty`)'
            . ' VALUES (NULL, %s, %s, %s, %s, %s, %s, 0, %s, 2, NULL, 0)',
            $this->connection->quote($name),
            $this->connection->quote('{config name=mail}'),
            $this->connection->quote('{config name=shopName}'),
            $this->connection->quote($subjectDe),
            $this->connection->quote($contentDe),
            $this->connection->quote(''),
            $this->connection->quote('')
        ));

        $translation = serialize([
            'fromMail' => '{config name=mail}',
            'fromName' => '{config name=shopName}',
            'subject' => $subjectEn,
            'content' => $contentEn,
        ]);
        $this->addSql(sprintf(
            'INSERT IGNORE INTO s_core_translations (`objecttype`, `objectdata`, `objectkey`, `objectlanguage`, `dirty`)'
            . ' SELECT %s, %s, id, %s, 0 FROM s_core_config_mails WHERE `name` = %s'
            . ' AND EXISTS (SELECT 1 FROM s_core_shops s JOIN s_core_locales l ON l.id = s.locale_id WHERE s.id = 2 AND l.locale LIKE %s)',
            $this->connection->quote('config_mails'),
            $this->connection->quote($translation),
            $this->connection->quote('2'),
            $this->connection->quote($name),
            $this->connection->quote('en%')
        ));
    }
}
