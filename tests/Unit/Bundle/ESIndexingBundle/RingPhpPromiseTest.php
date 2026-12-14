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

namespace Shopware\Tests\Unit\Bundle\ESIndexingBundle;

use Composer\InstalledVersions;
use Elasticsearch\Common\Exceptions\Missing404Exception;
use GuzzleHttp\Ring\Future\CompletedFutureArray;
use GuzzleHttp\Ring\Future\FutureArrayInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use React\Promise\PromiseInterface;
use Shopware\Bundle\ESIndexingBundle\EsClientBuilder;
use Shopware\Bundle\ESIndexingBundle\EsClientLogger;

/**
 * Elasticsearch client 7.17 with ezimuel/ringphp on react/promise 3 (Roadmap D5b): synchronous requests, futures and
 * errors go through the promises of ringphp. The HTTP handler is replaced by a fake, no Elasticsearch server needed.
 */
class RingPhpPromiseTest extends TestCase
{
    public function testReactPromiseVersion3IsInstalled(): void
    {
        $version = InstalledVersions::getVersion('react/promise');
        static::assertNotNull($version);
        static::assertTrue(version_compare($version, '3.0.0', '>='), $version);
        static::assertTrue(interface_exists(PromiseInterface::class));
    }

    public function testSynchronousRequest(): void
    {
        $requests = [];
        $client = $this->createClient(200, ['version' => ['number' => '7.17.0'], 'tagline' => 'You Know, for Search'], $requests);

        $info = $client->info();

        static::assertSame('7.17.0', $info['version']['number']);
        static::assertCount(1, $requests);
        static::assertSame('GET', $requests[0]['http_method']);
        static::assertSame('/', $requests[0]['uri']);
    }

    public function testFutureRequest(): void
    {
        $requests = [];
        $client = $this->createClient(200, ['count' => 42], $requests);

        $future = $client->count(['index' => 'sw_shop1', 'client' => ['future' => 'lazy']]);

        static::assertInstanceOf(FutureArrayInterface::class, $future);
        $chained = null;
        $future->then(static function ($response) use (&$chained): void {
            $chained = $response['count'] ?? null;
        });
        static::assertSame(42, $future['count']);
        static::assertSame(42, $chained);
        static::assertSame('/sw_shop1/_count', $requests[0]['uri']);
    }

    public function testErrorResponseThrowsException(): void
    {
        $requests = [];
        $client = $this->createClient(404, ['error' => ['type' => 'index_not_found_exception'], 'status' => 404], $requests);

        $this->expectException(Missing404Exception::class);
        $client->indices()->getMapping(['index' => 'sw_missing']);
    }

    /**
     * @param array<string, mixed>       $body
     * @param list<array<string, mixed>> $requests
     */
    private function createClient(int $status, array $body, array &$requests): EsClientLogger
    {
        $handler = static function (array $request) use ($status, $body, &$requests): CompletedFutureArray {
            $requests[] = $request;
            $stream = fopen('php://memory', 'r+');
            static::assertIsResource($stream);
            fwrite($stream, (string) json_encode($body));
            rewind($stream);

            return new CompletedFutureArray([
                'status' => $status,
                'reason' => $status === 200 ? 'OK' : 'Not Found',
                'headers' => ['Content-Type' => ['application/json']],
                'body' => $stream,
                'effective_url' => 'http://localhost:9200' . $request['uri'],
                'transfer_stats' => ['total_time' => 0.001, 'primary_port' => 9200],
            ]);
        };

        $client = EsClientBuilder::create()
            ->setHosts(['localhost:9200'])
            ->setHandler($handler)
            ->setRetries(0)
            ->build();
        static::assertInstanceOf(EsClientLogger::class, $client);
        $client->setLogger(new NullLogger());

        return $client;
    }
}
