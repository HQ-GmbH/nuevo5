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

use Doctrine\DBAL\Connection;
use Exception;
use Nuevo5\AdminApi\Plugin\PluginPackageException;
use Nuevo5\AdminApi\Plugin\PluginPackageInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Plugin\RequirementValidator;
use Shopware\Components\ShopwareReleaseStruct;

/**
 * Checks of an uploaded plugin before its files reach the plugin directory.
 */
class PluginPackageInspectorTest extends TestCase
{
    private PluginWorld $world;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testNewPluginPassesAllChecks(): void
    {
        $package = $this->inspect('N5World', PluginWorld::files('N5World', '1.2.0'));

        static::assertSame('ok', PluginPackageInspector::level($package), (string) json_encode($package['checks']));
        static::assertSame(['N5World', 'plugin', 'ShopwarePlugins', '1.2.0', 'Example GmbH'], [$package['name'], $package['format'], $package['namespace'], $package['version'], $package['author']]);
        static::assertSame(['de' => 'Prüf-Plugin', 'en' => 'Test plugin'], $package['label']);
        static::assertFalse($package['exists']);
    }

    public function testLegacyPluginIsRecognised(): void
    {
        $package = $this->inspect('Frontend/N5World', [
            'Bootstrap.php' => '<?php class Shopware_Plugins_Frontend_N5World_Bootstrap extends Shopware_Components_Plugin_Bootstrap {}',
            'plugin.json' => '{"label": {"de": "Alt"}, "currentVersion": "2.0.0"}',
        ]);

        static::assertSame('ok', PluginPackageInspector::level($package), (string) json_encode($package['checks']));
        static::assertSame(['legacy', 'Frontend', 'Community', 'Frontend/N5World', '2.0.0'], [$package['format'], $package['namespace'], $package['source'], $package['directory'], $package['version']]);
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('refusedProvider')]
    public function testDangerousOrBrokenPluginsAreRefused(string $directory, array $files, string $code, ?string $detail = null): void
    {
        $package = $this->inspect($directory, $files);

        static::assertSame('error', $this->level($package, $code), (string) json_encode($package['checks']));
        if ($detail !== null) {
            static::assertSame($detail, array_column($package['checks'], 'detail', 'code')[$code]);
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, string>, 2: string, 3?: string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'replaces classes of the shop' => ['Shopware', PluginWorld::files('Shopware'), 'name_reserved'];
        yield 'replaces classes of a package' => ['Doctrine', PluginWorld::files('Doctrine'), 'name_reserved'];
        yield 'other case of a reserved name' => ['symfony', PluginWorld::files('symfony'), 'name_reserved'];
        yield 'named like a plugin of the shop' => ['Cron', PluginWorld::files('Cron'), 'name_core'];
        yield 'class with another name' => ['N5World', ['N5World.php' => '<?php namespace N5World; class Other extends \Shopware\Components\Plugin {}'], 'class'];
        yield 'class in another namespace' => ['N5World', ['N5World.php' => '<?php namespace Other; class N5World extends \Shopware\Components\Plugin {}'], 'class'];
        yield 'class without the base class' => ['N5World', ['N5World.php' => '<?php namespace N5World; class N5World {}'], 'class'];
        yield 'syntax error' => ['N5World', PluginWorld::files('N5World') + ['Components/Broken.php' => "<?php\nclass Broken {\n  function }\n"], 'syntax', 'Components/Broken.php:3'];
        yield 'invalid plugin.xml' => ['N5World', ['plugin.xml' => '<plugin><version>1.0'] + PluginWorld::files('N5World'), 'manifest'];
    }

    public function testEncryptedPluginNeedsTheLoader(): void
    {
        $package = $this->inspect('N5World', ['N5World.php' => "<?php //0\nif(!extension_loaded('ionCube Loader')){\$__oc=strtolower(substr(php_uname(),0,3));}"]);

        static::assertSame(\extension_loaded('ionCube Loader') ? 'warning' : 'error', $this->level($package, 'encrypted'));
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('noPluginProvider')]
    public function testArchivesWithoutOnePluginAreRefused(string $prefix, array $files, string $reason): void
    {
        try {
            $this->inspect($prefix, $files);
            static::fail('Accepted');
        } catch (PluginPackageException $exception) {
            static::assertSame($reason, $exception->reason);
        }
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function noPluginProvider(): iterable
    {
        yield 'files without a folder' => ['.', ['N5World.php' => 'x', 'plugin.xml' => 'x'], 'not_one_folder'];
        yield 'two folders' => ['.', ['A/A.php' => 'x', 'B/B.php' => 'x'], 'not_one_folder'];
        yield 'name with a version' => ['N5World-1.0.0', ['N5World.php' => 'x'], 'invalid_name'];
        yield 'no main file' => ['N5World', ['readme.txt' => 'x'], 'no_plugin'];
    }

    public function testErrorsInForeignCodeAreOnlyAWarning(): void
    {
        $package = $this->inspect('N5World', PluginWorld::files('N5World') + ['vendor/lib/tests/broken.php' => '<?php class {']);

        static::assertSame('ok', $this->level($package, 'syntax'));
        static::assertSame('warning', $this->level($package, 'syntax_foreign'));
    }

    public function testVersionIsComparedWithTheInstalledPlugin(): void
    {
        $row = ['name' => 'N5World', 'namespace' => 'ProjectPlugins', 'source' => '', 'version' => '1.10.0', 'active' => 1, 'installation_date' => '2026-01-01 00:00:00'];

        $package = $this->inspect('N5World', PluginWorld::files('N5World', '1.9.0'), $row);
        static::assertSame('warning', $this->level($package, 'older_version'));
        static::assertSame('ProjectPlugins', $package['namespace'], 'a project plugin stays in its directory');
        static::assertTrue($package['active']);

        static::assertSame('warning', $this->level($this->inspect('N5World', PluginWorld::files('N5World', '1.10.0'), $row), 'same_version'));
        static::assertSame('ok', $this->level($this->inspect('N5World', PluginWorld::files('N5World', '1.11.0'), $row), 'newer_version'));
    }

    public function testNameOfAnotherPluginIsRefused(): void
    {
        $row = ['name' => 'N5World', 'namespace' => 'Backend', 'source' => 'Community', 'version' => '1', 'active' => 0, 'installation_date' => null];
        static::assertSame('error', $this->level($this->inspect('N5World', PluginWorld::files('N5World'), $row), 'name_taken'));

        $this->world->addPlugin('project/n5world', ['n5world.php' => 'x']);
        static::assertSame('error', $this->level($this->inspect('N5World', PluginWorld::files('N5World')), 'name_taken'));
    }

    public function testLinkedPluginDirectoryIsNotReplaced(): void
    {
        $this->world->write('elsewhere/N5World.php', 'x');
        symlink($this->world->root . '/elsewhere', $this->world->root . '/plugins/N5World');

        static::assertSame('error', $this->level($this->inspect('N5World', PluginWorld::files('N5World')), 'linked'));
    }

    public function testUnmetRequirementsNameTheReason(): void
    {
        $validator = static::createStub(RequirementValidator::class);
        $validator->method('validate')->willThrowException(new Exception('Needs <b>5.9</b>'));
        $package = $this->inspect('N5World', PluginWorld::files('N5World'), null, $validator);

        static::assertSame('error', $this->level($package, 'requirements'));
        static::assertSame('Needs 5.9', array_column($package['checks'], 'detail', 'code')['requirements']);
    }

    /**
     * @param array<string, string>     $files
     * @param array<string, mixed>|null $row
     *
     * @return array{name: string, format: 'legacy'|'plugin', namespace: string, source: string, directory: string, label: array{de: string|null, en: string|null}, version: string|null, author: string|null, installedVersion: string|null, exists: bool, installed: bool, active: bool, files: int, checks: list<array{code: string, level: 'error'|'ok'|'warning', detail: string|null}>}
     */
    private function inspect(string $directory, array $files, ?array $row = null, ?RequirementValidator $validator = null): array
    {
        $extracted = 'extracted' . bin2hex(random_bytes(4));
        $this->world->addPlugin($extracted . '/' . $directory, $files);
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn($row ?? false);

        return (new PluginPackageInspector(
            $connection,
            $this->world->directories(),
            $validator ?? static::createStub(RequirementValidator::class),
            new ShopwareReleaseStruct('5.7.20', '', '1')
        ))->inspect($this->world->root . '/' . $extracted);
    }

    /**
     * @param array{checks: list<array{code: string, level: string, detail: string|null}>, ...} $package
     */
    private function level(array $package, string $code): ?string
    {
        return array_column($package['checks'], 'level', 'code')[$code] ?? null;
    }
}
