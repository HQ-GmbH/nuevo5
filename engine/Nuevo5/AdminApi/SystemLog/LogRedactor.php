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

namespace Nuevo5\AdminApi\SystemLog;

/**
 * Makes personal data, credentials and keys in texts of the log files unreadable (docs/backend/system-info.md).
 *
 * Works on patterns: names of fields (password, token, street …), the shape of a value (e-mail address, IP address,
 * IBAN, card number, long random texts) and places that quote input (SQL errors, arguments in stack traces). A name in
 * the middle of a sentence cannot be recognized; the page and the documentation say so. If a pattern fails, the whole
 * text is withheld.
 */
final class LogRedactor
{
    public const MASK = '***';

    /**
     * Longer texts are cut first, so that a damaged file does not cost minutes.
     */
    public const MAX_LENGTH = 100000;

    private const SECRET_NAMES = 'passwor[dt]|passwd|passphrase|pwd|secret|token|api[_-]?key|access[_-]?key|private[_-]?key|authorization|cookie|session|csrf|iban|hash|signature|credential|salt';

    /**
     * Whose data it is, before the name of a personal field: "billing_street", "shippingFirstname".
     */
    private const OWNERS = '(?:(?:billing|shipping|delivery|invoice|customer|recipient)[_-]?(?:address)?[_-]?)';

    private const PERSONAL_NAMES = self::OWNERS . '?(?:user|user[_-]?name|login|first[_-]?name|last[_-]?name|full[_-]?name|surname|street|street[_-]?number|address|additional[_-]?address[_-]?line[_-]?\d?|zip|zip[_-]?code|postal[_-]?code|city|phone|telephone|fax|mobile|birthday|birth[_-]?date|e?-?mail|email[_-]?address|company|vat[_-]?id|ustid|customer[_-]?number|bic|bank[_-]?code|account[_-]?(?:number|holder)|card[_-]?number|cvc|cvv|ip|ip[_-]?address|remote[_-]?addr|client[_-]?ip)|' . self::OWNERS . 'name';

    /**
     * The value behind a name: quoted (also escaped within JSON, also cut off), a list or object, or a single word.
     */
    private const VALUE = '(?:\\\\+"(?:(?!\\\\+").)*+(?:\\\\+")?|"(?:[^"\\\\]|\\\\.)*+"?|\'(?:[^\'\\\\]|\\\\.)*+\'?|(?<nested>\{(?:[^{}]++|(?&nested))*+\}?|\[(?:[^\[\]]++|(?&nested))*+\]?)|[^\s,;&}\])"\']++)';

    /**
     * Pattern and what takes its place.
     */
    private const PATTERNS = [
        // user:password@ in addresses
        '~(://)[^\s/"\']{1,255}@~u' => '$1' . self::MASK . '@',
        '/\b(Bearer|Basic|Digest)\s+[\w.+\/=~-]{8,}/iu' => '$1 ' . self::MASK,
        // Secret of a webhook
        '/\bwhsec_[\w+\/=-]{8,}/u' => self::MASK,
        // JSON Web Token
        '/\beyJ[\w-]{5,}(?:\.[\w-]+){1,2}/u' => self::MASK,
        '/(?<![\w.-])([\w.\[-]{0,40}?(?:' . self::SECRET_NAMES . ')[\w.\]-]{0,40})(\\\\*["\']?\s{0,3}(?:=>|[:=])\s{0,3})' . self::VALUE . '/isu' => '$1$2' . self::MASK,
        '/(?<![\w.-])(' . self::PERSONAL_NAMES . ')(\\\\*["\']?\s{0,3}(?:=>|[:=])\s{0,3})' . self::VALUE . '/isu' => '$1$2' . self::MASK,
        // Query strings hold search terms, e-mail addresses and tokens
        '~((?:https?:\\\\?/|/)[^\s"\'<>?]{1,2000})\?[^\s"\'<>)]+~iu' => '$1?' . self::MASK,
        // SQL errors and statements quote input
        '/(Duplicate entry |value: ?|(?:<>|[=<>]|\bLIKE)\s*)\'(?:[^\'\\\\]|\\\\.)*+\'?/iu' => '$1\'' . self::MASK . '\'',
        '/(\bVALUES\s*)\((?:[^()\']++|\'(?:[^\'\\\\]|\\\\.)*+\'?)*+\)?/iu' => '$1(' . self::MASK . ')',
        '/(\bwith params )\[(?:[^\]]*+)\]?/iu' => '$1[' . self::MASK . ']',
        '/(\bIN\s*\(\s*)\'[^)]*+/iu' => '$1\'' . self::MASK . '\'',
        // E-mail address, also encoded for an address
        '/[\p{L}\p{N}._%+-]{1,64}(?:@|%40)[\p{L}\p{N}.-]{1,190}\.\p{L}{2,}/u' => self::MASK,
        // IBAN
        '/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){3,7}(?: ?[A-Z0-9]{1,3})?\b/u' => self::MASK,
        '/(?<![\w.])(?:\d{1,3}\.){3}\d{1,3}(?![\w.]\d)/u' => self::MASK,
        // International phone number
        '/(?<![\w.:+-])(?:\+|00)[1-9][\d \/().-]{6,18}\d/u' => self::MASK,
        '/(?<![\w-])[0-9a-f]{32,}(?![\w-])/iu' => self::MASK,
        // Random text with upper and lower case letters and digits, e.g. a key
        '/(?<![\w-])(?=[\w-]*[a-z])(?=[\w-]*[A-Z])(?=[\w-]*\d)[\w-]{40,}={0,2}/u' => self::MASK,
    ];

