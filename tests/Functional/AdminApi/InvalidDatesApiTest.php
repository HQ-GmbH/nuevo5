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

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Dates that are none get an answer that names the field, in every module.
 */
class InvalidDatesApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const DAY = "2026-01-01\x00";

    public function testAddresses(): void
    {
        $this->signIn();
        $order = $this->id('SELECT MIN(id) FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1');
        $day = rawurlencode(self::DAY);
        foreach ([
            '/v1/orders?filter[orderTime][gte]=' . $day,
            '/v1/customers?filter[firstLogin][gte]=' . $day,
            '/v1/mail-log?filter[sentAt][lte]=' . $day,
            '/v1/customers/1/orders/chart?from=' . $day,
            '/v1/articles/3/statistic?to=' . $day,
            '/v1/orders/' . $order . '/documents/preview?typeId=1&displayDate=' . $day,
        ] as $path) {
            $status = $this->request('GET', $path)->getStatusCode();
            static::assertContains($status, [400, 422], $path);
        }
    }

    public function testForms(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $order = $this->id('SELECT MIN(id) FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1');
        $cancellation = $this->id("SELECT id FROM s_core_documents WHERE `key` = 'cancellation'");
        foreach ([
            ['POST', '/v1/banners', ['validFrom' => self::DAY]],
            ['POST', '/v1/articles', ['releaseDate' => self::DAY]],
            ['POST', '/v1/newsletters', ['scheduledAt' => self::DAY]],
            ['POST', '/v1/vouchers', ['validFrom' => self::DAY]],
            ['PUT', '/v1/customers/1', ['birthday' => self::DAY]],
            ['PUT', '/v1/orders/' . $order, ['clearedDate' => self::DAY]],
            ['POST', '/v1/orders/' . $order . '/corrections', ['typeId' => $cancellation, 'invoiceId' => 1, 'state' => '', 'displayDate' => self::DAY]],
            ['POST', '/v1/orders/' . $order . '/corrections/preview', ['typeId' => $cancellation, 'invoiceId' => 1, 'state' => '', 'displayDate' => self::DAY]],
            ['POST', '/v1/customer-streams', ['name' => 'N5', 'static' => true, 'freezeUp' => "2099-01-01T00:00:00+00:00\x00"]],
            ['POST', '/v1/integration-tokens', ['name' => 'N5', 'roleId' => 1, 'expiresAt' => self::DAY]],
            ['POST', '/v1/datev/runs', ['from' => self::DAY, 'to' => self::DAY]],
        ] as [$method, $path, $body]) {
            $status = $this->request($method, $path, $body)->getStatusCode();
            static::assertContains($status, [400, 409, 422], $path);
        }
    }

    private function id(string $sql): int
    {
        return (int) $this->getContainer()->get(Connection::class)->fetchOne($sql);
    }
}
