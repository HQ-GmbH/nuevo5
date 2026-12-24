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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Components\HttpCache;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Shopware\Components\HttpCache\Store;
use Symfony\Component\HttpFoundation\Request;

class StoreTest extends TestCase
{
    private Store $httpCacheStore;

    public function setUp(): void
    {
        $this->httpCacheStore = new Store(
            'test',
            [],
            true,
            [          // Set of parameters that must be ignored in the url
                'foo',
                '_foo',
                '__foo',
            ]
        );
    }

    /**
     * @return array<array{originalURL: string, expectedURL: string}>
     */
    public static function provideUrls(): array
    {
        return [
            [
                'originalURL' => 'http://example.com',
                'expectedURL' => 'http://example.com/',
            ],
            [
                'originalURL' => 'http://example.com/',
                'expectedURL' => 'http://example.com/',
            ],
            [
                'originalURL' => 'http://example.com/category',
                'expectedURL' => 'http://example.com/category',
            ],
            [
                'originalURL' => 'http://example.com/category/',
                'expectedURL' => 'http://example.com/category/',
            ],
            [
                'originalURL' => 'http://example.com/?a=a&a=1',
                'expectedURL' => 'http://example.com/?a=1',
            ],
            [
                'originalURL' => 'http://example.com/category/?a=a&a=1',
                'expectedURL' => 'http://example.com/category/?a=1',
            ],
            [
                'originalURL' => 'http://example.com?z=a&a=a',
                'expectedURL' => 'http://example.com/?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/category?z=a&a=a',
                'expectedURL' => 'http://example.com/category?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com?Z=a&z=a',
                'expectedURL' => 'http://example.com/?Z=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/category/?Z=a&z=a',
                'expectedURL' => 'http://example.com/category/?Z=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/?cars[0]=Saab&cars[1]=Audi&colors[0]=red&colors[1]=red&colors[2]=blue&foo=1',
                'expectedURL' => 'http://example.com/?cars[0]=Saab&cars[1]=Audi&colors[0]=red&colors[1]=red&colors[2]=blue',
            ],
            [
                'originalURL' => 'http://example.com/category/sub/?cars[0]=Saab&cars[1]=Audi&colors[0]=red&colors[1]=red&colors[2]=blue&foo=1',
                'expectedURL' => 'http://example.com/category/sub/?cars[0]=Saab&cars[1]=Audi&colors[0]=red&colors[1]=red&colors[2]=blue',
            ],
            [
                'originalURL' => 'http://example.com/foo?foo',
                'expectedURL' => 'http://example.com/foo',
            ],
            [
                'originalURL' => 'http://example.com/foo/?foo',
                'expectedURL' => 'http://example.com/foo/',
            ],
            [
                'originalURL' => 'http://example.com?foo=bar',
                'expectedURL' => 'http://example.com/',
            ],
            [
                'originalURL' => 'http://example.com/category?foo=bar',
                'expectedURL' => 'http://example.com/category',
            ],
            [
                'originalURL' => 'http://example.com?_foo=bar',
                'expectedURL' => 'http://example.com/',
            ],
            [
                'originalURL' => 'http://example.com?__foo=bar',
                'expectedURL' => 'http://example.com/',
            ],
            [
                'originalURL' => 'http://example.com/?foo&z=a&a=a',
                'expectedURL' => 'http://example.com/?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/category.html?foo&z=a&a=a',
                'expectedURL' => 'http://example.com/category.html?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/?foo=bar&z=a&a=a',
                'expectedURL' => 'http://example.com/?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/category/sub?foo=bar&z=a&a=a',
                'expectedURL' => 'http://example.com/category/sub?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/?_foo=bar&z=a&a=a',
                'expectedURL' => 'http://example.com/?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/category?_foo=bar&z=a&a=a',
                'expectedURL' => 'http://example.com/category?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com?__foo=bar&z=a&a=a',
                'expectedURL' => 'http://example.com/?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/somecategory?__foo=bar&z=a&a=a',
                'expectedURL' => 'http://example.com/somecategory?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com?z=a&foo=bar&a=a',
                'expectedURL' => 'http://example.com/?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/somecategory?z=a&foo=bar&a=a',
                'expectedURL' => 'http://example.com/somecategory?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/?z=a&a=a&foo=bar',
                'expectedURL' => 'http://example.com/?a=a&z=a',
            ],
            [
                'originalURL' => 'http://example.com/somecategory/?z=a&a=a&foo=bar',
                'expectedURL' => 'http://example.com/somecategory/?a=a&z=a',
            ],
        ];
    }

    /**
     * nuevo5: a shop in a subdirectory uses the same entry with and without the parameters of advertising
     */
    public function testParametersOfAdvertisingInASubdirectory(): void
    {
        $server = ['SCRIPT_NAME' => '/shop/shopware.php', 'SCRIPT_FILENAME' => '/var/www/shop/shopware.php'];
        $method = (new ReflectionClass($this->httpCacheStore))->getMethod('generateCacheKey');
        $keys = array_map(
            fn (string $query): string => $method->invoke($this->httpCacheStore, Request::create('http://example.com/shop/category/' . $query, 'GET', [], [], [], $server)),
            ['', '?foo=bar']
        );

        static::assertSame($keys[0], $keys[1]);
    }

    /**
     * @see Store::generateCacheKey
     */
    #[DataProvider('provideUrls')]
    public function testGenerateCacheKey(string $originalURL, string $expectedURL): void
    {
        $originalRequest = Request::create($originalURL);
        $method = (new ReflectionClass($this->httpCacheStore))->getMethod('generateCacheKey');

        static::assertSame(
            'md' . hash('sha256', $expectedURL),
            $method->invokeArgs($this->httpCacheStore, [$originalRequest])
        );
    }

    /**
     * @see Store::verifyIgnoredParameters
     */
    #[DataProvider('provideUrls')]
    public function testVerifyIgnoredParameters(string $originalURL, string $expectedURL): void
    {
        $originalRequest = Request::create($originalURL);
        $method = (new ReflectionClass($this->httpCacheStore))->getMethod('verifyIgnoredParameters');

        static::assertSame(
            $expectedURL,
            $method->invokeArgs($this->httpCacheStore, [$originalRequest])
        );
    }
}
