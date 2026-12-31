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

use ArrayObject;
use Closure;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use LogicException;
use Nuevo5\Components\Http\ProxyHeaders;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\CookieBundle\CookieGroupCollection;
use Shopware\Bundle\CookieBundle\Services\CookieRemoveHandler;
use Shopware\Bundle\CookieBundle\Structs\CookieGroupStruct;
use Shopware\Bundle\CookieBundle\Structs\CookieStruct;
use Shopware\Components\HttpCache\AppCache;
use Shopware\Components\HttpCache\Store;
use Shopware\Components\Privacy\CookieRemoveSubscriber;
use Shopware\Kernel;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use TypeError;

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
     * nuevo5: the cache removes the headers of unknown servers, the system check still sees what they sent.
     */
    public function testHeadersOfAnUnknownServerInFrontAreKnownToTheSystemCheck(): void
    {
        $received = null;
        $kernel = static::createStub(Kernel::class);
        $kernel->method('getCacheDir')->willReturn(sys_get_temp_dir());
        $kernel->method('getContainer')->willReturn(static::createStub(ContainerInterface::class));
        $kernel->method('handle')->willReturnCallback(static function (Request $request) use (&$received): Response {
            $received = $request;

            return new Response();
        });
        $request = Request::create('http://shop.example/backend/', server: [
            'REMOTE_ADDR' => '192.0.2.10',
            'HTTP_FORWARDED' => 'proto=https',
            'HTTP_X_FORWARDED_HOST' => 'www.shop.example',
        ]);

        (new AppCache($kernel, ['ignored_url_parameters' => [], 'lookup_optimization' => true]))->handle($request);

        static::assertInstanceOf(Request::class, $received);
        static::assertNull($received->headers->get('X-Forwarded-Host'));
        $sent = ProxyHeaders::of($received);
        static::assertSame(['https', 'www.shop.example', false], [$sent->forwardedProtocol, $sent->host, $sent->isHostTrusted]);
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

    /**
     * The browser gets an unchanged page only once, also if the web server marks the entity tag of a compressed answer.
     */
    public function testUnchangedPageIsNotSentAgain(): void
    {
        $page = 'price 10';
        $cache = $this->createCache(static function () use (&$page): Response {
            return new Response($page, 200, ['Cache-Control' => 'public, s-maxage=100', 'X-Shopware-Cache-Id' => ';a1;']);
        });

        $first = $cache->handle($this->createPageRequest());
        $tag = (string) $first->headers->get('ETag');
        static::assertSame('miss', $first->headers->get(AppCache::STATE_HEADER));
        static::assertStringStartsWith('W/"', $tag);
        static::assertSame('no-cache, private', $first->headers->get('Cache-Control'));

        foreach ([$tag, substr($tag, 0, -1) . '-gzip"', '"other", ' . substr($tag, 0, -1) . '-br"'] as $known) {
            $again = $cache->handle($this->createPageRequest([], $known));
            static::assertSame(304, $again->getStatusCode(), $known);
            static::assertSame('hit', $again->headers->get(AppCache::STATE_HEADER));
            static::assertSame('no-cache, private', $again->headers->get('Cache-Control'));
        }

        $page = 'price 12';
        // As for another currency: other key, other content
        $changed = $cache->handle($this->createPageRequest(['currency' => '2'], $tag));
        static::assertSame(200, $changed->getStatusCode());
        static::assertSame('price 12', $changed->getContent());
    }

    public function testPageWithNoStoreGetsNoEntityTag(): void
    {
        $cache = $this->createCache(static fn (): Response => new Response('account', 200, ['Cache-Control' => 'no-store, private']));

        $response = $cache->handle($this->createPageRequest());

        static::assertFalse($response->headers->has('ETag'));
        static::assertSame('pass', $response->headers->get(AppCache::STATE_HEADER));
    }

    public function testNoCacheTagsAreComparedAsAWhole(): void
    {
        $calls = 0;
        $cache = $this->createCache(static function () use (&$calls): Response {
            return new Response('page ' . ++$calls, 200, ['Cache-Control' => 'public, s-maxage=100', 'x-shopware-allow-nocache' => 'checkout-1']);
        });
        $cache->handle($this->createPageRequest());

        static::assertSame('page 1', $cache->handle($this->createPageRequest(['nocache' => 'checkout-10']))->getContent());
        $response = $cache->handle($this->createPageRequest(['nocache' => 'detail-1, checkout-1']));
        static::assertSame('page 2', $response->getContent());
        static::assertSame('pass', $response->headers->get(AppCache::STATE_HEADER));
    }

    /**
     * A block (ESI) that is created with every view changes neither the state nor the content of its page.
     */
    public function testBlocksOfAPage(): void
    {
        $basket = 'basket 1';
        $cache = $this->createCache(static function (Request $request) use (&$basket): Response {
            if (str_contains($request->getRequestUri(), 'block')) {
                return new Response($basket, 200, ['Cache-Control' => 'private, no-cache']);
            }

            return new Response('<esi:include src="/block" />', 200, ['Cache-Control' => 'public, s-maxage=100', 'Surrogate-Control' => 'content="ESI/1.0"']);
        });

        $cache->handle($this->createPageRequest());
        $page = $cache->handle($this->createPageRequest());
        static::assertSame('basket 1', $page->getContent());
        static::assertSame('hit', $page->headers->get(AppCache::STATE_HEADER));
        $tag = (string) $page->headers->get('ETag');
        static::assertSame(304, $cache->handle($this->createPageRequest([], $tag))->getStatusCode());

        $basket = 'basket 2';
        $changed = $cache->handle($this->createPageRequest([], $tag));
        static::assertSame(200, $changed->getStatusCode());
        static::assertSame('basket 2', $changed->getContent());
    }

    /**
     * The page appears without a block that fails, and the error is not stored for it.
     */
    public function testAFailingBlockStaysEmpty(): void
    {
        $blockHeaders = ['Cache-Control' => 'public, s-maxage=100'];
        $answers = [static fn (): Response => throw new RuntimeException('n5'), static fn (): Response => throw new TypeError('n5'), static fn (): Response => new Response('block', 200, $blockHeaders)];
        $cache = $this->createCache(static function (Request $request) use (&$answers, $blockHeaders): Response {
            if (str_contains($request->getRequestUri(), 'block')) {
                return (array_shift($answers) ?? throw new LogicException('The block was not stored'))();
            }

            return new Response('page <esi:include src="/block" onerror="continue" />', 200, $blockHeaders + ['Surrogate-Control' => 'content="ESI/1.0"']);
        });

        static::assertSame('page ', $cache->handle($this->createPageRequest())->getContent(), 'exception');
        static::assertSame('page ', $cache->handle($this->createPageRequest())->getContent(), 'error of PHP');
        static::assertSame('page block', $cache->handle($this->createPageRequest())->getContent());
    }

    public function testAnErrorOfThePageItselfIsNotHidden(): void
    {
        $cache = $this->createCache(static fn (): Response => throw new TypeError('n5'));

        $this->expectException(TypeError::class);
        $cache->handle($this->createPageRequest());
    }

    /**
     * Cookies the visitor has not allowed are removed with the page, also if it contains blocks (ESI).
     */
    public function testCookiesOfAPageWithBlocks(): void
    {
        $technical = new CookieGroupStruct(CookieGroupStruct::TECHNICAL, 'technical', '', true);
        $technical->addCookie(new CookieStruct('session', '/^session$/', 'session', CookieGroupStruct::TECHNICAL));
        $headers = [
            'Cache-Control' => 'public, s-maxage=100',
            CookieRemoveHandler::COOKIE_CONFIG_KEY => json_encode(['cookieNoteMode' => CookieRemoveSubscriber::COOKIE_MODE_NOTICE], JSON_THROW_ON_ERROR),
            CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY => base64_encode(serialize(new CookieGroupCollection([$technical]))),
        ];
        $cache = $this->createCache(static function (Request $request) use ($headers): Response {
            if (str_contains($request->getRequestUri(), 'block')) {
                return new Response('block', 200, $headers);
            }

            return new Response('<esi:include src="/block" />', 200, $headers + ['Surrogate-Control' => 'content="ESI/1.0"']);
        });

        foreach (['miss', 'hit'] as $state) {
            $page = $cache->handle($this->createPageRequest(['session' => '1', 'tracking' => '1']));
            static::assertSame('block', $page->getContent());
            static::assertSame($state, $page->headers->get(AppCache::STATE_HEADER));
            static::assertFalse($page->headers->has(CookieRemoveHandler::COOKIE_CONFIG_KEY));
            static::assertFalse($page->headers->has(CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY));
            $removed = array_map(static fn (Cookie $cookie): string => $cookie->getName(), $page->headers->getCookies());
            static::assertSame(['tracking'], array_values(array_unique($removed)));
        }
    }

    /**
     * A price that changes while the page is being created: the finished page still has the former one.
     */
    public function testPageCreatedDuringAChangeIsNotStored(): void
    {
        $price = 'price 10';
        $change = true;
        /** @var ArrayObject<int, Store> $stores */
        $stores = new ArrayObject();
        $cache = $this->createCache(static function () use (&$price, &$change, $stores): Response {
            $page = $price;
            if ($change) {
                $change = false;
                $price = 'price 12';
                foreach ($stores as $store) {
                    $store->purgeByHeader('x-shopware-cache-id', 'a1');
                }
            }

            return new Response($page, 200, ['Cache-Control' => 'public, s-maxage=100', 'X-Shopware-Cache-Id' => ';a1;a2;']);
        });

        $store = $cache->getStore();
        static::assertInstanceOf(Store::class, $store);
        $stores->append($store);

        static::assertSame('price 10', $cache->handle($this->createPageRequest())->getContent());
        static::assertSame('price 12', $cache->handle($this->createPageRequest())->getContent());
        static::assertSame('hit', $cache->handle($this->createPageRequest())->headers->get(AppCache::STATE_HEADER));

        static::assertTrue($store->purgeAll());
        static::assertSame('miss', $cache->handle($this->createPageRequest())->headers->get(AppCache::STATE_HEADER));
    }

    /**
     * @param Closure(Request): Response $shop
     */
    private function createCache(Closure $shop): AppCache
    {
        $kernel = static::createStub(Kernel::class);
        $kernel->method('getCacheDir')->willReturn(sys_get_temp_dir() . '/nuevo5-appcache-test-' . bin2hex(random_bytes(4)));
        $kernel->method('getContainer')->willReturn(static::createStub(ContainerInterface::class));
        $kernel->method('handle')->willReturnCallback($shop);

        return new AppCache($kernel, ['ignored_url_parameters' => [], 'lookup_optimization' => true]);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function createPageRequest(array $cookies = [], ?string $knownTag = null): Enlight_Controller_Request_RequestTestCase
    {
        $request = new Enlight_Controller_Request_RequestTestCase([], [], [], $cookies, [], ['REQUEST_URI' => '/page', 'REQUEST_METHOD' => 'GET']);
        $request->setMethod('GET');
        if ($knownTag !== null) {
            $request->headers->set('If-None-Match', $knownTag);
        }

        return $request;
    }
}
