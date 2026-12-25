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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Pdf\DocumentLanguage;
use Nuevo5\Components\Pdf\PdfObjects;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Stringable;

/**
 * Structure of the PDFs for screen readers. Whether whole documents pass the checks of PDF/UA-1 is tested with veraPDF
 * in the CI (tests/Functional/Components/Pdf, .github/scripts/check-pdfa.sh).
 */
class AccessiblePdfTest extends TestCase
{
    private const IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

    private const CLAIM = '<pdfuaid:part>1</pdfuaid:part>';

    /**
     * @var list<string>
     */
    private array $log = [];

    public function testHeadingsParagraphsListsAndImages(): void
    {
        $pdf = $this->render($this->page(
            '<h2>Rechnung</h2><p>Text mit <b>fett</b> &ndash; 5 &euro;</p><h5>Mehr</h5>Loser Text<br>zweite Zeile'
            . '<ul><li>Eins<ul><li>Innen</li></ul></li><li><p>Zwei</p></li></ul><ol><li>Erstens</li></ol>'
            . '<img src="' . self::IMAGE . '" alt="Logo"><img src="' . self::IMAGE . '" alt=""><hr>'
            . '<p>In <span lang="en">English</span></p>&nbsp;'
        ));

        static::assertSame(
            <<<'TXT'
                Document
                  H1: Rechnung
                  P: Text mit fett – 5 €
                  H2: Mehr
                  P: Loser Text zweite Zeile
                  L [Disc]
                    LI
                      LBody
                        P: Eins
                        L [Circle]
                          LI
                            LBody
                              P: Innen
                    LI
                      LBody
                        P: Zwei
                  L [Decimal]
                    LI
                      Lbl: 1.
                      LBody
                        P: Erstens
                  Figure [Logo]
                  P: In
                    Span [en]: English

                TXT,
            $this->structure($pdf)
        );
        static::assertStringContainsString(self::CLAIM, $pdf);
        static::assertStringContainsString('/Lang (de-DE)', $pdf);
        static::assertStringContainsString('/DisplayDocTitle true', $pdf);
        static::assertStringNotContainsString('pdfaid:part', $pdf, 'only the e-invoice is announced as PDF/A');
        static::assertSame([], $this->log);
    }

    public function testTableOverSeveralPagesIsOneTable(): void
    {
        $rows = '';
        for ($i = 1; $i <= 90; ++$i) {
            $rows .= '<tr><th scope="row">Artikel ' . $i . '</th><td colspan="2">' . $i . ' €</td></tr>';
        }
        $pdf = $this->render($this->page('<h1>Liste</h1><table><thead><tr><th>Name</th><td role="columnheader">Preis</td><th>Rest</th></tr></thead><tbody>' . $rows . '</tbody></table>'));
        $outline = new PdfOutline($pdf);
        $structure = $outline->structure();

        static::assertSame(1, substr_count($structure, 'Table'));
        static::assertSame(91, substr_count($structure, 'TR'));
        static::assertSame(1, substr_count($structure, 'TH [Column]: Name'));
        static::assertStringContainsString("TH [Column]: Preis\n", $structure);
        static::assertStringContainsString("    TR\n      TH [Row]: Artikel 90\n      TD [2]: 90 €\n", $structure);
        static::assertStringContainsString('NamePreisRest', $outline->artifacts(), 'head repeated by Dompdf');
        static::assertSame('', $outline->unmarked());
        static::assertStringContainsString(self::CLAIM, $pdf);
    }

    public function testCellAndParagraphGoOnAfterAPageBreak(): void
    {
        $words = [];
        for ($i = 1; $i <= 1500; ++$i) {
            $words[] = 'Wort' . $i;
        }
        $text = implode(' ', $words);
        $structure = $this->structure($this->render($this->page('<h1>Text</h1><p>' . $text . '</p><ul><li>' . $text . '</li></ul>')));

        static::assertSame(2, substr_count($structure, 'P: '), 'one paragraph each');
        static::assertStringContainsString('P: ' . $text . "\n", $structure, 'words of two lines and pages stay apart');
    }

    public function testNoSpaceInsideDividedWords(): void
    {
        $word = str_repeat('Donaudampfschiff-', 30);
        $structure = $this->structure($this->render($this->page('<h1>Wort</h1><p>' . $word . 'Ende</p>')));

        static::assertStringContainsString($word . 'Ende', $structure);
    }

    public function testLinks(): void
    {
        $pdf = $this->render($this->page(
            '<h1>Links</h1><p>Zur <a href="https://example.org/?a=1&amp;b=2">Seite</a>.</p><p><a href="https://example.org/start"><img src="' . self::IMAGE . '" alt="Start"></a></p>'
            . '<p><a href="#ziel">Sprung</a> <a href="#fehlt">Tot</a> <a href="#">Leer</a></p><p id="ziel">Ziel</p>'
        ));

        static::assertSame(
            <<<'TXT'
                Document
                  H1: Links
                  P: Zur .
                    Link: <Seite>Seite
                  P
                    Link: <Start>
                      Figure [Start]
                  P
                    Link: <Sprung>Sprung
                    Span: Tot
                    Span: Leer
                  P: Ziel

                TXT,
            (string) preg_replace('/ +$/m', '', $this->structure($pdf))
        );
        static::assertStringContainsString(self::CLAIM, $pdf);
    }

