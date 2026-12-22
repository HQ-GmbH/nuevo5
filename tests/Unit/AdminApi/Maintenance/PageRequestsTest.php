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

namespace Shopware\Tests\Unit\AdminApi\Maintenance;

use Enlight_Event_EventManager;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Maintenance\PageRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Calls of the own pages: only own hosts, time limits, a reason the user understands. No request leaves the test.
 */
class PageRequestsTest extends TestCase
{
    private const HOSTS = ['shop.example', 'www.shop.example'];

    /**
     * @var array<int, array{request: RequestInterface, options: array<string, mixed>}>
     */
    private array $sent = [];

    public function testCallsPagesWithTimeLimit(): void
    {
        $requests = $this->requests([new Response(200), new Response(404), new Response(200)]);
        static::assertSame(1, $requests->warmUp(['https://shop.example/a', 'https://shop.example/b', 'http://WWW.shop.example/c'], self::HOSTS, 5, 2));
        static::assertCount(3, $this->sent);
        static::assertSame('shop=5', $this->sent[0]['request']->getHeaderLine('Cookie'));
        static::assertGreaterThan(0, $this->sent[0]['options'][RequestOptions::TIMEOUT]);
        static::assertGreaterThan(0, $this->sent[0]['options'][RequestOptions::CONNECT_TIMEOUT]);
    }

    public function testNeverCallsOtherHosts(): void
    {
        $requests = $this->requests([]);
        static::assertSame(0, $requests->warmUp(
            ['https://other.example/', 'ftp://shop.example/', 'file:///etc/hosts', '//shop.example/', 'https://shop.example@other.example/', 'https://user@shop.example/', 'https://shop.example.other.example/'],
            self::HOSTS,
            null,
            2
        ));
        static::assertSame([], $this->sent);
    }

    public function testAShopWithoutAnAddressIsNotReached(): void
    {
        $requests = $this->requests([]);
        static::assertSame('shop_address', $this->code(static fn () => $requests->check('http:///', self::HOSTS, null)));
        static::assertSame([], $this->sent);
    }

    public function testFollowsRedirectsOnlyToOwnHosts(): void
    {
        $requests = $this->requests([new Response(301, ['Location' => 'https://www.shop.example/']), new Response(200)]);
        $requests->check('http://shop.example/', self::HOSTS, null);
        static::assertCount(2, $this->sent);

        $this->sent = [];
        $requests = $this->requests([new Response(302, ['Location' => 'https://other.example/']), new Response(200)]);
        static::assertSame('shop_redirect', $this->code(static fn () => $requests->check('http://shop.example/', self::HOSTS, null)));
        static::assertCount(1, $this->sent);
    }

    #[DataProvider('failures')]
    public function testNamesTheReason(Response|Throwable $answer, string $code): void
    {
        $requests = $this->requests([$answer]);
        static::assertSame($code, $this->code(static fn () => $requests->check('https://shop.example/', self::HOSTS, null)));
    }

    /**
     * @return array<string, array{0: Response|Throwable, 1: string}>
     */
    public static function failures(): array
    {
        $request = new Request('GET', 'https://shop.example/');

        return [
            'no connection' => [new ConnectException('refused', $request, null, ['errno' => 7]), 'shop_unreachable'],
            'time limit' => [new ConnectException('timeout', $request, null, ['errno' => 28]), 'shop_unreachable'],
            'handshake' => [new ConnectException('handshake', $request, null, ['errno' => 35]), 'shop_certificate'],
            'certificate' => [new RequestException('certificate', $request, null, null, ['errno' => 60]), 'shop_certificate'],
            'password' => [new Response(401), 'shop_password'],
            'maintenance' => [new Response(503), 'shop_maintenance'],
            'error' => [new Response(500), 'shop_error'],
        ];
    }

    public function testStopsIfNoPageCanBeReached(): void
    {
        $down = static fn (): ConnectException => new ConnectException('refused', new Request('GET', 'https://shop.example/'), null, ['errno' => 7]);
        $requests = $this->requests([$down(), $down()]);
        static::assertSame('shop_unreachable', $this->code(static fn () => $requests->warmUp(['https://shop.example/a', 'https://shop.example/b'], self::HOSTS, null, 2)));

        // One page works: only the other one counts as failed
        $requests = $this->requests([$down(), new Response(200)]);
        static::assertSame(1, $requests->warmUp(['https://shop.example/a', 'https://shop.example/b'], self::HOSTS, null, 1));

        // Errors of single pages do not stop the run
        $requests = $this->requests([new Response(500), new Response(500)]);
        static::assertSame(2, $requests->warmUp(['https://shop.example/a', 'https://shop.example/b'], self::HOSTS, null, 1));
    }

    /**
     * @param list<Response|Throwable> $answers
     */
    private function requests(array $answers): PageRequests
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(fn (callable $handler): callable => function (RequestInterface $request, array $options) use ($handler) {
            $this->sent[] = ['request' => $request, 'options' => $options];

            return $handler($request, $options);
        });

        return new PageRequests(new Client(['handler' => $stack]), new Enlight_Event_EventManager(), new NullLogger());
    }

    /**
     * @param callable(): mixed $call
     */
    private function code(callable $call): ?string
    {
        try {
            $call();
        } catch (ProblemException $exception) {
            return $exception->toArray()['code'] ?? null;
        }

        return null;
    }
}
