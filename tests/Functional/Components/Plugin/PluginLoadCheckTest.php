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

namespace Shopware\Tests\Functional\Components\Plugin;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Commands\PluginActivateCommand;
use Shopware\Commands\PluginInstallCommand;
use Shopware\Commands\PluginUpdateCommand;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Plugin\Context\ActivateContext;
use Shopware\Models\Plugin\Plugin;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Starts the shop with plugins in a PHP process of its own, as before switching them on (docs/backend/plugin-management.md).
 */
class PluginLoadCheckTest extends TestCase
{
    use ContainerTrait;

    private PluginWorld $world;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testPluginWithServicesStartsAndTheShopStaysAsItIs(): void
    {
        $this->addPlugin('N5LoadGood', self::subscriber('N5LoadGood'));
        $connection = $this->getContainer()->get(Connection::class);
        $before = $connection->fetchAllAssociative('SELECT * FROM s_core_plugins');

        $result = $this->loadCheck()->check(['N5LoadGood']);

        static::assertSame([PluginLoadResult::PASSED, null], [$result->status, $result->reason]);
        static::assertSame($before, $connection->fetchAllAssociative('SELECT * FROM s_core_plugins'));
        static::assertSame([], glob($this->world->root . '/checks/*'));
        static::assertFalse(class_exists('N5LoadGood\\N5LoadGood', false), 'no code of the plugin in this process');
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('brokenProvider')]
    public function testPluginThatStopsTheShopIsFound(string $name, array $files, string $body, string $reason): void
    {
        $this->addPlugin($name, $files, $body);

        $result = $this->loadCheck()->check([$name]);

        static::assertSame(PluginLoadResult::FAILED, $result->status, (string) $result->reason);
        static::assertStringContainsString($reason, (string) $result->reason);
        static::assertStringNotContainsString('Stack trace', (string) $result->reason);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string, string}>
     */
    public static function brokenProvider(): iterable
    {
        $files = self::subscriber('N5LoadMissing');
        unset($files['Subscriber.php']);
        yield 'class of a service is missing' => ['N5LoadMissing', $files, '', 'N5LoadMissing\\Subscriber'];
        yield 'fatal error while compiling' => ['N5LoadFatal', self::subscriber('N5LoadFatal', 'static function getSubscribedEvents($a, $b)'), '', 'must be compatible'];
        yield 'exception the console only warns of' => ['N5LoadEvent', [], 'public static function getSubscribedEvents() { return ["Enlight_Bootstrap_AfterInitResource_plugins" => "stop"]; } public function stop(): void { throw new \\RuntimeException("N5 stops the shop"); }', 'N5 stops the shop'];
        yield 'service of the backend cannot be created' => ['N5LoadApi', self::controller('N5LoadApi', 'public function __construct() { throw new \\RuntimeException("N5 cannot start"); }'), '', 'N5 cannot start'];
        yield 'route outside its prefix' => ['N5LoadRoute', self::controller('N5LoadRoute', "#[\\Nuevo5\\AdminApi\\Attribute\\AdminRoute(path: '/shops', methods: ['GET'], name: 'plugin.n5_load.shops', acl: 'public')]\npublic function shops(): array { return []; }"), '', '"plugin.n5_load.shops" (/v1/shops) is left out'];
        yield 'manifest' => ['N5LoadManifest', ['Resources/admin/extension.json' => '{"sdk": "1.0"}'], '', 'field "prefix"'];
        yield 'exit' => ['N5LoadExit', [], 'public function boot(): void { exit; }', 'ends the process'];
    }

    public function testRightsOfAPluginThatIsNotInstalledYetAreKnown(): void
    {
        $route = "#[\\Nuevo5\\AdminApi\\Attribute\\AdminRoute(path: '/plugins/n5-rights/a', methods: ['GET'], name: 'plugin.n5_rights.a', acl: 'n5_rights:%s')]\npublic function a(): array { return []; }";
        $this->addPlugin('N5LoadRights', ['Resources/acl.xml' => '<acl><resource name="n5_rights"><privilege name="read"/></resource></acl>'] + self::controller('N5LoadRights', sprintf($route, 'read')));
        static::assertSame([PluginLoadResult::PASSED, []], [($result = $this->loadCheck()->check(['N5LoadRights']))->status, $result->notes]);

        $this->addPlugin('N5LoadTypo', self::controller('N5LoadTypo', sprintf($route, 'raed')));
        static::assertStringContainsString('needs the right "n5_rights:raed", which does not exist', implode('', $this->loadCheck()->check(['N5LoadTypo'])->notes));
    }

    public function testRoutesFromBeforeTheRulesAreOnlyAHint(): void
    {
        $this->addPlugin('N5LoadBefore', self::controller('N5LoadBefore', "#[\\Nuevo5\\AdminApi\\Attribute\\AdminRoute(path: '/n5-before', methods: ['GET'], name: 'n5_before', acl: 'authenticated')]\npublic function a(): array { return []; }"));

        $result = $this->loadCheck()->check(['N5LoadBefore']);

        static::assertSame([PluginLoadResult::PASSED, [], 1], [$result->status, $result->notes, \count($result->hints)], (string) $result->reason);
    }

    /**
     * Only its services for the backend stay off, the rest of the plugin works.
     */
    public function testOutdatedPluginStartsWithANote(): void
    {
        $this->addPlugin('N5LoadOld', ['Resources/admin/extension.json' => '{"sdk": "0.9", "prefix": "n5-old"}'] + self::controller('N5LoadOld', 'public function __construct() { exit; }'));

        $result = $this->loadCheck()->check(['N5LoadOld']);

        static::assertSame(PluginLoadResult::PASSED, $result->status, (string) $result->reason);
        static::assertCount(1, $result->notes);
        static::assertStringContainsString('made for the SDK version 0.9', $result->notes[0]);
    }

