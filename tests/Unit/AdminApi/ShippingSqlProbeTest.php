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

use Nuevo5\AdminApi\Shipping\SqlProbe;
use PDOException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * MySQL can cut off a subquery at the time limit without an error; the trial must not take that for a result.
 */
class ShippingSqlProbeTest extends TestCase
{
    public function testLateResultCountsAsTimeout(): void
    {
        $inTime = new ReflectionMethod(SqlProbe::class, 'inTime');
        static::assertSame('1', $inTime->invoke(null, static fn (): string => '1'));

        try {
            $inTime->invoke(null, static function (): bool {
                usleep(SqlProbe::TIME_LIMIT * 1_000_000 + 10_000);

                return false;
            });
            static::fail('A result after the time limit was accepted.');
        } catch (PDOException $exception) {
            static::assertSame(3024, $exception->errorInfo[1] ?? null);
        }
    }
}
