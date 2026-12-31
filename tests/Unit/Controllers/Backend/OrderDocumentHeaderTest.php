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

namespace Shopware\Tests\Unit\Controllers\Backend;

use Nuevo5\AdminApi\Http\FrameResponse;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The HTML view of a document ends the request itself and sends its header before. The console has no headers, so a local
 * server of PHP answers.
 */
class OrderDocumentHeaderTest extends TestCase
{
    public function testTheHtmlViewRunsNoScripts(): void
    {
        [$content, $policies] = $this->request('html', true);

        static::assertSame('document of the order', $content);
        static::assertSame([FrameResponse::POLICY], $policies);
    }

    public function testAPdfHasNoSuchHeader(): void
    {
        [$content, $policies] = $this->request('pdf');

        static::assertSame('document of the order and more', $content);
        static::assertSame([], $policies);
    }

    /**
     * Saving as HTML would leave a document that has a number, but no file.
     */
    public function testHtmlIsForThePreviewOnly(): void
    {
        [$content, $policies] = $this->request('html');

        static::assertSame('document of the order and more', $content);
        static::assertSame([], $policies);
    }

    /**
     * @return array{string, list<string>} content and values of the header
     */
    private function request(string $renderer, bool $preview = false): array
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            static::assertIsResource($socket);
            $address = (string) stream_socket_get_name($socket, false);
            fclose($socket);
            $server = new Process([\PHP_BINARY, '-S', $address, __DIR__ . '/_files/order-document.php']);
            $server->disableOutput();
            $server->start();
            try {
                for ($wait = 0; $wait < 100 && $server->isRunning(); ++$wait) {
                    $stream = @fopen('http://' . $address . '/?renderer=' . $renderer . '&preview=' . (int) $preview, 'r', false, stream_context_create(['http' => ['timeout' => 30.0, 'ignore_errors' => true]]));
                    if ($stream === false) {
                        usleep(50000);
                        continue;
                    }
                    $content = (string) stream_get_contents($stream);
                    $lines = stream_get_meta_data($stream)['wrapper_data'] ?? [];
                    fclose($stream);
                    $policies = [];
                    foreach (\is_array($lines) ? $lines : [] as $line) {
                        $parts = explode(': ', (string) $line, 2);
                        if (strtolower($parts[0]) === 'content-security-policy') {
                            $policies[] = $parts[1] ?? '';
                        }
                    }

                    return [$content, $policies];
                }
            } finally {
                $server->stop(0);
            }
        }
        static::markTestSkipped('No local server.');
    }
}
