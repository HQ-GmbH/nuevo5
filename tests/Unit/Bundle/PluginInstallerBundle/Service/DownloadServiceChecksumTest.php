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

namespace Shopware\Tests\Unit\Bundle\PluginInstallerBundle\Service;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\PluginInstallerBundle\Context\DownloadRequest;
use Shopware\Bundle\PluginInstallerBundle\Service\DownloadService;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginExtractor;
use Shopware\Bundle\PluginInstallerBundle\StoreClient;
use Shopware\Components\HttpClient\HttpClientInterface;
use Shopware\Components\HttpClient\Response;
use ZipArchive;

/**
 * Finding B2 of the store concept: the CLI download (sw:store:download) extracted the plugin without checking the
 * checksum sent by the store. The backend download checks it (SwagUpdate Download::verifyHash).
 */
class DownloadServiceChecksumTest extends TestCase
{
    public function testDownloadWithWrongChecksumIsRejectedBeforeExtraction(): void
    {
        $extractor = $this->createMock(PluginExtractor::class);
        $extractor->expects(static::never())->method('extract');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('checksum mismatch');

        $this->createService($this->createPluginZip(), sha1('other content'), $extractor)->download($this->createRequest());
    }

    public function testDownloadWithoutChecksumIsRejected(): void
    {
        $extractor = $this->createMock(PluginExtractor::class);
        $extractor->expects(static::never())->method('extract');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no checksum');

        $this->createService($this->createPluginZip(), '', $extractor)->download($this->createRequest());
    }

    public function testDownloadWithMatchingChecksumIsExtracted(): void
    {
        $content = $this->createPluginZip();

        $extractor = $this->createMock(PluginExtractor::class);
        $extractor->expects(static::once())->method('extract');

        static::assertTrue(
            $this->createService($content, strtoupper(sha1($content)), $extractor)->download($this->createRequest())
        );
    }

    /**
     * @param PluginExtractor&MockObject $extractor
     */
    private function createService(string $content, string $sha1, PluginExtractor $extractor): DownloadService
    {
        $storeClient = static::createStub(StoreClient::class);
        $storeClient->method('doGetRequestRaw')->willReturn((string) json_encode([
            'location' => 'https://download.example.invalid/TestPlugin.zip',
            'size' => \strlen($content),
            'sha1' => $sha1,
            'binaryVersion' => '1.0.0',
        ]));

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(static::once())
            ->method('get')
            ->with('https://download.example.invalid/TestPlugin.zip')
            ->willReturn(new Response('200', [], $content));

        return new DownloadService(
            ['Community' => sys_get_temp_dir()],
            $storeClient,
            static::createStub(Connection::class),
            $extractor,
            $httpClient
        );
    }

    private function createRequest(): DownloadRequest
    {
        return new DownloadRequest('TestPlugin', '5.7.20', 'shop.example.invalid');
    }

    private function createPluginZip(): string
    {
        $base = (string) tempnam(sys_get_temp_dir(), 'nuevo5_test_');
        $file = $base . '.zip';

        $zip = new ZipArchive();
        static::assertTrue($zip->open($file, ZipArchive::CREATE));
        $zip->addFromString('TestPlugin/TestPlugin.php', '<?php');
        $zip->close();

        $content = (string) file_get_contents($file);
        unlink($file);
        unlink($base);

        return $content;
    }
}
