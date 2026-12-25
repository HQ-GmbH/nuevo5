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

namespace Shopware\Components\Pdf;

use Doctrine\DBAL\Connection;
use Dompdf\Dompdf;
use Dompdf\Options;
use Mpdf\Mpdf;
use Nuevo5\Components\Pdf\DocumentLanguage;
use Nuevo5\Components\Pdf\ElementRoles;
use Nuevo5\Components\Pdf\TaggedCanvas;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Renders HTML (documents, SEPA mandate) to PDF.
 *
 * Shopware 5 used mPDF, which is licensed under GPL-2.0-only and therefore not compatible with the
 * AGPL-3.0 of this project (THIRD-PARTY-NOTICES.md). The default renderer is Dompdf (LGPL-2.1).
 * The configuration format of mPDF ("shopware.mpdf.defaultConfig", event
 * "Shopware_Components_Document_Render_FilterMpdfConfig") is still accepted: paper format,
 * orientation and margins are mapped to Dompdf. A shop operator who installs mPDF on their own
 * ("composer require mpdf/mpdf") can switch back with the setting pdf.renderer = "mpdf".
 */
class HtmlToPdfRenderer
{
    public const RENDERER_DOMPDF = 'dompdf';
    public const RENDERER_MPDF = 'mpdf';

    /**
     * Shopware 5 created documents with mPDF in DejaVu Sans Condensed (mPDF's default font; all other
     * mPDF fonts were removed on installation). The font is shipped in engine/Library/DejaVu.
     */
    public const CONDENSED_FAMILY = 'dejavu sans condensed';

    /**
     * Base styles of mPDF that differ from Dompdf, measured with the Shopware document templates:
     * - mPDF line height "normal" is 1.33, in tables 1.2 (mPDF DefaultCss). Dompdf additionally
     *   scales line heights with the font height (DejaVu, about 1.28), so the equivalent values
     *   are 1.04 and 0.94.
     * - mPDF ignores the margins of paragraphs inside table cells (e.g. the document footer).
     * - mPDF ignores an inline <strong> that wraps block elements; the Shopware document templates
     *   wrap the right header box (#head_right) like this, but only the company name is meant bold.
     */
    /**
     * Directories below the shop root from which documents may load images, styles and fonts (Dompdf "chroot").
     * Configuration files, var/, files/ and vendor/ stay outside.
     */
    public const ASSET_DIRECTORIES = [
        'media',
        'themes',
        'web',
        'custom/plugins',
        'custom/project',
        'engine/Shopware/Plugins',
        'engine/Library/DejaVu',
    ];

    /**
     * Timeout in seconds for one image or style loaded from an allowed remote host.
     */
    public const REMOTE_TIMEOUT = 10;

    private const CONDENSED_FILES = [
        'normal normal' => 'DejaVuSansCondensed.ttf',
        'bold normal' => 'DejaVuSansCondensed-Bold.ttf',
        'normal italic' => 'DejaVuSansCondensed-Oblique.ttf',
        'bold italic' => 'DejaVuSansCondensed-BoldOblique.ttf',
    ];

    /**
     * Font families used by Shopware document templates and the mPDF configuration ("fonttrans"),
     * mapped to DejaVu fonts (full Unicode coverage, same appearance as with mPDF).
     */
    private const FONT_ALIASES = [
        'verdana' => self::CONDENSED_FAMILY,
        'arial' => self::CONDENSED_FAMILY,
        'helvetica' => self::CONDENSED_FAMILY,
        'sans-serif' => self::CONDENSED_FAMILY,
        'dejavusanscondensed' => self::CONDENSED_FAMILY,
        'trebuchet' => self::CONDENSED_FAMILY,
        'trebuchet ms' => self::CONDENSED_FAMILY,
        'tahoma' => self::CONDENSED_FAMILY,
        'calibri' => self::CONDENSED_FAMILY,
        'times' => 'dejavu serif',
        'times new roman' => 'dejavu serif',
        'timesnewroman' => 'dejavu serif',
        'georgia' => 'dejavu serif',
        'serif' => 'dejavu serif',
        'courier' => 'dejavu sans mono',
        'courier new' => 'dejavu sans mono',
        'couriernew' => 'dejavu sans mono',
        'monospace' => 'dejavu sans mono',
    ];

