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

use Doctrine\DBAL\ArrayParameterType;
use FilesystemIterator;
use Nuevo5\AdminApi\Controller\PluginMigrationController;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\PluginMigration\PluginMigrationRuns;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use Nuevo5\PluginMigration\Job\TestShopInstaller;
use Nuevo5\PluginSdk\Internal\OriginStack;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Models\User\Role;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Shopware\Tests\Unit\PluginMigration\FixturePlugin;
use Shopware_Components_Auth;
use SplFileInfo;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Throwable;
use ZipArchive;

/**
 * Plugin migration through the Admin API (step M1c, docs/admin-api/plugin-migration.md).
 */
class PluginMigrationApiTest extends TestCase
{
    use ContainerTrait;

    private string $directory;

    /**
     * @var list<string> plugins copied into the shop by a test
     */
    private array $probes = [];

    /**
     * @var list<array<string, mixed>>|null s_core_plugins before a test that refreshes the plugin list
     */
    private ?array $pluginRows = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = FixturePlugin::createTemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        foreach ($this->probes as $name) {
            $this->removeFromShop($name);
        }
        $this->restorePluginRows();
        FixturePlugin::remove($this->directory);
        $container->get('dbal_connection')->executeStatement('DELETE FROM ' . PluginMigrationRuns::TABLE);
        parent::tearDown();
    }

    public function testOffByDefault(): void
    {
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $handler = $container->get(AdminApiHandler::class);
        $login = $handler->handle(Request::create('/admin-api/v1/auth/login', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost'], (string) json_encode(['username' => 'demo', 'password' => 'demo'])));
        static::assertSame(200, $login->getStatusCode(), (string) $login->getContent());
        $cookies = [BackendSessionManager::SESSION_NAME => str_pad($container->get('backendsession')->getId(), 26, '0')];

        $response = $handler->handle(Request::create('/admin-api/v1/plugin-migration/jobs', 'GET', [], $cookies));
        static::assertSame(404, $response->getStatusCode());
        static::assertStringContainsString('plugin_migration.enabled', (string) $response->getContent());
    }

    public function testUploadReviewApplyDownloadDelete(): void
    {
        $controller = $this->controller();
        $context = $this->context(true);

        $created = $controller->create($this->upload('N5FixtureLegacy'), $context);
        static::assertSame(201, $created->getStatusCode());
        $job = json_decode((string) $created->getContent(), true);
        static::assertIsArray($job);
        static::assertTrue($job['consentRequired']);
        static::assertNull($job['report'], 'no findings before the consent of the vendor');
        static::assertIsString($job['consentRequest']);

        $byId = new Request();
        $byId->attributes->set('id', $job['id']);
        $this->assertProblem(409, fn () => $controller->changes($byId, $context));
        $this->assertProblem(409, fn () => $controller->download($byId, $context));

        $consent = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"confirmed": true}');
        $consent->attributes->set('id', $job['id']);
        $job = $controller->consent($consent, $context);
        static::assertIsString($job['consentGivenAt']);
        static::assertIsArray($job['report']);
        static::assertSame('N5FixtureLegacy', $job['plugin']['name']);

        $changes = $controller->changes($byId, $context)['files'];
        static::assertNotSame([], $changes);
        static::assertStringStartsWith('--- a/', $changes[0]['diff']);

        $answer = $controller->apply($byId, $context);
        static::assertSame(200, $answer->getStatusCode());
        $applied = json_decode((string) $answer->getContent(), true);
        static::assertSame(\count($changes), $applied['applied']['changedFiles']);

        $download = $controller->download($byId, $context);
        static::assertInstanceOf(BinaryFileResponse::class, $download);
        static::assertSame('application/zip', $download->headers->get('Content-Type'));
        static::assertStringContainsString('N5FixtureLegacy-nuevo5.zip', (string) $download->headers->get('Content-Disposition'));
        $zip = new ZipArchive();
        static::assertTrue($zip->open($download->getFile()->getPathname()));
        static::assertNotFalse($zip->locateName('N5FixtureLegacy/plugin.xml'));
        $zip->close();

        $list = $controller->list(new Request(), $context);
        static::assertSame([1, []], [\count($list['items']), $list['runs']]);
        // Another administrator does not see the upload
        $this->assertProblem(404, fn () => $controller->read($byId, $this->context(true, 2)));

        static::assertSame(204, $controller->delete($byId, $context)->getStatusCode());
        $this->assertProblem(404, fn () => $controller->read($byId, $context));
    }

    public function testCopiesNewPluginIntoShopAndNeverOverwrites(): void
    {
        $controller = $this->controller();
        $context = $this->context(true);
        $name = $this->probeName('N5Probe');
        $source = $this->probe($name, '', [
            'plugin.xml' => '<?xml version="1.0" encoding="utf-8"?><plugin><label lang="de">Probe</label><version>1.0.0</version><license>MIT</license><author>nuevo5 test</author></plugin>',
            $name . '.php' => "<?php\nnamespace {$name};\n\nuse Shopware\\Components\\Plugin;\n\nclass {$name} extends Plugin\n{\n}\n",
        ]);
        $first = $this->appliedJob($controller, $context, $source);

        $this->assertProblem(409, fn () => $controller->activate($first, $context));
        $job = $controller->install($first, $context);
        static::assertSame($name, $job['installed']['name']);
        static::assertSame('custom/plugins/' . $name, $job['installed']['directory']);
        static::assertNull($job['installed']['activatedAt']);
        static::assertFileExists($this->shopPath('custom/plugins/' . $name . '/plugin.xml'));
        static::assertSame($name, $this->getContainer()->get(InstallerService::class)->getPluginByName($name)->getName());

        // The same copy is not copied twice and not replaced by a new apply
        $this->assertProblem(409, fn () => $controller->install($first, $context));
        $this->assertProblem(409, fn () => $controller->apply($first, $context));

        // Another upload of the same plugin does not overwrite the copy in the shop
        $second = $this->appliedJob($controller, $context, $source);
        $this->assertProblem(409, fn () => $controller->install($second, $context));
        static::assertNull($controller->read($second, $context)['installed']);
    }

    public function testInstallsAndActivatesLegacyPlugin(): void
    {
        $controller = $this->controller();
        $context = $this->context(true);
        $name = $this->probeName('N5ProbeLegacy');
        // Without the folder Frontend/ in the archive: the administrator chooses it
        $source = $this->probe($name, '', [
            'plugin.json' => '{"label": {"de": "Probe"}, "currentVersion": "1.0.0", "license": "MIT", "author": "nuevo5 test"}',
            'Bootstrap.php' => "<?php\n\nclass Shopware_Plugins_Frontend_{$name}_Bootstrap extends Shopware_Components_Plugin_Bootstrap\n{\n    public function getVersion()\n    {\n        return '1.0.0';\n    }\n\n    public function getLabel()\n    {\n        return 'Probe';\n    }\n\n    public function install()\n    {\n        return true;\n    }\n}\n",
        ]);
        $byId = $this->appliedJob($controller, $context, $source);

        try {
            $controller->install($byId, $context);
            static::fail('expected namespace_required');
        } catch (ProblemException $problem) {
            static::assertSame(422, $problem->getStatus());
            static::assertSame('namespace_required', $problem->toArray()['code'] ?? null);
        }
        $withNamespace = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"namespace": "Backstage"}');
        $withNamespace->attributes->set('id', $byId->attributes->get('id'));
        $this->assertProblem(400, fn () => $controller->install($withNamespace, $context));

        $withNamespace = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"namespace": "Frontend"}');
        $withNamespace->attributes->set('id', $byId->attributes->get('id'));
        $job = $controller->install($withNamespace, $context);
        static::assertSame('engine/Shopware/Plugins/Community/Frontend/' . $name, $job['installed']['directory']);
        try {
            $job = $controller->activate($byId, $context);
        } catch (ProblemException $problem) {
            static::fail('activate: ' . $problem->getMessage() . ' – ' . json_encode($problem->toArray()));
        }
        static::assertIsString($job['installed']['activatedAt']);

        $plugin = $this->getContainer()->get(InstallerService::class)->getPluginByName($name);
        static::assertNotNull($plugin->getInstalled());
        static::assertTrue($plugin->getActive());
    }

    /**
     * What takes too long for the request is left to the background worker. A cancellation leaves nothing half.
     */
    public function testLargePluginsAreAdaptedInTheBackground(): void
    {
        $runs = $this->runs(0);
        $controller = $this->controller(null, $runs);
        $context = $this->context(true);
        $other = $this->context(true, 2);

        $answer = $controller->create($this->upload('N5FixtureLegacy'), $context);
        static::assertSame(202, $answer->getStatusCode());
        $run = json_decode((string) $answer->getContent(), true)['run'];
        static::assertSame(['check', 'N5FixtureLegacy.zip', 'running', null], [$run['kind'], $run['name'], $run['status'], $run['error']]);
        $byId = new Request();
        $byId->attributes->set('id', $run['jobId']);
        $list = $controller->list(new Request(), $context);
        static::assertSame([[], [$run]], [$list['items'], $list['runs']]);
        static::assertSame([], $controller->list(new Request(), $other)['runs']);
        static::assertSame([true, false], [$runs->isOwnRun($run['id'], $context), $runs->isOwnRun($run['id'], $other)]);
        $progress = $runs->runProgress($run['id'])?->toArray($runs->runType(), $run['id']);
        static::assertSame([0, 100, true, false], [$progress['done'] ?? null, $progress['total'] ?? null, $progress['background'] ?? null, $progress['finished'] ?? null]);
        $this->assertProblem(404, fn () => $controller->read($byId, $context));

        static::assertContains(['id' => $run['id'], 'status' => 'running'], $runs->pendingRuns(20));
        $runs->workStep($run['id'], 'running');
        static::assertSame('done', $runs->runStatus($run['id']));
        static::assertTrue($runs->runProgress($run['id'])?->finished);
        static::assertSame([], $controller->list(new Request(), $context)['runs']);
        $consent = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"confirmed": true}');
        $consent->attributes->set('id', $run['jobId']);
        $controller->consent($consent, $context);

        $answer = $controller->apply($byId, $context);
        static::assertSame(202, $answer->getStatusCode());
        $run = json_decode((string) $answer->getContent(), true)['run'];
        static::assertSame(['apply', 'N5FixtureLegacy'], [$run['kind'], $run['name']]);
        // The upload cannot be changed meanwhile
        foreach (['apply', 'delete', 'install', 'activate'] as $method) {
            $this->assertCode('busy', fn () => $controller->{$method}($byId, $context));
        }
        $this->assertCode('busy', fn () => $controller->consent($consent, $context));
        $runs->workStep($run['id'], 'running');
        static::assertNotNull($controller->read($byId, $context)['applied']);
        $file = $controller->download($byId, $context);
        static::assertInstanceOf(BinaryFileResponse::class, $file);
        $before = md5_file($file->getFile()->getPathname());

        // Cancelled by the user: the copy from before stays
        $run = json_decode((string) $controller->apply($byId, $context)->getContent(), true)['run'];
        $byRun = new Request();
        $byRun->attributes->set('id', (string) $run['id']);
        $this->assertProblem(404, fn () => $controller->cancel($byRun, $other));
        static::assertSame(204, $controller->cancel($byRun, $context)->getStatusCode());
        static::assertSame(1, $runs->workStep($run['id'], 'running'), 'nothing to do for a worker that comes later');
        static::assertNull($runs->runStatus($run['id']));
        $file = $controller->download($byId, $context);
        static::assertInstanceOf(BinaryFileResponse::class, $file);
        static::assertSame($before, md5_file($file->getFile()->getPathname()));
        static::assertSame(204, $controller->delete($byId, $context)->getStatusCode());

        // A cancelled check leaves nothing
        $run = json_decode((string) $controller->create($this->upload('N5FixtureLegacy'), $context)->getContent(), true)['run'];
        $byRun->attributes->set('id', (string) $run['id']);
        $controller->cancel($byRun, $context);
        static::assertSame([], glob($this->directory . '/jobs/*'));
    }

    public function testNamesTheReasonOfAFailedRun(): void
    {
        $runs = $this->runs(0);
        $controller = $this->controller(null, $runs);
        $context = $this->context(true);
        $connection = $this->getContainer()->get('dbal_connection');
        $start = fn (): array => json_decode((string) $controller->create($this->upload('N5FixtureLegacy'), $context)->getContent(), true)['run'];
        $errors = static fn (): array => array_column($controller->list(new Request(), $context)['runs'], 'error', 'id');

        $gone = $start();
        FixturePlugin::remove($this->directory . '/jobs/' . $gone['jobId']);
        $runs->workStep($gone['id'], 'running');
        // PHP ended three times in the work
        $aborted = $start();
        $connection->update(PluginMigrationRuns::TABLE, ['attempts' => 3], ['id' => (int) $aborted['id']]);
        $runs->workStep($aborted['id'], 'running');
        static::assertDirectoryDoesNotExist($this->directory . '/jobs/' . $aborted['jobId']);
        // As the worker does if the user may no longer sign in
        $stopped = $start();
        $runs->stopRun($stopped['id'], 'user_locked');
        static::assertDirectoryDoesNotExist($this->directory . '/jobs/' . $stopped['jobId']);
        static::assertSame([$stopped['id'] => 'user_locked', $aborted['id'] => 'aborted', $gone['id'] => 'expired'], $errors());

        $byRun = new Request();
        foreach ([$gone, $aborted, $stopped] as $run) {
            $byRun->attributes->set('id', (string) $run['id']);
            $controller->cancel($byRun, $context);
        }
        static::assertSame([], $errors());
    }

    public function testOnlyAdministratorsWithSession(): void
    {
        $controller = $this->controller();
        $this->assertProblem(403, fn () => $controller->list(new Request(), $this->context(false)));
        $this->assertProblem(403, fn () => $controller->list(new Request(), $this->context(true, 1, 5)));
    }

    public function testRejectsOtherFilesAndUnsafeArchives(): void
    {
        $controller = $this->controller();
        $context = $this->context(true);

        $this->assertProblem(400, fn () => $controller->create(Request::create('/', 'POST'), $context));

        $text = $this->directory . '/plugin.txt';
        file_put_contents($text, 'x');
        $request = Request::create('/', 'POST', [], [], ['plugin' => new UploadedFile($text, 'plugin.txt', 'text/plain', null, true)]);
        $this->assertProblem(400, fn () => $controller->create($request, $context));

        $unsafe = $this->directory . '/unsafe.zip';
        $zip = new ZipArchive();
        $zip->open($unsafe, ZipArchive::CREATE);
        $zip->addFromString('../evil.php', '<?php');
        $zip->close();
        $request = Request::create('/', 'POST', [], [], ['plugin' => new UploadedFile($unsafe, 'unsafe.zip', 'application/zip', null, true)]);
        $this->assertProblem(422, fn () => $controller->create($request, $context));
        try {
            $controller->create($request, $context);
            static::fail('expected archive_invalid');
        } catch (ProblemException $problem) {
            static::assertSame('archive_invalid', $problem->toArray()['code'] ?? null);
            static::assertSame(['reason' => 'path', 'entry' => '../evil.php'], $problem->toArray()['archive'] ?? null);
        }
    }

    /**
     * The backend shows its own text for this, so both ways of PHP to refuse a large file need the code.
     */
    public function testNamesTheUploadLimit(): void
    {
        $controller = $this->controller();
        $context = $this->context(true);
        $tooLarge = new UploadedFile('', 'plugin.zip', 'application/zip', \UPLOAD_ERR_INI_SIZE, true);
        $dropped = Request::create('/', 'POST', [], [], [], ['HTTP_CONTENT_LENGTH' => (string) \PHP_INT_MAX]);

        foreach ([Request::create('/', 'POST', [], [], ['plugin' => $tooLarge]), $dropped] as $request) {
            try {
                $controller->create($request, $context);
                static::fail('expected size');
            } catch (ProblemException $problem) {
                static::assertSame(413, $problem->getStatus());
                static::assertSame('size', $problem->toArray()['code'] ?? null);
            }
        }
        $this->assertProblem(400, fn () => $controller->create(Request::create('/', 'POST'), $context));
    }

    public function testNamesWhatPreventsCopyingIntoTheShop(): void
    {
        $context = $this->context(true);
        $name = 'N5ProbeNowhere';
        $job = $this->appliedJob($this->controller(), $context, $this->probe($name, '', PluginWorld::files($name, '1.0.0', '', '<license>MIT</license>')));

        try {
            $this->controller([])->install($job, $context);
            static::fail('expected not_installable');
        } catch (ProblemException $problem) {
            static::assertSame('not_installable', $problem->toArray()['code'] ?? null);
            static::assertSame('ShopwarePlugins', $problem->toArray()['reason'] ?? null);
        }
    }

    /**
     * @param array<string, string>|null $directories null: those of the shop
     */
    private function controller(?array $directories = null, ?PluginMigrationRuns $runs = null): PluginMigrationController
    {
        $container = $this->getContainer();
        $directories ??= $container->getParameter('shopware.plugin_directories');
        static::assertIsArray($directories);

        return new PluginMigrationController(
            new MigrationJobs($this->directory . '/jobs'),
            $runs ?? $this->runs(PluginMigrationRuns::DIRECT_SECONDS),
            ['enabled' => true],
            fn (): TestShopInstaller => new TestShopInstaller($container->get(InstallerService::class), $directories, $this->shopPath('')),
        );
    }

    /**
     * @param float $seconds how long the request works itself; 0 leaves everything to the worker
     */
    private function runs(float $seconds): PluginMigrationRuns
    {
        $container = $this->getContainer();
        $connection = $container->get('dbal_connection');
        $users = new RunUsers($container, $connection, $container->get('models'), $container->get(OriginStack::class));

        return new PluginMigrationRuns($connection, new MigrationJobs($this->directory . '/jobs'), $users, new NullLogger(), $seconds);
    }

    /**
     * @param callable(): mixed $request
     */
    private function assertCode(string $code, callable $request): void
    {
        try {
            $request();
            static::fail('expected ' . $code);
        } catch (ProblemException $problem) {
            static::assertSame($code, $problem->toArray()['code'] ?? null);
        }
    }

    private function probeName(string $prefix): string
    {
        // Refreshing the plugin list rewrites s_core_plugins from the plugin files (e.g. capabilities); other tests
        // rely on the state of the test database
        $this->pluginRows ??= $this->getContainer()->get('dbal_connection')->fetchAllAssociative('SELECT * FROM s_core_plugins');
        $name = $prefix . bin2hex(random_bytes(4));
        $this->probes[] = $name;

        return $name;
    }

    /**
     * A small plugin to install in the shop.
     *
     * @param array<string, string> $files
     *
     * @return string the directory that contains the plugin (and the namespace folder)
     */
    private function probe(string $name, string $namespace, array $files): string
    {
        $source = $this->directory . '/probe-' . $name;
        $root = $source . ($namespace !== '' ? '/' . $namespace : '') . '/' . $name;
        mkdir($root, 0700, true);
        foreach ($files as $file => $content) {
            file_put_contents($root . '/' . $file, $content);
        }

        return $source;
    }

    /**
     * Uploads, confirms the consent if needed and applies: the request for the routes of this upload.
     */
    private function appliedJob(PluginMigrationController $controller, AdminApiContext $context, string $source): Request
    {
        $job = json_decode((string) $controller->create($this->zip($source, basename($source) . '-' . bin2hex(random_bytes(2)) . '.zip'), $context)->getContent(), true);
        static::assertIsArray($job);
        $byId = new Request();
        $byId->attributes->set('id', $job['id']);
        if ($job['consentRequired']) {
            $consent = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"confirmed": true}');
            $consent->attributes->set('id', $job['id']);
            $controller->consent($consent, $context);
        }
        $controller->apply($byId, $context);

        return $byId;
    }

    private function shopPath(string $relative): string
    {
        $root = $this->getContainer()->getParameter('kernel.project_dir');
        static::assertIsString($root);

        return rtrim($root, '/') . '/' . $relative;
    }

    private function restorePluginRows(): void
    {
        if ($this->pluginRows === null) {
            return;
        }
        $connection = $this->getContainer()->get('dbal_connection');
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $this->pluginRows);
        $connection->executeStatement('DELETE FROM s_core_plugins WHERE id NOT IN (?)', [$ids], [ArrayParameterType::INTEGER]);
        foreach ($this->pluginRows as $row) {
            $assignments = array_map(static fn (string $column): string => $connection->quoteIdentifier($column) . ' = ?', array_map('strval', array_keys($row)));
            $connection->executeStatement(
                'UPDATE s_core_plugins SET ' . implode(', ', $assignments) . ' WHERE id = ?',
                [...array_values($row), $row['id']]
            );
        }
        $this->getContainer()->get('models')->clear();
        $this->pluginRows = null;
    }

    private function removeFromShop(string $name): void
    {
        $container = $this->getContainer();
        $installer = $container->get(InstallerService::class);
        try {
            $plugin = $installer->getPluginByName($name);
            if ($plugin->getInstalled() !== null) {
                $installer->uninstallPlugin($plugin);
            }
        } catch (Throwable) {
            // not registered
        }
        foreach (['custom/plugins/' . $name, 'engine/Shopware/Plugins/Community/Frontend/' . $name] as $path) {
            FixturePlugin::remove($this->shopPath($path));
        }
        $container->get('dbal_connection')->executeStatement('DELETE FROM s_core_plugins WHERE name = ?', [$name]);
        $container->get('models')->clear();
    }

    private function context(bool $admin, int $userId = 1, ?int $tokenId = null): AdminApiContext
    {
        $role = new Role();
        $role->setAdmin($admin ? 1 : 0);
        $identity = new stdClass();
        $identity->id = $userId;
        $identity->role = $role;

        return new AdminApiContext($identity, null, $this->getContainer()->get('acl'), $tokenId);
    }

    private function upload(string $fixture): Request
    {
        $source = FixturePlugin::materialize($fixture);
        $request = $this->zip($source, $fixture . '.zip');
        FixturePlugin::remove($source);

        return $request;
    }

    private function zip(string $source, string $fileName): Request
    {
        $file = $this->directory . '/' . $fileName;
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry instanceof SplFileInfo && $entry->isFile()) {
                $zip->addFile($entry->getPathname(), substr($entry->getPathname(), \strlen($source) + 1));
            }
        }
        $zip->close();

        return Request::create('/', 'POST', [], [], ['plugin' => new UploadedFile($file, $fileName, 'application/zip', null, true)]);
    }

    private function assertProblem(int $status, callable $call): void
    {
        try {
            $call();
            static::fail('expected problem ' . $status);
        } catch (ProblemException $problem) {
            static::assertSame($status, $problem->getStatus());
        }
    }
}
