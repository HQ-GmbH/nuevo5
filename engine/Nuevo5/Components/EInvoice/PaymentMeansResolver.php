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

namespace Nuevo5\Components\EInvoice;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;

/**
 * Determines the payment instructions (BG-16) of the e-invoice of an order:
 * - payment means type code (BT-81) by the payment method of the order and the setting "nuevo5EInvoicePaymentMeans"
 *   (EInvoiceSettings::paymentMeansCode), payment means text (BT-82) = name of the payment method;
 * - for SEPA direct debit (59) the data of BG-19 as the core plugin PaymentMethods stores them: mandate reference
 *   (BT-89) = order number (as in the SEPA mandate of the core, template frontend/plugins/sepa/email.tpl), creditor
 *   identifier (BT-90) from the settings, debited account (BT-91) = IBAN from s_core_payment_instance of the order,
 *   otherwise from s_core_payment_data of the customer (only if it is a valid IBAN).
 * Credit notes and cancellation invoices never get direct debit: the seller pays back, so 59 becomes 58 there (the
 * code of all e-invoices before 20.12.2026).
 *
 * Plugins (e.g. PayPal or other payment providers) can assign a code in the setting by the technical name of their
 * payment method or change the result with the filter event EVENT. The IBAN is personal data: it is only written
 * into the XML and never logged.
 */
class PaymentMeansResolver
{
    /**
     * Filter event. Value: array with the keys "code", "text", "mandateReference", "creditorId" and "debitedIban"
     * (strings). Arguments: "subject" (this resolver), "order" (row of s_order), "payment" (row of
     * s_core_paymentmeans or empty), "settings" (EInvoiceSettings), "creditNote" (bool).
     */
    public const EVENT = 'Nuevo5_EInvoice_PaymentMeans';

    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Event_EventManager $events,
    ) {
    }

    /**
     * @param array<mixed> $order row of s_order ("id", "userID", "paymentID", "ordernumber")
     */
    public function resolve(array $order, EInvoiceSettings $settings, bool $creditNote): PaymentMeans
    {
        $paymentId = (int) ($order['paymentID'] ?? 0);
        $payment = $paymentId > 0
            ? $this->connection->fetchAssociative('SELECT id, name, description FROM s_core_paymentmeans WHERE id = ?', [$paymentId])
            : false;
        $payment = $payment === false ? [] : $payment;

        $code = $settings->paymentMeansCode((string) ($payment['name'] ?? ''));
        if ($creditNote && $code === PaymentMeans::SEPA_DIRECT_DEBIT) {
            $code = PaymentMeans::SEPA_CREDIT_TRANSFER;
        }

        $data = [
            'code' => $code,
            'text' => self::text($payment['description'] ?? ''),
            'mandateReference' => '',
            'creditorId' => '',
            'debitedIban' => '',
        ];
        if ($code === PaymentMeans::SEPA_DIRECT_DEBIT) {
            $data['mandateReference'] = self::text($order['ordernumber'] ?? '');
            $data['creditorId'] = $settings->creditorId;
            $data['debitedIban'] = $this->debitedIban((int) ($order['id'] ?? 0), (int) ($order['userID'] ?? 0), $paymentId);
        }

        $data = (array) $this->events->filter(self::EVENT, $data, [
            'subject' => $this,
            'order' => $order,
            'payment' => $payment,
            'settings' => $settings,
            'creditNote' => $creditNote,
        ]);

        return new PaymentMeans(
            code: strtoupper(self::text($data['code'] ?? '')) ?: PaymentMeans::SEPA_CREDIT_TRANSFER,
            text: self::text($data['text'] ?? ''),
            mandateReference: self::text($data['mandateReference'] ?? ''),
            creditorId: self::compact($data['creditorId'] ?? ''),
            debitedIban: self::compact($data['debitedIban'] ?? ''),
        );
    }

    /**
     * IBAN of the buyer for the direct debit: from the payment data of the order (s_core_payment_instance), otherwise
     * from the payment data of the customer (s_core_payment_data). The old payment method "debit" stores account
     * number and bank code instead; an account number is only used if it is a valid IBAN.
     */
    private function debitedIban(int $orderId, int $customerId, int $paymentId): string
    {
        $rows = [];
        if ($orderId > 0) {
            $rows[] = $this->connection->fetchAssociative(
                'SELECT iban, account_number FROM s_core_payment_instance WHERE order_id = ? ORDER BY id DESC LIMIT 1',
                [$orderId]
            );
        }
        if ($customerId > 0 && $paymentId > 0) {
            $rows[] = $this->connection->fetchAssociative(
                'SELECT iban, account_number FROM s_core_payment_data WHERE user_id = ? AND payment_mean_id = ? ORDER BY id DESC LIMIT 1',
                [$customerId, $paymentId]
            );
        }
        foreach ($rows as $row) {
            if ($row === false) {
                continue;
            }
            $iban = self::compact($row['iban'] ?? '');
            if ($iban !== '') {
                return $iban;
            }
            $accountNumber = self::compact($row['account_number'] ?? '');
            if (InvoiceChecker::isIban($accountNumber)) {
                return $accountNumber;
            }
        }

        return '';
    }

    private static function text(mixed $value): string
    {
        if (!\is_scalar($value)) {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));
    }

    /**
     * IBAN or creditor identifier: upper case without spaces
     */
    private static function compact(mixed $value): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', self::text($value)));
    }
}
