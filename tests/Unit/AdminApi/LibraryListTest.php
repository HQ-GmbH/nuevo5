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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\SystemCheck\Check\PluginFindings;
use Nuevo5\AdminApi\SystemInfo\LibraryList;
use Nuevo5\AdminApi\SystemInfo\SupportEnd;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Libraries, end of support and required plugins (docs/backend/system-info.md, system-check.md).
 */
class LibraryListTest extends TestCase
{
    public function testReadsTheFilesOfTheRelease(): void
    {
        $result = (new LibraryList(\dirname(__DIR__, 3)))->read();
        $libraries = [];
        foreach ($result['data'] as $library) {
            $libraries[$library['group'] . ' ' . $library['name']] = $library;
        }
        static::assertSame(['3.6.0', 'MIT'], [$libraries['embedded jQuery']['version'], $libraries['embedded jQuery']['license']]);
        static::assertSame(['4.1', 'GPL-3.0'], [$libraries['embedded Ext JS (Sencha)']['version'], $libraries['embedded Ext JS (Sencha)']['license']]);
        static::assertSame('MIT', $libraries['php doctrine/dbal']['license']);
        static::assertNotNull($libraries['php doctrine/dbal']['installed']);
        static::assertNotContains('php', $result['missing']);
        static::assertNotContains('embedded', $result['missing']);
        static::assertSame([], array_filter($result['data'], static fn (array $library): bool => $library['license'] === null && $library['state'] !== 'additional'));
    }

    public function testWithoutFiles(): void
    {
        static::assertSame(['data' => [], 'missing' => ['php', 'backend', 'embedded']], (new LibraryList(__DIR__ . '/none'))->read());
    }

    public function testComparesWithWhatIsInstalled(): void
    {
        $component = static fn (string $name, array $license): array => ['name' => $name, 'version' => 'v1.0.0', 'licenses' => [$license]];
        $json = json_encode(['components' => [$component('a/a', ['license' => ['id' => 'MIT']]), $component('a/b', ['expression' => 'MIT OR GPL-2.0-only']), $component('a/c', ['license' => ['id' => 'MIT']])]], \JSON_THROW_ON_ERROR);
        static::assertSame(
            [['a/a', 'MIT', '1.0.0', 'ok'], ['a/b', 'MIT OR GPL-2.0-only', 'v1.1.0', 'different'], ['a/c', 'MIT', null, 'missing'], ['x/x', null, '2.0', 'additional']],
            array_map(static fn (array $library): array => [$library['name'], $library['license'], $library['installed'], $library['state']], LibraryList::php($json, ['a/a' => '1.0.0', 'a/b' => 'v1.1.0', 'x/x' => '2.0']))
        );
    }

    public function testBackendList(): void
    {
        $line = str_repeat('=', 78);
        $libraries = LibraryList::backend("Intro\n\n$line\n@scope/name 1.2.3 (Apache-2.0)\n$line\n\nText\n\n$line\nvue 3.5.0 (MIT)\n$line\nText\n");
        static::assertSame([['@scope/name', '1.2.3', 'Apache-2.0'], ['vue', '3.5.0', 'MIT']], array_map(static fn (array $library): array => [$library['name'], $library['version'], $library['license']], $libraries));
    }

    /**
     * @param list<array{0: string, 1: string}> $expected
     */
    #[DataProvider('support')]
    public function testSupportEnd(array $expected, string $product, string $version, string $now): void
    {
        $findings = (new SupportEnd(static::createStub(Connection::class)))->findings($product, $version, new DateTimeImmutable($now));
        static::assertSame($expected, array_map(static fn ($finding): array => [$finding->code, $finding->severity->value], $findings));
    }

    /**
     * @return iterable<string, array{0: list<array{0: string, 1: string}>, 1: string, 2: string, 3: string}>
     */
    public static function support(): iterable
    {
        yield 'supported' => [[], SupportEnd::PHP, '8.4.12', '2026-12-22'];
        yield 'last day' => [[['soon', 'hint']], SupportEnd::PHP, '8.3.1', '2027-12-31 23:00'];
        yield 'ended' => [[['ended', 'warning']], SupportEnd::MYSQL, '8.0.40', '2026-12-22'];
        yield 'two digits' => [[], SupportEnd::MARIADB, '10.11.6', '2026-12-22'];
        yield 'unknown' => [[['unknown', 'unknown']], SupportEnd::MARIADB, '12.0.1', '2026-12-22'];
        yield 'old dates' => [[['outdated', 'hint']], SupportEnd::PHP, '8.5.0', '2028-09-01'];
    }

    public function testRequiredPlugins(): void
    {
        $plugin = ['minVersion' => '1.2', 'maxVersion' => '2.0', 'installed' => true, 'active' => true, 'version' => '1.10'];
        static::assertNull(PluginFindings::dependency($plugin));
        static::assertNull(PluginFindings::dependency(['minVersion' => null, 'maxVersion' => null] + $plugin));
        static::assertSame('required_missing', PluginFindings::dependency(['installed' => false, 'active' => false, 'version' => null] + $plugin));
        static::assertSame('required_inactive', PluginFindings::dependency(['active' => false] + $plugin));
        static::assertSame('required_version', PluginFindings::dependency(['version' => '1.1'] + $plugin));
        static::assertSame('required_version', PluginFindings::dependency(['version' => '2.1'] + $plugin));
    }
}
