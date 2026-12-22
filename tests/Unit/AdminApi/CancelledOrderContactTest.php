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

namespace Shopware\Tests\Unit\AdminApi;

use InvalidArgumentException;
use Nuevo5\AdminApi\Order\CancelledOrderContact;
use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\Core\BasketsReport;
use Nuevo5\AdminApi\Report\Core\CancelledOrdersReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CancelledOrderContactTest extends TestCase
{
    /**
     * @param list<string> $sent
     * @param list<string> $possible
     */
    #[DataProvider('comments')]
    public function testMarksOfTheClassicModuleAreUnderstood(string $comment, array $sent, array $possible, string $rest): void
    {
        static::assertSame($sent, CancelledOrderContact::sent($comment));
        static::assertSame($possible, CancelledOrderContact::possible($sent));
        static::assertSame($rest, CancelledOrderContact::commentWithoutMarks($comment));
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>, string}>
     */
    public static function comments(): iterable
    {
        yield 'nothing' => ['', [], ['question', 'voucher'], ''];
        yield 'question' => ['Frage gesendet', ['question'], ['voucher'], ''];
        yield 'voucher of the classic module' => [' Gutschein gesendet', ['voucher'], [], ''];
        yield 'both' => ['Frage gesendet Gutschein gesendet', ['question', 'voucher'], [], ''];
        yield 'note' => ['Bitte anrufen Frage gesendet', ['question'], ['voucher'], 'Bitte anrufen'];
    }

    public function testUnknownKindsOfReportsAreRefused(): void
    {
        $source = static::createStub(AnalyticsSource::class);
        static::assertSame('baskets-daily', (new BasketsReport($source, 'baskets-daily'))->name());
        static::assertSame([['canceledorder', 'read']], (new CancelledOrdersReport($source, 'cancelled-orders-monthly'))->rights());
        $this->expectException(InvalidArgumentException::class);
        /* @phpstan-ignore argument.type */
        new BasketsReport($source, 'baskets-hourly');
    }
}
