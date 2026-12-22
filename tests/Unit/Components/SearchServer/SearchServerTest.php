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

namespace Shopware\Tests\Unit\Components\SearchServer;

use Elasticsearch\Client;
use Elasticsearch\Namespaces\CatNamespace;
use Elasticsearch\Namespaces\IndicesNamespace;
use InvalidArgumentException;
use Nuevo5\AdminApi\SystemCheck\Check\ServerChecks;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\Components\SearchServer\SearchServer;
use Nuevo5\Components\SearchServer\SearchServerVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\ESIndexingBundle\DependencyInjection\CompilerPass\VersionCompilerPass;
use Shopware\Bundle\ESIndexingBundle\Product\ProductMapping;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Version of the search server: detection, comparisons with Elasticsearch, container and system check
 * (docs/backend/search-server.md).
 */
class SearchServerTest extends TestCase
{
    private const OPENSEARCH = ['version' => ['distribution' => 'opensearch', 'number' => '3.10.1']];

    private const ELASTICSEARCH = ['version' => ['number' => '7.17.29', 'build_flavor' => 'default']];

    /**
     * @param array<string, mixed> $info
     */
    #[DataProvider('servers')]
    public function testVersion(array $info, string $name, string $asElasticsearch, string $support): void
    {
        $version = SearchServerVersion::fromInfo($info);
        static::assertSame([$name, $asElasticsearch, $support], [$version->name(), $version->asElasticsearch(), $version->support()]);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string, 3: string}>
     */
    public static function servers(): iterable
    {
        yield 'OpenSearch 3' => [self::OPENSEARCH, 'OpenSearch', '7.10.2', SearchServerVersion::SUPPORT_RECOMMENDED];
        yield 'OpenSearch 2' => [['version' => ['distribution' => 'opensearch', 'number' => '2.19.1']], 'OpenSearch', '7.10.2', SearchServerVersion::SUPPORT_UNTESTED];
        yield 'Elasticsearch 7' => [self::ELASTICSEARCH, 'Elasticsearch', '7.17.29', SearchServerVersion::SUPPORT_OUTDATED];
        yield 'Elasticsearch 6' => [['version' => ['number' => '6.8.23']], 'Elasticsearch', '6.8.23', SearchServerVersion::SUPPORT_NONE];
        yield 'Elasticsearch 8' => [['version' => ['number' => '8.17.0']], 'Elasticsearch', '8.17.0', SearchServerVersion::SUPPORT_NONE];
    }

