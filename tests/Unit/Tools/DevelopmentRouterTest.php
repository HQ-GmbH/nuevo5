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

namespace Shopware\Tests\Unit\Tools;

use PHPUnit\Framework\TestCase;

/**
 * build/server/router.php delivers the public files, everything else is answered by the shop or not at all.
 */
class DevelopmentRouterTest extends TestCase
{
    private const PUBLIC_FILES = [
        'themes/Frontend/Responsive/frontend/_public/src/img/a.png', 'web/cache/1_t1.css', 'web/admin/assets/app.js', 'media/image/a.jpg',
        'files/downloads/a.zip', 'custom/plugins/Foo/Resources/public/a.js', 'engine/Library/ExtJs/ext-all.js', 'recovery/install/assets/app.css',
        'recovery/common/assets/javascript/jquery-1.10.1.min.js', 'recovery/common/assets/styles/style.css', 'recovery/update/assets/javascript/a.js',
        '.well-known/security.txt', 'favicon.ico', 'robots.txt',
    ];

    private const INTERNAL_FILES = [
        '.env', '.git/HEAD', 'composer.json', 'composer.lock', 'config.php', 'config.php.dist', 'README.md', 'dump.sql', 'license.txt.bak',
        'custom/plugins/Foo/composer.json', 'custom/plugins/Foo/README.md', 'custom/plugins/Foo/plugin.xml', 'custom/plugins/Foo/.env',
        'custom/plugins/Foo/Foo.php', 'files/documents/a.pdf', 'files/backup/a.zip', 'media/temp/a.png', 'media/image/a.php',
        'themes/Frontend/Foo/index.tpl', 'var/log/a.log', 'vendor/composer/installed.json', 'recovery/update/src/Utils.php',
        'recovery/common/composer.json', 'recovery/common/src/Utils.php', 'recovery/common/vendor/a/a.js', 'recovery/common/assets/a.php', 'recovery/tests/a.js',
        'recovery/update/data/state.json', 'update-assets/a.txt', 'admin-app/package.json', 'web/cache/config_1.json',
    ];

    private string $directory;

    /**
     * @var resource|null
     */
    private $server;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5-router-' . bin2hex(random_bytes(4));
        foreach ([...self::PUBLIC_FILES, ...self::INTERNAL_FILES] as $file) {
            $this->write($file, 'FILE');
        }
        $this->write('shopware.php', '<?php echo "SHOP";');
        $this->write('recovery/install/index.php', '<?php echo "INSTALLER";');
        $this->write('recovery/update/index.php', '<?php echo "UPDATER";');
    }

    protected function tearDown(): void
    {
        if (\is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    public function testFiles(): void
    {
        $address = 'http://127.0.0.1:' . $this->startServer() . '/';
        $context = stream_context_create(['http' => ['ignore_errors' => true]]);
        $get = static fn (string $path): string => (string) file_get_contents($address . $path, false, $context);

        foreach (self::PUBLIC_FILES as $file) {
            static::assertSame('FILE', $get($file), $file);
        }
        foreach (self::INTERNAL_FILES as $file) {
            static::assertSame('Not found', $get($file), $file);
        }
        static::assertSame('SHOP', $get(''));
        static::assertSame('SHOP', $get('a-category/a-product'));
        static::assertSame('INSTALLER', $get('recovery/install/index.php'));
        static::assertSame('INSTALLER', $get('recovery/install/'));
        static::assertSame('UPDATER', $get('recovery/update/'));
    }

    private function write(string $file, string $content): void
    {
        $path = $this->directory . '/' . $file;
        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    private function startServer(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        static::assertIsResource($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $log = ['file', '/dev/null', 'w'];
        $server = proc_open([\PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/../../../build/server/router.php'], [1 => $log, 2 => $log], $pipes, $this->directory);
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
