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

namespace Shopware\Tests\Unit\AdminApi;

use AcmeUsages\Provider;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Entity\TableEntityType;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Usage\MissingUsageProviders;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\AdminApi\Usage\UsageProvider;
use Nuevo5\AdminApi\Usage\UsageProviderSource;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Extension\PluginFolders;
use Nuevo5\PluginSdk\Internal\PluginServices;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Nothing is deleted that a plugin may still need but cannot say.
 */
class MissingUsageProvidersTest extends TestCase
{
    public function testAProviderThatCannotBeCreatedBlocksItsType(): void
    {
        $check = $this->check(['acme' => static fn (): UsageProvider => throw new RuntimeException('broken')], ['acme' => 'AcmeUsages\Broken'], ['acme' => 'form']);

        static::assertSame([true, false], [$check->supports('form'), $check->supports('voucher')]);
        $check->assertComplete('voucher');
        $problem = $this->refused(static fn () => $check->assertDeletable('form', 7, true));
        static::assertSame(['in_use', false], [$problem['code'], $problem['forceable']]);
        static::assertSame(['type' => 'plugin-check', 'count' => 1, 'effect' => 'blocks'], array_intersect_key($problem['usages'][0], ['type' => 1, 'count' => 1, 'effect' => 1]));
        static::assertStringContainsString('"Size guide"', $problem['usages'][0]['label'], 'the name in the list of plugins');
        static::assertStringContainsString('Update it or switch it off', $problem['usages'][0]['label']);
        $this->refused(static fn () => $check->assertComplete('form'));
    }

    public function testTheOtherPlacesAreNamedAsWell(): void
    {
        $check = $this->check([
            'acme' => static fn (): UsageProvider => throw new RuntimeException('broken'),
            'core' => fn (): UsageProvider => $this->provider('form', [7 => [new Usage('voucher', 2, Usage::EFFECT_REMOVES)]]),
        ], ['acme' => 'AcmeUsages\Broken'], ['acme' => 'form']);

        static::assertSame(['plugin-check', 'voucher'], array_column($check->describe('form', [7], null)[7]['usages'], 'type'));
    }

    public function testTheClassNamesTheTypeIfTheTagDoesNot(): void
    {
        require_once __DIR__ . '/_files/usage-provider.php';
        $check = $this->check(['acme' => static fn (): UsageProvider => new Provider('')], ['acme' => Provider::class]);

        static::assertSame([true, false], [$check->supports('voucher'), $check->supports('form')]);
    }

    public function testWithoutATypeEverythingStays(): void
    {
        $check = $this->check(['acme' => static fn (): UsageProvider => throw new RuntimeException('broken')], ['acme' => 'AcmeUsages\Missing']);

        static::assertSame([true, true, false], [$check->supports('form'), $check->supports('voucher'), $check->supports('unknown')]);
        $this->refused(static fn () => $check->assertDeletable('voucher', 1, false));
    }

    public function testASourceMayStandForEveryType(): void
    {
        $check = $this->check([], ['acme.source' => 'AcmeUsages\Source'], sources: ['acme.source' => static fn (): UsageProviderSource => throw new RuntimeException('broken')]);

        $this->refused(static fn () => $check->assertDeletable('form', 1, false));
    }

    public function testOutdatedPluginsBlockWithoutLoadingTheirClasses(): void
    {
        $check = $this->check([], [], ['acme' => 'form'], ['acme' => 'AcmeUsages']);

        $this->refused(static fn () => $check->assertDeletable('form', 1, false));
        static::assertFalse($check->supports('voucher'));
    }

    public function testNothingIsMissingWithoutPlugins(): void
    {
        $check = $this->check(['core' => fn (): UsageProvider => $this->provider('form', [])], []);

        $check->assertDeletable('form', 1, false);
        static::assertSame(['forceable' => true, 'suggestion' => null, 'usages' => []], $check->describe('form', [1], null)[1]);
    }

    /**
     * @param array<string, callable(): UsageProvider>       $providers
     * @param array<string, string>                          $classes
     * @param array<string, string>                          $types
     * @param array<string, string>                          $withdrawn
     * @param array<string, callable(): UsageProviderSource> $sources
     */
    private function check(array $providers, array $classes, array $types = [], array $withdrawn = [], array $sources = []): UsageCheck
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([['name' => 'AcmeUsages', 'label' => 'Size guide', 'translations' => null]]);
        $logger = new NullLogger();
        $extensions = new ExtensionRegistry(new PluginFolders([], [], [], '/'), $connection, $logger);
        $serviceClasses = new ServiceClasses($classes, [], $types, $withdrawn);
        $providerServices = new PluginServices(new ServiceLocator($providers), $serviceClasses, $extensions, $logger);
        $sourceServices = new PluginServices(new ServiceLocator($sources), $serviceClasses, $extensions, $logger);
        $entityTypes = array_map(static fn (string $name): TableEntityType => new TableEntityType($connection, $name, null, 'x', 'x.id', 'x.name'), ['form', 'voucher']);

        return new UsageCheck($providerServices, new EntityTypeRegistry($entityTypes, []), $sourceServices, $logger, new MissingUsageProviders($providerServices, $sourceServices, $serviceClasses, $extensions, $connection));
    }

    /**
     * @param array<int, list<Usage>> $usages
     */
    private function provider(string $type, array $usages): UsageProvider
    {
        $provider = static::createStub(UsageProvider::class);
        $provider->method('recordType')->willReturn($type);
        $provider->method('usages')->willReturn($usages);

        return $provider;
    }

    /**
     * @return array<string, mixed> the answer
     */
    private function refused(callable $delete): array
    {
        try {
            $delete();
        } catch (ProblemException $exception) {
            static::assertSame(409, $exception->getStatus());
            static::assertStringContainsString('Size guide', $exception->toArray()['detail']);

            return $exception->toArray();
        }
        static::fail('The record may be deleted.');
    }
}