    public function testLayoutTablesAreNoTables(): void
    {
        $structure = $this->structure($this->render($this->page(
            '<h1>Fuß</h1><table><tr><td>Links</td><td>Rechts<table><tr><th>A</th><th>B</th></tr><tr><td>1</td><td>2</td></tr></table></td></tr></table>'
            . '<table role="presentation"><tr><td>a</td><td>b</td></tr><tr><td>c</td><td>d</td></tr></table>'
        )));

        static::assertSame(1, substr_count($structure, 'Table'));
        static::assertStringContainsString("  P: Links\n  P: Rechts\n  Table\n    TR\n      TH [Column]: A\n", $structure);
        static::assertStringContainsString("  P: a\n  P: b\n  P: c\n  P: d\n", $structure);
    }

    /**
     * Header and footer of the document templates, also of copies made before the templates marked the repetition
     */
    public function testRepeatedHeaderAndFooterAreReadOnce(): void
    {
        $page = '<div id="head_logo"><img src="' . self::IMAGE . '" alt="Logo"></div><div id="header"><div id="head_right">Muster GmbH</div></div><p>Inhalt %d</p>'
            . '<div id="footer" style="position:fixed;bottom:0">Bank <a href="https://example.org">Web</a></div>';
        $pdf = $this->render($this->page('<h1>Beleg</h1>' . sprintf($page, 1) . '<pagebreak />' . sprintf($page, 2) . '<pagebreak /><div aria-hidden="true">Seite 3</div>' . sprintf($page, 3)));
        $outline = new PdfOutline($pdf);
        $structure = $outline->structure();

        foreach (['[Logo]', 'Muster GmbH', 'Bank', 'Inhalt 1', 'Inhalt 2', 'Inhalt 3'] as $text) {
            static::assertSame(1, substr_count($structure, $text), $text);
        }
        static::assertSame(1, substr_count($structure, 'Link:'), 'one link for all pages');
        static::assertStringContainsString('Seite 3', $outline->artifacts());
        static::assertStringContainsString(self::CLAIM, $pdf);
    }

