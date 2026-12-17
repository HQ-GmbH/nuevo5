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

namespace Nuevo5\AdminApi\Form;

use Doctrine\DBAL\Connection;
use Shopware_Components_Config;
use Shopware_Components_Translation;

/**
 * Payment method and bank data of a customer (step C3a7, docs/BACKEND-ARCHITEKTUR.md), as the field set "Payment"
 * of the customer window of the Ext JS backend with the core plugin PaymentMethods: SEPA direct debit (IBAN, BIC,
 * bank, "use billing data") and the older direct debit (account number, bank code, bank, account holder), stored
 * per customer and payment method in s_core_payment_data.
 *
 * Checks the input; the customer resource of the REST API saves it ("paymentData" with "paymentMeanId").
 */
final class CustomerPaymentInput
{
    public const SEPA = 'sepa';
    public const DEBIT = 'debit';

    /**
     * Fields of each kind with their longest length (columns of s_core_payment_data).
     */
    private const FIELDS = [
        self::SEPA => ['iban' => 50, 'bic' => 50, 'bankName' => 255],
        self::DEBIT => ['accountNumber' => 50, 'bankCode' => 50, 'bankName' => 255, 'accountHolder' => 50],
    ];

    /**
     * All text fields; those of the other kind are emptied, as in the Ext JS backend.
     */
    private const ALL_TEXT = ['iban', 'bic', 'bankName', 'accountNumber', 'bankCode', 'accountHolder'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Config $config,
        private readonly Shopware_Components_Translation $translation,
    ) {
    }

    /**
     * All payment methods with the name in the language of the user and the kind of bank data they take.
     *
     * @return list<array{id: int, name: string, active: bool, kind: string|null}>
     */
    public function options(?int $localeId): array
    {
        $translations = [];
        if ($localeId !== null) {
            $read = $this->translation->readBatchWithFallback($localeId, $this->translation->getFallbackLocaleId($localeId), 'config_payment');
            $translations = \is_array($read) ? $read : [];
        }

        $options = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, description, active FROM s_core_paymentmeans ORDER BY active DESC, position, description, id') as $row) {
            $id = (int) $row['id'];
            $translated = $translations[$id]['description'] ?? null;
            $options[] = [
                'id' => $id,
                'name' => \is_string($translated) && trim($translated) !== '' ? $translated : (string) $row['description'],
                'active' => (int) $row['active'] === 1,
                'kind' => self::kind((string) $row['name']),
            ];
        }

