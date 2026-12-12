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
 * Visible texts in the storefront, in newsletters and in form mails no longer name Shopware or shopware AG:
 * - footer "Realisiert mit Shopware" becomes "Realisiert mit nuevo5",
 * - the newsletter copyright names the shop instead of shopware AG,
 * - the additional description of the payment method "Rechnung" (shown in the checkout) loses the sentence
 *   about Shopware,
 * - the mail templates and subjects of the default forms use {sShopname} instead of "Shopware Demoshop".
 *
 * Every value is only changed while it still equals the delivered value; snippets edited by the shop operator
 * (dirty = 1) stay untouched.
 */
class Migrations_Migration3005 extends AbstractMigration
{
    /**
     * namespace => [name => [delivered value => new value]]
     */
    public const SNIPPETS = [
        'frontend/index/footer' => [
            'IndexCopyright' => [
                'Realized with Shopware' => 'Realized with nuevo5',
                'Realisiert mit Shopware' => 'Realisiert mit nuevo5',
            ],
        ],
        'newsletter/alt/index' => [
            'NewsletterIndexCopyright' => [
                'Copyright © shopware AG - All rights reserved.' => '© {config name=shopName}',
                'Copyright © shopware AG - Alle Rechte vorbehalten' => '© {config name=shopName}',
            ],
        ],
        'newsletter/index/footer' => [
            'NewsletterFooterCopyright' => [
                'Copyright © 2010 shopware AG - All rights reserved.' => '© {config name=shopName}',
                'Copyright ©  - Alle Rechte vorbehalten' => '© {config name=shopName}',
            ],
        ],
    ];

    public const INVOICE_DESCRIPTION_DE = 'Sie zahlen einfach und bequem auf Rechnung. Shopware bietet z.B. auch die Möglichkeit, Rechnung automatisiert erst ab der 2. Bestellung für Kunden zur Verfügung zu stellen, um Zahlungsausfälle zu vermeiden.';

    public const INVOICE_DESCRIPTION_DE_NEUTRAL = 'Sie zahlen einfach und bequem auf Rechnung.';

    public const INVOICE_DESCRIPTION_EN = 'Payment by invoice. Shopware provides automatic invoicing for all customers on orders after the first, in order to avoid defaults on payment.';

    public const INVOICE_DESCRIPTION_EN_NEUTRAL = 'Payment by invoice.';

    public function up($modus)
    {
        foreach (self::SNIPPETS as $namespace => $names) {
            foreach ($names as $name => $values) {
                foreach ($values as $old => $new) {
                    $this->addSql(sprintf(
                        'UPDATE s_core_snippets SET `value` = %s WHERE `namespace` = %s AND `name` = %s AND `value` = %s AND (`dirty` = 0 OR `dirty` IS NULL)',
                        $this->connection->quote($new),
                        $this->connection->quote($namespace),
                        $this->connection->quote($name),
                        $this->connection->quote($old)
                    ));
                }
            }
        }

        $this->addSql(sprintf(
            "UPDATE s_core_paymentmeans SET additionaldescription = %s WHERE `name` = 'invoice' AND additionaldescription = %s",
            $this->connection->quote(self::INVOICE_DESCRIPTION_DE_NEUTRAL),
            $this->connection->quote(self::INVOICE_DESCRIPTION_DE)
        ));

        $this->neutralizePaymentTranslations();

        foreach (self::getFormMails() as $column => $values) {
            foreach ($values as $old => $new) {
                $this->addSql(sprintf(
                    'UPDATE s_cms_support SET `%s` = %s WHERE `%s` = %s',
                    $column,
                    $this->connection->quote($new),
                    $column,
                    $this->connection->quote($old)
                ));
            }
        }
    }

