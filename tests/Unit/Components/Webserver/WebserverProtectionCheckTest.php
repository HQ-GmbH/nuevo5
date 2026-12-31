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

namespace Shopware\Tests\Unit\Components\Webserver;

use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Nuevo5\Commands\WebserverCheckCommand;
use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\HttpClient\GuzzleFactory;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Self-test of the web server: blocked, delivered, soft 404 of the shop, not reachable, probe files removed.
 */
class WebserverProtectionCheckTest extends TestCase
{
    private string $root;

    /**
     * @var list<string>
     */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/n5-webserver-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/admin-app', 0777, true);
        mkdir($this->root . '/var', 0777, true);
        mkdir($this->root . '/files/documents', 0777, true);
        file_put_contents($this->root . '/admin-app/package.json', "{\n  \"name\": \"nuevo5-admin\"\n}\n");
        $this->requested = [];
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testAllBlocked(): void
    {
        $results = $this->check(static fn (): Response => new Response(404, [], 'Not found'))->run();

        static::assertSame(['admin_app', 'var', 'documents', 'source_map'], array_column($results, 'key'));
        static::assertSame(['ok', 'ok', 'ok', 'ok'], array_column($results, 'status'));
        static::assertSame([404, 404, 404, null], array_column($results, 'httpStatus'));
        static::assertSame('https://shop.example/sub/admin-app/package.json', $this->requested[0]);
        static::assertStringStartsWith('https://shop.example/sub/var/nuevo5-webserver-check-', $this->requested[1]);
        // probe files are removed again
        static::assertSame([], glob($this->root . '/var/nuevo5-webserver-check-*') ?: []);
        static::assertSame([], glob($this->root . '/files/documents/nuevo5-webserver-check-*') ?: []);
    }

    public function testPasswordProtectionIsNoProof(): void
    {
        $results = $this->check(static fn (): Response => new Response(401, ['WWW-Authenticate' => 'Basic'], 'Unauthorized'))->run();

        static::assertSame(['skipped', 'skipped', 'skipped', 'ok'], array_column($results, 'status'));
        static::assertSame(['password', 'password', 'password', null], array_column($results, 'reason'));
        static::assertSame([401, 401, 401, null], array_column($results, 'httpStatus'));
    }

    public function testExitCodeOfTheCommand(): void
    {
        $protected = $this->runCommand(static fn (): Response => new Response(401, ['WWW-Authenticate' => 'Basic'], 'Unauthorized'));
        static::assertSame(0, $protected->getStatusCode());
        static::assertStringContainsString('not checked (password protection)', $protected->getDisplay());
        static::assertStringContainsString('Check again once it has been removed.', $protected->getDisplay());

        $blocked = $this->runCommand(static fn (): Response => new Response(404, [], 'Not found'));
        static::assertSame(0, $blocked->getStatusCode());
        static::assertStringNotContainsString('password protection', $blocked->getDisplay());

        $unreachable = $this->runCommand(static fn (RequestInterface $request): never => throw new ConnectException('refused', new Request('GET', (string) $request->getUri())));
        static::assertSame(WebserverCheckCommand::EXIT_UNKNOWN, $unreachable->getStatusCode());
    }

    public function testDeliveredContentIsReported(): void
    {
        $root = $this->root;
        $results = $this->check(static function (RequestInterface $request) use ($root): Response {
            $path = substr($request->getUri()->getPath(), \strlen('/sub/'));
            if (str_starts_with($path, 'var/')) {
                // the probe file is delivered as it is
                return new Response(200, [], (string) file_get_contents($root . '/' . $path));
            }
            if ($path === 'admin-app/package.json') {
                return new Response(200, [], (string) file_get_contents($root . '/' . $path));
            }

            // "page not found" of the shop with status 200
            return new Response(200, [], '<html>Seite nicht gefunden</html>');
        })->run();

        $byKey = array_column($results, null, 'key');
        static::assertSame('error', $byKey['admin_app']['status']);
        static::assertSame('exposed', $byKey['admin_app']['reason']);
        static::assertSame('error', $byKey['var']['status']);
        static::assertSame('ok', $byKey['documents']['status']);
        static::assertSame('/var/', $byKey['var']['path']);
    }

