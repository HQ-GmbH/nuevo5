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
use GuzzleHttp\Psr7\Response;
use Nuevo5\AdminApi\Controller\SoftwareUpdateController;
use Nuevo5\AdminApi\Cronjob\CronStatus;
use Nuevo5\AdminApi\Dashboard\Task\SoftwareUpdateTask;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\AdminApi\Setup\SetupFinding;
use Nuevo5\AdminApi\Setup\SetupItems;
use Nuevo5\AdminApi\SystemCheck\Check\ShopSettings;
use Nuevo5\AdminApi\SystemInfo\FileIntegrity;
use Nuevo5\Components\Update\SoftwareUpdates;
use Nuevo5\Components\Update\UpdateChecks;
use Nuevo5\Components\Update\UpdateSearchCronSubscriber;
use Nuevo5\Components\Update\UpdateSettings;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware\Tests\Unit\Components\Update\UpdateWorld;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Updates from the backend (docs/backend/software-updates.md). The shop that is updated and the server exist only
 * during the test; no test contacts another server or touches the files of the installation.
 */
class SoftwareUpdateApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PATH = '/v1/software-updates';

    private Connection $connection;

    private UpdateWorld $world;

    private UpdateSettings $settings;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM ' . UpdateSettings::TABLE);
        $this->connection->executeStatement('DELETE FROM ' . UpdateSettings::HISTORY);
        $this->connection->executeStatement("UPDATE s_core_plugins SET active = 0 WHERE source <> 'Default'");
        $this->settings = new UpdateSettings($this->connection);
        $this->world = new UpdateWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testEveryEndpointNeedsItsPrivilege(): void
    {
        $this->assertRoutesNeedPrivileges('software-updates');
    }

    /**
     * As delivered: off, and a development version cannot be updated.
     */
    public function testADevelopmentVersionCannotBeUpdated(): void
    {
        $this->signIn();
        $state = $this->requestJson(200, 'GET', self::PATH);
        static::assertSame([false, false, null, []], [$state['enabled'], $state['dailySearch'], $state['update'], $state['history']]);
        static::assertSame([['no_version'], 'HQ-GmbH/nuevo5'], [$state['blockers'], $state['repository']]);

        $body = ['enabled' => true, 'dailySearch' => false, 'preReleases' => false, 'changed' => $state['changed']];
        static::assertSame('password_required', $this->requestJson(403, 'PUT', self::PATH . '/settings', $body)['code']);
        $this->confirmPassword();
        static::assertSame('blocked', $this->requestJson(409, 'PUT', self::PATH . '/settings', $body)['code']);
        foreach (['search' => [], 'check' => [], 'download' => ['version' => '1.2.0'], 'unpack' => ['version' => '1.2.0'], 'start' => ['version' => '1.2.0']] as $action => $json) {
            static::assertSame('blocked', $this->requestJson(409, 'POST', self::PATH . '/' . $action, $json)['code'], $action);
        }
    }

    public function testNothingIsAskedBeforeItIsSwitchedOn(): void
    {
        $this->world->publish(UpdateWorld::files());
        $this->signIn();
        $handler = $this->handler();
        static::assertSame('disabled', $this->call($handler, 409, 'POST', '/search', [])['code']);
        static::assertSame(['result' => 'off'], $this->cron()->run());

        $state = $this->call($handler, 200, 'GET', '');
        $this->confirmPassword();
        $errors = array_column($this->call($handler, 422, 'PUT', '/settings', ['enabled' => 'yes', 'changed' => $state['changed']])['errors'], 'code', 'field');
        static::assertSame(['enabled' => 'type', 'dailySearch' => 'required', 'preReleases' => 'required'], $errors);
        $saved = $this->call($handler, 200, 'PUT', '/settings', ['enabled' => true, 'dailySearch' => false, 'preReleases' => false, 'changed' => $state['changed']]);
        static::assertTrue($saved['enabled']);
        static::assertNotNull($saved['enabledBy']);
        static::assertNotNull($saved['enabledAt']);
        static::assertSame('changed', $this->call($handler, 409, 'PUT', '/settings', ['enabled' => true, 'dailySearch' => true, 'preReleases' => false, 'changed' => $state['changed']])['code']);
        // The daily search has a switch of its own
        static::assertSame(['result' => 'off'], $this->cron()->run());
        static::assertSame([], $this->world->requests);

        $this->call($handler, 200, 'PUT', '/settings', ['enabled' => true, 'dailySearch' => true, 'preReleases' => false, 'changed' => $saved['changed']]);
        static::assertSame(['result' => 'available'], $this->cron()->run());
        static::assertCount(2, $this->world->requests);
    }

    public function testPreReleasesAreADeliberateChoice(): void
    {
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1']);
        $this->switchOn();
        $this->signIn();
        $handler = $this->handler();
        $state = $this->call($handler, 200, 'POST', '/search', []);
        static::assertSame(['current', null, false, false], [$state['searchResult'], $state['update'], $state['preReleases'], $state['usesPreReleases']]);

        $body = ['enabled' => true, 'dailySearch' => false, 'preReleases' => true, 'changed' => $state['changed']];
        static::assertSame('password_required', $this->call($handler, 403, 'PUT', '/settings', $body)['code']);
        static::assertSame('password_required', $this->call($handler, 403, 'PUT', '/settings', ['enabled' => false] + $body)['code']);
        // Switching off never needs the password
        $this->settings->update(['pre_releases' => 1]);
        $state = $this->call($handler, 200, 'PUT', '/settings', ['enabled' => false, 'changed' => $this->call($handler, 200, 'GET', '')['changed']] + $body);
        static::assertSame([false, true], [$state['enabled'], $state['preReleases']]);
        $this->settings->update(['enabled' => 1, 'pre_releases' => 0]);
        $body['changed'] = $this->call($handler, 200, 'GET', '')['changed'];

        // The next search asks at once, whatever the last one has found
        $this->confirmPassword();
        $state = $this->call($handler, 200, 'PUT', '/settings', $body);
        static::assertSame([true, true, null], [$state['preReleases'], $state['usesPreReleases'], $state['searchedAt']]);
        $state = $this->call($handler, 200, 'POST', '/search', []);
        static::assertSame(['1.2.0-beta.1', true], [$state['update']['version'], $state['update']['preRelease']]);
        static::assertTrue($this->call($handler, 200, 'POST', '/download', ['version' => '1.2.0-beta.1'])['complete']);

        $state = $this->call($handler, 200, 'PUT', '/settings', ['preReleases' => false, 'changed' => $state['changed']] + $body);
        static::assertSame([null, null], [$state['update'], $state['searchResult']]);

        // GitHub refuses requests for an hour, whatever the shop looks for
        $this->world->answers['/repos' . UpdateWorld::REPOSITORY . '/releases'] = new Response(429);
        $state = $this->call($handler, 200, 'POST', '/search', []);
        $this->call($handler, 200, 'PUT', '/settings', ['changed' => $state['changed']] + $body);
        $requests = \count($this->world->requests);
        static::assertSame('limited', $this->call($handler, 200, 'POST', '/search', [])['searchResult']);
        static::assertCount($requests, $this->world->requests);

        // A shop that runs a pre-release needs no choice
        $this->settings->update(['pre_releases' => 0]);
        $state = $this->call($this->handler('1.2.0-beta.1'), 200, 'GET', '');
        static::assertSame([false, true], [$state['preReleases'], $state['usesPreReleases']]);
    }

    public function testInstallsAnUpdateStepByStep(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files());
        $this->switchOn();
        $this->signIn();
        $handler = $this->handler();
        static::assertSame('no_update', $this->call($handler, 409, 'POST', '/check', [])['code']);

        $state = $this->call($handler, 200, 'POST', '/search', []);
        static::assertSame(['available', '1.2.0', false, 0], [$state['searchResult'], $state['update']['version'], $state['update']['downloaded'], $state['update']['downloadedBytes']]);
        static::assertSame(1, $this->task()->count);

        $version = ['version' => '1.2.0'];
        static::assertSame('other_version', $this->call($handler, 409, 'POST', '/download', ['version' => '1.1.5'])['code']);
        static::assertSame('not_downloaded', $this->call($handler, 409, 'POST', '/unpack', $version)['code']);
        static::assertSame(['bytes' => $manifest->size, 'size' => $manifest->size, 'complete' => true], $this->call($handler, 200, 'POST', '/download', $version));

        $checks = $this->call($handler, 200, 'POST', '/check', []);
        static::assertSame([
            'version' => 'ok', 'php' => 'ok', 'database' => 'ok', 'config' => 'ok', 'linked' => 'ok', 'writable' => 'ok', 'space' => 'ok', 'plugins' => 'ok', 'files' => 'unknown',
        ], array_column($checks['checks'], 'status', 'key'));
        static::assertTrue($this->call($handler, 200, 'POST', '/unpack', $version)['complete']);

        $start = $version + ['backupDone' => true, 'restoreKnown' => true, 'acceptWarnings' => false];
        static::assertSame('password_required', $this->call($handler, 403, 'POST', '/start', $start)['code']);
        $this->confirmPassword();
        $errors = array_column($this->call($handler, 422, 'POST', '/start', ['backupDone' => false] + $start)['errors'], 'code', 'field');
        static::assertSame(['backupDone' => 'required'], $errors);
        static::assertFileDoesNotExist($this->world->root . '/files/update/update.json');

        $answer = $this->call($handler, 200, 'POST', '/start', $start);
        static::assertSame('/recovery/update/index.php', $answer['path']);
        $stored = json_decode((string) file_get_contents($this->world->root . '/files/update/update.json'), true);
        static::assertSame([hash('sha256', $answer['accessCode']), '1.2.0', 'admin/software-updates'], [$stored['accessHash'], $stored['version'], $stored['returnPath']]);
        $state = $this->call($handler, 200, 'GET', '');
        static::assertTrue($state['running']);
        static::assertSame([['1.1.0', '1.2.0', null]], array_map(static fn (array $row): array => [$row['fromVersion'], $row['toVersion'], $row['finishedAt']], $state['history']));
        static::assertSame('running', $this->call($handler, 409, 'DELETE', '/package')['code']);
        // The code of the updater is nowhere in the database
        static::assertStringNotContainsString($answer['accessCode'], (string) json_encode($this->connection->fetchAllAssociative('SELECT * FROM s_core_log ORDER BY id DESC LIMIT 5')));

        // The updater has finished, the shop runs with the new version
        unlink($this->world->root . '/files/update/update.json');
        $state = $this->call($this->handler('1.2.0'), 200, 'GET', '');
        static::assertNotNull($state['history'][0]['finishedAt']);
        static::assertNull($state['update']);
        static::assertSame([], glob($this->world->root . '/var/updates/*.zip'));
        static::assertSame(0, $this->task('1.2.0')->count);

        // Deleting was broken off: the rest goes with the next visit. Files of an update that is not finished stay, also
        // those of the same package after going back to the older version.
        $state = ['done' => 1, 'total' => 1, 'complete' => true];
        foreach ([['1.2.0', str_repeat('0', 64), true], ['1.1.0', $manifest->sha256, true], ['1.2.0', $manifest->sha256, false]] as [$installed, $checksum, $stays]) {
            (new Filesystem())->dumpFile($this->world->root . '/files/update/update-assets/migrations/1.php', '');
            (new Filesystem())->dumpFile($this->world->root . '/var/updates/unpacked.json', (string) json_encode(['sha256' => $checksum] + $state));
            $this->call($this->handler($installed), 200, 'GET', '');
            static::assertSame($stays, is_dir($this->world->root . '/files/update/update-assets'));
        }
    }

    public function testProblemsStopTheUpdateAndWarningsMustBeAccepted(): void
    {
        $this->connection->executeStatement("INSERT INTO s_core_plugins (namespace, name, label, source, active, added, installation_date, update_date, version, author, copyright, license, support, link, description, capability_update, capability_install, capability_enable) VALUES ('ShopwarePlugins', 'N5UpdateDemo', 'Demo', 'Community', 1, NOW(), NOW(), NOW(), '1.0.0', '', '', '', '', '', '', 1, 1, 1)");
        $this->world->publish(UpdateWorld::files());
        $this->switchOn();
        $this->signIn();
        $this->confirmPassword();
        $handler = $this->handler();
        $this->call($handler, 200, 'POST', '/search', []);
        $this->call($handler, 200, 'POST', '/download', ['version' => '1.2.0']);
        $this->call($handler, 200, 'POST', '/unpack', ['version' => '1.2.0']);
        $start = ['version' => '1.2.0', 'backupDone' => true, 'restoreKnown' => true, 'acceptWarnings' => false];
        $problem = $this->call($handler, 409, 'POST', '/start', $start);
        static::assertSame('warnings', $problem['code']);
        static::assertSame(['Demo'], array_column($problem['updateChecks'], null, 'key')['plugins']['items']);

        // The same update for a newer PHP than any
        $this->world->publish(UpdateWorld::files(), ['minimumPhp' => '99.0', 'minimumVersion' => '1.1.5']);
        $this->searchedLongAgo();
        $this->call($handler, 200, 'POST', '/search', []);
        $this->call($handler, 200, 'POST', '/download', ['version' => '1.2.0']);
        $problem = $this->call($handler, 409, 'POST', '/start', ['acceptWarnings' => true] + $start);
        static::assertSame('checks_failed', $problem['code']);
        $status = array_column($problem['updateChecks'], 'status', 'key');
        static::assertSame(['error', 'error'], [$status['php'], $status['version']]);
        static::assertSame([], $this->call($handler, 200, 'GET', '')['history']);

        // A directory of the package that leads out of the shop, deep inside
        mkdir($this->world->root . '/elsewhere');
        mkdir($this->world->root . '/engine/Nuevo5');
        symlink($this->world->root . '/elsewhere', $this->world->root . '/engine/Nuevo5/Components');
        $checks = array_column($this->call($handler, 200, 'POST', '/check', [])['checks'], null, 'key');
        static::assertSame(['error', ['engine/Nuevo5/Components']], [$checks['linked']['status'], $checks['linked']['items']]);

        $this->call($handler, 204, 'DELETE', '/package');
        static::assertFalse($this->call($handler, 200, 'GET', '')['update']['downloaded']);
    }

    /**
     * The updater would stop at the same file, but the shop would be closed by then.
     */
    public function testAnotherConfigurationFileStopsTheUpdateBeforeTheShopIsClosed(): void
    {
        $this->world->publish(UpdateWorld::files());
        $this->switchOn();
        $this->signIn();
        $this->confirmPassword();
        $handler = $this->handler();
        $this->call($handler, 200, 'POST', '/search', []);
        $this->call($handler, 200, 'POST', '/download', ['version' => '1.2.0']);
        $this->call($handler, 200, 'POST', '/unpack', ['version' => '1.2.0']);
        // Nothing runs the file
        $file = $this->world->root . '/config_production.php';
        file_put_contents($file, '<?php throw new Exception("executed");');

        $check = array_column($this->call($handler, 200, 'POST', '/check', [])['checks'], null, 'key')['config'];
        static::assertSame(['error', ['file' => 'config_production.php']], [$check['status'], $check['params']]);
        $start = ['version' => '1.2.0', 'backupDone' => true, 'restoreKnown' => true, 'acceptWarnings' => true];
        $problem = $this->call($handler, 409, 'POST', '/start', $start);
        static::assertSame(['checks_failed', 'error'], [$problem['code'], array_column($problem['updateChecks'], 'status', 'key')['config']]);
        static::assertFileDoesNotExist($this->world->root . '/files/update/update.json');

        rename($file, $this->world->root . '/config_secrets.php');
        $this->call($handler, 200, 'POST', '/start', $start);
    }

    public function testTellsWhatIsWrongWithTheServer(): void
    {
        $this->switchOn();
        $this->signIn();
        $handler = $this->handler();
        $list = '/repos' . UpdateWorld::REPOSITORY . '/releases';
        foreach (['unreachable' => new Response(500), 'limited' => new Response(403, ['X-RateLimit-Remaining' => '0']), 'invalid' => new Response(200, [], '<html>')] as $result => $answer) {
            $this->world->answers[$list] = $answer;
            static::assertSame($result, $this->call($handler, 200, 'POST', '/search', [])['searchResult']);
            static::assertSame($result, $this->call($handler, 200, 'GET', '')['searchResult']);
            $this->searchedLongAgo();
        }
        // Results of earlier versions
        $this->settings->update(['search_result' => 'signature', 'highest_version' => '9.0.0', 'highest_created' => '2099-01-01 00:00:00']);
        static::assertNull($this->call($handler, 200, 'GET', '')['searchResult']);

        $this->world->answers = [];
        $this->world->publish(UpdateWorld::files());
        static::assertSame('1.2.0', $this->call($handler, 200, 'POST', '/search', [])['update']['version']);
        $path = UpdateWorld::path('nuevo5-1.2.0.zip');
        $package = $this->world->server[$path];
        unset($this->world->server[$path]);
        static::assertSame('unreachable', $this->call($handler, 502, 'POST', '/download', ['version' => '1.2.0'])['code']);
        $this->world->answers[$path] = new Response(429);
        static::assertSame('limited', $this->call($handler, 502, 'POST', '/download', ['version' => '1.2.0'])['code']);
        $this->world->answers = [];
        $this->world->server[$path] = strrev($package);
        static::assertSame('package', $this->call($handler, 409, 'POST', '/download', ['version' => '1.2.0'])['code']);
        static::assertSame([], glob($this->world->root . '/var/updates/*.zip*'));
    }

    public function testChecklistRemindsOfUpdatesUntilTheyAreOn(): void
    {
        static::assertSame(['off'], $this->setupFindings('1.1.0'));
        // A development version cannot be updated, there is nothing to do
        static::assertSame([], $this->setupFindings(null));
        $this->switchOn();
        static::assertSame([], $this->setupFindings('1.1.0'));
        static::assertSame([], $this->world->requests);
    }

    /**
     * @return list<string>
     */
    private function setupFindings(?string $installed): array
    {
        $items = new SetupItems($this->connection, new ShopSettings($this->connection), static::createStub(CronStatus::class), $this->updates($installed), $this->settings);

        return array_map(static fn (SetupFinding $finding): string => $finding->code, iterator_to_array(($items->get('software-updates')->find)(), false));
    }

    private function switchOn(): void
    {
        $this->settings->update(['enabled' => 1, 'daily_search' => 0]);
    }

    private function searchedLongAgo(): void
    {
        $this->settings->update(['searched_at' => '2026-01-01 00:00:00']);
    }

    private function updates(?string $installed = '1.1.0'): SoftwareUpdates
    {
        $source = $this->world->source();

        return new SoftwareUpdates($this->settings, $source, $this->world->package($source), $installed);
    }

    private function cron(): UpdateSearchCronSubscriber
    {
        return new UpdateSearchCronSubscriber($this->connection, $this->settings, $this->updates());
    }

    private function task(string $installed = '1.1.0'): TaskResult
    {
        return (new SoftwareUpdateTask($this->updates($installed), $this->settings))->load(new AdminApiContext(null, null, $this->getContainer()->get('acl')), 'de');
    }

    private function handler(string $installed = '1.1.0'): AdminApiHandler
    {
        $container = $this->getContainer();
        $source = $this->world->source();
        $package = $this->world->package($source);
        $paths = $container->get(AdminPaths::class);

        return new AdminApiHandler([
            new SoftwareUpdateController(
                $this->connection,
                $this->updates($installed),
                $this->settings,
                $source,
                $package,
                new UpdateChecks($this->world->root, $this->connection, new PluginRecords($this->connection), new FileIntegrity($this->world->root, $this->world->root . '/none'), $package),
                new PasswordConfirmation($container),
                $paths,
                new NullLogger()
            ),
        ], $container, $paths, $container->get(BackendSessionManager::class), new NullLogger());
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array<string, mixed>
     */
    private function call(AdminApiHandler $handler, int $status, string $method, string $path, ?array $json = null): array
    {
        $response = $handler->handle($this->createRequest($method, self::PATH . $path, $json));
        $content = (string) $response->getContent();
        static::assertSame($status, $response->getStatusCode(), $method . ' ' . $path . ': ' . $content);
        static::assertSame([], $this->openApiDescription()->checkResponse($method, self::PATH . $path, $response), $content);

        return $content !== '' ? json_decode($content, true, 512, JSON_THROW_ON_ERROR) : [];
    }
}