    /**
     * mPDF computes these keywords relative to the parent font size (mPDF SizeConverter), Dompdf as
     * absolute sizes (CSS standard). Templates written for mPDF keep their appearance with em values.
     */
    private const MPDF_FONT_SIZE_KEYWORDS = [
        'xx-small' => '0.7em',
        'x-small' => '0.77em',
        'small' => '0.86em',
        'large' => '1.2em',
        'x-large' => '1.5em',
        'xx-large' => '2em',
    ];

    private const MPDF_BASE_CSS = '<style>body { line-height: 1.04; } table { line-height: 0.94; } td p, th p { margin-top: 0; margin-bottom: 0; } #head_right > strong { font-weight: normal; }</style>';

    /**
     * @var array{renderer?: string, accessible?: bool, tempDir?: string, fontCache?: string, allowedRemoteHosts?: list<string>|null, assetDirectories?: list<string>|null}
     */
    private array $config;

    private string $rootDir;

    private Connection $connection;

    private ?LoggerInterface $logger;

    /**
     * @var array<string, list<string>>|null
     */
    private ?array $shopPaths = null;

    /**
     * @var list<string>|null
     */
    private ?array $assetDirectories = null;

    /**
     * @param array{renderer?: string, accessible?: bool, tempDir?: string, fontCache?: string, allowedRemoteHosts?: list<string>|null, assetDirectories?: list<string>|null} $config
     */
    public function __construct(array $config, string $rootDir, Connection $connection, ?LoggerInterface $logger = null)
    {
        $this->config = $config;
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->connection = $connection;
        $this->logger = $logger;
    }

    /**
     * @param array<string, mixed> $mpdfConfig configuration in the format of mPDF (format, orientation, margin_*)
     *
     * @return string the PDF document
     */
    public function render(string $html, array $mpdfConfig = []): string
    {
        if (($this->config['renderer'] ?? self::RENDERER_DOMPDF) === self::RENDERER_MPDF) {
            return $this->renderWithMpdf($html, $mpdfConfig);
        }

        return $this->renderWithDompdf($html, $mpdfConfig);
    }

    /**
     * mPDF-specific markup and CSS behaviour translated to Dompdf.
     */
    public static function convertMpdfMarkup(string $html): string
    {
        $html = (string) preg_replace('/<pagebreak\b[^>]*>(\s*<\/pagebreak>)?/i', '<div style="page-break-after: always;"></div>', $html);

        return self::convertFontSizes($html);
    }

    /**
     * nuevo5: the document for a preview in the browser, with the text sizes and line heights of the PDF. <pagebreak>
     * stays, so the preview can show the pages.
     */
    public static function screenHtml(string $html): string
    {
        return self::prependStyles(self::convertFontSizes($html), self::MPDF_BASE_CSS);
    }

    /**
     * Inserts styles at the start of <head> (or of the document), so that the template's own
     * styles still take precedence.
     */
    public static function prependStyles(string $html, string $styles): string
    {
        if (preg_match('/<head\b[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE) === 1) {
            $position = $match[0][1] + \strlen($match[0][0]);

            return substr($html, 0, $position) . $styles . substr($html, $position);
        }

        return $styles . $html;
    }

    /**
     * Paper size for Dompdf from the mPDF options "format" and "orientation".
     *
     * @param array<string, mixed> $mpdfConfig
     *
     * @return array{0: string|array{0: float, 1: float, 2: float, 3: float}, 1: string}
     */
    public static function paperFromMpdfConfig(array $mpdfConfig): array
    {
        $format = $mpdfConfig['format'] ?? 'A4';
        $orientation = strtoupper((string) ($mpdfConfig['orientation'] ?? 'P')) === 'L' ? 'landscape' : 'portrait';

        if (\is_array($format) && \count($format) === 2) {
            // mPDF: [width, height] in millimetres; Dompdf: [x0, y0, x1, y1] in points
            $toPoints = static fn ($mm): float => round((float) $mm * 72 / 25.4, 2);

            return [[0.0, 0.0, $toPoints($format[0]), $toPoints($format[1])], $orientation];
        }

        $format = (string) $format;
        if (preg_match('/^(.+)-([LP])$/i', $format, $match) === 1) {
            $format = $match[1];
            $orientation = strtoupper($match[2]) === 'L' ? 'landscape' : 'portrait';
        }

        return [strtolower($format), $orientation];
    }

    /**
     * Page margins (mPDF options margin_top/right/bottom/left in millimetres) as CSS @page rule.
     *
     * @param array<string, mixed> $mpdfConfig
     */
    public static function pageMarginCss(array $mpdfConfig): string
    {
        $margins = [];
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $value = $mpdfConfig['margin_' . $side] ?? null;
            $margins[] = is_numeric($value) ? ((float) $value) . 'mm' : '0';
        }

        return '<style>@page { margin: ' . implode(' ', $margins) . '; }</style>';
    }

