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

namespace Shopware\Tests\Unit\Components\Datev;

use Nuevo5\Components\Datev\LogMessage;
use PHPUnit\Framework\TestCase;

class LogMessageTest extends TestCase
{
    public function testTranslatesKnownCodesOnly(): void
    {
        $message = ['code' => LogMessage::CANCELLED, 'values' => ['run' => 4, 'from' => '2026-12-01', 'to' => '2026-12-31', 'processed' => 2, 'total' => 9]];
        static::assertSame('Run 4, period 01/12/2026 to 31/12/2026: cancelled after 2 of 9 documents.', LogMessage::text($message, 'Lauf 4', 'en'));
        static::assertSame('Lauf 4', LogMessage::text($message, 'Lauf 4', 'de'));
        static::assertSame('Alt', LogMessage::text(null, 'Alt', 'en'));
        static::assertSame('Neu', LogMessage::text(['code' => 'other', 'values' => []], 'Neu', 'en'));
    }

    public function testConfirmation(): void
    {
        $values = ['on' => '2027-01-05', 'by' => 'Kanzlei', 'countKind' => 'bookings', 'count' => 12, 'sumKind' => 'debit', 'sumCents' => 123450];
        static::assertSame('Import on 05/01/2027 confirmed by Kanzlei: 12 bookings, debit 1,234.50 EUR', LogMessage::text(['code' => LogMessage::CONFIRMATION, 'values' => $values], '', 'en'));
        static::assertSame('Import on 05/01/2027 confirmed by Kanzlei: 12 bookings', LogMessage::text(['code' => LogMessage::CONFIRMATION, 'values' => ['sumCents' => null] + $values], '', 'en'));
    }

    public function testNamesOfTheShopItself(): void
    {
        static::assertSame(['Console', 'Konsole', 'Meier'], [LogMessage::user('Konsole', 'en'), LogMessage::user('Konsole', 'de'), LogMessage::user('Meier', 'en')]);
    }
}
