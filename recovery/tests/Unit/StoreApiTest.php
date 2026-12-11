<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Licensed under the GNU Affero General Public License, version 3, including
 * the additional permission under section 7 stated in license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Shopware\Recovery\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Common\HttpClient\Client;
use Shopware\Recovery\Update\StoreApi;

class StoreApiTest extends TestCase
{
    public function testEmptyEndpointSendsNoRequest(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects(static::never())->method('post');
        $client->expects(static::never())->method('get');

        $storeApi = new StoreApi($client, '');

        static::assertSame([], $storeApi->getProductsByNames(['SwagExample']));
        static::assertSame([], $storeApi->getProductsByNamesAndVersion(['SwagExample'], 5720));
    }

    public function testUpdateConfigContainsNoStoreEndpoint(): void
    {
        $config = (string) file_get_contents(__DIR__ . '/../../update/config/config.php');

        static::assertStringContainsString("'storeapi.endpoint' => '',", $config);
        static::assertStringNotContainsString('store.shopware', $config);
    }
}