    private readonly string $rootDir;

    public function __construct(string $rootDir)
    {
        $this->rootDir = rtrim($rootDir, '/');
    }

    public function text(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        if (mb_strlen($text) > self::MAX_LENGTH) {
            $text = mb_substr($text, 0, self::MAX_LENGTH) . ' …';
        }
        if ($this->rootDir !== '') {
            $text = str_replace([$this->rootDir . '/', str_replace('/', '\\/', $this->rootDir . '/')], '', $text);
        }

        $result = preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
        if ($result !== null) {
            // Arguments in stack traces: "#3 file.php(12): Class->method('value', 5)"
            $result = preg_replace_callback(
                // One frame, up to the next one; within JSON the line break is written as \n
                '/#\d+ (?:(?!\\\\n#\d)[^\n])*+/u',
                // An argument ends at a quote before a comma or bracket: it may hold quotes itself
                static fn (array $match): string => preg_replace("/(?<=[(\\s,])'(?:.*?'(?:\\.\\.\\.)?(?=,\\s|\\)|$)|.*$)/su", "'" . self::MASK . "'", $match[0]) ?? self::MASK,
                $result
            );
        }
        if ($result !== null) {
            $result = preg_replace_callback('/(?<![\w:.])[0-9a-f:]{3,39}(?![\w:])/iu', static fn (array $match): string => substr_count($match[0], ':') > 1 && filter_var($match[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? self::MASK : $match[0], $result);
        }
        if ($result !== null) {
            $result = preg_replace_callback('/(?<![\d.-])\d(?:[ -]?\d){12,18}(?![\d.-])/u', static fn (array $match): string => self::isCardNumber($match[0]) ? self::MASK : $match[0], $result);
        }

        return $result ?? self::MASK;
    }

    /**
     * Value of a decoded context: like text(), and everything below a name of a secret or personal field is masked.
     */
    public function value(mixed $value, string $name = ''): mixed
    {
        if ($name !== '' && $value !== null && $value !== '' && $value !== [] && self::isSensitive($name)) {
            return self::MASK;
        }
        if (\is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                $result[\is_string($key) ? $this->text($key) : $key] = $this->value($item, \is_string($key) ? $key : $name);
            }

            return $result;
        }

        return \is_string($value) ? $this->text($value) : $value;
    }

    public static function isSensitive(string $name): bool
    {
        return preg_match('/' . self::SECRET_NAMES . '/i', $name) === 1 || preg_match('/^(?:' . self::PERSONAL_NAMES . ')$/i', $name) === 1;
    }

    /**
     * Check digit of card numbers (Luhn), so that ordinary long numbers stay readable.
     */
    private static function isCardNumber(string $text): bool
    {
        $digits = strrev((string) preg_replace('/\D/', '', $text));
        $sum = 0;
        for ($index = 0, $length = \strlen($digits); $index < $length; ++$index) {
            $digit = (int) $digits[$index] * ($index % 2 === 0 ? 1 : 2);
            $sum += $digit > 9 ? $digit - 9 : $digit;
        }

        return $sum % 10 === 0;
    }
}
