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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Theme\ThemeArchive;
use Nuevo5\AdminApi\Theme\ThemeCatalog;
use Nuevo5\AdminApi\Theme\ThemeChange;
use Nuevo5\AdminApi\Theme\ThemeFileManager;
use Nuevo5\AdminApi\Theme\ThemeWarmUp;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Components\Form\Persister\Theme as ThemePersister;
use Shopware\Components\Snippet\DatabaseHandler;
use Shopware\Components\Theme\Configurator;
use Shopware\Components\Theme\Generator;
use Shopware\Components\Theme\Installer;
use Shopware\Components\Theme\PathResolver;
use Shopware\Components\Theme\Service;
use Shopware\Components\Theme\Util;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

/**
 * Creating, uploading, replacing and deleting themes, in a temporary directory with links to the themes of nuevo5.
 */
class ShopThemeFilesTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const THEMES = __DIR__ . '/../../../themes/Frontend/';

    private string $directory;

    private string $key;

    private Connection $connection;

    private ?string $pluginDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->directory = sys_get_temp_dir() . '/n5themes' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/Frontend', 0777, true);
        foreach (ThemeCatalog::BUNDLED as $name) {
            symlink((string) realpath(self::THEMES . $name), $this->directory . '/Frontend/' . $name);
        }
        // Every test has classes of its own, PHP cannot load one twice
        $this->key = 'N5Test' . bin2hex(random_bytes(5));
        $this->getContainer()->get('models')->clear();
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get('models')->clear();
        // Links first, so that nothing behind them is touched
        foreach (ThemeCatalog::BUNDLED as $name) {
            if (is_link($this->directory . '/Frontend/' . $name)) {
                unlink($this->directory . '/Frontend/' . $name);
            }
        }
        (new Filesystem())->remove($this->directory);
        parent::tearDown();
    }

    public function testCreatesAThemeAndDeletesIt(): void
    {
        $manager = $this->manager();
        $catalog = $this->catalog();

        $id = $manager->create($this->values(['name' => "Kaiser's \$AUTHOR\$", 'author' => 'Test']));

        $theme = $catalog->theme($id);
        static::assertSame("Kaiser's \$AUTHOR\$", $theme['name']);
        static::assertSame('Test', $theme['author']);
        static::assertSame($this->themeId('Responsive'), $theme['parentId']);
        static::assertTrue($theme['deletable']);
        static::assertTrue($theme['hasImage']);
        static::assertTrue($theme['configurable'], 'Settings of the parent');
        static::assertFileExists($this->path('/Theme.php'));
        static::assertSame([['field' => 'key', 'code' => 'theme_taken']], $this->problem(422, fn () => $manager->create($this->values(['key' => strtolower($this->key)])))['errors']);

        $manager->delete($id);

        static::assertDirectoryDoesNotExist($this->path());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_core_templates WHERE id = ?', [$id]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_templates_config_elements WHERE template_id = ?', [$id]));
        $this->assertClean();
    }

    public function testAThemeInUseIsNotDeleted(): void
    {
        $manager = $this->manager();
        $id = $manager->create($this->values());
        $this->connection->executeStatement('UPDATE s_core_shops SET document_template_id = ? WHERE `default` = 1', [$id]);

        $problem = $this->problem(409, static fn () => $manager->delete($id));

        static::assertSame('in_use', $problem['code']);
        static::assertSame('documents', $problem['usedBy'][0]['kind']);
        static::assertFileExists($this->path('/Theme.php'));
        static::assertSame('bundled_theme', $this->problem(409, fn () => $manager->delete($this->themeId('Bare')))['code']);
        $this->assertClean();
    }

    public function testInstallsAnUploadedTheme(): void
    {
        $result = $this->manager()->upload($this->zip(['frontend/a.tpl' => 'one']), false);

        static::assertFalse($result['replaced']);
        static::assertSame([], $result['compiledShopIds']);
        static::assertSame('Uploaded', $this->catalog()->theme($result['id'])['name']);
        static::assertSame('one', file_get_contents($this->path('/frontend/a.tpl')));
        static::assertSame(0666 & ~umask(), fileperms($this->path('/Theme.php')) & 0777);
        $this->assertClean();
    }

    public function testReplacesAnOwnThemeOnlyWhenAsked(): void
    {
        $manager = $this->manager();
        $id = $manager->upload($this->zip(['frontend/a.tpl' => 'one', 'frontend/old.tpl' => 'x']), false)['id'];
        $new = $this->zip(['frontend/a.tpl' => 'two']);

        $problem = $this->problem(409, static fn () => $manager->upload($new, false));
        static::assertSame('theme_exists', $problem['code']);
        static::assertTrue($problem['replaceable']);
        static::assertSame('one', file_get_contents($this->path('/frontend/a.tpl')));

        $this->connection->executeStatement('UPDATE s_core_shops SET template_id = ? WHERE `default` = 1', [$id]);
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $result = $manager->upload($new, true);

        static::assertTrue($result['replaced']);
        static::assertSame($id, $result['id']);
        static::assertSame([$shopId], $result['compiledShopIds']);
        static::assertSame('two', file_get_contents($this->path('/frontend/a.tpl')));
        static::assertFileDoesNotExist($this->path('/frontend/old.tpl'));
        $this->assertClean();
    }

    public function testTheFormerFilesComeBackIfTheDesignFails(): void
    {
        $id = $this->manager()->upload($this->zip(['frontend/a.tpl' => 'one']), false)['id'];
        $this->connection->executeStatement('UPDATE s_core_shops SET template_id = ? WHERE `default` = 1', [$id]);
        $warmUp = static::createStub(ThemeWarmUp::class);
        $warmUp->method('compile')->willThrowException(new RuntimeException('variable @x is undefined in ' . $this->root() . '/themes/a.less'));

        $marker = $this->templateCacheFile();

        $problem = $this->problem(422, fn () => $this->manager($warmUp)->upload($this->zip(['frontend/a.tpl' => 'two']), true));

        // Templates compiled from the new files would otherwise be newer than the former ones
        static::assertFileDoesNotExist($marker);

        static::assertSame('compile_failed', $problem['code']);
        static::assertSame('variable @x is undefined in themes/a.less', $problem['reason']);
        static::assertSame('one', file_get_contents($this->path('/frontend/a.tpl')));
        $this->assertClean();
    }

    public function testNothingStaysOfAThemeWithAnError(): void
    {
        $body = 'public function createConfig(\Shopware\Components\Form\Container\TabContainer $container) { throw new \LogicException("broken"); }';

        $problem = $this->problem(422, fn () => $this->manager()->upload($this->zip([], $body), false));

        static::assertSame('theme_error', $problem['code']);
        static::assertStringContainsString('broken', $problem['reason']);
        static::assertDirectoryDoesNotExist($this->path());
        static::assertSame(0, $this->themeId($this->key));
        $this->assertClean();
    }

    public function testTheParentMustBeInstalled(): void
    {
        $problem = $this->problem(422, fn () => $this->manager()->upload($this->zip([], '', 'N5NotThere'), false));

        static::assertSame('theme_parent_missing', $problem['code']);
        static::assertSame('N5NotThere', $problem['parent']);
        static::assertDirectoryDoesNotExist($this->path());
    }

    public function testSwitchedOffInTheConfiguration(): void
    {
        $manager = $this->manager(null, false);

        static::assertSame('disabled', $manager->blocked());
        static::assertSame('upload_disabled', $this->problem(409, fn () => $manager->upload($this->zip(), false))['code']);
        static::assertSame('upload_disabled', $this->problem(409, fn () => $manager->create($this->values()))['code']);
    }

    public function testAThemeInUseWhoseFilesAreMissingKeepsItsSettings(): void
    {
        $manager = $this->manager();
        $id = $manager->upload($this->zip(), false)['id'];
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $this->connection->executeStatement('UPDATE s_core_shops SET template_id = ? WHERE id = ?', [$id, $shopId]);
        rename($this->path(), $this->directory . '/away');
        $gone = $this->key;

        $this->key .= 'b';
        foreach ([fn () => $manager->create($this->values()), fn () => $manager->upload($this->zip(), false)] as $action) {
            $problem = $this->problem(409, $action);
            static::assertSame('theme_missing', $problem['code']);
            static::assertSame([$gone], $problem['themes']);
            static::assertDirectoryDoesNotExist($this->path());
        }
        static::assertSame($id, $this->themeId($gone));
        $this->assertClean();

        // Uploading the missing theme brings it back; its pages in the caches are from before
        $this->key = $gone;
        $marker = $this->templateCacheFile();
        $result = $manager->upload($this->zip(), false);
        static::assertSame($id, $result['id']);
        static::assertSame([$shopId], $result['compiledShopIds']);
        static::assertFileDoesNotExist($marker);
    }

    public function testNamesNewThemesOfPlugins(): void
    {
        $this->connection->insert('s_core_plugins', [
            'namespace' => 'ShopwarePlugins', 'name' => 'N5ThemePlugin', 'label' => 'N5ThemePlugin', 'source' => '', 'active' => 1,
            'added' => '2026-01-01', 'installation_date' => '2026-01-01', 'version' => '1.0.0', 'capability_update' => 1, 'capability_install' => 1, 'capability_enable' => 1,
        ]);
        $this->pluginDirectory = $this->directory . '/plugins';
        $folder = $this->pluginDirectory . '/N5ThemePlugin/Resources/Themes/Frontend/' . $this->key;
        mkdir($folder, 0777, true);
        file_put_contents($folder . '/Theme.php', $this->source('', 'Bare'));
        static::assertSame([$this->key], $this->catalog()->unregistered());

        $this->manager()->refresh();

        static::assertSame([], $this->catalog()->unregistered());
        static::assertSame('N5ThemePlugin', $this->catalog()->theme($this->themeId($this->key))['plugin']);

        $this->connection->executeStatement('UPDATE s_core_plugins SET active = 0 WHERE name = ?', ['N5ThemePlugin']);
        $this->connection->executeStatement('DELETE FROM s_core_templates WHERE template = ?', [$this->key]);
        $this->getContainer()->get('models')->clear();
        static::assertSame([], $this->catalog()->unregistered());
    }

    public function testNewDirectoriesAreReadInOnRequest(): void
    {
        mkdir($this->path());
        file_put_contents($this->path('/Theme.php'), $this->source('', 'Bare'));
        static::assertSame([$this->key], $this->catalog()->unregistered());

        $this->manager()->refresh();

        static::assertSame([], $this->catalog()->unregistered());
        static::assertGreaterThan(0, $this->themeId($this->key));
    }

    private function templateCacheFile(): string
    {
        $template = $this->getContainer()->getParameter('shopware.template');
        static::assertIsArray($template);
        $directory = rtrim((string) $template['compileDir'], '/');
        (new Filesystem())->mkdir($directory);
        $file = $directory . '/' . $this->key . '.php';
        file_put_contents($file, '');

        return $file;
    }

    private function assertClean(): void
    {
        static::assertSame([], glob($this->directory . '/Frontend/.nuevo5-work-*'), 'Work directory left');
    }

    /**
     * @param callable(): mixed $action
     *
     * @return array<string, mixed>
     */
    private function problem(int $status, callable $action): array
    {
        try {
            $action();
        } catch (ProblemException $problem) {
            static::assertSame($status, $problem->getStatus(), (string) json_encode($problem->toArray()));

            return $problem->toArray();
        }
        static::fail('The action was not refused.');
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function values(array $values = []): array
    {
        return $values + ['key' => $this->key, 'name' => 'Test', 'parentId' => $this->themeId('Responsive')];
    }

    /**
     * @param array<string, string> $files
     */
    private function zip(array $files = [], string $body = '', string $parent = 'Responsive'): string
    {
        $path = $this->directory . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString($this->key . '/Theme.php', $this->source($body, $parent));
        foreach ($files as $name => $content) {
            $zip->addFromString($this->key . '/' . $name, $content);
        }
        $zip->close();

        return $path;
    }

    private function source(string $body, string $parent): string
    {
        return \sprintf("<?php\nnamespace Shopware\\Themes\\%s;\nclass Theme extends \\Shopware\\Components\\Theme\n{\n    protected \$extend = '%s';\n    protected \$name = 'Uploaded';\n    protected \$description = '';\n    protected \$author = '';\n    protected \$license = '';\n    %s\n}\n", $this->key, $parent, $body);
    }

    private function path(string $file = ''): string
    {
        return $this->directory . '/Frontend/' . $this->key . $file;
    }

    private function themeId(string $key): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_templates WHERE template = ?', [$key]);
    }

    private function root(): string
    {
        return rtrim((string) $this->getContainer()->getParameter('shopware.app.rootDir'), '/');
    }

    private function paths(): PathResolver
    {
        $container = $this->getContainer();

        return new PathResolver(
            $container->getParameter('shopware.app.rootDir'),
            ($this->pluginDirectory !== null ? ['ShopwarePlugins' => $this->pluginDirectory] : []) + $container->getParameter('shopware.plugin_directories'),
            $this->directory,
            $this->directory,
            $container->get('shopware.release')
        );
    }

    private function catalog(): ThemeCatalog
    {
        $container = $this->getContainer();

        return new ThemeCatalog($this->connection, $container->get('models'), $container->get(Service::class), $this->paths(), $container->get('events'), $this->root());
    }

    private function manager(?ThemeWarmUp $warmUp = null, bool $enabled = true): ThemeFileManager
    {
        $container = $this->getContainer();
        $models = $container->get('models');
        $paths = $this->paths();
        $util = new Util($models, $paths);
        $installer = new Installer(
            $models,
            new Configurator($models, $util, $container->get(ThemePersister::class), $container->get('events'), new NullLogger()),
            $paths,
            $util,
            $container->get(DatabaseHandler::class),
            $container->get(Service::class),
            $container->getParameter('shopware.snippet')
        );
        $caches = $container->get(CacheCleaner::class);
        static::assertInstanceOf(CacheCleaner::class, $caches);

        return new ThemeFileManager(
            $this->connection,
            $models,
            $installer,
            new Generator($paths, new Filesystem(), $container->get('events')),
            $paths,
            new Filesystem(),
            $this->catalog(),
            new ThemeArchive(),
            new ThemeChange($this->connection, $models, $warmUp ?? static::createStub(ThemeWarmUp::class), $caches, new NullLogger(), $this->root()),
            new NullLogger(),
            $this->root(),
            $enabled
        );
    }
}