    public function testNotReachableAndSourceMap(): void
    {
        $results = $this->check(
            static fn (RequestInterface $request): never => throw new ConnectException('refused', new Request('GET', (string) $request->getUri())),
            sourceMap: true
        )->run();

        $byKey = array_column($results, null, 'key');
        static::assertSame('warning', $byKey['admin_app']['status']);
        static::assertSame('request', $byKey['admin_app']['reason']);
        static::assertSame('warning', $byKey['source_map']['status']);
        static::assertSame([], glob($this->root . '/var/nuevo5-webserver-check-*') ?: []);
    }

    public function testMissingFilesAreSkippedAndShopWithoutHost(): void
    {
        unlink($this->root . '/admin-app/package.json');
        $results = $this->check(static fn (): Response => new Response(404), host: '')->run();

        static::assertSame(['var', 'documents', 'source_map'], array_column($results, 'key'));
        static::assertSame('shop', $results[0]['reason']);
        static::assertSame([], $this->requested);
    }

    public function testLibraries(): void
    {
        mkdir($this->root . '/vendor/composer', 0777, true);
        file_put_contents($this->root . '/vendor/composer/installed.json', '{"packages": []}');

        $blocked = array_column($this->check(static fn (): Response => new Response(403, [], 'Forbidden'))->run(), null, 'key');
        static::assertSame('ok', $blocked['vendor']['status']);
        $delivered = array_column($this->check(static fn (): Response => new Response(200, [], '{"packages": []}'))->run(), null, 'key');
        static::assertSame('error', $delivered['vendor']['status']);
        static::assertSame('/vendor/composer/installed.json', $delivered['vendor']['path']);
    }

    public function testProgramFiles(): void
    {
        foreach (['engine/Nuevo5/Components/Webserver/webserver-probe.php' => 'core_php', 'recovery/update/src/webserver-probe.php' => 'updater_php'] as $file => $key) {
            mkdir(\dirname($this->root . '/' . $file), 0777, true);
            copy(__DIR__ . '/../../../../' . $file, $this->root . '/' . $file);
            ob_start();
            require $this->root . '/' . $file;
            $output = (string) ob_get_clean();

            $blocked = array_column($this->check(static fn (): Response => new Response(404))->run(), null, 'key');
            static::assertSame('ok', $blocked[$key]['status']);
            // Executed or delivered as text
            foreach ([$output, (string) file_get_contents($this->root . '/' . $file)] as $body) {
                $delivered = array_column($this->check(static fn (): Response => new Response(200, [], $body))->run(), null, 'key');
                static::assertSame('error', $delivered[$key]['status']);
            }
        }
    }

    public function testUpdateFilesAndPluginDocuments(): void
    {
        mkdir($this->root . '/update-assets');
        mkdir($this->root . '/custom/plugins/Foo Bar', 0777, true);
        file_put_contents($this->root . '/custom/plugins/Foo Bar/README.md', '# Foo');

        $blocked = array_column($this->check(static fn (): Response => new Response(404))->run(), null, 'key');
        static::assertSame('ok', $blocked['update_assets']['status']);
        static::assertSame('ok', $blocked['plugin_docs']['status']);
        static::assertContains('https://shop.example/sub/custom/plugins/Foo%20Bar/README.md', $this->requested);
        static::assertSame([], glob($this->root . '/update-assets/*') ?: []);

        $delivered = array_column($this->check(static fn (): Response => new Response(200, [], '# Foo'))->run(), null, 'key');
        static::assertSame('error', $delivered['plugin_docs']['status']);
    }

    /**
     * @param callable(RequestInterface): Response $answer
     */
    private function runCommand(callable $answer): CommandTester
    {
        $container = static::createStub(Container::class);
        $container->method('get')->willReturn($this->check($answer));
        $command = new WebserverCheckCommand();
        $command->setContainer($container);
        $tester = new CommandTester($command);
        $tester->execute([]);

        return $tester;
    }

    /**
     * @param callable(RequestInterface): Response $answer
     */
    private function check(callable $answer, bool $sourceMap = false, string $host = 'shop.example'): WebserverProtectionCheck
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['host' => $host, 'base_path' => '/sub', 'secure' => 1]);
        $connection->method('fetchOne')->willReturn($sourceMap ? 1 : 0);
        $requested = &$this->requested;
        $handler = static function (RequestInterface $request) use ($answer, &$requested) {
            $requested[] = (string) $request->getUri();

            return $answer($request);
        };
        $factory = fn (): Client => new Client(['handler' => HandlerStack::create(new MockHandler(array_fill(0, 10, $handler))), 'http_errors' => false]);

        return new WebserverProtectionCheck($connection, static::createStub(GuzzleFactory::class), $this->root, $factory);
    }
}
