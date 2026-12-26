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

namespace Shopware\Tests\Unit\Library;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * A controller sends the headers itself, then the shop sends the response (ESD download of a small file). The console has
 * no headers, so a local server of PHP answers.
 */
class ResponseHttpHeadersTest extends TestCase
{
    public function testEveryHeaderIsSentOnce(): void
    {
        $headers = $this->request('/');
        static::assertSame(['attachment; filename="a.txt"'], $headers['content-disposition'] ?? null);
        static::assertCount(1, $headers['cache-control'] ?? []);
        static::assertSame(['later'], $headers['x-later'] ?? null);
        static::assertSame(['foreign=1'], $headers['set-cookie'] ?? null);
    }

    public function testAControllerThatEndsTheRequestKeepsItsHeaders(): void
    {
        $headers = $this->request('/?exit=1');
        static::assertSame(['attachment; filename="a.txt"'], $headers['content-disposition'] ?? null);
        static::assertArrayNotHasKey('x-later', $headers);
    }

    /**
     * @return array<string, list<string>>
     */
    private function request(string $path): array
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            static::assertIsResource($socket);
            $address = (string) stream_socket_get_name($socket, false);
            fclose($socket);
            $server = new Process([\PHP_BINARY, '-d', 'output_buffering=4096', '-S', $address, __DIR__ . '/_files/send-headers-twice.php']);
            $server->disableOutput();
            $server->start();
            try {
                for ($wait = 0; $wait < 100 && $server->isRunning(); ++$wait) {
                    $stream = @fopen('http://' . $address . $path, 'r', false, stream_context_create(['http' => ['timeout' => 5.0]]));
                    if ($stream === false) {
                        usleep(50000);
                        continue;
                    }
                    $content = stream_get_contents($stream);
                    $lines = stream_get_meta_data($stream)['wrapper_data'] ?? [];
                    fclose($stream);
                    if ($content !== 'content of the small file') {
                        // Another program has taken the port
                        break;
                    }
                    $headers = [];
                    foreach (\is_array($lines) ? $lines : [] as $line) {
                        $parts = explode(': ', (string) $line, 2);
                        $headers[strtolower($parts[0])][] = $parts[1] ?? '';
                    }

                    return $headers;
                }
            } finally {
                $server->stop(0);
            }
        }
        static::markTestSkipped('No local server.');
    }
}
