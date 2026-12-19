<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Components\HttpCache;

use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use PHPUnit\Framework\TestCase;
use Shopware\Components\HttpCache\AppCache;
use Shopware\Kernel;
use Symfony\Component\DependencyInjection\ContainerInterface;

class AppCacheTest extends TestCase
{
    public function testCheckSltCookie(): void
    {
        $kernel = static::createStub(Kernel::class);
        $kernel->method('getCacheDir')->willReturn('\tmp');
        $kernel->method('getContainer')->willReturn(static::createStub(ContainerInterface::class));
        $kernel->method('handle')->willReturn(new Enlight_Controller_Response_ResponseTestCase());

        $appCache = new AppCache(
            $kernel,
            [
                'ignored_url_parameters' => [],
                'lookup_optimization' => true,
            ]
        );

        $request = new Enlight_Controller_Request_RequestTestCase(
            [],
            [],
            [],
            [],
            [],
            [
                'REQUEST_URI' => '/backend/',
            ],
        );

        $request->setCookie('slt', '');

        $appCache->handle($request);

        static::assertEquals('slt', $request->cookies->get('nocache'));
    }

    /**
     * nuevo5: a response the shop marked with no-store (article preview) keeps it; others get no-cache only.
     */
    public function testNoStoreOfTheShopIsKept(): void
    {
        $cacheDir = sys_get_temp_dir() . '/nuevo5-appcache-test-' . bin2hex(random_bytes(4));
        foreach (['no-store, private' => true, 'private' => false] as $cacheControl => $noStore) {
            $response = new Enlight_Controller_Response_ResponseTestCase();
            $response->headers->set('Cache-Control', $cacheControl);
            $kernel = static::createStub(Kernel::class);
            $kernel->method('getCacheDir')->willReturn($cacheDir);
            $kernel->method('getContainer')->willReturn(static::createStub(ContainerInterface::class));
            $kernel->method('handle')->willReturn($response);

            $appCache = new AppCache($kernel, ['ignored_url_parameters' => [], 'lookup_optimization' => true]);
            $request = new Enlight_Controller_Request_RequestTestCase([], [], [], [], [], ['REQUEST_URI' => '/articlepreview', 'REQUEST_METHOD' => 'GET']);

            $result = $appCache->handle($request);

            static::assertTrue($result->headers->hasCacheControlDirective('no-cache'), $cacheControl);
            static::assertSame($noStore, $result->headers->hasCacheControlDirective('no-store'), $cacheControl);
        }
    }
}
