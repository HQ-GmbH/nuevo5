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

use FilesystemIterator;
use Nuevo5\AdminApi\Controller\PluginMigrationController;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Models\User\Role;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Unit\PluginMigration\FixturePlugin;
use Shopware_Components_Auth;
use SplFileInfo;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use ZipArchive;

/**
 * Plugin migration through the Admin API (step M1c, docs/admin-api/README.md, "Plugin-Migration").
 */
class PluginMigrationApiTest extends TestCase
{
    use ContainerTrait;

    private string $directory;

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
        FixturePlugin::remove($this->directory);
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

        $applied = $controller->apply($byId, $context);
        static::assertSame(\count($changes), $applied['applied']['changedFiles']);

        $download = $controller->download($byId, $context);
        static::assertInstanceOf(BinaryFileResponse::class, $download);
        static::assertSame('application/zip', $download->headers->get('Content-Type'));
        static::assertStringContainsString('N5FixtureLegacy-nuevo5.zip', (string) $download->headers->get('Content-Disposition'));
        $zip = new ZipArchive();
        static::assertTrue($zip->open($download->getFile()->getPathname()));
        static::assertNotFalse($zip->locateName('N5FixtureLegacy/plugin.xml'));
        $zip->close();

        static::assertCount(1, $controller->list(new Request(), $context)['items']);
        // Another administrator does not see the upload
        $this->assertProblem(404, fn () => $controller->read($byId, $this->context(true, 2)));

        static::assertSame(204, $controller->delete($byId, $context)->getStatusCode());
        $this->assertProblem(404, fn () => $controller->read($byId, $context));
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
    }

    private function controller(): PluginMigrationController
    {
        return new PluginMigrationController(new MigrationJobs($this->directory . '/jobs'), ['enabled' => true]);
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
        $file = $this->directory . '/' . $fixture . '.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry instanceof SplFileInfo && $entry->isFile()) {
                $zip->addFile($entry->getPathname(), substr($entry->getPathname(), \strlen($source) + 1));
            }
        }
        $zip->close();
        FixturePlugin::remove($source);

        return Request::create('/', 'POST', [], [], ['plugin' => new UploadedFile($file, $fixture . '.zip', 'application/zip', null, true)]);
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