    /**
     * Delivered mail templates and subjects of the default forms => neutral values.
     * {sShopname} is replaced with the shop name when the form is sent (Shopware_Controllers_Frontend_Forms).
     *
     * @return array<string, array<string, string>>
     */
    public static function getFormMails(): array
    {
        $templates = [
            "Kontaktformular Shopware Demoshop\r\n\r\nAnrede: {sVars.anrede}\r\nVorname: {sVars.vorname}\r\nNachname: {sVars.nachname}\r\nE-Mail: {sVars.email}\r\nTelefon: {sVars.telefon}\r\nBetreff: {sVars.betreff}\r\nKommentar: \r\n{sVars.kommentar}\r\n\r\n\r\n",
            "Defektes Produkt - Shopware Demoshop\r\n\r\nFirma: {sVars.firma}\r\nKundennummer: {sVars.kdnr}\r\neMail: {sVars.email}\r\n\r\nRechnungsnummer: {sVars.rechnung}\r\nArtikelnummer: {sVars.artikel}\r\n\r\nDetaillierte Fehlerbeschreibung:\r\n--------------------------------\r\n{sVars.fehler}\r\n\r\nRechner: {sVars.rechner}\r\nSystem {sVars.system}\r\nWie tritt das Problem auf: {sVars.wie}\r\n",
            "Rückgabe - Shopware Demoshop\n \nKundennummer: {sVars.kdnr}\neMail: {sVars.email}\n \nRechnungsnummer: {sVars.rechnung}\nArtikelnummer: {sVars.artikel}\n \nKommentar:\n \n{sVars.info}",
            "Contact form Shopware Demoshop\r\n\r\nTitle: {sVars.anrede}\r\nFirst name: {sVars.vorname}\r\nLast name: {sVars.nachname}\r\neMail: {sVars.email}\r\nPhone: {sVars.telefon}\r\nSubject: {sVars.betreff}\r\nComment: \r\n{sVars.kommentar}\r\n\r\n\r\n",
            "Defective product - Shopware Demoshop\n\nCompany: {sVars.firma}\nCustomer no.: {sVars.kdnr}\neMail: {sVars.email}\n\nInvoice no.: {sVars.rechnung}\nArticle no.: {sVars.artikel}\n\nDescription of failure:\n--------------------------------\n{sVars.fehler}\n\nType: {sVars.rechner}\nSystem {sVars.system}\nHow does the problem occur:\n{sVars.wie}",
            "Return - Shopware Demoshop\n\nCustomer no.: {sVars.kdnr}\neMail: {sVars.email}\n\nInvoice no.: {sVars.rechnung}\nArticle no.: {sVars.artikel}\n\nComment:\n{sVars.info}",
        ];

        $emailTemplates = [];
        foreach ($templates as $template) {
            $emailTemplates[$template] = str_replace('Shopware Demoshop', '{sShopname}', $template);
        }

        return [
            'email_template' => $emailTemplates,
            'email_subject' => [
                'Kontaktformular Shopware' => 'Kontaktformular {sShopname}',
                'Contact form Shopware' => 'Contact form {sShopname}',
            ],
        ];
    }

    /**
     * Shops updated from older versions may contain the English translation of the payment methods
     * (s_core_translations, objecttype config_payment) as a serialized array.
     */
    private function neutralizePaymentTranslations(): void
    {
        $statement = $this->connection->query(
            "SELECT id, objectdata FROM s_core_translations WHERE objecttype = 'config_payment' AND objectdata LIKE '%Shopware provides automatic invoicing%'"
        );
        if ($statement === false) {
            throw new RuntimeException('Could not read the payment translations.');
        }

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $data = @unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
            if (!\is_array($data)) {
                continue;
            }

            $changed = false;
            foreach ($data as $paymentId => $translation) {
                if (\is_array($translation) && ($translation['additionalDescription'] ?? null) === self::INVOICE_DESCRIPTION_EN) {
                    $data[$paymentId]['additionalDescription'] = self::INVOICE_DESCRIPTION_EN_NEUTRAL;
                    $changed = true;
                }
            }

            if (!$changed) {
                continue;
            }

            $this->addSql(sprintf(
                'UPDATE s_core_translations SET objectdata = %s WHERE id = %d AND objectdata = %s',
                $this->connection->quote(serialize($data)),
                (int) $row['id'],
                $this->connection->quote((string) $row['objectdata'])
            ));
        }
    }
}
