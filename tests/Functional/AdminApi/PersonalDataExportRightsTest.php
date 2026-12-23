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

namespace Shopware\Tests\Functional\AdminApi;

use Nuevo5\AdminApi\ListExport\ListExportRuns;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Exporting customers, orders and cancelled orders needs a right of its own, not only the one to read the list.
 */
class PersonalDataExportRightsTest extends TestCase
{
    use AdminApiBehaviour;

    #[DataProvider('lists')]
    public function testReadingIsNotEnoughToExport(string $list, string $resource): void
    {
        $this->signInWithPrivileges([$resource => ['read']]);
        $this->requestJson(200, 'GET', '/v1' . $list . '?limit=1');
        $this->requestJson(403, 'POST', '/v1/list-exports', ['list' => $list]);

        $this->signInWithPrivileges([$resource => ['read', 'export']]);
        $export = $this->requestJson(201, 'POST', '/v1/list-exports', ['list' => $list]);
        $this->getContainer()->get(ListExportRuns::class)->delete((int) $export['id']);

        $this->signInWithPrivileges([$resource => ['export']]);
        $this->requestJson(403, 'POST', '/v1/list-exports', ['list' => $list]);
    }

    /**
     * The figures of cancelled orders are sums without personal data: the right to read them is enough.
     */
    public function testFiguresNeedNoRightToExport(): void
    {
        $this->signInWithPrivileges(['canceledorder' => ['read']]);
        foreach (['cancelled-orders-monthly', 'cancelled-payment-methods', 'exit-pages'] as $report) {
            static::assertSame(200, $this->request('GET', '/v1/reports/' . $report . '/export?from=2001-03-01&to=2001-03-31')->getStatusCode(), $report);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lists(): iterable
    {
        yield 'customers' => ['/customers', 'customer'];
        yield 'orders' => ['/orders', 'order'];
        yield 'cancelled orders' => ['/orders/cancelled', 'canceledorder'];
    }
}
