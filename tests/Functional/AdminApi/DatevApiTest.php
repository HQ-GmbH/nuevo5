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
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * DATEV export through the Admin API: settings with the defaults of SKR 03 and SKR 04, status, OSS threshold, checks
 * of the runs. The runs themselves: Shopware\Tests\Functional\Components\Datev\DatevRunsTest.
 */
class DatevApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $container->get(Connection::class)->executeStatement('DELETE FROM s_nuevo5_datev_settings');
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
        parent::tearDown();
    }

    public function testSettingsStatusAndOss(): void
    {
        static::assertSame(401, $this->request('GET', '/v1/datev/settings')->getStatusCode());
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $data = $this->decode($this->request('GET', '/v1/datev/settings', $cookies));
        static::assertFalse($data['settings']['active']);
        static::assertSame('8400', $data['defaults']['SKR03']['revenue.domestic.19']['account']);
        static::assertSame('4400', $data['defaults']['SKR04']['revenue.domestic.19']['account']);
        static::assertSame('10', $data['defaults']['SKR04']['revenue.oss']['taxKey']);
        static::assertContains('consultantNumber', $data['missingSettings']);

        $response = $this->request('PUT', '/v1/datev/settings', $cookies, $writing, ['consultantNumber' => '12', 'accountLength' => 9, 'chart' => 'SKR05', 'foo' => 1]);
        static::assertSame(422, $response->getStatusCode());
        $fields = array_column($this->decode($response)['errors'], 'field');
        static::assertContains('consultantNumber', $fields);
        static::assertContains('accountLength', $fields);
        static::assertContains('chart', $fields);
        static::assertContains('foo', $fields);

        $response = $this->request('PUT', '/v1/datev/settings', $cookies, $writing, [
            'active' => true, 'consultantNumber' => '1234567', 'clientNumber' => '10001', 'chart' => 'SKR04', 'collectiveDebtor' => '10000', 'applyChartDefaults' => true,
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->decode($response);
        static::assertSame(['account' => '4400', 'taxKey' => ''], $data['settings']['accounts']['revenue.domestic.19']);
        static::assertSame([], $data['missingSettings']);
        static::assertSame([], $data['missingAccounts']);

        // Switching the chart keeps own accounts unless they are replaced
        $response = $this->request('PUT', '/v1/datev/settings', $cookies, $writing, ['chart' => 'SKR03', 'applyChartDefaults' => true]);
        static::assertSame('4400', $this->decode($response)['settings']['accounts']['revenue.domestic.19']['account']);
        $response = $this->request('PUT', '/v1/datev/settings', $cookies, $writing, ['replaceAccounts' => true]);
        static::assertSame('8400', $this->decode($response)['settings']['accounts']['revenue.domestic.19']['account']);

        $status = $this->decode($this->request('GET', '/v1/datev/status', $cookies));
        static::assertTrue($status['active']);
        static::assertSame('SKR03', $status['chart']);
        static::assertArrayHasKey('status', $status['oss']);

        $oss = $this->decode($this->request('GET', '/v1/datev/oss', $cookies));
        static::assertSame(10000, $oss['thresholdEuro']);
        static::assertSame(80, $oss['warnPercent']);
        static::assertSame('§ 3c Abs. 4 UStG', $oss['source']);
        static::assertIsInt($oss['currentYearCents']);

        static::assertSame(200, $this->request('GET', '/v1/datev/exports', $cookies)->getStatusCode());
        static::assertSame(200, $this->request('GET', '/v1/datev/runs', $cookies)->getStatusCode());

        // OSS tax rules: overview, checks of the input (nothing is switched here)
        $rules = $this->decode($this->request('GET', '/v1/datev/oss/rules', $cookies));
        static::assertSame('2026-07-13', $rules['sourceDate']);
        static::assertNotContains($rules['sellerCountry'], array_column($rules['countries'], 'country'));
        static::assertContains('AT', array_column($rules['countries'], 'country'));
        $response = $this->request('PUT', '/v1/datev/oss/rules/applied', $cookies, $writing, ['applied' => 'yes']);
        static::assertSame(422, $response->getStatusCode());
        $response = $this->request('POST', '/v1/datev/oss/rules/apply', $cookies, $writing, ['country' => 'AT', 'taxGroupId' => 1, 'rate' => 99]);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame(['rate'], array_column($this->decode($response)['errors'] ?? [], 'field'));
    }

    public function testRunRequests(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->request('POST', '/v1/datev/runs', $cookies, $writing, ['kind' => 'all', 'from' => '2020-02-30', 'pdfs' => 'yes']);
        static::assertSame(422, $response->getStatusCode());
        $fields = array_column($this->decode($response)['errors'], 'field');
        static::assertSame(['kind', 'from', 'to', 'pdfs'], $fields);

        // switched off
        $response = $this->request('POST', '/v1/datev/runs', $cookies, $writing, ['kind' => 'preview', 'from' => '2020-02-01', 'to' => '2020-02-29']);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('inactive', $this->decode($response)['code']);

        $this->request('PUT', '/v1/datev/settings', $cookies, $writing, ['active' => true, 'chart' => 'SKR03', 'applyChartDefaults' => true, 'collectiveDebtor' => '10000']);
        $response = $this->request('POST', '/v1/datev/runs', $cookies, $writing, ['kind' => 'trial', 'from' => '2020-02-01', 'to' => '2020-02-29']);
        static::assertSame('settings_incomplete', $this->decode($response)['code']);

        $response = $this->request('POST', '/v1/datev/runs', $cookies, $writing, ['kind' => 'preview', 'from' => '2020-02-01', 'to' => '2020-02-29']);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $run = $this->decode($response);
        $path = '/v1/datev/runs/' . $run['id'];
        // Handed to the background worker by default; a script can take it out and step it itself
        static::assertTrue($run['background']);
        static::assertSame(422, $this->request('POST', $path . '/step', $cookies, $writing, ['background' => 'no'])->getStatusCode());
        if ($run['status'] === 'open') {
            $run = $this->decode($this->request('POST', $path . '/step', $cookies, $writing, ['background' => false]));
            static::assertFalse($run['background']);
        }
        while ($run['status'] === 'open') {
            $run = $this->decode($this->request('POST', $path . '/step', $cookies, $writing, ['limit' => 500]));
        }
        static::assertSame('done', $run['status']);
        static::assertSame(200, $this->request('GET', $path . '/items?state=error,warning', $cookies)->getStatusCode());
        static::assertSame(422, $this->request('GET', $path . '/items?state=foo', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', $path . '/download/extf', $cookies)->getStatusCode());
        static::assertStringContainsString('Datei nicht vorhanden', (string) $this->request('GET', $path . '/download/xmls_2', $cookies)->getContent(), 'A known file, not an unknown route');
        static::assertStringContainsString('Datei nicht vorhanden', (string) $this->request('GET', $path . '/download/extf_2', $cookies)->getContent());
        static::assertStringContainsString('Datei nicht vorhanden', (string) $this->request('GET', $path . '/download/positions', $cookies)->getContent());
        static::assertSame(404, $this->request('GET', '/v1/datev/runs/999999999', $cookies)->getStatusCode());
        static::assertSame(204, $this->request('DELETE', $path, $cookies, $writing)->getStatusCode());

        $response = $this->request('POST', '/v1/datev/exports/999999999/unlock', $cookies, $writing, ['reason' => '']);
        static::assertSame(422, $response->getStatusCode());
        $response = $this->request('POST', '/v1/datev/exports/999999999/unlock', $cookies, $writing, ['reason' => 'Test']);
        static::assertSame(409, $response->getStatusCode());
    }

    public function testExportsAndConfirmations(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        foreach (['', '/check', '/protocol', '/protocol?format=csv'] as $path) {
            static::assertSame(404, $this->request('GET', '/v1/datev/exports/999999999' . $path, $cookies)->getStatusCode(), $path);
        }

        // An export made before the evidence, its run deleted
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_nuevo5_datev_exports', ['period_from' => '2020-02-01', 'period_to' => '2020-02-29', 'created_at' => '2020-03-01 10:00:00', 'user_name' => 'Test', 'documents' => 2, 'bookings' => 3, 'file_name' => 'EXTF.csv', 'sha256' => str_repeat('a', 64)]);
        $path = '/v1/datev/exports/' . $connection->lastInsertId();
        $export = $this->decode($this->request('GET', $path, $cookies));
        static::assertSame([null, ['documents', 'files', 'checksums', 'comparison', 'downloads']], [$export['evidence'], $export['missing']]);
        static::assertSame(['no_evidence', 'run_missing'], array_column($this->decode($this->request('GET', $path . '/check', $cookies))['findings'], 'code'));
        $pdf = $this->request('GET', $path . '/protocol?lang=en', $cookies);
        static::assertSame([200, 'application/pdf'], [$pdf->getStatusCode(), $pdf->headers->get('Content-Type')]);
        static::assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $entry = $this->decode($this->request('GET', $path, $cookies))['log'][0];
        static::assertSame('download', $entry['action']);
        static::assertStringContainsString('_protocol.pdf, SHA-256 ' . hash('sha256', (string) $pdf->getContent()), $entry['details']);
        static::assertSame(422, $this->request('GET', $path . '/protocol?format=xls&lang=fr', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', $path . '/protocol?format=csv', $cookies)->getStatusCode());

        $response = $this->request('POST', $path . '/confirmations', $cookies, $writing, ['confirmedOn' => '2020-02-01', 'sumKind' => 'foo', 'x' => 1]);
        static::assertSame(['x', 'confirmedOn', 'confirmedBy', 'count', 'sumKind'], array_column($this->decode($response)['errors'], 'field'));
        $response = $this->request('POST', $path . '/confirmations', $cookies, $writing, ['confirmedOn' => '2020-03-02', 'confirmedBy' => 'Kanzlei', 'countKind' => 'bookings', 'count' => 2, 'sumCents' => 100]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $confirmation = $this->decode($response)['confirmations'][0];
        static::assertSame([-1, null], [$confirmation['countDifference'], $confirmation['sumDifferenceCents']], 'The sums of this export are not known');

        $log = $this->decode($this->request('GET', '/v1/datev/log?limit=1', $cookies));
        static::assertSame('confirmation', $log['data'][0]['action']);
        static::assertSame(403, $this->request('POST', $path . '/confirmations', $cookies, [], [])->getStatusCode(), 'Without the CSRF token');
    }

    private function login(): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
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
