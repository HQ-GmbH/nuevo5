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

use DateTimeImmutable;

/**
 * Text of the DATEV export as code and values, stored next to the German text: entries of the log
 * (s_nuevo5_datev_log.message) and hints at documents. The backend translates it, this class does so for the English
 * handover protocol. Texts from before the codes were stored, and codes that are not known here, stay in German.
 */
final class LogMessage
{
    public const SETTINGS = 'settings';

    public const UNLOCK = 'unlock';

    public const CANCELLED = 'cancelled';

    public const DELETED = 'deleted';

    public const FAILED = 'failed';

    public const FINALIZE = 'finalize';

    public const CONFIRMATION = 'confirmation';

    public const OSS_RATE = 'oss_rate';

    public const OSS_ON = 'oss_on';

    public const OSS_OFF = 'oss_off';

    public const OSS_CUSTOMER_GROUP = 'oss_customer_group';

    /**
     * Hint at a document: the date on it is not the day it was created
     */
    public const PRINTED_DATE = 'printed_date';

    /**
     * Names of the shop itself as the user of an entry
     */
    public const USER_CONSOLE = 'Konsole';

    public const USER_CLEANUP = 'Automatisches Aufräumen';

    private const USERS_EN = [self::USER_CONSOLE => 'Console', self::USER_CLEANUP => 'Automatic cleanup'];

    private const TEXTS_EN = [
        self::SETTINGS => 'Changed: {fields}',
        self::UNLOCK => '{count} documents released. Reason: {reason}',
        self::CANCELLED => 'Run {run}, period {from} to {to}: cancelled after {processed} of {total} documents.',
        self::DELETED => 'Run {run}, period {from} to {to}: deleted after {processed} of {total} documents.',
        self::FAILED => 'Run {run}, period {from} to {to}: {text}',
        self::FINALIZE => 'Period {from} to {to}, {files}',
        self::CONFIRMATION => 'Import on {on} confirmed by {by}: {reported}',
        self::OSS_RATE => '{country}, tax group {taxGroup}: {rate} % applied ({created} new, {updated} changed, {own} own ones unchanged)',
        self::OSS_ON => 'Apply OSS: {count} suggested tax rules switched on',
        self::OSS_OFF => 'No longer apply OSS: {count} suggested tax rules switched off',
        self::OSS_CUSTOMER_GROUP => 'New customer group {group}: {count} suggested tax rules created',
        self::PRINTED_DATE => 'The date on the document is {printed}. Period and booking go by the day it was created, {created}.',
    ];

    private const KINDS_EN = ['documents' => 'documents', 'bookings' => 'bookings', 'balance' => 'balance', 'debit' => 'debit', 'credit' => 'credit'];

    /**
     * @param array<mixed>|null $message array{code: string, values: array<string, scalar|null>}
     */
    public static function text(?array $message, string $german, string $language): string
    {
        $code = \is_string($message['code'] ?? null) ? $message['code'] : '';
        $text = $language === 'en' ? self::TEXTS_EN[$code] ?? null : null;
        if ($text === null) {
            return $german;
        }
        $values = \is_array($message['values'] ?? null) ? $message['values'] : [];
        if ($code === self::CONFIRMATION) {
            $reported = [];
            if (isset($values['count'])) {
                $reported[] = $values['count'] . ' ' . (self::KINDS_EN[$values['countKind'] ?? ''] ?? '');
            }
            if (isset($values['sumCents'])) {
                $reported[] = (self::KINDS_EN[$values['sumKind'] ?? ''] ?? '') . ' ' . number_format((int) $values['sumCents'] / 100, 2) . ' EUR';
            }
            $values['reported'] = implode(', ', $reported);
        }
        $replace = [];
        foreach ($values as $name => $value) {
            $value = \is_scalar($value) ? (string) $value : '';
            $isDate = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1;
            $replace['{' . $name . '}'] = $isDate ? (new DateTimeImmutable($value))->format('d/m/Y') : $value;
        }

        return strtr($text, $replace);
    }

    public static function user(string $name, string $language): string
    {
        return $language === 'en' ? self::USERS_EN[$name] ?? $name : $name;
    }
}
