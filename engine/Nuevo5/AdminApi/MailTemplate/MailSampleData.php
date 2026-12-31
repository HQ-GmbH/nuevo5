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

namespace Nuevo5\AdminApi\MailTemplate;

/**
 * Invented data for the preview, the test mail and the list of variables of a mail template (docs/backend/mail-templates.md).
 *
 * The shop stores the data of the last mail sent with a template (column "context"), i.e. names and addresses of a
 * customer. Of these data only the structure is used: which variables exist, not what they contain. That way variables
 * of plugins are known as well.
 */
final class MailSampleData
{
    public const RECIPIENT = 'max.mustermann@example.org';

    private const MAX_DEPTH = 6;
    private const MAX_KEYS = 150;

    /**
     * Beginning of the names of the order and payment state templates
     */
    private const STATE_PREFIX = 'sORDERSTATEMAIL';

    private const DOCUMENT_PREFIX = 'document_';

    private const STREET = 'Musterstraße';
    private const SHOP_LINK = 'https://shop.example.org/';

    /**
     * Invented values by the name of a variable, lower case without "_" and without the prefixes "billing" and
     * "shipping".
     */
    private const VALUES = [
        'salutation' => 'mr',
        'title' => 'Dr.',
        'firstname' => 'Max',
        'lastname' => 'Mustermann',
        'name' => 'Max Mustermann',
        'fullname' => 'Max Mustermann',
        'customer' => 'Max Mustermann',
        'user' => 'Erika Beispiel',
        'username' => 'max.mustermann',
        'company' => 'Muster GmbH',
        'department' => 'Einkauf',
        'street' => self::STREET,
        'streetnumber' => '1',
        'zipcode' => '12345',
        'city' => 'Musterstadt',
        'country' => 'Deutschland',
        'countryname' => 'Deutschland',
        'countryiso' => 'DE',
        'phone' => '01234 567890',
        'fax' => '01234 567891',
        'birthday' => '1980-01-15',
        'ustid' => 'DE123456789',
        'vatid' => 'DE123456789',
        'account' => '1234567890',
        'bankcode' => '12345678',
        'bankname' => 'Musterbank',
        'bankholder' => 'Max Mustermann',
        'accountholder' => 'Max Mustermann',
        'iban' => 'DE00 0000 0000 0000 0000 00',
        'bic' => 'XXXXDEXXXXX',
        'ipaddress' => '192.0.2.1',
        'remoteaddr' => '192.0.2.1',
        'customernumber' => '20001',
        'customergroup' => 'EK',
        'ordernumber' => '20003',
        'orderid' => '1',
        'articleordernumber' => 'NV10001',
        'articlename' => 'Beispielartikel',
        'suppliername' => 'Beispielhersteller',
        'supplier' => 'Beispielhersteller',
        'quantity' => '1',
        'price' => '19.95',
        'netprice' => '16.76',
        'amount' => '19.95',
        'amountnet' => '16.76',
        'invoiceamount' => '23.85',
        'invoiceamountnet' => '20.04',
        'invoice' => '3.90',
        'tax' => '19.00',
        'taxrate' => '19',
        'currency' => 'EUR',
        'currencyfactor' => '1',
        'comment' => 'Bitte beim Nachbarn abgeben.',
        'customercomment' => 'Bitte beim Nachbarn abgeben.',
        'internalcomment' => '',
        'trackingcode' => '00340434161094000001',
        'transactionid' => 'TEST-0001',
        'code' => 'MUSTER123',
        'description' => 'Beispieltext',
    ];

    /**
     * @param array<array-key, mixed> $stored      data of the last mail sent with the template; only names are used
     * @param string|null             $statusLabel name of the state, for order and payment state templates
     *
     * @return array<string, mixed>
     */
    public static function context(string $template, array $stored, ?string $statusLabel = null, ?string $documentName = null): array
    {
        $context = [];
        foreach (self::merge(self::shape($stored), self::known($template, $statusLabel, $documentName)) as $name => $value) {
            // Set by the shop itself with every mail
            if (!\in_array($name, ['sConfig', 'sShop', 'sShopURL', 'theme'], true)) {
                $context[(string) $name] = $value;
            }
        }

        return $context;
    }

