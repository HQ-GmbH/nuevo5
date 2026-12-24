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

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Nuevo5\AdminApi\SystemCheck\Check\ServerChecks;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\Components\HttpCache\CacheServers;
use Nuevo5\Components\HttpCache\PurgeTimes;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\NullLogger;
use Shopware\Components\HttpClient\GuzzleFactory;
use Shopware\Components\Plugin\CachedConfigReader;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Cache servers in front of the shop (docs/handbuch/varnish.md)
 */
class CacheServersTest extends TestCase
{
    private const ONE = 'http://127.0.0.1:6081';
    private const TWO = 'http://10.0.0.2:6081';

    private float $now = 1000.0;

    /**
     * @var list<array{request: RequestInterface, options: array<string, mixed>}>
     */
    private array $sent = [];

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-cache-servers-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testAddressesOfTheSetting(): void
    {
        static::assertSame([self::ONE, self::TWO], $this->servers([], ' ' . self::ONE . ',,' . self::TWO . ', ' . self::ONE . ',')->addresses());
        static::assertSame([], $this->servers([], '')->addresses());
        static::assertSame([], $this->servers([], null)->addresses());
    }

    public function testEveryServerIsToldWithPortAndId(): void
    {
        static::assertTrue($this->servers([new Response(200), new Response(200)])->ban([self::ONE, self::TWO], 'a12'));

        static::assertSame(['BAN 127.0.0.1:6081 a12', 'BAN 10.0.0.2:6081 a12'], $this->requests());
        $options = $this->sent[0]['options'];
        static::assertLessThanOrEqual(3, $options['timeout']);
        static::assertLessThanOrEqual(1, $options['connect_timeout']);
        static::assertFalse($options['allow_redirects']);
    }

    /**
     * Pages that are being created at this moment must not be stored afterwards
     */
    public function testTimeOfTheChangeIsNoted(): void
    {
        $purgeTimes = new PurgeTimes($this->directory);
        $before = microtime(true);
        static::assertFalse($purgeTimes->isPurgedSince(';a12;c3;', $before));

        $this->servers([new Response(200)])->ban([self::ONE], 'a12');
        static::assertTrue($purgeTimes->isPurgedSince(';c3;a12;', $before));
        static::assertFalse($purgeTimes->isPurgedSince(';c3;', $before));
        static::assertFalse($purgeTimes->isPurgedSince(';c3;a12;', microtime(true) + 1));

        $this->servers([new Response(200)])->ban([self::ONE]);
        static::assertTrue($purgeTimes->isPurgedSince(';c3;', $before));
        static::assertTrue($purgeTimes->isPurgedSince('', $before));
    }

    public function testRefusalIsAFailure(): void
    {
        $servers = $this->servers([new Response(405), new Response(200)]);

        static::assertFalse($servers->ban([self::ONE, self::TWO]));
        static::assertTrue($servers->clearFailed());
        static::assertSame(['BAN 127.0.0.1:6081 ', 'BAN 10.0.0.2:6081 '], $this->requests());
    }

    public function testDeadServerIsAskedOnlyOnceAndClearsEverythingLater(): void
    {
        $servers = $this->servers([$this->noConnection(), new Response(200)]);

        static::assertFalse($servers->ban([self::ONE], 'a1'));
        static::assertFalse($servers->ban([self::ONE], 'a2'));
        static::assertCount(1, $this->sent);

        // It missed "a1" and "a2"
        $this->now += 31;
        static::assertTrue($servers->ban([self::ONE], 'a3'));
        static::assertSame(['BAN 127.0.0.1:6081 a1', 'BAN 127.0.0.1:6081 '], $this->requests());
        static::assertFalse($servers->clearFailed());
    }

    public function testNoWebAddress(): void
    {
        static::assertFalse($this->servers([])->ban(['http://']));
    }

    public function testNameHidesPassword(): void
    {
        static::assertSame('http://cache.example:6081', CacheServers::name('http://user:secret@cache.example:6081/x?y=1'));
    }

    public function testSystemCheck(): void
    {
        $varnish = new Response(200, ['X-Varnish' => '1']);
        $codes = fn (Response|ConnectException $answer, bool $builtIn): array => array_map(
            static fn (CheckFinding $finding): array => [$finding->code, $finding->severity],
            [...ServerChecks::cacheServers($this->servers([$answer], self::ONE), $builtIn)]
        );

        static::assertSame([], $codes($varnish, false));
        static::assertSame([['two_caches', Severity::Warning]], $codes($varnish, true));
        // Another server of the shop with its built-in cache
        static::assertSame([], $codes(new Response(200), true));
        static::assertSame([['refused', Severity::Error]], $codes(new Response(405), false));
        static::assertSame([['unexpected', Severity::Error]], $codes(new Response(301), false));
        static::assertSame([['unreachable', Severity::Error]], $codes($this->noConnection(), false));
        static::assertSame([], [...ServerChecks::cacheServers($this->servers([], ''), true)]);
        static::assertSame(['BAN 127.0.0.1:6081 nuevo5-check'], array_values(array_unique($this->requests())));
    }

    private function noConnection(): ConnectException
    {
        return new ConnectException('Connection refused', new Request('BAN', self::ONE));
    }

    /**
     * @return list<string>
     */
    private function requests(): array
    {
        return array_map(static function (array $sent): string {
            $request = $sent['request'];

            return $request->getMethod() . ' ' . $request->getHeaderLine('Host') . ' ' . $request->getHeaderLine('x-shopware-invalidates');
        }, $this->sent);
    }

    /**
     * @param list<Response|ConnectException> $answers
     */
    private function servers(array $answers, ?string $setting = null): CacheServers
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::tap(function (RequestInterface $request, array $options): void {
            $this->sent[] = ['request' => $request, 'options' => $options];
        }));
        $guzzle = static::createStub(GuzzleFactory::class);
        $guzzle->method('createClient')->willReturn(new Client(['handler' => $stack]));
        $config = static::createStub(CachedConfigReader::class);
        $config->method('getByPluginName')->willReturn(['proxy' => $setting]);

        return new CacheServers($guzzle, $config, new NullLogger(), new PurgeTimes($this->directory), fn (): float => $this->now);
    }
}
