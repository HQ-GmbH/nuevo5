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

namespace Shopware\Tests\Unit\Components\HttpCache;

use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use Shopware\Components\ContainerAwareEventManager;
use Shopware\Components\HttpCache\CacheWarmer;
use Shopware\Components\HttpClient\GuzzleFactory;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Routing\Context;

/**
 * Pages are called with time limits and only on hosts of the shops. No request leaves the test.
 */
class CacheWarmerTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $sent = [];

    /**
     * @var array<string, mixed>
     */
    private array $options = [];

    public function testCallsPagesWithTimeLimit(): void
    {
        $this->warmUp([new Response(200), new Response(200)], ['https://shop.example/a', 'https://shop.example/b'], 0);

        static::assertSame(['https://shop.example/a', 'https://shop.example/b'], $this->sent);
        static::assertGreaterThan(0, $this->options[RequestOptions::TIMEOUT]);
        static::assertGreaterThan(0, $this->options[RequestOptions::CONNECT_TIMEOUT]);
    }

    public function testFollowsRedirectsToOwnHosts(): void
    {
        $this->warmUp([
            new Response(301, ['Location' => 'https://shop.example/a']),
            new Response(301, ['Location' => 'https://www.shop.example/a']),
            new Response(200),
        ], ['http://shop.example/a'], 0);

        static::assertSame(['http://shop.example/a', 'https://shop.example/a', 'https://www.shop.example/a'], $this->sent);
    }

    public function testDoesNotFollowRedirectsToOtherHosts(): void
    {
        $this->warmUp([new Response(302, ['Location' => 'https://other.example/'])], ['https://shop.example/a'], 0);

        static::assertSame(['https://shop.example/a'], $this->sent);
    }

    public function testFailedPageIsLogged(): void
    {
        $this->warmUp([new Response(500)], ['https://shop.example/a'], 1);

        static::assertSame(['https://shop.example/a'], $this->sent);
    }

    /**
     * @param list<Response> $answers
     * @param list<string>   $urls
     */
    private function warmUp(array $answers, array $urls, int $warnings): void
    {
        // Below the middleware for redirects, so that it sees every single request
        $handler = new MockHandler($answers);
        $stack = HandlerStack::create(function (RequestInterface $request, array $options) use ($handler) {
            $this->sent[] = (string) $request->getUri();
            $this->options = $options;

            return $handler($request, $options);
        });
        $factory = static::createStub(GuzzleFactory::class);
        $factory->method('createClient')->willReturn(new Client(['handler' => $stack]));

        $connection = static::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);
        $connection->method('fetchAllAssociative')->willReturn([['host' => 'shop.example:443', 'hosts' => "www.shop.example\n"]]);
        $models = static::createStub(ModelManager::class);
        $models->method('getConnection')->willReturn($connection);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::exactly($warnings))->method('warning');

        $context = static::createStub(Context::class);
        $context->method('getShopId')->willReturn(1);
        (new CacheWarmer($logger, $factory, $models, static::createStub(ContainerAwareEventManager::class)))->warmUpUrls($urls, $context);
    }
}
