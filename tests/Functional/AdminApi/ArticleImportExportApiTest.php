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

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Import and export of articles (CSV, XLSX) through the Admin API (docs/admin-api/README.md, "Import und Export von
 * Artikeln").
 */
class ArticleImportExportApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5i' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testExportImportAndRestore(): void
    {
        $first = $this->createArticle('Eins', 5, 119.0);
        $this->createArticle('Zwei', 2, 59.5);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $fields = $this->decode($this->request('GET', '/v1/articles/import-export/fields', $cookies));
        static::assertTrue($fields['canImport']);
        static::assertTrue($fields['canExport']);
        $names = array_column($fields['fields'], 'name');
        foreach (['number', 'name', 'inStock', 'price.EK', 'pseudoPrice.EK', 'categories', 'supplier', 'tax'] as $name) {
            static::assertContains($name, $names);
        }

        // Export: the rows of a filter, collected in steps, then the file
        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $this->marker]]], 'mainVariantsOnly' => true];
        $response = $this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + ['fields' => ['name', 'inStock', 'price.EK'], 'options' => ['format' => 'csv']]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $export = $this->decode($response);
        static::assertSame(2, $export['total']);
        static::assertSame(['number', 'name', 'inStock', 'price.EK'], $export['fields']);
        static::assertSame(409, $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies)->getStatusCode(), 'no file before the last step');
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, ['limit' => 1]));
        static::assertSame('open', $export['status']);
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs/' . $export['id'] . '/step', $cookies, $writing, []));
        static::assertSame('done', $export['status']);
        static::assertTrue($export['fileReady']);

        $download = $this->request('GET', '/v1/articles/export/runs/' . $export['id'] . '/download', $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $download);
        $content = (string) file_get_contents($download->getFile()->getPathname());
        static::assertStringStartsWith("\u{FEFF}number;name;inStock;price.EK\r\n", $content);
        static::assertStringContainsString($this->marker . '-Eins;Eins ' . $this->marker . ";5;119,00\r\n", $content);

        // Import: the exported file with a changed stock and a new article
        $content = str_replace($this->marker . '-Eins;Eins ' . $this->marker . ';5;', $this->marker . '-Eins;Eins ' . $this->marker . ';7;', $content);
        $content = str_replace('number;name;inStock;price.EK', 'number;name;inStock;price.EK;supplier;tax', $content);
        $content .= $this->marker . '-Neu;Neu ' . $this->marker . ';3;1:20,00|10:18,00;' . $this->marker . ' Hersteller;19' . "\r\n";
        $content .= $this->marker . '-Eins;Doppelt;1;1,00;;' . "\r\n";

        $upload = $this->upload($content, 'artikel.csv', $cookies, $writing);
        static::assertSame(201, $upload->getStatusCode(), (string) $upload->getContent());
        $file = $this->decode($upload);
        static::assertSame(['delimiter' => ';', 'encoding' => 'UTF-8'], $file['options']);
        static::assertSame(['number', 'name', 'inStock', 'price.EK', 'supplier', 'tax'], $file['headers']);
        static::assertSame(array_combine($file['headers'], $file['headers']), $file['mapping']);

        $response = $this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'options' => ['backup' => true]]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $run = $this->decode($response);
        static::assertSame('checking', $run['status']);
        static::assertSame(4, $run['total']);
        static::assertSame(409, $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, [])->getStatusCode(), 'import only after the test run');

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/check', $cookies, $writing, ['limit' => 200]));
        static::assertSame('checked', $run['status']);
        static::assertSame(1, $run['plans']['new']);
        static::assertSame(1, $run['plans']['change']);
        static::assertSame(1, $run['plans']['unchanged']);
        static::assertSame(1, $run['plans']['error']);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']), 'the test run saves nothing');

        $rows = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=error', $cookies));
        static::assertSame(1, $rows['total']);
        static::assertSame(5, $rows['items'][0]['line']);
        static::assertSame([['field' => 'number', 'code' => 'duplicate']], $rows['items'][0]['errors']);
        $rows = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'] . '/rows?filter=change', $cookies));
        static::assertSame($this->marker . '-Eins', $rows['items'][0]['number']);
        static::assertSame(['inStock'], array_column($rows['items'][0]['changes'], 'field'));

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 200]));
        static::assertSame('done', $run['status']);
        static::assertSame(1, $run['counts']['changed']);
        static::assertSame(1, $run['counts']['created']);
        static::assertSame(1, $run['counts']['failed']);
        static::assertSame(7, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));
        $created = $this->connection->fetchAssociative(
            'SELECT a.id, a.active, s.name AS supplier FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id JOIN s_articles_supplier s ON s.id = a.supplierID WHERE d.ordernumber = ?',
            [$this->marker . '-Neu']
        );
        static::assertIsArray($created);
        static::assertSame(0, (int) $created['active'], 'new articles are inactive unless the file says otherwise');
        static::assertSame($this->marker . ' Hersteller', $created['supplier']);
        static::assertSame(['1', '10'], array_map('strval', $this->connection->fetchFirstColumn("SELECT `from` FROM s_articles_prices WHERE articleID = ? AND pricegroup = 'EK' ORDER BY `from`", [(int) $created['id']])));

        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, []));
        static::assertSame('restored', $run['status']);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));
        static::assertSame($first, (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        static::assertSame(204, $this->request('DELETE', '/v1/articles/import/runs/' . $run['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(204, $this->request('DELETE', '/v1/articles/export/runs/' . $export['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/articles/export/runs/' . $export['id'], $cookies)->getStatusCode());
    }

    /**
     * Background processing (decision of the project lead 2026-12-20): the runs are handed to the worker, the
     * browser only reads the progress; pausing takes a run out of the background.
     */
    public function testBackgroundProcessingOfExportImportAndMassEditing(): void
    {
        $first = $this->createArticle('Eins', 5, 119.0);
        $this->createArticle('Zwei', 2, 59.5);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $worker = $this->getContainer()->get(BackgroundRuns::class);
        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $this->marker]]], 'mainVariantsOnly' => true];

        // Export
        $export = $this->decode($this->request('POST', '/v1/articles/export/runs', $cookies, $writing, $source + ['fields' => ['inStock'], 'options' => ['format' => 'csv'], 'background' => true]));
        static::assertTrue($export['background']);
        static::assertNull($export['backgroundError']);
        $status = $this->decode($this->request('GET', '/v1/background-runs/status', $cookies));
        static::assertGreaterThanOrEqual(1, $status['pending']);
        static::assertSame(BackgroundRuns::STALE_SECONDS, $status['staleSeconds']);

        $result = $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        static::assertFalse($result['busy']);
        $export = $this->decode($this->request('GET', '/v1/articles/export/runs/' . $export['id'], $cookies));
        static::assertSame('done', $export['status']);
        static::assertTrue($export['fileReady']);
        static::assertFalse($export['background'], 'a finished run leaves the background');
        $status = $this->decode($this->request('GET', '/v1/background-runs/status', $cookies));
        static::assertSame('console', $status['via']);
        static::assertFalse($status['stale']);

        // Import: test run in the background, then waiting for the confirmation
        $content = "number;inStock\r\n" . $this->marker . "-Eins;9\r\n";
        $file = $this->decode($this->upload($content, 'artikel.csv', $cookies, $writing));
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => $file['mapping'], 'background' => true]));
        static::assertTrue($run['background']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $run = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'], $cookies));
        static::assertSame('checked', $run['status']);
        static::assertFalse($run['background'], 'the import waits for the confirmation');
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        // Confirmation, pause, continue
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['background' => true]));
        static::assertSame('open', $run['status']);
        static::assertTrue($run['background']);
        $run = $this->decode($this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/pause', $cookies, $writing, []));
        static::assertFalse($run['background']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']), 'a paused run is left alone');
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/step', $cookies, $writing, ['background' => true]);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $run = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'], $cookies));
        static::assertSame('done', $run['status']);
        static::assertSame(9, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        // Restoring in the background
        $this->request('POST', '/v1/articles/import/runs/' . $run['id'] . '/restore', $cookies, $writing, ['background' => true]);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $run = $this->decode($this->request('GET', '/v1/articles/import/runs/' . $run['id'], $cookies));
        static::assertSame('restored', $run['status']);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE ordernumber = ?', [$this->marker . '-Eins']));

        // Mass editing, unchanged except for the background
        $response = $this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, $source + ['operations' => [['field' => 'inStock', 'operator' => 'add', 'value' => 2]], 'background' => true]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $massEdit = $this->decode($response);
        static::assertTrue($massEdit['background']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        $massEdit = $this->decode($this->request('GET', '/v1/articles/mass-edit/runs/' . $massEdit['id'], $cookies));
        static::assertSame('done', $massEdit['status']);
        static::assertSame(2, $massEdit['counts']['done']);
        static::assertSame(7, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE articleID = ?', [$first]));
        $massEdit = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs/' . $massEdit['id'] . '/restore', $cookies, $writing, ['background' => true]));
        static::assertSame('restoring', $massEdit['status']);
        $worker->work(60, BackgroundRuns::VIA_CONSOLE);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE articleID = ?', [$first]));
        static::assertSame(422, $this->request('POST', '/v1/articles/mass-edit/runs/' . $massEdit['id'] . '/step', $cookies, $writing, ['background' => true, 'limit' => 5])->getStatusCode());
    }

    public function testTemplatesAndExampleFile(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $body = ['name' => 'Lieferant ' . $this->marker, 'mapping' => ['number' => 'Artikelnummer', 'inStock' => 'Bestand'], 'options' => ['delimiter' => ',', 'decimal' => '.']];
        $response = $this->request('POST', '/v1/articles/import/templates', $cookies, $writing, $body);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $template = $this->decode($response);
        static::assertSame($body['mapping'], $template['mapping']);
        static::assertSame(',', $template['options']['delimiter']);
        static::assertSame(422, $this->request('POST', '/v1/articles/import/templates', $cookies, $writing, $body)->getStatusCode(), 'names are unique');
        $invalid = $this->request('POST', '/v1/articles/import/templates', $cookies, $writing, ['name' => 'x', 'mapping' => ['inStock' => 'Bestand', 'secret' => 'y']]);
        static::assertSame(['mapping.secret', 'mapping.number'], array_column($this->decode($invalid)['errors'], 'field'));

        $example = $this->request('GET', '/v1/articles/import/example?template=' . $template['id'], $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $example);
        $content = (string) file_get_contents($example->getFile()->getPathname());
        static::assertStringStartsWith("\u{FEFF}Artikelnummer,Bestand\r\nBEISPIEL-1,10\r\n", $content);
        $xlsx = $this->request('GET', '/v1/articles/import/example?format=xlsx', $cookies);
        static::assertSame(200, $xlsx->getStatusCode());

        static::assertSame(204, $this->request('DELETE', '/v1/articles/import/templates/' . $template['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', '/v1/articles/import/templates/' . $template['id'], $cookies, $writing)->getStatusCode());
    }

    public function testFilesAreCheckedWhenUploaded(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->upload('<?php echo 1;', 'artikel.php', $cookies, $writing);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame('format', $this->decode($response)['code']);

        $response = $this->upload("number;name\nA;Gr\xFCn\n", 'artikel.csv', $cookies, $writing);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $file = $this->decode($response);
        static::assertSame('Windows-1252', $file['options']['encoding']);
        static::assertSame([['A', 'Grün']], $file['sample']);

        $response = $this->request('POST', '/v1/articles/import/runs', $cookies, $writing, ['fileId' => $file['fileId'], 'mapping' => ['name' => 'name'], 'options' => ['encoding' => 'Windows-1252']]);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'mapping.number', 'code' => 'required']], $this->decode($response)['errors']);

        $this->createUser('n5_other_importer', $this->roleWith(['articlelist' => ['read', 'import'], 'article' => ['read', 'save']]));
        $this->getContainer()->reset('acl');
        $csrf = $this->login('n5_other_importer', 'secret-password-1');
        $response = $this->request('POST', '/v1/articles/import/runs', $this->sessionCookie(), ['HTTP_X_CSRF_TOKEN' => $csrf], ['fileId' => $file['fileId'], 'mapping' => ['number' => 'number']]);
        static::assertSame(404, $response->getStatusCode(), 'uploads belong to their user');
    }

    public function testWithoutThePrivilegesOfImportAndExport(): void
    {
        $this->createUser('n5_import_reader', $this->roleWith(['articlelist' => ['read'], 'article' => ['read', 'save']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_import_reader', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $fields = $this->decode($this->request('GET', '/v1/articles/import-export/fields', $cookies));
        static::assertFalse($fields['canImport']);
        static::assertFalse($fields['canExport']);
        static::assertSame(403, $this->request('GET', '/v1/articles/import/runs', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/export/runs', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['variantIds' => [1]])->getStatusCode());
    }

    public function testImportAlsoNeedsArticleSave(): void
    {
        $this->createUser('n5_import_nosave', $this->roleWith(['articlelist' => ['read', 'import', 'export'], 'article' => ['read']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_import_nosave', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $fields = $this->decode($this->request('GET', '/v1/articles/import-export/fields', $cookies));
        static::assertFalse($fields['canImport'], 'importing also needs article/save');
        static::assertTrue($fields['canExport']);
        static::assertSame(403, $this->upload("number\nA\n", 'a.csv', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf])->getStatusCode());
    }

    private function createArticle(string $name, int $inStock, float $price): int
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);

        return $resource->create([
            'name' => $name . ' ' . $this->marker,
            'active' => true,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'mainDetail' => [
                'number' => $this->marker . '-' . $name,
                'active' => true,
                'inStock' => $inStock,
                'prices' => [['customerGroupKey' => 'EK', 'price' => $price]],
            ],
        ])->getId();
    }

    /**
     * @param array<string, string> $cookies
     * @param array<string, string> $server
     */
    private function upload(string $content, string $name, array $cookies, array $server): Response
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5-import-test-');
        $this->files[] = $path;
        file_put_contents($path, $content);
        $request = Request::create('/admin-api/v1/articles/import/files', 'POST', [], $cookies, ['file' => new UploadedFile($path, $name, null, null, true)], $server + ['HTTP_ORIGIN' => 'http://localhost']);

        return $this->handler->handle($request);
    }

    /**
     * @param array<string, list<string>> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_import_test_role_' . $this->marker . '_' . bin2hex(random_bytes(2)),
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $roleId = (int) $this->connection->lastInsertId();
        foreach ($privileges as $resource => $names) {
            $resourceId = (int) $this->connection->fetchOne('SELECT id FROM s_core_acl_resources WHERE name = ?', [$resource]);
            static::assertGreaterThan(0, $resourceId, $resource);
            foreach ($names as $privilege) {
                $privilegeId = (int) $this->connection->fetchOne('SELECT id FROM s_core_acl_privileges WHERE resourceID = ? AND name = ?', [$resourceId, $privilege]);
                static::assertGreaterThan(0, $privilegeId, $resource . '/' . $privilege);
                $this->connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => $resourceId, 'privilegeID' => $privilegeId]);
            }
        }

        return $roleId;
    }

    private function createUser(string $username, int $roleId): void
    {
        $registry = $this->getContainer()->get('passwordencoder');
        $encoder = $registry->getEncoderByName($registry->getDefaultPasswordEncoderName());

        $this->connection->insert('s_core_auth', [
            'roleID' => $roleId,
            'username' => $username,
            'password' => $encoder->encodePassword('secret-password-1'),
            'encoder' => $encoder->getName(),
            'localeID' => 1,
            'name' => $username,
            'email' => $username . '@example.org',
            'active' => 1,
            'failedlogins' => 0,
            'lockeduntil' => (new DateTime('1970-01-01'))->format('Y-m-d H:i:s'),
        ]);
    }

    private function login(string $username = 'demo', string $password = 'demo'): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => $username, 'password' => $password]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