        return $options;
    }

    /**
     * Requirements of the form: BIC shown and required as in the basic settings of the shop (SEPA).
     *
     * @return array{showBic: bool, bicRequired: bool}
     */
    public function settings(): array
    {
        $showBic = (bool) $this->config->get('sepaShowBic');

        return ['showBic' => $showBic, 'bicRequired' => $showBic && (bool) $this->config->get('sepaRequireBic')];
    }

    /**
     * Stored bank data of the customer, one entry per payment method with bank data.
     *
     * @return list<array<string, mixed>>
     */
    public function load(int $customerId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT d.payment_mean_id, p.name, d.iban, d.bic, d.bankname, d.use_billing_data, d.account_number, d.bank_code, d.account_holder
             FROM s_core_payment_data d
             INNER JOIN s_core_paymentmeans p ON p.id = d.payment_mean_id
             WHERE d.user_id = ?
             ORDER BY d.payment_mean_id',
            [$customerId]
        );
        $result = [];
        foreach ($rows as $row) {
            $kind = self::kind((string) $row['name']);
            if ($kind === null) {
                continue;
            }
            $result[] = [
                'paymentId' => (int) $row['payment_mean_id'],
                'kind' => $kind,
                'iban' => (string) ($row['iban'] ?? ''),
                'bic' => (string) ($row['bic'] ?? ''),
                'bankName' => (string) ($row['bankname'] ?? ''),
                'useBillingData' => (bool) $row['use_billing_data'],
                'accountNumber' => (string) ($row['account_number'] ?? ''),
                'bankCode' => (string) ($row['bank_code'] ?? ''),
                'accountHolder' => (string) ($row['account_holder'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * Checks "paymentId" and "paymentData" of a request. The bank data belong to the payment method sent, else to
     * the current one; they are only allowed for SEPA and direct debit.
     *
     * @param array<string, mixed> $body
     *
     * @return array{paymentId: int|null, paymentData: array<string, mixed>|null, errors: list<array{field: string, code: string}>}
     */
    public function check(array $body, ?int $currentPaymentId): array
    {
        $errors = [];
        $paymentId = null;
        $kind = null;
        if (\array_key_exists('paymentId', $body)) {
            $value = $body['paymentId'];
            $row = \is_int($value) ? $this->connection->fetchAssociative('SELECT id, name FROM s_core_paymentmeans WHERE id = ?', [$value]) : false;
            if ($row === false) {
                $errors[] = ['field' => 'paymentId', 'code' => 'option'];
            } else {
                $paymentId = (int) $row['id'];
                $kind = self::kind((string) $row['name']);
            }
        } elseif ($currentPaymentId !== null) {
            $kind = self::kind((string) $this->connection->fetchOne('SELECT name FROM s_core_paymentmeans WHERE id = ?', [$currentPaymentId]));
        }

        if (!\array_key_exists('paymentData', $body) || $errors !== []) {
            return ['paymentId' => $paymentId, 'paymentData' => null, 'errors' => $errors];
        }
        $input = $body['paymentData'];
        if (!\is_array($input) || array_is_list($input) && $input !== []) {
            return ['paymentId' => $paymentId, 'paymentData' => null, 'errors' => [['field' => 'paymentData', 'code' => 'type']]];
        }
        if ($kind === null) {
            return ['paymentId' => $paymentId, 'paymentData' => null, 'errors' => [['field' => 'paymentData', 'code' => 'unknown']]];
        }

        $fields = self::FIELDS[$kind];
        $data = array_fill_keys(self::ALL_TEXT, '');
        foreach (array_keys($input) as $name) {
            if (!isset($fields[$name]) && !($kind === self::SEPA && $name === 'useBillingData')) {
                $errors[] = ['field' => 'paymentData.' . $name, 'code' => 'unknown'];
            }
        }
        foreach ($fields as $name => $maxLength) {
            $value = $input[$name] ?? '';
            if ($value === null) {
                $value = '';
            }
            if (!\is_string($value)) {
                $errors[] = ['field' => 'paymentData.' . $name, 'code' => 'type'];
                continue;
            }
            $value = trim($value);
            if ($name === 'iban' || $name === 'bic') {
                $value = strtoupper((string) preg_replace('/[\s.]+/', '', $value));
            }
            if (mb_strlen($value) > $maxLength) {
                $errors[] = ['field' => 'paymentData.' . $name, 'code' => 'length'];
                continue;
            }
            $data[$name] = $value;
        }

        $required = $kind === self::SEPA
            ? array_merge(['iban'], $this->settings()['bicRequired'] ? ['bic'] : [])
            : ['accountNumber', 'bankCode', 'bankName', 'accountHolder'];
        foreach ($required as $name) {
            if ($data[$name] === '' && !self::hasError($errors, 'paymentData.' . $name)) {
                $errors[] = ['field' => 'paymentData.' . $name, 'code' => 'required'];
            }
        }
        if ($kind === self::SEPA) {
            if ($data['iban'] !== '' && !self::validIban($data['iban'])) {
                $errors[] = ['field' => 'paymentData.iban', 'code' => 'iban'];
            }
            if ($data['bic'] !== '' && preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $data['bic']) !== 1) {
                $errors[] = ['field' => 'paymentData.bic', 'code' => 'bic'];
            }
            $useBillingData = $input['useBillingData'] ?? false;
            if (!\is_bool($useBillingData)) {
                $errors[] = ['field' => 'paymentData.useBillingData', 'code' => 'type'];
            }
            $data['useBillingData'] = $useBillingData === true;
        } else {
            $data['useBillingData'] = false;
        }

        return ['paymentId' => $paymentId, 'paymentData' => $errors === [] ? $data : null, 'errors' => $errors];
    }

    /**
     * IBAN check digits (ISO 13616, modulo 97), as the SEPA payment method of the shop checks them.
     */
    public static function validIban(string $iban): bool
    {
        $iban = strtoupper((string) preg_replace('/[\s.]+/', '', $iban));
        if (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $character) {
            $digits .= ctype_digit($character) ? $character : (string) (\ord($character) - 55);
        }
        $rest = 0;
        foreach (str_split($digits, 7) as $part) {
            $rest = (int) ($rest . $part) % 97;
        }

        return $rest === 1;
    }

    private static function kind(string $name): ?string
    {
        $name = strtolower($name);

        return $name === self::SEPA || $name === self::DEBIT ? $name : null;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private static function hasError(array $errors, string $field): bool
    {
        foreach ($errors as $error) {
            if ($error['field'] === $field) {
                return true;
            }
        }

        return false;
    }
}