    public function testAnswerWithoutVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SearchServerVersion::fromInfo(['name' => 'x']);
    }

    /**
     * @param array<string, mixed>|null $info null: the server does not answer
     */
    #[DataProvider('containers')]
    public function testVersionOfTheContainer(?array $info, bool $enabled, ?string $configured, string $expected): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('shopware.es.enabled', $enabled);
        if ($configured !== null) {
            $container->setParameter('shopware.es.version', $configured);
        }
        $container->set(Client::class, $this->client($info));
        (new VersionCompilerPass())->process($container);
        static::assertSame($expected, $container->getParameter('shopware.es.version'));
        static::assertSame($configured, $container->getParameter(VersionCompilerPass::CONFIGURED_VERSION));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>|null, 1: bool, 2: string|null, 3: string}>
     */
    public static function containers(): iterable
    {
        yield 'OpenSearch' => [self::OPENSEARCH, true, null, '7.10.2'];
        yield 'Elasticsearch' => [self::ELASTICSEARCH, true, null, '7.17.29'];
        yield 'config.php wins' => [self::OPENSEARCH, true, '7.9.0', '7.9.0'];
        yield 'no answer' => [null, true, null, '6'];
        yield 'switched off' => [self::OPENSEARCH, false, null, '6'];
    }

    public function testConfiguredVersionIsUsedWithoutAskingTheServer(): void
    {
        static::assertSame('7.9.0', $this->server(null, configured: '7.9.0')->elasticsearchVersion());
        static::assertSame('7.10.2', $this->server(self::OPENSEARCH)->elasticsearchVersion());
        $this->expectException(RuntimeException::class);
        $this->server(null)->elasticsearchVersion();
    }

    public function testPlugins(): void
    {
        static::assertFalse($this->server(self::OPENSEARCH)->hasPlugin('analysis-phonetic'));
        $server = $this->server(self::OPENSEARCH, [['name' => 'node-1', 'component' => 'analysis-phonetic', 'version' => '3.10.1.0']]);
        static::assertTrue($server->hasPlugin('analysis-phonetic'));
        static::assertFalse($server->hasPlugin('analysis-icu'));
    }

    /**
     * @param array<string, mixed>|null $info
     */
    #[DataProvider('findings')]
    public function testSystemCheck(?array $info, bool $enabled, ?string $code, ?Severity $severity): void
    {
        $findings = [...ServerChecks::searchServer($this->server($info, enabled: $enabled))];
        static::assertSame(
            $code === null ? [] : [[$code, $severity]],
            array_map(static fn (CheckFinding $finding): array => [$finding->code, $finding->severity], $findings)
        );
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>|null, 1: bool, 2: string|null, 3: Severity|null}>
     */
    public static function findings(): iterable
    {
        yield 'switched off' => [null, false, null, null];
        yield 'no answer' => [null, true, 'unreachable', Severity::Error];
        yield 'recommended' => [self::OPENSEARCH, true, null, null];
        yield 'outdated' => [self::ELASTICSEARCH, true, 'outdated', Severity::Hint];
        yield 'untested' => [['version' => ['distribution' => 'opensearch', 'number' => '4.0.0']], true, 'untested', Severity::Hint];
        yield 'unsupported' => [['version' => ['number' => '8.17.0']], true, 'unsupported', Severity::Warning];
    }

    /**
     * @param array<string, mixed> $mappings
     */
    #[DataProvider('productIndices')]
    public function testOldProductIndex(array $mappings, bool $old): void
    {
        $server = $this->server(self::OPENSEARCH, mappings: $mappings);
        static::assertSame($old, $server->hasOldProductIndex());
        static::assertCount($old ? 1 : 0, [...ServerChecks::searchServer($server)]);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function productIndices(): iterable
    {
        $current = ['mappings' => ['_meta' => [ProductMapping::META_VERSION => ProductMapping::VERSION]]];
        yield 'no index' => [[], false];
        yield 'current' => [['shop1_product_20261222120000' => $current], false];
        yield 'one of two shops is old' => [['shop1_product_20261222120000' => $current, 'shop2_product_20261201120000' => ['mappings' => ['properties' => []]]], true];
        yield 'index of another shop' => [['shop_test1_product_20261201120000' => ['mappings' => []]], false];
    }

    /**
     * @param array<string, mixed>|null   $info
     * @param list<array<string, string>> $plugins
     * @param array<string, mixed>        $mappings
     */
    private function server(?array $info, array $plugins = [], bool $enabled = true, ?string $configured = null, array $mappings = []): SearchServer
    {
        return new SearchServer(fn (): Client => $this->client($info, $plugins, $mappings), $enabled, $configured, 'shop');
    }

    /**
     * @param array<string, mixed>|null   $info
     * @param list<array<string, string>> $plugins
     * @param array<string, mixed>        $mappings
     */
    private function client(?array $info, array $plugins = [], array $mappings = []): Client
    {
        $client = static::createStub(Client::class);
        $info === null
            ? $client->method('info')->willThrowException(new RuntimeException('No alive nodes found in your cluster'))
            : $client->method('info')->willReturn($info);
        $cat = static::createStub(CatNamespace::class);
        $cat->method('plugins')->willReturn($plugins);
        $client->method('cat')->willReturn($cat);
        $indices = static::createStub(IndicesNamespace::class);
        $indices->method('getMapping')->willReturn($mappings);
        $client->method('indices')->willReturn($indices);

        return $client;
    }
}
