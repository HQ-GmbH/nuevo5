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

namespace Shopware\Tests\Unit\Components\Api;

use Nuevo5\Components\Api\ApiFileSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Exception\CustomValidationException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Files that a client of the REST API names by an address. The only requests go to a web server of the test.
 */
class ApiFileSourceTest extends TestCase
{
    private string $directory;

    /**
     * @var resource|null
     */
    private $server;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5source' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/allowed', 0777, true);
        mkdir($this->directory . '/allowed-not');
        foreach (['allowed/a.jpg', 'allowed/b c.txt', 'allowed-not/a.jpg', 'a.jpg'] as $file) {
            file_put_contents($this->directory . '/' . $file, $file);
        }
        symlink($this->directory . '/a.jpg', $this->directory . '/allowed/link.jpg');
    }

    protected function tearDown(): void
    {
        if (\is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        (new Filesystem())->remove($this->directory);
    }

    #[DataProvider('sources')]
    public function testSources(string $source, bool $isAllowed): void
    {
        $source = str_replace('%dir%', $this->directory, $source);
        $files = new ApiFileSource([], [$this->directory . '/allowed', $this->directory . '/missing', '', 7], ['FTP.example', ''], static fn (): array => ['192.168.0.10']);
        $files->assertAllowed($source);
        static::assertFalse($files->isDownload($source), 'not limited outside of a request');

        static::assertFalse($files->restrict(true));
        try {
            $files->assertAllowed($source);
            $message = null;
        } catch (CustomValidationException $e) {
            $message = $e->getMessage();
        }
        static::assertSame($isAllowed, $message === null, (string) $message);
        static::assertTrue($files->restrict(false));
    }

    /**
     * @return iterable<array{string, bool}>
     */
    public static function sources(): iterable
    {
        yield ['https://bilder.example/a.jpg', true];
        yield ['http://user:pass@bilder.example/a b.jpg?x=1', true];
        yield ['http:///a.jpg', false];
        yield ['data:image/png;base64,AA==', true];
        yield ['%dir%/allowed/a.jpg', true];
        yield ['file://%dir%/allowed/a.jpg', true];
        yield ['%dir%/allowed/../a.jpg', false];
        yield ['%dir%/allowed/link.jpg', false];
        yield ['%dir%/allowed-not/a.jpg', false];
        yield ['%dir%/allowed', false];
        yield ['file:%dir%/a.jpg', false];
        yield ['config.php', false];
        yield ['', false];
        yield ['ftp://ftp.example/a.jpg', true];
        yield ['ftp://user:pass@ftp.example:2121/a.jpg', true];
        yield ['ftp://bilder.example/a.jpg', false];
        yield ['ftp:///a.jpg', false];
        yield ['php://filter/resource=/a', false];
        yield ['glob://%dir%/allowed/*', false];
    }

    public function testDownloadsAndFollowsRedirectsToAllowedAddressesOnly(): void
    {
        $port = $this->startServer();
        $files = new ApiFileSource(['127.0.0.1:' . $port], [], []);
        $files->restrict(true);
        $target = $this->directory . '/target';
        $base = 'http://127.0.0.1:' . $port;

        foreach (['/a%20b.jpg', '/a b.jpg', '/moved'] as $path) {
            static::assertTrue($files->isDownload($base . $path));
            $files->download($base . $path, $target);
            static::assertStringEqualsFile($target, 'content of /a%20b.jpg');
        }
        foreach (['/loop' => 'redirects', '/outside' => 'host', '/file' => 'no valid web address', '/missing' => 'the download failed'] as $path => $message) {
            try {
                $files->download($base . $path, $target);
                static::fail($path);
            } catch (CustomValidationException $e) {
                static::assertStringContainsString($message, $e->getMessage(), $path);
                static::assertStringNotContainsString('127.0.0.2', $e->getMessage());
            }
        }

        $this->expectException(CustomValidationException::class);
        (new ApiFileSource([], [], []))->download($base . '/a.jpg', $target);
    }

    private function startServer(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        static::assertIsResource($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        file_put_contents($this->directory . '/router.php', <<<'PHP'
            <?php
            $to = ['/moved' => '/a%20b.jpg', '/loop' => '/loop', '/outside' => 'http://127.0.0.2/a.jpg', '/file' => 'file:///a.jpg'];
            $path = $_SERVER['REQUEST_URI'];
            if (isset($to[$path])) {
                header('Location: ' . $to[$path], true, 302);
            } elseif ($path === '/missing') {
                http_response_code(404);
            } else {
                echo 'content of ', $path;
            }
            PHP);
        $log = ['file', '/dev/null', 'w'];
        $server = proc_open([\PHP_BINARY, '-S', '127.0.0.1:' . $port, $this->directory . '/router.php'], [1 => $log, 2 => $log], $pipes);
        static::assertIsResource($server);
        $this->server = $server;
        for ($i = 0; $i < 100; ++$i) {
            $connection = @fsockopen('127.0.0.1', $port, $code, $message, 1);
            if ($connection !== false) {
                fclose($connection);

                return $port;
            }
            usleep(50000);
        }
        static::fail('The web server of the test does not answer');
    }
}
