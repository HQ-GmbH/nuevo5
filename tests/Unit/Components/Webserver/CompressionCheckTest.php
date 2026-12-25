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

namespace Shopware\Tests\Unit\Components\Webserver;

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
use Nuevo5\Components\Webserver\CompressionCheck;
use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Shopware\Components\HttpClient\GuzzleFactory;

/**
 * Check "text-compression": what the web server delivers, and what the system check says about it.
 */
class CompressionCheckTest extends TestCase
{
    /**
     * @var list<array{request: RequestInterface, options: array<string, mixed>}>
     */
    private array $sent = [];

    /**
     * @var array<string, mixed>
     */
    private array $config = [];

    public function testAsksOnlyTheShopAndNeverForLong(): void
    {
        static::assertSame(['CSS' => 'br', 'JavaScript' => 'br'], $this->check([self::file('css', 'br'), self::file('javascript', 'br')])->run());

        static::assertCount(2, $this->sent);
        foreach ($this->sent as $sent) {
            static::assertStringStartsWith('https://shop.example/sub/', (string) $sent['request']->getUri());
            static::assertStringContainsString('br', $sent['request']->getHeaderLine('Accept-Encoding'));
            // The files belong to the shop
            static::assertFileExists(__DIR__ . '/../../../../' . substr($sent['request']->getUri()->getPath(), \strlen('/sub/')));
        }
        static::assertFalse($this->config['allow_redirects']);
        static::assertFalse($this->config['decode_content']);
        static::assertLessThanOrEqual(2, $this->config['timeout']);
        static::assertLessThanOrEqual(1, $this->config['connect_timeout']);
    }

    public function testNoSecondAttemptWithoutConnection(): void
    {
        $check = $this->check([new ConnectException('refused', new Request('GET', 'https://shop.example/'))]);

        static::assertSame(['CSS' => null, 'JavaScript' => null], $check->run());
        static::assertCount(1, $this->sent);
    }

    public function testShopWithoutAddress(): void
    {
        static::assertSame(['CSS' => null, 'JavaScript' => null], $this->check([], null)->run());
        static::assertSame([], $this->sent);
    }

    /**
     * @param list<array{0: string, 1: Severity, 2: array<string, int|string>}> $expected
     * @param list<Response>                                                    $answers
     */
    #[DataProvider('answers')]
    public function testFindings(array $expected, array $answers): void
    {
        static::assertSame($expected, array_map(
            static fn (CheckFinding $finding): array => [$finding->code, $finding->severity, $finding->params],
            [...ServerChecks::compression($this->check($answers)->run())]
        ));
    }

    /**
     * @return iterable<string, array{0: list<array{0: string, 1: Severity, 2: array<string, int|string>}>, 1: list<Response>}>
     */
    public static function answers(): iterable
    {
        $unknown = [['not_checked', Severity::Unknown, []]];
        yield 'Brotli' => [[], [self::file('css', 'br'), self::file('javascript', 'BR')]];
        yield 'gzip' => [[['no_brotli', Severity::Hint, []]], [self::file('css', 'gzip'), self::file('javascript', 'gzip')]];
        yield 'Brotli for one type only' => [[['no_brotli', Severity::Hint, []]], [self::file('css', 'br'), self::file('javascript', 'gzip')]];
        yield 'nothing' => [[['uncompressed', Severity::Warning, []]], [self::file('css'), self::file('javascript', 'identity')]];
        yield 'one type is missing' => [[['partly', Severity::Warning, ['type' => 'JavaScript']]], [self::file('css', 'br'), self::file('javascript')]];
        yield 'one type uncompressed, the other not there' => [[['uncompressed', Severity::Warning, []]], [self::file('css'), new Response(404)]];
        yield 'password' => [[['password', Severity::Unknown, []]], [new Response(401), new Response(401)]];
        yield 'redirect' => [$unknown, [new Response(301, ['Location' => 'https://other.example/']), new Response(301, ['Location' => 'https://other.example/'])]];
        yield 'login page' => [$unknown, [self::file('html', 'gzip'), self::file('html', 'gzip')]];
        yield 'not there' => [$unknown, [new Response(404), self::file('javascript', 'br')]];
        yield 'error' => [$unknown, [new Response(503), new Response(503)]];
    }

    private static function file(string $type, ?string $encoding = null): Response
    {
        return new Response(200, ['Content-Type' => 'text/' . $type . '; charset=utf-8'] + ($encoding === null ? [] : ['Content-Encoding' => $encoding]));
    }

    /**
     * @param list<Response|ConnectException> $answers
     */
    private function check(array $answers, ?string $baseUrl = 'https://shop.example/sub'): CompressionCheck
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::tap(function (RequestInterface $request, array $options): void {
            $this->sent[] = ['request' => $request, 'options' => $options];
        }));
        $guzzle = static::createStub(GuzzleFactory::class);
        $guzzle->method('createClient')->willReturnCallback(function (array $config) use ($stack): Client {
            $this->config = $config;

            return new Client(['handler' => $stack] + $config);
        });
        $webserver = static::createStub(WebserverProtectionCheck::class);
        $webserver->method('baseUrl')->willReturn($baseUrl);

        return new CompressionCheck($webserver, $guzzle);
    }
}
