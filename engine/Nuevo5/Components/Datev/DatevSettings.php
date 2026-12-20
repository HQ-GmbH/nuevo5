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

namespace Nuevo5\Components\Datev;

use Nuevo5\Components\EInvoice\OrderInvoiceMapper;

/**
 * Settings of the DATEV export (one set for the installation, table s_nuevo5_datev_settings). validate() checks an
 * input of the settings page, the Admin API or the console and answers with errors per field
 * ({field, code}); fromStored() reads what was saved before without failing.
 *
 * Personal accounts (customers) have one digit more than the general ledger accounts ("Sachkontenlänge");
 * at length 4 they range from 10000 to 69999 (DATEV-Kontenrahmen, page 36).
 */
final class DatevSettings
{
    public const DEBTORS_COLLECTIVE = 'collective';

    public const DEBTORS_PER_CUSTOMER = 'perCustomer';

    public const DEBTOR_SOURCE_CUSTOMER_NUMBER = 'customerNumber';

    public const DEBTOR_SOURCE_OFFSET = 'offset';

    public const CREDIT_NOTES_REDUCTION = 'reduction';

    public const CREDIT_NOTES_REVENUE = 'revenue';

    /**
     * Threshold for distance sales within the EU in euro (section 3c (4) UStG; previous and current calendar year).
     */
    public const OSS_THRESHOLD = 10000;

    public const FIELDS = [
        'active', 'consultantNumber', 'clientNumber', 'fiscalYearStart', 'accountLength', 'chart', 'dictationCode',
        'batchLabel', 'debtorMode', 'collectiveDebtor', 'debtorsByCountry', 'debtorsByCustomerGroup', 'debtorSource',
        'debtorFrom', 'debtorTo', 'accounts', 'creditNotes', 'multiPurposeVouchers', 'singlePurposeVouchers',
        'taxFreeVouchersMultiPurpose', 'serviceDate', 'includePdfs', 'includeDebtors', 'ossThreshold', 'ossWarnPercent',
        'ossVoluntary', 'retentionDays', 'debtorsOnlyChanged', 'debtorBankAccount', 'documentLinks',
    ];

    private const MAX_LIST = 200;

    private const MAX_MAP = 100;

    /**
     * @param array<string, string>                                 $debtorsByCountry       ISO code => account
     * @param array<string, string>                                 $debtorsByCustomerGroup customer group key => account
     * @param array<string, array{account: string, taxKey: string}> $accounts               slot => account and tax key
     * @param list<string>                                          $multiPurposeVouchers   order codes of vouchers
     * @param list<string>                                          $singlePurposeVouchers  order codes of vouchers
     */
    public function __construct(
        public readonly bool $active = false,
        public readonly string $consultantNumber = '',
        public readonly string $clientNumber = '',
        public readonly string $fiscalYearStart = '01-01',
        public readonly int $accountLength = 4,
        public readonly string $chart = '',
        public readonly string $dictationCode = '',
        public readonly string $batchLabel = 'Ausgangsrechnungen Shop',
        public readonly string $debtorMode = self::DEBTORS_COLLECTIVE,
        public readonly string $collectiveDebtor = '',
        public readonly array $debtorsByCountry = [],
        public readonly array $debtorsByCustomerGroup = [],
        public readonly string $debtorSource = self::DEBTOR_SOURCE_CUSTOMER_NUMBER,
        public readonly string $debtorFrom = '10000',
        public readonly string $debtorTo = '69999',
        public readonly array $accounts = [],
        public readonly string $creditNotes = self::CREDIT_NOTES_REVENUE,
        public readonly array $multiPurposeVouchers = [],
        public readonly array $singlePurposeVouchers = [],
        public readonly bool $taxFreeVouchersMultiPurpose = false,
        public readonly bool $serviceDate = false,
        public readonly bool $includePdfs = true,
        public readonly bool $includeDebtors = false,
        public readonly int $ossThreshold = self::OSS_THRESHOLD,
        public readonly int $ossWarnPercent = 80,
        public readonly bool $ossVoluntary = false,
        public readonly int $retentionDays = 30,
        // Customer master data (DATEV format "Debitoren/Kreditoren"): only accounts new or changed since the last final export
        public readonly bool $debtorsOnlyChanged = true,
        // Customer master data with the IBAN of the customer (if known; data protection: default off)
        public readonly bool $debtorBankAccount = false,
        // Document images as DATEV document package with a document link ("Beleglink", field 20) in the booking batch
        public readonly bool $documentLinks = true,
    ) {
    }