    public function testEveryCharacterIsMappedToUnicode(): void
    {
        $pdf = $this->render($this->page('<h1>Größe € „x“ – …</h1>'));
        $map = '';
        preg_match_all('~/ToUnicode (\d+) 0 R~', $pdf, $matches);
        foreach ($matches[1] as $id) {
            $map .= PdfObjects::read($pdf)->stream((int) $id);
        }

        static::assertNotSame('', $map);
        static::assertStringNotContainsString('beginbfrange', $map);
        foreach (['ö', 'ß', '€', '„', '“', '–', '…'] as $character) {
            $code = sprintf('%04X', mb_ord($character, 'UTF-8'));
            static::assertStringContainsString("<$code> <$code>", $map, $character);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function incompleteDocuments(): iterable
    {
        yield 'language' => ['<html><head><title>T</title></head><body><p>a</p></body></html>', 'language of the document'];
        yield 'title' => ['<html lang="de"><body><p>a</p></body></html>', 'neither a title nor a heading'];
        yield 'alternative text' => ['<html lang="de"><body><h1>T</h1><img src="' . self::IMAGE . '"></body></html>', 'no alternative text'];
        yield 'header cells' => ['<html lang="de"><body><h1>T</h1><table><tr><td>a</td><td>b</td></tr><tr><td>c</td><td>d</td></tr></table></body></html>', 'cells without a header'];
        yield 'irregular rows' => ['<html lang="de"><body><h1>T</h1><table><tr><th>a</th><th>b</th></tr><tr><td>c</td></tr></table></body></html>', 'different numbers of columns'];
        yield 'missing character' => ["<html lang=\"de\"><body><h1>T \u{1F600}</h1></body></html>", 'Characters missing in the font'];
        yield 'font that is not embedded' => ['<html lang="de"><body><h1 style="font-family: zapfdingbats">T</h1></body></html>', 'not embedded: ZapfDingbats'];
    }

    #[DataProvider('incompleteDocuments')]
    public function testIncompleteDocumentsMakeNoClaim(string $html, string $finding): void
    {
        $pdf = $this->render($html);

        static::assertStringNotContainsString(self::CLAIM, $pdf);
        static::assertStringContainsString('/StructTreeRoot', $pdf);
        static::assertStringContainsString($finding, implode("\n", $this->log));
    }

    public function testUnknownHtmlGivesADocument(): void
    {
        $pdf = $this->render('<p>Offen <b>fett <table><tr><td><h1>In Zelle<div>x</p></table><eigenes a=1>Eigenes <li>ohne Liste</li></eigenes><svg width="9" height="9"><rect width="5" height="5"/></svg><ul>Text ohne Punkt</ul>');
        $outline = new PdfOutline($pdf);

        static::assertStringContainsString('Eigenes', $outline->structure());
        static::assertStringContainsString('Text ohne Punkt', $outline->structure());
        static::assertSame('', $outline->unmarked());
    }

    public function testColoursThatPdfADoesNotAllow(): void
    {
        $pdf = $this->render($this->page('<h1 style="color: cmyk(0,100,100,0)">Rot</h1>'));

        static::assertStringContainsString('/StructTreeRoot', $pdf);
        static::assertStringNotContainsString(self::CLAIM, $pdf);
        static::assertStringContainsString('next try without them', $this->log[0] ?? '');
    }

    public function testDocumentWithoutStructureIfTheNewWayFails(): void
    {
        $encoding = mb_internal_encoding();
        $renderer = new class(['tempDir' => $this->directory(), 'fontCache' => $this->directory()], \dirname(__DIR__, 4), static::createStub(Connection::class), $this->logger()) extends HtmlToPdfRenderer {
            protected function renderTagged(string $html, array $mpdfConfig, bool $pdfA): string
            {
                mb_internal_encoding('ISO-8859-1');
                throw new RuntimeException('failed');
            }
        };
        $pdf = $renderer->render($this->page('<h1>Rechnung</h1>'));

        static::assertStringStartsWith('%PDF-', $pdf);
        static::assertStringNotContainsString('/StructTreeRoot', $pdf);
        static::assertCount(2, $this->log);
        static::assertSame($encoding, mb_internal_encoding());
    }

    public function testSwitchedOff(): void
    {
        $pdf = $this->render($this->page('<h1>Rechnung</h1>'), ['accessible' => false]);

        static::assertStringNotContainsString('/StructTreeRoot', $pdf);
        static::assertSame([], $this->log);
    }

    public function testLanguageOfTheShop(): void
    {
        static::assertSame('<html lang="de-DE"><p>a</p>', DocumentLanguage::declare('<html><p>a</p>', 'de_DE'));
        static::assertSame('<html lang="en-GB" xmlns="x"><p>a</p>', DocumentLanguage::declare('<html xmlns="x"><p>a</p>', 'en_GB'));
        static::assertSame('<html lang="nl"><p>a</p>', DocumentLanguage::declare('<html lang="nl"><p>a</p>', 'de_DE'));
        static::assertSame('de-DE', DocumentLanguage::of(DocumentLanguage::declare('<p>a</p>', 'de_DE')));
        static::assertSame('<p>a</p>', DocumentLanguage::declare('<p>a</p>', ''));
        static::assertNull(DocumentLanguage::of('<html lang="x)y">'));
    }

    /**
     * Templates such as the one of the SEPA mandate are only a part of a document.
     */
    public function testLooseTextOfAPartOfADocumentStays(): void
    {
        $pdf = $this->render(DocumentLanguage::declare('Loser Text <b>fett</b><h1>Mandat</h1>', 'de_DE'));

        static::assertSame("Document\n  P: Loser Text fett\n  H1: Mandat\n", $this->structure($pdf));
        static::assertStringContainsString('/Lang (de-DE)', $pdf);
        static::assertStringContainsString(self::CLAIM, $pdf);
    }

    public function testFooterIsReadAfterTheContentOfAllPages(): void
    {
        $structure = $this->structure($this->render($this->page(
            '<h1>Beleg</h1><div style="position:fixed;bottom:0">Bank</div><div style="position:fixed;top:0">Kopf</div><p>Eins</p><pagebreak /><p>Zwei</p>'
        )));

        static::assertSame("Document\n  P: Kopf\n  H1: Beleg\n  P: Eins\n  P: Zwei\n  Div\n    P: Bank\n", $structure);
    }

    public function testOnlyOwnPdfsAreChanged(): void
    {
        $this->expectException(RuntimeException::class);

        PdfObjects::read("%PDF-1.5\n1 0 obj\n<<>>\nendobj\nstartxref\n9\n%%EOF\n");
    }

    private function page(string $body): string
    {
        return '<html lang="de-DE"><head><title></title></head><body>' . $body . '</body></html>';
    }

    private function structure(string $pdf): string
    {
        return (new PdfOutline($pdf))->structure();
    }

    /**
     * @param array{accessible?: bool} $config
     */
    private function render(string $html, array $config = []): string
    {
        $renderer = new HtmlToPdfRenderer(
            $config + ['tempDir' => $this->directory(), 'fontCache' => $this->directory()],
            \dirname(__DIR__, 4),
            static::createStub(Connection::class),
            $this->logger()
        );

        return $renderer->render($html);
    }

    private function directory(): string
    {
        return sys_get_temp_dir() . '/nuevo5-pdf-test-' . getmypid() . '/tagged';
    }

    private function logger(): AbstractLogger
    {
        return new class(function (string $line): void {
            $this->log[] = $line;
        }) extends AbstractLogger {
            /**
             * @param Closure(string): void $write
             */
            public function __construct(private readonly Closure $write)
            {
            }

            /**
             * @param array<string, mixed> $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                ($this->write)($message . ' ' . json_encode($context['findings'] ?? [], \JSON_THROW_ON_ERROR));
            }
        };
    }
}
