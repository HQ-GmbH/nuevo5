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
use Nuevo5\AdminApi\Controller\LogController;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Backend log and system logs through the Admin API, and the entries the Admin API writes itself.
 */
class LogApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const NAME = 'n5test_testing-2026-12-22';

    protected function tearDown(): void
    {
        @unlink($this->path());
    }

    public function testEveryRouteNeedsItsPrivilege(): void
    {
        $this->assertRoutesNeedPrivileges('system-info', ['name' => self::NAME]);
    }

    public function testChangesAreLoggedWithoutValues(): void
    {
        $this->signIn();
        $unit = $this->requestJson(201, 'POST', '/v1/units', ['name' => 'n5geheim', 'unit' => 'n5g']);
        $this->requestJson(200, 'PUT', '/v1/units/' . $unit['id'], ['name' => 'n5geheim2', 'changed' => $unit['changed']]);
        $this->requestJson(422, 'PUT', '/v1/units/' . $unit['id'], ['name' => '', 'changed' => null, 'force' => true]);
        $this->requestJson(204, 'DELETE', '/v1/units/' . $unit['id']);

        $entries = $this->requestJson(200, 'GET', '/v1/logs/backend?limit=3')['data'];
        static::assertSame(['units.delete', 'units.update', 'units.create'], array_column($entries, 'route'));
        static::assertStringStartsWith('DELETE /v1/units/' . $unit['id'] . ', backend user ', $entries[0]['text']);
        static::assertStringStartsWith('PUT /v1/units/' . $unit['id'] . ', fields: name, backend user ', $entries[1]['text']);
        static::assertStringContainsString('fields: name, unit, new record: ' . $unit['id'], $entries[2]['text']);
        static::assertStringNotContainsString('geheim', (string) json_encode($entries));
    }

    public function testListOfTheBackendLog(): void
    {
        $this->signIn();
        $this->requestJson(200, 'GET', '/v1/logs/backend/schema');
        $id = $this->insert('n5 module', '<b>Artikel</b> &quot;Hut&quot;<br/>gespeichert für max@example.com');
        $entries = $this->requestJson(200, 'GET', '/v1/logs/backend?q=n5%20module&filter[type]=backend')['data'];
        static::assertSame([$id], array_column($entries, 'id'));
        static::assertSame(['Artikel "Hut" gespeichert für ***', null], [$entries[0]['text'], $entries[0]['route']]);
        static::assertContains($id, array_column($this->requestJson(200, 'GET', '/v1/logs/backend?q=192.0.0.0')['data'], 'id'));
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/logs/backend?q=n5%20module&filter[date][gt]=2099-01-01')['data']);
    }

    public function testDeletingLeavesATrace(): void
    {
        $this->signIn();
        $first = $this->insert('n5', 'a');
        $second = $this->insert('n5', 'b');
        static::assertSame(['deleted' => 2, 'kept' => 0], $this->requestJson(200, 'POST', '/v1/logs/backend/delete', ['ids' => [$first, $second]]));
        $trace = $this->requestJson(200, 'GET', '/v1/logs/backend?limit=1')['data'][0];
        static::assertSame(LogController::KEY_DELETED, $trace['module']);
        static::assertStringStartsWith('2 entries', $trace['text']);

        $export = $this->insert(ListExportLog::KEY, 'created');
        static::assertSame(['deleted' => 0, 'kept' => 2], $this->requestJson(200, 'POST', '/v1/logs/backend/delete', ['ids' => [$trace['id'], $export]]));
        $this->requestJson(400, 'POST', '/v1/logs/backend/delete', ['ids' => []]);
    }

    public function testSystemLogIsReadWithoutSecretsAndTheAccessIsLogged(): void
    {
        file_put_contents($this->path(), "[2026-12-22 10:00:00] n5test.INFO: Start [] []\n[2026-12-22 10:00:01] n5test.ERROR: Mail an max@example.com {\"password\":\"geheim\"} []\n");
        $this->signIn();
        $files = array_column($this->requestJson(200, 'GET', '/v1/logs/system')['data'], null, 'name');
        static::assertSame(['n5test', 'testing', '2026-12-22'], [$files[self::NAME]['channel'], $files[self::NAME]['environment'], $files[self::NAME]['date']]);

        $path = '/v1/logs/system/' . self::NAME;
        $page = $this->requestJson(200, 'GET', $path);
        static::assertSame(['Mail an ***', 'Start'], array_column($page['entries'], 'message'));
        static::assertSame([['name' => 'password', 'value' => '***']], $page['entries'][0]['context']);
        static::assertNull($page['next']);
        $first = $this->requestJson(200, 'GET', $path . '?order=asc&limit=1');
        static::assertSame(['Mail an ***'], array_column($this->requestJson(200, 'GET', $path . '?order=asc&position=' . $first['next'])['entries'], 'message'));
        static::assertCount(1, $this->requestJson(200, 'GET', $path . '?level=warning')['entries']);
        static::assertCount(0, $this->requestJson(200, 'GET', $path . '?q=geheim')['entries']);
        foreach (['order=up', 'level=loud', 'position=5', 'position=x', 'limit=0'] as $query) {
            $this->requestJson(400, 'GET', $path . '?' . $query);
        }
        $this->requestJson(404, 'GET', '/v1/logs/system/config');

        $response = $this->request('GET', $path . '/download');
        static::assertInstanceOf(StreamedResponse::class, $response);
        static::assertSame('attachment; filename=' . self::NAME . '.log', $response->headers->get('Content-Disposition'));
        static::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        ob_start();
        $response->sendContent();
        $content = (string) ob_get_clean();
        static::assertStringContainsString('Mail an ***', $content);
        static::assertStringNotContainsString('geheim', $content);

        // Several pages are one entry, the download is another
        $log = $this->requestJson(200, 'GET', '/v1/logs/backend?limit=2')['data'];
        static::assertSame([LogController::KEY_DOWNLOADED, LogController::KEY_VIEWED], array_column($log, 'module'));
        static::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_log WHERE `key` = ? AND text LIKE ?', [LogController::KEY_VIEWED, self::NAME . ',%']));
    }

    public function testReadingTheBackendLogIsNotEnoughForTheSystemLogs(): void
    {
        $this->signInWithPrivileges(['log' => ['read']]);
        $this->requestJson(200, 'GET', '/v1/logs/backend');
        $this->requestJson(403, 'POST', '/v1/logs/backend/delete', ['ids' => [1]]);
        $this->requestJson(403, 'GET', '/v1/logs/system');
    }

    private function path(): string
    {
        return $this->getContainer()->getParameter('kernel.logs_dir') . '/' . self::NAME . '.log';
    }

    private function insert(string $key, string $text): int
    {
        $this->connection()->insert('s_core_log', ['type' => 'backend', '`key`' => $key, 'text' => $text, '`date`' => date('Y-m-d H:i:s'), 'user' => 'Demo', 'ip_address' => '192.0.0.0', 'user_agent' => 'n5', 'value4' => '']);

        return (int) $this->connection()->lastInsertId();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