    /**
     * Settings as saved, without checks; unknown or broken values fall back to the defaults.
     *
     * @param array<mixed> $data
     */
    public static function fromStored(array $data): self
    {
        [$settings] = self::validate($data, new self());

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            $data[$field] = $this->{$field};
        }

        return $data;
    }

    /**
     * Account and tax key for the first filled slot of $chain, with the slot used.
     *
     * @param list<string> $chain
     *
     * @return array{slot: string, account: string, taxKey: string}|null
     */
    public function account(array $chain): ?array
    {
        foreach ($chain as $slot) {
            $entry = $this->accounts[$slot] ?? null;
            if ($entry !== null && $entry['account'] !== '') {
                return ['slot' => $slot, 'account' => $entry['account'], 'taxKey' => $entry['taxKey']];
            }
        }

        return null;
    }

    /**
     * Month and day of the beginning of the fiscal year.
     *
     * @return array{0: int, 1: int}
     */
    public function fiscalYearStartParts(): array
    {
        [$month, $day] = array_map('intval', explode('-', $this->fiscalYearStart)) + [1 => 1];

        return [$month, $day];
    }

    /**
     * Fills the accounts of a chart for the slots that have no account yet ($replace = false) or replaces all
     * accounts with defaults ($replace = true). Default accounts have four digits; with a longer account length they
     * are filled up with zeros at the end, as in DATEV.
     */
    public function withChart(string $chart, bool $replace): self
    {
        $accounts = $replace ? [] : $this->accounts;
        foreach (ChartOfAccounts::accounts($chart) as $slot => $entry) {
            if (!isset($accounts[$slot]) || $accounts[$slot]['account'] === '') {
                $accounts[$slot] = ['account' => str_pad($entry['account'], $this->accountLength, '0'), 'taxKey' => $entry['taxKey']];
            }
        }
        ksort($accounts);
        $data = $this->toArray();
        $data['chart'] = $chart;
        $data['accounts'] = $accounts;

        return self::fromStored($data);
    }

    /**
     * Checks an input. Fields missing in $input keep the values of $base.
     *
     * @param array<mixed> $input
     *
     * @return array{0: self, 1: list<array{field: string, code: string}>}
     */
    public static function validate(array $input, self $base): array
    {
        $errors = [];
        $data = $base->toArray();
        foreach (array_keys($input) as $key) {
            if (!\in_array($key, self::FIELDS, true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }

        foreach (['active', 'taxFreeVouchersMultiPurpose', 'serviceDate', 'includePdfs', 'includeDebtors', 'ossVoluntary', 'debtorsOnlyChanged', 'debtorBankAccount', 'documentLinks'] as $field) {
            if (\array_key_exists($field, $input)) {
                if (\is_bool($input[$field])) {
                    $data[$field] = $input[$field];
                } else {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                }
            }
        }
        foreach (['accountLength' => [4, 8], 'ossThreshold' => [0, 1000000000], 'ossWarnPercent' => [1, 100], 'retentionDays' => [0, 3650]] as $field => [$min, $max]) {
            if (\array_key_exists($field, $input)) {
                if (!\is_int($input[$field])) {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                } elseif ($input[$field] < $min || $input[$field] > $max) {
                    $errors[] = ['field' => $field, 'code' => 'range'];
                } else {
                    $data[$field] = $input[$field];
                }
            }
        }
        $patterns = [
            'consultantNumber' => '/^(?:|[1-9][0-9]{3,6})$/',
            'clientNumber' => '/^(?:|[1-9][0-9]{0,4})$/',
            'fiscalYearStart' => '/^(?:0[1-9]|1[0-2])-(?:0[1-9]|[12][0-9]|3[01])$/',
            'chart' => '/^(?:|SKR03|SKR04)$/',
            'dictationCode' => '/^[A-Za-z0-9]{0,2}$/',
            'batchLabel' => '/^[\p{L}\p{N} \/._-]{0,30}$/u',
            'debtorMode' => '/^(?:collective|perCustomer)$/',
            'debtorSource' => '/^(?:customerNumber|offset)$/',
            'creditNotes' => '/^(?:reduction|revenue)$/',
            'collectiveDebtor' => '/^[0-9]{0,9}$/',
            'debtorFrom' => '/^[1-9][0-9]{4,8}$/',
            'debtorTo' => '/^[1-9][0-9]{4,8}$/',
        ];
        foreach ($patterns as $field => $pattern) {
            if (\array_key_exists($field, $input)) {
                if (!\is_string($input[$field])) {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                } elseif (preg_match($pattern, trim($input[$field])) !== 1) {
                    $errors[] = ['field' => $field, 'code' => 'format'];
                } else {
                    $data[$field] = trim($input[$field]);
                }
            }
        }
        if (\array_key_exists('fiscalYearStart', $input) && \is_string($input['fiscalYearStart'])
            && preg_match($patterns['fiscalYearStart'], $input['fiscalYearStart']) === 1
            && !checkdate((int) substr($input['fiscalYearStart'], 0, 2), (int) substr($input['fiscalYearStart'], 3, 2), 2001)) {
            $errors[] = ['field' => 'fiscalYearStart', 'code' => 'format'];
            $data['fiscalYearStart'] = $base->fiscalYearStart;
        }

        foreach (['multiPurposeVouchers', 'singlePurposeVouchers'] as $field) {
            if (\array_key_exists($field, $input)) {
                $list = self::stringList($input[$field], 100);
                if ($list === null) {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                } else {
                    $data[$field] = $list;
                }
            }
        }
        foreach (['debtorsByCountry' => '/^[A-Z]{2}$/', 'debtorsByCustomerGroup' => '/^[A-Za-z0-9_-]{1,15}$/'] as $field => $keyPattern) {
            if (\array_key_exists($field, $input)) {
                $map = self::stringMap($input[$field], $keyPattern, '/^[0-9]{1,9}$/');
                if ($map === null) {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                } else {
                    $data[$field] = $map;
                }
            }
        }
        if (\array_key_exists('accounts', $input)) {
            $accounts = self::accounts($input['accounts'], $errors);
            if ($accounts !== null) {
                $data['accounts'] = $accounts;
            }
        }

        $settings = new self(
            (bool) $data['active'],
            (string) $data['consultantNumber'],
            (string) $data['clientNumber'],
            (string) $data['fiscalYearStart'],
            (int) $data['accountLength'],
            (string) $data['chart'],
            (string) $data['dictationCode'],
            (string) $data['batchLabel'],
            (string) $data['debtorMode'],
            (string) $data['collectiveDebtor'],
            self::stringMap($data['debtorsByCountry'], '/^[A-Z]{2}$/', '/^[0-9]{1,9}$/') ?? [],
            self::stringMap($data['debtorsByCustomerGroup'], '/^[A-Za-z0-9_-]{1,15}$/', '/^[0-9]{1,9}$/') ?? [],
            (string) $data['debtorSource'],
            (string) $data['debtorFrom'],
            (string) $data['debtorTo'],
            self::storedAccounts($data['accounts']),
            (string) $data['creditNotes'],
            self::stringList($data['multiPurposeVouchers'], 100) ?? [],
            self::stringList($data['singlePurposeVouchers'], 100) ?? [],
            (bool) $data['taxFreeVouchersMultiPurpose'],
            (bool) $data['serviceDate'],
            (bool) $data['includePdfs'],
            (bool) $data['includeDebtors'],
            (int) $data['ossThreshold'],
            (int) $data['ossWarnPercent'],
            (bool) $data['ossVoluntary'],
            (int) $data['retentionDays'],
            (bool) $data['debtorsOnlyChanged'],
            (bool) $data['debtorBankAccount'],
            (bool) $data['documentLinks'],
        );

        return [$settings, array_merge($errors, self::checkLengths($settings, $input))];
    }

    /**
     * Account numbers against the account length: general ledger accounts with exactly that many digits, customer
     * accounts with one more, inside the range of customer accounts. Only for fields of the input.
     *
     * @param array<mixed> $input
     *
     * @return list<array{field: string, code: string}>
     */
    private static function checkLengths(self $settings, array $input): array
    {
        $errors = [];
        $ledger = $settings->accountLength;
        $personal = $ledger + 1;
        $touched = static fn (string $field): bool => \array_key_exists($field, $input) || \array_key_exists('accountLength', $input);

        if ($touched('debtorFrom') || $touched('debtorTo')) {
            foreach (['debtorFrom' => $settings->debtorFrom, 'debtorTo' => $settings->debtorTo] as $field => $value) {
                if (\strlen($value) !== $personal) {
                    $errors[] = ['field' => $field, 'code' => 'personal_length'];
                }
            }
            if ((int) $settings->debtorFrom >= (int) $settings->debtorTo) {
                $errors[] = ['field' => 'debtorTo', 'code' => 'range'];
            }
        }
        $inRange = static fn (string $account): bool => \strlen($account) === $personal
            && (int) $account >= (int) $settings->debtorFrom && (int) $account <= (int) $settings->debtorTo;
        if ($touched('collectiveDebtor') && $settings->collectiveDebtor !== '' && !$inRange($settings->collectiveDebtor)) {
            $errors[] = ['field' => 'collectiveDebtor', 'code' => 'debtor_range'];
        }
        foreach (['debtorsByCountry', 'debtorsByCustomerGroup'] as $field) {
            if ($touched($field)) {
                foreach ($settings->{$field} as $key => $account) {
                    if (!$inRange($account)) {
                        $errors[] = ['field' => $field . '.' . $key, 'code' => 'debtor_range'];
                    }
                }
            }
        }
        if ($touched('accounts')) {
            foreach ($settings->accounts as $slot => $entry) {
                if ($entry['account'] !== '' && \strlen($entry['account']) !== $ledger) {
                    $errors[] = ['field' => 'accounts.' . $slot, 'code' => 'ledger_length'];
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, array{account: string, taxKey: string}>|null
     */
    private static function accounts(mixed $value, array &$errors): ?array
    {
        if (!\is_array($value) || \count($value) > self::MAX_MAP * 2) {
            $errors[] = ['field' => 'accounts', 'code' => 'type'];

            return null;
        }
        $accounts = [];
        $failed = false;
        foreach ($value as $slot => $entry) {
            $field = 'accounts.' . $slot;
            if (!\is_string($slot) || !AccountSlots::isValid($slot) || !self::slotCountryValid($slot)) {
                $errors[] = ['field' => $field, 'code' => 'unknown'];
                $failed = true;
                continue;
            }
            if (!\is_array($entry) || array_diff(array_keys($entry), ['account', 'taxKey']) !== []) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                $failed = true;
                continue;
            }
            $account = $entry['account'] ?? '';
            $taxKey = $entry['taxKey'] ?? '';
            if (!\is_string($account) || preg_match('/^(?:|[1-9][0-9]{0,8})$/', trim($account)) !== 1) {
                $errors[] = ['field' => $field . '.account', 'code' => 'format'];
                $failed = true;
                continue;
            }
            if (!\is_string($taxKey) || preg_match('/^[0-9]{0,4}$/', trim($taxKey)) !== 1) {
                $errors[] = ['field' => $field . '.taxKey', 'code' => 'format'];
                $failed = true;
                continue;
            }
            if (trim($account) !== '' || trim($taxKey) !== '') {
                $accounts[$slot] = ['account' => trim($account), 'taxKey' => trim($taxKey)];
            }
        }
        ksort($accounts);

        return $failed ? null : $accounts;
    }

    /**
     * @return array<string, array{account: string, taxKey: string}>
     */
    private static function storedAccounts(mixed $value): array
    {
        $errors = [];

        return \is_array($value) ? self::accounts($value, $errors) ?? [] : [];
    }

    private static function slotCountryValid(string $slot): bool
    {
        if (preg_match('/\.oss\.([A-Z]{2})$/', $slot, $match) !== 1) {
            return true;
        }

        return \in_array($match[1], OrderInvoiceMapper::EU_COUNTRIES, true);
    }

    /**
     * @return list<string>|null
     */
    private static function stringList(mixed $value, int $maxLength): ?array
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > self::MAX_LIST) {
            return null;
        }
        $list = [];
        foreach ($value as $item) {
            if (!\is_string($item) || trim($item) === '' || mb_strlen(trim($item)) > $maxLength) {
                return null;
            }
            $list[trim($item)] = true;
        }

        return array_map('strval', array_keys($list));
    }

    /**
     * @return array<string, string>|null
     */
    private static function stringMap(mixed $value, string $keyPattern, string $valuePattern): ?array
    {
        if (!\is_array($value) || \count($value) > self::MAX_MAP) {
            return null;
        }
        $map = [];
        foreach ($value as $key => $item) {
            $key = (string) $key;
            if (preg_match($keyPattern, $key) !== 1 || !\is_string($item) || preg_match($valuePattern, $item) !== 1) {
                return null;
            }
            $map[$key] = $item;
        }
        ksort($map);

        return $map;
    }
}
