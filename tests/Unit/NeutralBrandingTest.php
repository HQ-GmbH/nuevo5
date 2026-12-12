<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Licensed under the GNU Affero General Public License, version 3, including
 * the additional permission under section 7 stated in license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Shopware\Tests\Unit;

use FilesystemIterator;
use Migrations_Migration3009;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Neutral branding: no logos of shopware AG, no offer of commercial Shopware editions,
 * no document logo loaded from servers of shopware AG, no product name "Shopware" in visible texts of the
 * storefront and of the backend (except store, account and license views and legal notices).
 */
class NeutralBrandingTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    /**
     * Backend snippet files and directories that keep "Shopware" on purpose: the plugin store, the shopware
     * account, licenses and the update wizard Shopware 4 to 5 belong to services of shopware AG that are disabled in
     * nuevo5. These views will be replaced by the own nuevo5 store, not renamed.
     */
    private const BACKEND_SNIPPET_PATHS_KEPT = [
        'snippets/backend/plugin_manager/',
        'snippets/backend/config/view/core_license.ini',
        'snippets/backend/update_wizard/',
    ];

    /**
     * Single backend snippets that keep "Shopware" on purpose (file => snippet names):
     * - first run wizard: connection to the community store, store recommendations, shopware account, forum,
     *   license manager, PayPal teaser and the disclaimer of the demo data of shopware AG (store/account views),
     * - "About" dialog: copyright notice of shopware AG (legal notice),
     * - menu: "Register Shopware ID" (shopware account),
     * - SwagUpdate: license and subscription checks of shopware AG.
     */
    private const BACKEND_SNIPPETS_KEPT = [
        'snippets/backend/first_run_wizard/main.ini' => [
            'home/is_not_connected/text',
            'home/content/checking_connection',
            'recommendation/content/other_plugins_message',
            'finish/content/message',
            'finish/tile/forum',
            'finish/tile/forumDescription',
            'finish/tile/account',
            'finish/tile/accountDescription',
            'finish/shopware_id/text',
            'licence_plugin_download_and_install',
            'licence_plugin_install_and_activate',
            'licence_plugin_activate',
            'demo_data/disclaimer/text',
            'pay_pal/start/main_paragraph',
            'pay_pal/start/sub_paragraph',
        ],
        'snippets/backend/index/controller/main.ini' => ['about/footer'],
        'snippets/backend/index/view/main.ini' => ['RegisterShopwareID'],
        'engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini' => [
            'controller/check_license_failure',
            'controller/check_license_success',
            'controller/check_license_nolicense',
        ],
    ];

    /**
     * Replaced images keep the size of the originals, so that stylesheets and templates still fit.
     *
     * @return iterable<string, array{0: string, 1: int, 2: int}>
     */
    public static function provideReplacedImages(): iterable
    {
        $ui = 'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/';
        $responsive = 'themes/Frontend/Responsive/frontend/_public/src/img/';

        yield 'installer' => ['recovery/install/assets/images/logo.png', 288, 35];
        yield 'installer small' => ['recovery/install/assets/images/logo-small.png', 283, 35];
        yield 'updater' => ['recovery/update/assets/images/logo.png', 278, 37];
        yield 'recovery emblem' => ['recovery/common/assets/images/logo-sw5.png', 35, 43];
        yield 'first run wizard' => [$ui . 'frw-logo.png', 369, 36];
        yield 'about dialog' => [$ui . 'shopware_about.png', 402, 127];
        yield 'backend emblem' => [$ui . 'logo_shopware-blend.png', 75, 75];
        yield 'toolbar' => [$ui . 'sw4_logo-shine.png', 70, 25];
        yield 'login panel' => [$ui . 'login_background.png', 360, 410];
        yield 'apple touch icon' => [$responsive . 'apple-touch-icon-precomposed.png', 180, 180];
        yield 'windows tile' => [$responsive . 'win-tile-image.png', 150, 150];
    }

    /**
     * @dataProvider provideReplacedImages
     */
    public function testReplacedImageKeepsSizeAndIsGeneratedByProject(string $path, int $width, int $height): void
    {
        $size = getimagesize(self::ROOT . $path);

        static::assertIsArray($size, $path);
        static::assertSame([$width, $height], [$size[0], $size[1]], $path);
        static::assertStringContainsString(basename($path), $this->read('build/branding/generate-neutral-images.php'));
    }

    public function testFaviconsAreGeneratedByProject(): void
    {
        $generator = $this->read('build/branding/generate-neutral-images.php');

        static::assertStringContainsString("/recovery/common/assets/images/favicon.ico'", $generator);
        static::assertStringContainsString("/images/index/favicon.ico'", $generator);
        static::assertStringContainsString("\$responsive . '/favicon.ico'", $generator);
    }

    public function testInstallerOffersNoCommercialShopwareEdition(): void
    {
        $config = $this->read('recovery/install/config/production.php');
        static::assertStringNotContainsString("'edition'", $config);
        static::assertFileDoesNotExist(self::ROOT . 'recovery/install/templates/edition.php');

        foreach (glob(self::ROOT . 'recovery/install/data/lang/*.php') ?: [] as $file) {
            $translations = (string) file_get_contents($file);
            static::assertStringNotContainsString('shopware.com/pricing', $translations, $file);
            static::assertStringNotContainsString('shopware.com/versionen', $translations, $file);
            static::assertStringNotContainsString('docs.shopware.com', $translations, $file);
        }
    }

    public function testNewDocumentTemplatesLoadNoLogoFromShopwareServers(): void
    {
        static::assertStringNotContainsString('www.shopware.de/logo', $this->read('engine/Shopware/Controllers/Backend/Config.php'));
    }

    /**
     * Visible texts of the storefront and of newsletters do not name Shopware. Not visible and therefore not
     * checked: Smarty and HTML comments (including license headers), Smarty tags (block names, snippet names,
     * variables, config names, PHP class names) and CSS class attributes (e.g. icon--shopware).
     */
    public function testStorefrontAndNewsletterShowNoShopwareText(): void
    {
        $found = [];

        foreach (['snippets/frontend', 'snippets/widgets', 'snippets/newsletter'] as $directory) {
            foreach ($this->findProjectFiles($directory, 'ini') as $file) {
                // Same mode as the snippet reader of the shop (Enlight_Config_Format_Ini)
                $sections = parse_ini_file(self::ROOT . $file, true);
                static::assertIsArray($sections, $file);

                foreach ($sections as $locale => $snippets) {
                    foreach ((array) $snippets as $name => $value) {
                        $this->collectVisibleShopwareText($found, $file, (string) $value, sprintf('[%s] %s', $locale, $name));
                    }
                }
            }
        }

        foreach ($this->findProjectFiles('themes/Frontend', 'tpl') as $file) {
            $this->collectVisibleShopwareText($found, $file, $this->read($file), 'template');
        }

        static::assertSame([], $found, 'Visible "Shopware" in storefront or newsletter texts. Replace it or add it with a reason to getStorefrontShopwareAllowed().');
    }

    /**
     * Visible texts of the backend snippets do not name Shopware: values of all .ini files under snippets/backend
     * and of the snippets of the default plugins. Not visible or technical and therefore removed before the check:
     * link targets (URLs) and the file name shopware.php. Snippet names are not checked.
     */
    public function testBackendSnippetsShowNoShopwareText(): void
    {
        $files = array_merge(
            $this->findProjectFiles('snippets/backend', 'ini'),
            array_values(array_filter(
                $this->findProjectFiles('engine/Shopware/Plugins/Default', 'ini'),
                static function (string $file): bool {
                    return strpos($file, '/Snippets/') !== false;
                }
            ))
        );
        $found = [];

        foreach ($files as $file) {
            if ($this->isKeptBackendSnippetPath($file)) {
                continue;
            }

            // Same mode as the snippet reader of the shop (Enlight_Config_Format_Ini)
            $sections = parse_ini_file(self::ROOT . $file, true);
            static::assertIsArray($sections, $file);

            foreach ($sections as $locale => $snippets) {
                foreach ((array) $snippets as $name => $value) {
                    $visible = preg_replace(['#https?://[^\s\'"\\\\]+#', '/\bshopware\.php\b/i'], ' ', (string) $value);
                    static::assertIsString($visible, $file);

                    if (!preg_match('/\bShopware\b/i', $visible)
                        || \in_array((string) $name, self::BACKEND_SNIPPETS_KEPT[$file] ?? [], true)) {
                        continue;
                    }

                    $found[] = sprintf('%s [%s] %s', $file, $locale, $name);
                }
            }
        }

        static::assertSame([], $found, 'Visible "Shopware" in backend snippets. Replace it or add it with a reason to BACKEND_SNIPPETS_KEPT.');
    }

    /**
     * Store disabled (stage E0): the plugin manager shows "nuevo5 store coming soon", the first run wizard the demo
     * data command and the updater a skipped license check. Migration 3009 brings the same snippets into existing
     * shops, so the .ini files and the migration must not drift apart.
     */
    public function testStoreReplacementSnippetsMatchMigration3009(): void
    {
        require_once self::ROOT . '_sql/migrations/3009-store-disabled-cleanup.php';

        $files = [
            'backend/plugin_manager/translation' => 'snippets/backend/plugin_manager/translation.ini',
            'backend/first_run_wizard/main' => 'snippets/backend/first_run_wizard/main.ini',
            'backend/swag_update/main' => 'engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini',
        ];

        $values = [];
        foreach (Migrations_Migration3009::NEW_SNIPPETS as [$namespace, $name, $german, $english]) {
            $values[] = [$namespace, $name, 'de_DE', $german];
            $values[] = [$namespace, $name, 'en_GB', $english];
        }
        foreach (Migrations_Migration3009::CHANGED_SNIPPETS as [$namespace, $name, $locale, $old, $new]) {
            $values[] = [$namespace, $name, $locale, $new];
        }

        foreach ($values as [$namespace, $name, $locale, $value]) {
            static::assertArrayHasKey($namespace, $files, $name);
            $sections = parse_ini_file(self::ROOT . $files[$namespace], true);
            static::assertIsArray($sections, $files[$namespace]);
            static::assertSame($value, $sections[$locale][$name] ?? null, sprintf('%s [%s] %s', $files[$namespace], $locale, $name));
            static::assertDoesNotMatchRegularExpression('/\bShopware\b/i', $value, $name);
        }

        static::assertStringContainsString(
            '{s name="nuevo5_store/coming_soon_title"}',
            $this->read('themes/Backend/ExtJs/backend/plugin_manager/view/list/window.js')
        );
    }

    public function testBackendWindowTitleNamesProject(): void
    {
        foreach (['themes/Backend/ExtJs/backend/index/header.tpl', 'themes/Backend/ExtJs/backend/index/auth.tpl'] as $file) {
            $template = $this->read($file);

            static::assertStringContainsString("{block name='backend/base/header/title'}nuevo5 – Backend{/block}", $template, $file);
            static::assertStringNotContainsString('(c) shopware AG', $template, $file);
        }
    }

    public function testFooterShowsNoShopwareFigurativeMark(): void
    {
        $footer = $this->read('themes/Frontend/Bare/frontend/index/footer.tpl');

        static::assertStringNotContainsString('<i class="icon--shopware"></i>', $footer);
        static::assertStringContainsString('{block name="frontend_index_shopware_footer_logo"}', $footer);
    }

    public function testBackendStylesLoadNoPlaceholderImagesFromExternalHosts(): void
    {
        $files = [
            'themes/Backend/ExtJs/backend/_resources/resources/themes/stylesheets/shopware-ui/widgets/_article-dd.scss',
            'themes/Backend/ExtJs/backend/_resources/resources/css/ext-all.css',
        ];

        foreach ($files as $file) {
            static::assertStringNotContainsString('placehold.it', $this->read($file), $file);
        }
    }

    private function read(string $path): string
    {
        $content = file_get_contents(self::ROOT . $path);
        static::assertIsString($content, $path);

        return $content;
    }

    /**
     * Visible texts in the storefront scope that may keep the name "Shopware": file => [visible line => reason].
     * Empty: no visible text in this scope is kept on purpose.
     *
     * @return array<string, array<string, string>>
     */
    private static function getStorefrontShopwareAllowed(): array
    {
        return [];
    }

    /**
     * @param array<int, string> $found
     */
    private function collectVisibleShopwareText(array &$found, string $file, string $content, string $context): void
    {
        $visible = preg_replace(
            [
                '/\{\*.*?\*\}/s', // Smarty comments and license headers
                '/<!--.*?-->/s', // HTML comments
                '/\{[^{}]*\}/', // Smarty tags: block names, snippet names, variables, config names, class names
                '/\bclass\s*=\s*(["\']).*?\1/is', // CSS class attributes
            ],
            ' ',
            $content
        );
        static::assertIsString($visible, $file);

        foreach (preg_split('/\R/', $visible) ?: [] as $line) {
            $line = trim($line);
            if (!preg_match('/\bShopware\b/i', $line)) {
                continue;
            }
            if (isset(self::getStorefrontShopwareAllowed()[$file][$line])) {
                continue;
            }

            $found[] = sprintf('%s (%s): %s', $file, $context, $line);
        }
    }

    private function isKeptBackendSnippetPath(string $file): bool
    {
        foreach (self::BACKEND_SNIPPET_PATHS_KEPT as $path) {
            if (strpos($file, $path) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> paths relative to the project root
     */
    private function findProjectFiles(string $directory, string $extension): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::ROOT . $directory, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === $extension
                && strpos($file->getPathname(), '/node_modules/') === false) {
                $files[] = substr($file->getPathname(), \strlen(self::ROOT));
            }
        }
        sort($files);
        static::assertNotEmpty($files, $directory);

        return $files;
    }
}
