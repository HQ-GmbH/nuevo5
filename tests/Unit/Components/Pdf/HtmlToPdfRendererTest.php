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

    private function countPages(string $pdf): int
    {
        return (int) preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }
}