    /**
     * The same variables with invented values: nothing of the stored values is kept but whether a value is empty or a
     * switch (true, false, 0, 1). Lists become a list with one entry, since the number of positions and keys such as
     * article numbers belong to the stored mail too.
     *
     * @param array<array-key, mixed> $stored
     *
     * @return array<array-key, mixed>
     */
    public static function shape(array $stored, int $depth = 0): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return [];
        }
        if (self::isListOfRecords($stored)) {
            $entry = [];
            foreach ($stored as $record) {
                if (\is_array($record)) {
                    $entry += $record;
                }
            }

            return [self::shape($entry, $depth + 1)];
        }
        if ($stored !== [] && array_is_list($stored)) {
            return [\is_array($stored[0]) ? self::shape($stored[0], $depth + 1) : self::invented('', $stored[0])];
        }

        $shape = [];
        foreach (\array_slice($stored, 0, self::MAX_KEYS, true) as $name => $value) {
            // Other keys may be data themselves, e.g. a mail address
            if (\is_int($name) || preg_match('/^[A-Za-z_][A-Za-z0-9_.]{0,80}$/', $name) !== 1) {
                continue;
            }
            $shape[$name] = \is_array($value) ? self::shape($value, $depth + 1) : self::invented($name, $value);
        }

        return $shape;
    }

    /**
     * Records with the same fields under keys that are data themselves (article numbers, ids), or a plain list of
     * records.
     *
     * @param array<array-key, mixed> $value
     */
    private static function isListOfRecords(array $value): bool
    {
        $first = reset($value);
        if (!\is_array($first) || $first === []) {
            return false;
        }
        if (\count($value) === 1) {
            $key = array_key_first($value);

            // One entry only: "NV10200" or 0 is a number, "payment" a name
            return \is_int($key) || preg_match('/\d{2,}/', $key) === 1;
        }
        $fields = array_keys($first);
        foreach ($value as $record) {
            if (!\is_array($record) || \count(array_intersect($fields, array_keys($record))) < \count($fields) / 2) {
                return false;
            }
        }

        // Billing and delivery address have the same fields too, but names as keys
        return preg_grep('/^[a-z][A-Za-z_]*$/', array_map(strval(...), array_keys($value))) === [];
    }

    private static function invented(string $name, mixed $value): mixed
    {
        if ($value === null || \is_bool($value) || $value === '' || \in_array($value, [0, 1, '0', '1'], true)) {
            return $value;
        }
        $key = str_replace('_', '', strtolower((string) preg_replace('/^(?:billing_|shipping_|s(?=[A-Z]))/', '', $name)));
        if (str_contains($key, 'mail')) {
            return self::RECIPIENT;
        }
        if (isset(self::VALUES[$key])) {
            return self::VALUES[$key];
        }
        if (\is_int($value)) {
            return 1;
        }
        if (\is_float($value)) {
            return 19.95;
        }
        $text = \is_string($value) ? $value : '';

        return match (true) {
            preg_match('~^https?://~i', $text) === 1 || str_ends_with($key, 'url') || str_ends_with($key, 'link') => self::SHOP_LINK,
            preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d(:\d\d)?$/', $text) === 1 => self::date() . ' 10:15:00',
            preg_match('/^\d{4}-\d\d-\d\d$/', $text) === 1 => self::date(),
            preg_match('/^\d+[.,]\d+$/', $text) === 1 => '19.95',
            ctype_digit($text) => '1',
            default => 'Beispieltext',
        };
    }

    /**
     * Known values win over the structure of the stored data; every known entry of a list also gets the other fields
     * of the entry in the structure.
     *
     * @param array<array-key, mixed> $shape
     * @param array<array-key, mixed> $known
     *
     * @return array<array-key, mixed>
     */
    private static function merge(array $shape, array $known): array
    {
        if ($known !== [] && array_is_list($known)) {
            $entry = isset($shape[0]) && \is_array($shape[0]) ? $shape[0] : [];

            return array_map(static fn (mixed $value): mixed => \is_array($value) ? self::merge($entry, $value) : $value, $known);
        }
        foreach ($known as $name => $value) {
            $shape[$name] = \is_array($value) ? self::merge(\is_array($shape[$name] ?? null) ? $shape[$name] : [], $value) : $value;
        }

        return $shape;
    }

    /**
     * Variables of the templates the shop comes with.
     *
     * @return array<string, mixed>
     */
    private static function known(string $template, ?string $statusLabel, ?string $documentName): array
    {
        if (str_starts_with($template, self::STATE_PREFIX)) {
            return self::state($statusLabel);
        }
        if ($template === 'sORDERDOCUMENTS' || str_starts_with($template, self::DOCUMENT_PREFIX)) {
            return self::state(null) + ['orderNumber' => '20003', 'documentName' => $documentName ?? 'Rechnung'];
        }
        $person = ['salutation' => 'mr', 'firstname' => 'Max', 'lastname' => 'Mustermann'];

        return match ($template) {
            'sORDER' => self::order(),
            'sREGISTERCONFIRMATION' => $person + [
                'sMAIL' => self::RECIPIENT, 'email' => self::RECIPIENT, 'street' => self::STREET . ' 1', 'zipcode' => '12345', 'city' => 'Musterstadt',
            ],
            'sTELLAFRIEND' => [
                'sName' => 'Max Mustermann', 'sArticle' => 'Beispielartikel', 'sLink' => self::SHOP_LINK . 'beispielartikel',
                'sComment' => 'Schau dir das mal an!',
            ],
            'sNOSERIALS' => ['sArticleName' => 'Beispielsoftware (Download)', 'sMail' => self::RECIPIENT],
            'sVOUCHER' => ['customer' => 'Max Mustermann', 'user' => 'Erika Beispiel'],
            'sCANCELEDVOUCHER' => [
                'sVouchercode' => 'MUSTER123', 'sVouchervalue' => 15, 'sVouchervalidto' => date('Y-m-d', strtotime('+2 months')), 'sVouchervalidfrom' => null, 'sVoucherpercental' => 0,
            ],
            'sARTICLESTOCK' => [
                'sData' => ['count' => 2],
                'sJob' => ['articles' => [
                    ['ordernumber' => 'NV10001', 'name' => 'Beispielartikel', 'instock' => '2', 'stockmin' => '5'],
                    ['ordernumber' => 'NV10002', 'name' => 'Zweiter Beispielartikel', 'instock' => '0', 'stockmin' => '10'],
                ]],
            ],
            'sNEWSLETTERCONFIRMATION' => ['sUser' => $person + ['newsletter' => self::RECIPIENT]],
            'sOPTINNEWSLETTER' => ['sConfirmLink' => self::SHOP_LINK . 'newsletter/index/sConfirmation/muster', 'sUser' => $person + ['newsletter' => self::RECIPIENT]],
            'sOPTINVOTE' => ['sConfirmLink' => self::SHOP_LINK . 'beispielartikel?sConfirmation=muster', 'sArticle' => ['articleName' => 'Beispielartikel']],
            'sOPTINBLOGCOMMENT' => ['sConfirmLink' => self::SHOP_LINK . 'blog/beispiel?sConfirmation=muster', 'sArticle' => ['title' => 'Beispielbeitrag im Blog']],
            'sOPTINREGISTER', 'sOPTINREGISTERACCOUNTLESS' => $person + [
                'sConfirmLink' => self::SHOP_LINK . 'register/confirmValidation/sConfirmation/muster', 'sMAIL' => self::RECIPIENT, 'email' => self::RECIPIENT,
            ],
            'sARTICLEAVAILABLE' => ['sArticleLink' => self::SHOP_LINK . 'beispielartikel', 'sOrdernumber' => 'NV10001'],
            'sACCEPTNOTIFICATION' => ['sConfirmLink' => self::SHOP_LINK . 'beispielartikel?sConfirmation=muster', 'sArticleName' => 'Beispielartikel'],
            'sORDERSEPAAUTHORIZATION' => ['paymentInstance' => ['firstName' => 'Max', 'lastName' => 'Mustermann', 'orderNumber' => '20003']],
            'sCONFIRMPASSWORDCHANGE' => [
                'sUrlReset' => self::SHOP_LINK . 'account/resetPassword/hash/muster', 'sUrl' => self::SHOP_LINK . 'account/resetPassword', 'sKey' => 'muster',
                'user' => $person + ['email' => self::RECIPIENT],
            ],
            'sBIRTHDAY' => [
                'sUser' => $person + ['email' => self::RECIPIENT],
                'sVoucher' => ['code' => 'MUSTER123', 'value' => '5', 'percental' => '0', 'valid_from' => self::date(), 'valid_to' => self::date(30)],
            ],
            'sARTICLECOMMENT' => self::comment(),
            'sNUEVO5WITHDRAWAL', 'sNUEVO5WITHDRAWALSHOP' => ['withdrawal' => [
                'id' => 1, 'orderId' => 1, 'customerId' => 1, 'orderNumber' => '20003', 'name' => 'Max Mustermann', 'email' => self::RECIPIENT, 'scope' => 'partial',
                'positions' => [['number' => 'NV10001', 'name' => 'Beispielartikel', 'quantity' => 1]],
                'receivedAt' => self::date() . ' 10:15:00', 'receivedDate' => date('d.m.Y', (int) strtotime(self::date())), 'receivedTime' => '10:15:00', 'receiptSentAt' => null,
            ]],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function order(): array
    {
        $address = self::address('');

        return [
            'sOrderDetails' => [
                [
                    'articlename' => 'Beispielartikel', 'ordernumber' => 'NV10001', 'quantity' => '2', 'price' => '19,95', 'netprice' => '16.764705882353',
                    'amount' => '39,90', 'amountnet' => '33,53', 'modus' => '0', 'tax_rate' => '19', 'image' => ['src' => []],
                ],
                [
                    'articlename' => 'Zweiter Beispielartikel', 'ordernumber' => 'NV10002', 'quantity' => '1', 'price' => '9,95', 'netprice' => '8.3613445378151',
                    'amount' => '9,95', 'amountnet' => '8,36', 'modus' => '0', 'tax_rate' => '19', 'image' => ['src' => []],
                ],
            ],
            'billingaddress' => $address,
            'shippingaddress' => $address,
            'additional' => [
                'country' => ['countryname' => 'Deutschland', 'countryiso' => 'DE'],
                'countryShipping' => ['countryname' => 'Deutschland', 'countryiso' => 'DE'],
                'payment' => ['name' => 'invoice', 'description' => 'Rechnung', 'additionaldescription' => 'Du zahlst bequem nach Erhalt der Ware.'],
                'user' => ['email' => self::RECIPIENT, 'customernumber' => '20001'],
            ],
            'sTaxRates' => ['19.00' => 8.58],
            'sShippingCosts' => '3,90 EUR',
            'sAmount' => '53,75 EUR',
            'sAmountNumeric' => 53.75,
            'sAmountNet' => '45,17 EUR',
            'sAmountNetNumeric' => 45.17,
            'sOrderNumber' => '20003',
            'sOrderDay' => date('d.m.Y', (int) strtotime(self::date())),
            'sOrderTime' => '10:15',
            'sComment' => 'Bitte beim Nachbarn abgeben.',
            'sCurrency' => 'EUR',
            'sLanguage' => 1,
            'sSubShop' => 1,
            'sEsd' => null,
            'sNet' => false,
            'sPaymentTable' => [],
            'sDispatch' => ['id' => '1', 'name' => 'Standard Versand', 'description' => 'Lieferung in 2 bis 3 Werktagen'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function state(?string $statusLabel): array
    {
        return [
            'sOrder' => [
                'ordernumber' => '20003', 'order_number' => '20003', 'ordertime' => self::date() . ' 10:15:00',
                'status_description' => $statusLabel ?? 'In Bearbeitung', 'cleared_description' => $statusLabel ?? 'Offen',
                'payment_description' => 'Rechnung', 'dispatch_description' => 'Standard Versand', 'trackingcode' => '00340434161094000001',
                'currency' => 'EUR', 'invoice_amount' => '53.75', 'invoice_amount_net' => '45.17', 'invoice_shipping' => '3.90', 'invoice_shipping_net' => '3.28',
                'customer_email' => self::RECIPIENT, 'comment' => '',
            ],
            'sOrderDetails' => [
                ['articleordernumber' => 'NV10001', 'name' => 'Beispielartikel', 'quantity' => '2', 'price' => '19.95', 'invoice' => '39.90', 'modus' => '0', 'tax_rate' => '19'],
                ['articleordernumber' => 'NV10002', 'name' => 'Zweiter Beispielartikel', 'quantity' => '1', 'price' => '9.95', 'invoice' => '9.95', 'modus' => '0', 'tax_rate' => '19'],
            ],
            'sUser' => self::address('billing_') + self::address('shipping_') + [
                'email' => self::RECIPIENT, 'customernumber' => '20001', 'salutation' => 'mr', 'firstname' => 'Max', 'lastname' => 'Mustermann',
                'billing_country' => 'Deutschland', 'shipping_country' => 'Deutschland',
            ],
            'sDispatch' => ['id' => '1', 'name' => 'Standard Versand', 'description' => 'Lieferung in 2 bis 3 Werktagen'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function comment(): array
    {
        $context = self::state(null);
        $article = ['modus' => '0', 'image_small' => ''];

        return [
            'sOrder' => $context['sOrder'],
            'sUser' => $context['sUser'],
            'sArticles' => [
                $article + ['articleordernumber' => 'NV10001', 'name' => 'Beispielartikel', 'articlename' => 'Beispielartikel', 'link' => self::SHOP_LINK . 'beispielartikel', 'link_rating_tab' => self::SHOP_LINK . 'beispielartikel?jumpTab=rating'],
                $article + ['articleordernumber' => 'NV10002', 'name' => 'Zweiter Beispielartikel', 'articlename' => 'Zweiter Beispielartikel', 'link' => self::SHOP_LINK . 'zweiter-beispielartikel', 'link_rating_tab' => self::SHOP_LINK . 'zweiter-beispielartikel?jumpTab=rating'],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function address(string $prefix): array
    {
        $address = [];
        foreach (['company' => 'Muster GmbH', 'department' => '', 'salutation' => 'mr', 'title' => '', 'firstname' => 'Max', 'lastname' => 'Mustermann',
            'street' => self::STREET . ' 1', 'streetnumber' => '', 'zipcode' => '12345', 'city' => 'Musterstadt', 'phone' => '01234 567890', 'ustid' => ''] as $name => $value) {
            $address[$prefix . $name] = $value;
        }

        return $address;
    }

    private static function date(int $days = 0): string
    {
        return date('Y-m-d', time() + $days * 86400);
    }
}
