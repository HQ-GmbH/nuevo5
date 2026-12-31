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

namespace Shopware\Tests\Unit\Plugin\Backend\SwagUpdate\Components;

use Exception;
use PHPUnit\Framework\TestCase;
use ShopwarePlugins\SwagUpdate\Components\Download;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * The source of an update has to have a valid certificate.
 */
class DownloadTest extends TestCase
{
    private string $directory;

    private Process $server;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5-download-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->server = new Process([\PHP_BINARY, __DIR__ . '/_files/tls-server.php', $this->directory . '/server.pem']);
        $this->server->start();
    }

    protected function tearDown(): void
    {
        $this->server->stop(0);
        (new Filesystem())->remove($this->directory);
    }

    public function testDownloadNeedsAValidCertificate(): void
    {
        $address = '';
        $this->server->waitUntil(static function (string $type, string $output) use (&$address): bool {
            $address .= $type === Process::OUT ? $output : '';

            return str_contains($address, "\n");
        });
        static::assertStringStartsWith('127.0.0.1:', $address, $this->server->getErrorOutput());
        $url = 'https://' . trim($address) . '/update.zip';
        // The server works
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        static::assertSame('marker', file_get_contents($url, false, $context));

        $file = $this->directory . '/update.zip';
        try {
            (new Download())->downloadFile($url, $file, 6, sha1('marker'));
            static::fail('The certificate was accepted');
        } catch (Exception $exception) {
            static::assertStringContainsString('certificate', $exception->getMessage());
        }
        static::assertStringEqualsFile($file, '');
        static::assertStringEqualsFile($file . '.part', '');
    }
}