    public function testNewFilesAreTriedBeforeTheyReplaceThePresentOnes(): void
    {
        $this->addPlugin('N5LoadNew', self::subscriber('N5LoadNew'));
        $new = $this->world->root . '/new/N5LoadNew';
        foreach (PluginWorld::files('N5LoadNew', '2.0.0') as $file => $content) {
            $this->world->write('new/N5LoadNew/' . $file, $content);
        }
        static::assertSame(PluginLoadResult::PASSED, $this->loadCheck()->assertFilesLoad('N5LoadNew', $new, true)->status);

        // The shop loads this file of a plugin that is switched off, too
        $this->world->write('new/N5LoadNew/N5LoadNew.php', '<?php namespace N5LoadNew; class N5LoadNew extends \\N5Missing\\Base {}');
        foreach ([true, false] as $active) {
            try {
                $this->loadCheck()->assertFilesLoad('N5LoadNew', $new, $active);
                static::fail('The files were accepted');
            } catch (PluginLoadException $exception) {
                static::assertStringContainsString('N5Missing', $exception->getReason());
            }
        }
    }

    public function testConsoleSaysWhyAPluginStaysOff(): void
    {
        $plugin = static::createStub(Plugin::class);
        $plugin->method('getName')->willReturn('N5World');
        $plugin->method('getActive')->willReturn(false);
        $plugin->method('getInstalled')->willReturn(new DateTimeImmutable());
        $plugin->method('getUpdateVersion')->willReturn('2.0.0');
        $installer = static::createStub(InstallerService::class);
        $installer->method('getPluginByName')->willReturn($plugin);
        $installer->method('activatePlugin')->willThrowException(new PluginLoadException('N5World', PluginLoadException::ACTIVATE, 'Class "X" not found'));
        $installer->method('updatePlugin')->willThrowException(new PluginLoadException('N5World', PluginLoadException::UPDATE, 'Class "X" not found'));
        $container = static::createStub(Container::class);
        $container->method('get')->willReturn($installer);

        foreach ([
            [new PluginActivateCommand(), ['plugin' => 'N5World'], 'was not activated'],
            [new PluginInstallCommand(), ['plugin' => 'N5World', '--activate' => true], 'stays installed and switched off'],
            [new PluginUpdateCommand(), ['plugin' => ['N5World']], 'nuevo5:plugin:rescue N5World'],
        ] as [$command, $input, $text]) {
            $command->setContainer($container);
            $tester = new CommandTester($command);
            static::assertSame(1, $tester->execute($input), $command::class);
            static::assertStringContainsString('Class "X" not found', $tester->getDisplay());
            static::assertStringContainsString($text, $tester->getDisplay());
        }
    }

    public function testConsoleHintsAtAPluginNobodyCouldTry(): void
    {
        $plugin = static::createStub(Plugin::class);
        $plugin->method('getName')->willReturn('N5World');
        $plugin->method('getInstalled')->willReturn(new DateTimeImmutable());
        $context = new ActivateContext($plugin, '5.7.20', '1.0.0');
        $context->setLoadCheck(PluginLoadResult::SKIPPED, 'No PHP was found.');
        $installer = static::createStub(InstallerService::class);
        $installer->method('getPluginByName')->willReturn($plugin);
        $installer->method('activatePlugin')->willReturn($context);
        $container = static::createStub(Container::class);
        $container->method('get')->willReturn($installer);
        $command = new PluginActivateCommand();
        $command->setContainer($container);
        $tester = new CommandTester($command);

        static::assertSame(0, $tester->execute(['plugin' => 'N5World']));
        static::assertStringContainsString('could not try the plugin beforehand. No PHP was found.', $tester->getDisplay());
    }

    public function testShopStartsInAProcessOfItsOwn(): void
    {
        static::assertNull($this->loadCheck()->diagnose()?->message());
    }

    private function loadCheck(): PluginLoadCheck
    {
        return new PluginLoadCheck($this->world->paths(), [], $this->world->root . '/checks', 'testing', $this->getContainer()->getParameter('kernel.root_dir'), new NullLogger());
    }

    /**
     * @param array<string, string> $files
     */
    private function addPlugin(string $name, array $files, string $body = ''): void
    {
        $this->world->addPlugin('plugins/' . $name, $files + PluginWorld::files($name, '1.0.0', $body));
    }

    /**
     * @return array<string, string>
     */
    private static function controller(string $name, string $body): array
    {
        return [
            'Api.php' => '<?php namespace ' . $name . '; class Api { ' . $body . ' }',
            'Resources/services.xml' => '<?xml version="1.0"?><container xmlns="http://symfony.com/schema/dic/services"><services>'
                . '<service id="' . $name . '\Api" class="' . $name . '\Api"><tag name="nuevo5.admin_api.controller"/></service></services></container>',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function subscriber(string $name, string $method = 'public static function getSubscribedEvents()'): array
    {
        return [
            'Subscriber.php' => '<?php namespace ' . $name . '; class Subscriber implements \Enlight\Event\SubscriberInterface { ' . $method . ' { return []; } }',
            'Resources/services.xml' => '<?xml version="1.0"?><container xmlns="http://symfony.com/schema/dic/services"><services>'
                . '<service id="' . strtolower($name) . '.subscriber" class="' . $name . '\Subscriber"><tag name="shopware.event_subscriber"/></service></services></container>',
        ];
    }
}