    /**
     * Replaces addresses of files of the own shops in src and href attributes and CSS url() and @import(host and
     * base path from s_core_shops, http, https or without scheme) by the file in the shop directory, if it exists inside the asset directories. Other addresses stay
     * unchanged; Dompdf loads them only from an allowed remote host.
     */
    public function localizeShopUrls(string $html): string
    {
        $shops = $this->shopPaths();
        if ($shops === [] || stripos($html, '//') === false) {
            return $html;
        }

        return (string) preg_replace_callback(
            '#(\b(?:src|href)\s*=\s*["\']?|url\(\s*["\']?|@import\s+["\'])(?:https?:)?//([a-z0-9.-]+|\[[0-9a-f:.]+\])(?::\d{1,5})?(/[^\s"\'<>()\\\\]*)#i',
            function (array $match) use ($shops): string {
                $basePaths = $shops[strtolower($match[2])] ?? null;
                if ($basePaths === null) {
                    return $match[0];
                }
                $path = rawurldecode((string) preg_replace('/[?#].*$/s', '', html_entity_decode($match[3], \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
                foreach ($basePaths as $basePath) {
                    if ($basePath !== '' && !str_starts_with($path, $basePath . '/')) {
                        continue;
                    }
                    $file = $this->assetFile(substr($path, \strlen($basePath)));
                    if ($file !== null) {
                        return $match[1] . 'file://' . $file;
                    }
                }

                return $match[0];
            },
            $html
        );
    }

    /**
     * Absolute paths of the directories Dompdf may read from (existing ones only), with the font cache.
     *
     * @return list<string>
     */
    public function assetDirectories(): array
    {
        if ($this->assetDirectories !== null) {
            return $this->assetDirectories;
        }
        $configured = $this->config['assetDirectories'] ?? null;
        $directories = [];
        foreach (\is_array($configured) ? $configured : self::ASSET_DIRECTORIES as $directory) {
            $directory = (string) $directory;
            if ($directory === '') {
                continue;
            }
            $absolute = $directory[0] === '/' || preg_match('#^[a-z]:[\\\\/]#i', $directory) === 1 ? $directory : $this->rootDir . '/' . $directory;
            $real = realpath($absolute);
            if ($real !== false && is_dir($real)) {
                $directories[] = $real;
            }
        }
        foreach ([$this->config['fontCache'] ?? '', $this->config['tempDir'] ?? ''] as $directory) {
            $real = $directory !== '' ? realpath($directory) : false;
            if ($real !== false && is_dir($real)) {
                $directories[] = $real;
            }
        }

        return $this->assetDirectories = array_values(array_unique($directories));
    }

    /**
     * Host names from which Dompdf may load over the network: only the explicitly configured list
     * (pdf.allowedRemoteHosts); none if it is empty or not set.
     *
     * @return list<string>
     */
    public function remoteHosts(): array
    {
        $configured = $this->config['allowedRemoteHosts'] ?? null;
        if (!\is_array($configured)) {
            return [];
        }
        $hosts = [];
        foreach ($configured as $host) {
            $host = strtolower(trim((string) $host));
            if ($host !== '') {
                $hosts[$host] = true;
            }
        }

        return array_keys($hosts);
    }

    /**
     * @param array<string, mixed> $mpdfConfig
     */
    protected function renderTagged(string $html, array $mpdfConfig, bool $pdfA): string
    {
        $options = $this->createOptions();
        $options->setIsPdfAEnabled($pdfA);
        // Dompdf accepts the name of a class that is already loaded and creates it again for another paper size
        class_exists(TaggedCanvas::class);
        $options->setPdfBackend(TaggedCanvas::class);

        $dompdf = $this->createDompdf($html, $mpdfConfig, $options);
        $dompdf->setCallbacks(TaggedCanvas::callbacks(new ElementRoles($dompdf->getDom())));
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        if (!$canvas instanceof TaggedCanvas) {
            throw new RuntimeException('Dompdf did not use the canvas for the structure');
        }
        $findings = $canvas->finish(DocumentLanguage::of($html));
        if ($findings !== []) {
            $this->logger?->info('The PDF does not claim PDF/UA-1', ['findings' => $findings]);
        }

        return $this->output($dompdf);
    }

    private static function convertFontSizes(string $html): string
    {
        return (string) preg_replace_callback(
            '/(font-size\s*:\s*)(xx-small|x-small|small|large|x-large|xx-large)\b(?!-)/i',
            static fn (array $match): string => $match[1] . self::MPDF_FONT_SIZE_KEYWORDS[strtolower($match[2])],
            $html
        );
    }

    /**
     * With structure for screen readers (Nuevo5\Components\Pdf). A template that this way cannot process still gives a
     * document: first without the colour and font rules of PDF/A, then without structure as before.
     *
     * @param array<string, mixed> $mpdfConfig
     */
    private function renderWithDompdf(string $html, array $mpdfConfig): string
    {
        if ((bool) ($this->config['accessible'] ?? true)) {
            foreach ([true, false] as $pdfA) {
                $locale = setlocale(\LC_NUMERIC, '0');
                $encoding = mb_internal_encoding();
                $jit = \ini_get('pcre.jit');
                try {
                    return $this->renderTagged($html, $mpdfConfig, $pdfA);
                } catch (Throwable $e) {
                    // Dompdf does not restore its settings after an error
                    setlocale(\LC_NUMERIC, (string) $locale);
                    mb_internal_encoding($encoding);
                    ini_set('pcre.jit', (string) $jit);
                    $this->logger?->warning(
                        $pdfA ? 'PDF not created with PDF/A rules, next try without them' : 'PDF created without structure for screen readers',
                        ['exception' => $e]
                    );
                }
            }
        }

        $dompdf = $this->createDompdf($html, $mpdfConfig, $this->createOptions());
        $dompdf->render();

        return $this->output($dompdf);
    }

    private function output(Dompdf $dompdf): string
    {
        $output = $dompdf->output();
        if (!\is_string($output) || $output === '') {
            throw new RuntimeException('Dompdf did not create a PDF document');
        }

        return $output;
    }

    private function createOptions(): Options
    {
        $options = new Options();
        $options->setChroot($this->assetDirectories());
        $options->setDefaultFont(self::CONDENSED_FAMILY);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        // Images and styles of the own shops (e.g. the logo, referenced with the URL of the shop) are read from the
        // file system (localizeShopUrls). Requests over the network only to hosts listed in pdf.allowedRemoteHosts,
        // without following redirects.
        $remoteHosts = $this->remoteHosts();
        $options->setIsRemoteEnabled($remoteHosts !== []);
        $options->setAllowedRemoteHosts($remoteHosts !== [] ? $remoteHosts : null);
        $options->setAllowedProtocols($remoteHosts !== [] ? ['file://', 'data://', 'http://', 'https://'] : ['file://', 'data://']);
        $options->setHttpContext([
            'http' => ['follow_location' => 0, 'max_redirects' => 1, 'timeout' => self::REMOTE_TIMEOUT],
        ]);
        $tempDir = $this->config['tempDir'] ?? '';
        if ($tempDir !== '') {
            $this->ensureDirectory($tempDir);
            $options->setTempDir($tempDir);
        }
        $fontCache = $this->config['fontCache'] ?? '';
        if ($fontCache !== '') {
            $this->ensureDirectory($fontCache);
            $options->setFontCache($fontCache);
            // Font aliases (FONT_ALIASES) are stored as user fonts in the font directory; keep it out of vendor/.
            $options->setFontDir($fontCache);
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $mpdfConfig
     */
    private function createDompdf(string $html, array $mpdfConfig, Options $options): Dompdf
    {
        $dompdf = new Dompdf($options);
        $this->registerFontAliases($dompdf);
        [$paper, $orientation] = self::paperFromMpdfConfig($mpdfConfig);
        $dompdf->setPaper($paper, $orientation);

        $styles = self::MPDF_BASE_CSS;
        if (array_intersect(array_keys($mpdfConfig), ['margin_top', 'margin_right', 'margin_bottom', 'margin_left']) !== []) {
            $styles .= self::pageMarginCss($mpdfConfig);
        }
        $html = self::prependStyles(self::convertMpdfMarkup($this->localizeShopUrls($html)), $styles);

        $dompdf->loadHtml($html, 'UTF-8');

        return $dompdf;
    }

    /**
     * @param array<string, mixed> $mpdfConfig
     */
    private function renderWithMpdf(string $html, array $mpdfConfig): string
    {
        if (!class_exists(Mpdf::class)) {
            throw new RuntimeException('pdf.renderer is set to "mpdf", but mPDF is not installed (composer require mpdf/mpdf)');
        }

        $mpdf = new Mpdf($mpdfConfig);
        if ($this->logger !== null) {
            $mpdf->setLogger($this->logger);
        }
        $mpdf->WriteHTML($html);

        return (string) $mpdf->Output('', 'S');
    }

    private function registerFontAliases(Dompdf $dompdf): void
    {
        $fontMetrics = $dompdf->getFontMetrics();
        $fontDir = $this->rootDir . '/engine/Library/DejaVu/';
        $registered = $fontMetrics->getFamily(self::CONDENSED_FAMILY) ?? [];
        foreach (self::CONDENSED_FILES as $variant => $file) {
            [$weight, $style] = explode(' ', $variant);
            $key = $weight === 'bold' ? ($style === 'italic' ? 'bold_italic' : 'bold') : ($style === 'italic' ? 'italic' : 'normal');
            if (!isset($registered[$key]) && is_file($fontDir . $file)) {
                $fontMetrics->registerFont(['family' => self::CONDENSED_FAMILY, 'weight' => $weight, 'style' => $style], $fontDir . $file);
            }
        }

        foreach (self::FONT_ALIASES as $alias => $family) {
            $files = $fontMetrics->getFamily($family);
            if ($files !== null && $fontMetrics->getFamily($alias) !== $files) {
                $fontMetrics->setFontFamily($alias, $files);
            }
        }
    }

    /**
     * File in an asset directory for a path relative to the shop root, or null.
     */
    private function assetFile(string $relative): ?string
    {
        $relative = ltrim($relative, '/');
        if ($relative === '' || str_contains($relative, "\0") || preg_match('#(^|/)\.\.?(/|$)#', $relative) === 1) {
            return null;
        }
        $real = realpath($this->rootDir . '/' . $relative);
        if ($real === false || !is_file($real)) {
            return null;
        }
        foreach ($this->assetDirectories() as $directory) {
            if (str_starts_with($real, rtrim($directory, '/\\') . \DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return null;
    }

    /**
     * Hosts of the shops (lower case) => base paths, longest first ('' for the root).
     *
     * @return array<string, list<string>>
     */
    private function shopPaths(): array
    {
        if ($this->shopPaths !== null) {
            return $this->shopPaths;
        }
        try {
            $rows = $this->connection->fetchAllAssociative('SELECT host, hosts, base_path FROM s_core_shops');
        } catch (Throwable $e) {
            $rows = [];
        }

        $shops = [];
        foreach ($rows as $row) {
            $basePath = rtrim('/' . trim((string) ($row['base_path'] ?? ''), '/'), '/');
            foreach (preg_split('/\s+/', trim((string) $row['host'] . "\n" . (string) $row['hosts'])) ?: [] as $host) {
                if ($host !== '') {
                    $shops[strtolower($host)][$basePath] = true;
                    $shops[strtolower($host)][''] = true;
                }
            }
        }
        $result = [];
        foreach ($shops as $host => $paths) {
            $paths = array_map('strval', array_keys($paths));
            usort($paths, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));
            $result[$host] = $paths;
        }

        return $this->shopPaths = $result;
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Directory "%s" could not be created', $directory));
        }
    }
}
