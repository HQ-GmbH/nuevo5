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

namespace Shopware\Tests\Unit\Components\Pdf;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Components\Pdf\HtmlToPdfRenderer;

class HtmlToPdfRendererTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/nuevo5-pdf-test-' . getmypid();
    }

    public function testRendersPdfWithDompdf(): void
    {
        $pdf = $this->createRenderer()->render('<html><body><p>Rechnung Nr. 20001 – Größe ü €</p></body></html>');

        static::assertStringStartsWith('%PDF-', $pdf);
        static::assertSame(1, $this->countPages($pdf));
    }

    public function testMpdfPageBreakTagCreatesNewPage(): void
    {
        $pdf = $this->createRenderer()->render('<html><body><p>Seite 1</p><pagebreak /><p>Seite 2</p></body></html>');

        static::assertSame(2, $this->countPages($pdf));
    }

    public function testConvertMpdfMarkup(): void
    {
        static::assertSame(
            'a<div style="page-break-after: always;"></div>b<div style="page-break-after: always;"></div>c',
            HtmlToPdfRenderer::convertMpdfMarkup('a<pagebreak />b<PAGEBREAK type="NEXT-ODD"></pagebreak>c')
        );
    }

    public function testConvertsFontSizeKeywordsLikeMpdf(): void
    {
        static::assertSame(
            '<span style="font-size: 0.7em;">a</span><p style="font-size:1.2em">b</p><i style="font-size: smaller">c</i>',
            HtmlToPdfRenderer::convertMpdfMarkup('<span style="font-size: xx-small;">a</span><p style="font-size:LARGE">b</p><i style="font-size: smaller">c</i>')
        );
    }

    public function testPrependStylesKeepsTemplateStylesLast(): void
    {
        static::assertSame('<html><head><style>x</style><title>t</title></head></html>', HtmlToPdfRenderer::prependStyles('<html><head><title>t</title></head></html>', '<style>x</style>'));
        static::assertSame('<style>x</style><p>a</p>', HtmlToPdfRenderer::prependStyles('<p>a</p>', '<style>x</style>'));
    }

    public function testPaperFromMpdfConfig(): void
    {
        static::assertSame(['a4', 'portrait'], HtmlToPdfRenderer::paperFromMpdfConfig(['format' => 'A4']));
        static::assertSame(['a4', 'landscape'], HtmlToPdfRenderer::paperFromMpdfConfig(['format' => 'A4-L']));
        static::assertSame(['letter', 'landscape'], HtmlToPdfRenderer::paperFromMpdfConfig(['format' => 'Letter', 'orientation' => 'L']));
        static::assertSame([[0.0, 0.0, 283.46, 566.93], 'portrait'], HtmlToPdfRenderer::paperFromMpdfConfig(['format' => [100, 200]]));
    }

    public function testPageMarginCss(): void
    {
        static::assertSame(
            '<style>@page { margin: 20mm 10mm 15mm 25mm; }</style>',
            HtmlToPdfRenderer::pageMarginCss(['margin_top' => '20', 'margin_right' => 10, 'margin_bottom' => 15.0, 'margin_left' => '25'])
        );
    }

    public function testMpdfRendererRequiresInstalledMpdf(): void
    {
        if (class_exists('Mpdf\Mpdf')) {
            static::markTestSkipped('mPDF is installed');
        }

        $this->expectException(RuntimeException::class);
        $this->createRenderer(HtmlToPdfRenderer::RENDERER_MPDF)->render('<p>x</p>');
    }

    public function testShopUrlsAreReadFromAssetDirectories(): void
    {
        $root = $this->createShopRoot();
        $renderer = $this->createRendererFor($root, [
            ['host' => 'shop.example', 'hosts' => "www.shop.example\n", 'base_path' => null],
            ['host' => 'other.example', 'hosts' => '', 'base_path' => '/de'],
        ]);
        $logo = realpath($root . '/media/image/logo.png');
        $style = realpath($root . '/themes/Frontend/a b.css');

        static::assertSame(
            '<img src="file://' . $logo . '"><img src=\'file://' . $logo . '\'><img src=file://' . $logo . '>',
            $renderer->localizeShopUrls('<img src="https://shop.example/media/image/logo.png?v=1"><img src=\'//WWW.shop.example/media/image/logo.png\'><img src=http://shop.example:8080/media/image/logo.png>')
        );
        static::assertSame(
            '<link href="file://' . $style . '"><div style="background: url(\'file://' . $logo . '\')"></div>',
            $renderer->localizeShopUrls('<link href="https://other.example/de/themes/Frontend/a%20b.css"><div style="background: url(\'https://other.example/media/image/logo.png\')"></div>')
        );
    }

    public function testOtherAddressesStayUnchanged(): void
    {
        $root = $this->createShopRoot();
        $renderer = $this->createRendererFor($root, [['host' => 'shop.example', 'hosts' => '', 'base_path' => '']]);

        $html = '<img src="https://shop.example/config.php">'
            . '<img src="https://shop.example/media/../config.php">'
            . '<img src="https://shop.example/media/%2e%2e/config.php">'
            . '<img src="https://shop.example/var/secret.txt">'
            . '<img src="https://shop.example/media/image/missing.png">'
            . '<img src="https://cdn.example/media/image/logo.png">'
            . '<p>https://shop.example/media/image/logo.png</p>';

        static::assertSame($html, $renderer->localizeShopUrls($html));
    }

    public function testAssetDirectoriesExcludeTheShopRoot(): void
    {
        $root = $this->createShopRoot();
        $directories = $this->createRendererFor($root, [])->assetDirectories();

        static::assertContains(realpath($root . '/media'), $directories);
        static::assertContains(realpath($root . '/themes'), $directories);
        static::assertNotContains(realpath($root), $directories);
        static::assertNotContains(realpath($root . '/var'), $directories);
    }

    public function testRemoteAccessOnlyForConfiguredHosts(): void
    {
        $connection = static::createStub(Connection::class);

        static::assertSame([], (new HtmlToPdfRenderer([], '/tmp', $connection))->remoteHosts());
        static::assertSame([], (new HtmlToPdfRenderer(['allowedRemoteHosts' => null], '/tmp', $connection))->remoteHosts());
        static::assertSame([], (new HtmlToPdfRenderer(['allowedRemoteHosts' => []], '/tmp', $connection))->remoteHosts());
        static::assertSame(['cdn.example'], (new HtmlToPdfRenderer(['allowedRemoteHosts' => [' CDN.example ', 'cdn.example', '']], '/tmp', $connection))->remoteHosts());
    }

    public function testRendersLocalShopImage(): void
    {
        $root = $this->createShopRoot();
        $pdf = $this->createRendererFor($root, [['host' => 'shop.example', 'hosts' => '', 'base_path' => '']])
            ->render('<html><body><img src="https://shop.example/media/image/logo.png" width="20" height="20"></body></html>');

        static::assertStringStartsWith('%PDF-', $pdf);
        static::assertStringContainsString('/Subtype /Image', $pdf);
    }

    private function createRenderer(string $renderer = HtmlToPdfRenderer::RENDERER_DOMPDF): HtmlToPdfRenderer
    {
        return new HtmlToPdfRenderer(
            [
                'renderer' => $renderer,
                'tempDir' => $this->cacheDir . '/tmp',
                'fontCache' => $this->cacheDir . '/fonts',
                'allowedRemoteHosts' => [],
            ],
            \dirname(__DIR__, 4),
            static::createStub(Connection::class)
        );
    }

    /**
     * @param list<array{host: string, hosts: string, base_path: string|null}> $shops
     */
    private function createRendererFor(string $root, array $shops): HtmlToPdfRenderer
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($shops);

        return new HtmlToPdfRenderer(
            ['tempDir' => $this->cacheDir . '/tmp', 'fontCache' => $this->cacheDir . '/fonts'],
            $root,
            $connection
        );
    }

    private function createShopRoot(): string
    {
        $root = $this->cacheDir . '/root';
        foreach (['media/image', 'themes/Frontend', 'var', 'engine/Library/DejaVu'] as $directory) {
            if (!is_dir($root . '/' . $directory)) {
                mkdir($root . '/' . $directory, 0777, true);
            }
        }
        // 1x1 PNG
        file_put_contents($root . '/media/image/logo.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==', true));
        file_put_contents($root . '/themes/Frontend/a b.css', 'p { color: red; }');
        file_put_contents($root . '/config.php', '<?php return [];');
        file_put_contents($root . '/var/secret.txt', 'secret');
        foreach (glob(__DIR__ . '/../../../../engine/Library/DejaVu/*.ttf') ?: [] as $font) {
            copy($font, $root . '/engine/Library/DejaVu/' . basename($font));
        }

        return $root;
    }

    private function countPages(string $pdf): int
    {
        return (int) preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    public function testScreenHtmlHasTheSizesOfThePdfAndKeepsPageBreaks(): void
    {
        $html = HtmlToPdfRenderer::screenHtml('<html><head><style>a{}</style></head><body><p style="font-size: xx-small;">x</p><pagebreak /></body></html>');

        static::assertStringContainsString('font-size: 0.7em;', $html);
        static::assertStringContainsString('<pagebreak />', $html);
        static::assertLessThan(strpos($html, 'a{}'), strpos($html, 'line-height: 1.04'));
    }
}
