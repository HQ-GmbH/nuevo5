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

namespace Shopware\Tests\Unit;

use FilesystemIterator;
use Migrations_Migration3009;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Neutral branding: no logos of shopware AG, no offer of commercial Shopware editions,
 * no document logo loaded from servers of shopware AG, no product name "Shopware" in visible texts (snippets,
 * defaults of the Ext JS views, storefront templates, installer and updater, console), no "Shopware Account",
 * "Shopware ID" or "Community Store" in texts of the store, the account and licenses. Kept on purpose: notices
 * of origin and licence, technical names that plugins rely on (namespaces, classes, events, block and snippet
 * names, config keys, shopware.php), code comments and test fixtures. The installed data is checked by
 * tests/Functional/NeutralBranding/InstallDataTest.php.
 */
class NeutralBrandingTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    /**
     * Snippets that keep "Shopware" on purpose: file => [snippet name => reason].
     */
    private const SNIPPETS_KEPT = [
        'snippets/backend/index/controller/main.ini' => [
            'about/footer' => 'copyright notice of shopware AG in the "About" dialog (notice of origin, required by licence)',
        ],
        'snippets/themes/bare/backend/config.ini' => [
            'author' => 'author of the theme Bare (origin of the theme)',
        ],
        'snippets/themes/responsive/backend/config.ini' => [
            'author' => 'author of the theme Responsive (origin of the theme)',
        ],
    ];

    /**
     * Defaults of backend snippets in the Ext JS views that keep "Shopware" on purpose: file => [name => reason].
     */
    private const EXTJS_DEFAULTS_KEPT = [
        'themes/Backend/ExtJs/backend/index/controller/main.js' => [
            'about/footer' => 'copyright notice of shopware AG in the "About" dialog (notice of origin, required by licence)',
        ],
    ];

    /**
     * Prose strings of the console commands and of the installer and updater that keep "Shopware" on purpose:
     * file => [substring => reason].
     */
    private const CONSOLE_TEXTS_KEPT = [
        'engine/Shopware/Commands/GenerateMigrationCommand.php' => [
            'Copyright (c) shopware AG' => 'licence header of the generated migration file (notice of origin)',
        ],
        'recovery/update/src/UpdateHtaccess.php' => [
            '# BEGIN Shopware' => 'marker of the generated section in .htaccess of existing shops (technical)',
            '# END Shopware' => 'marker of the generated section in .htaccess of existing shops (technical)',
        ],
    ];

    /**
     * Discussions of the project: questions, help, forum and community.
     */
    private const DISCUSSIONS_URL = 'https://github.com/HQ-GmbH/nuevo5/discussions';
    /**
     * Texts that name the account, the ID, the store or licenses of shopware AG ("Shopware Account", "Shopware ID",
     * "Community Store", "Shopware License Manager", "commercial Shopware edition").
     */
    private const SHOPWARE_SERVICE_TEXT = '/Shopware[\s-]*(Account|Konto|ID\b|Id\b|Store|Community[\s-]*Store|Lizenz|Licen[cs]e|Subscription)|Community[\s-]*Store|(commercial|kommerziell\w*)\s+Shopware/i';

    /**
     * Install data that keeps such a text on purpose (file => substring of the line):
     * - settings form "Shopware-Lizenz" (CoreLicense) with its translation: Migration 3009 removes it from every
     *   installation and finds it by exactly this label,
     * - name of an upstream migration in s_schema_version (technical, not visible).
     */
    private const SHOPWARE_SERVICE_TEXT_KEPT = [
        '_sql/install/latest.sql' => [
            "'CoreLicense',\t'Shopware-Lizenz'",
            "273,\t2,\t'Shopware license'",
            "'adds-community-store-resource'",
        ],
    ];

    /**
     * SHA-1 of the image files of Shopware 5.7.20 that are replaced by images of the project
     * (build/branding/generate-neutral-images.php).
     */
    private const UPSTREAM_IMAGE_SHA1 = [
        'recovery/common/assets/images/favicon.ico' => '34c34a8d4ea07821f10b763c0f18b03670927d39',
        'recovery/common/assets/images/logo-sw5.png' => '2f9b9247303e13effe0fd0c91561b383fa867366',
        'recovery/install/assets/images/logo-small.png' => 'c3393c5b4fca7d037d5e743497cc7e900afabaf5',
        'recovery/install/assets/images/logo.png' => '837de390cdb3f3558112f4470a7bc91d8f76f24c',
        'recovery/update/assets/images/logo.png' => 'a80d762b6f920feb87ae514b72d8f397715a7dca',
        'tests/Functional/Bundle/StoreFrontBundle/fixtures/bienen_teaser.jpg' => 'f652c59fc8e0f6d4d1e3d96f392eddd24c2ea488',
        'tests/Functional/Bundle/StoreFrontBundle/fixtures/sasse-korn.jpg' => '3d022d47dc9abb9055e1576da7e11b199938873c',
        'tests/Functional/Bundle/StoreFrontBundle/fixtures/test-spachtelmasse.jpg' => 'f2723aceb3e54d97181bb1ce26a9f4433178dd57',
        'tests/Functional/Components/Api/fixtures/nuevo5_logo.png' => '0b8c63cfdb5cd5fa85eba8dd227435c9ef94f4b5',
        'tests/Functional/Components/Thumbnail/fixtures/sw_icon.png' => 'e33ce69b2110162d195638f841461a730964f517',
        'tests/Unit/Bundle/MediaBundle/fixtures/sw-icon.png' => 'a05f8141f7f05c6067c4155fe66272b504a51b89',
        'themes/Backend/ExtJs/backend/_resources/images/index/favicon.ico' => '16371dc12dc2cef0a7b39e0d190e2685b366b167',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/core-icon-set-new.png' => 'b8d318e09245eca94e4f860be2caa1935ddd2708',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/core-icon-set.png' => 'c96480245b29f0675c35b78fa9fa5dc0c7c47d8d',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/32-chrome.png' => '2581bcb1ea2a3f8dea2ecb01636196910529c4c0',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/32-firefox.png' => '2a0ab61ca2787ffacfd640daa4d593416992672c',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/32-ie.png' => '7420f310ed33ed6bae9eb6357596787ee2258276',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/32-safari.png' => 'd3d1b0b12297b8a75ebd36f0562d8c8872a84ba8',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/background-compressed.jpg' => '61ab57fcd62654a372bfffb6d463ecba78753095',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/emotion_preset_teaser_de.png' => '1eef87e561e2df0bd3061463e3c10fa4e1c86783',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/emotion_preset_teaser_en.png' => '87fc02c8b60b8fe061ac3a4d2226cde913935a4a',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/frw-logo.png' => 'bbcc4f9c3bfedbb730a3134df9e88ab42f6c9de3',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/login_background.png' => '39c9573496678b6c527bc64ffc03ad4daaf80d39',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/logo-chrome.png' => '8dab567439acf99f21927318858b310bbe72b03d',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/logo_shopware-blend.png' => '7dcb83926a623a890690cc8851eb9456082d516e',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/plugin_manager/certified_only.png' => '19e009e469df12ef2c36f53b64a8c8e424412cca',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/shopware_about.png' => '08478aee325ebc870a5f2604d757e1f8efa23198',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/sw4_logo-shine.png' => '25820d94e7bec07c07c9ab486f34dcc062e5fdd6',
        'themes/Frontend/Responsive/frontend/_public/src/img/apple-touch-icon-precomposed.png' => '8da37985437b2bba56c2e7726021b31e6f7cb26b',
        'themes/Frontend/Responsive/frontend/_public/src/img/favicon.ico' => '16371dc12dc2cef0a7b39e0d190e2685b366b167',
        'themes/Frontend/Responsive/frontend/_public/src/img/logos/logo--mobile.png' => 'e834d40b06cc202287404def68587f5b7956964d',
        'themes/Frontend/Responsive/frontend/_public/src/img/logos/logo--tablet.png' => 'f50adaa0ba724f2002b4fed137be7287d44e0acf',
        'themes/Frontend/Responsive/frontend/_public/src/img/win-tile-image.png' => 'dd0037de7fbd6fdfbcf110b837fad4b30876d9e1',
        'themes/Frontend/Responsive/preview.png' => 'a3cfaf6bc0e03c8df11da0c73a4d4161feb05d82',
        'engine/Library/TinyMce/plugins/media_selection/assets/inbox-image.png' => '509e5d1ecb12e8aeb33589c1f358f42ce0b37714',
        'engine/Library/TinyMce/plugins/media_selection/assets/placeholder-image.png' => '9a3f904c196a27eee51ec1653cba2eed5c356c2c',
        'engine/Library/TinyMce/themes/advanced/img/flash.gif' => '0ad488033c7ee1601f0f4952f1232295518f3a46',
        'engine/Library/TinyMce/themes/advanced/img/quicktime.gif' => '483931a3bb4e936eeee064b4847775f9b17ce391',
        'engine/Library/TinyMce/themes/advanced/img/realmedia.gif' => '127aa3f90532a8b0cd5cb34fcdedb9c2d1faa48f',
        'engine/Library/TinyMce/themes/advanced/img/shockwave.gif' => '1c5f8b45e775e848a1b7aa38b626869493baee7c',
        'engine/Library/TinyMce/themes/advanced/img/windowsmedia.gif' => '24d7807c33c70c39963ac197e7a472c2a784eded',
        'engine/Shopware/Plugins/Default/Backend/SwagUpdate/plugin.png' => '7f3e22804d56c5b0e5f5924dd204ee8206058c21',
        'engine/Shopware/Plugins/Default/Core/Cron/plugin.png' => '8bf98016cb1d1b269996025e00d266562eacc473',
        'engine/Shopware/Plugins/Default/Core/CronBirthday/plugin.png' => '976435cb8c3bab7b5a4ca81de5a5d9ed73ee51cd',
        'engine/Shopware/Plugins/Default/Core/CronProductExport/plugin.png' => '35dd1b242ddb9381f9cf7c98afc6f1b0d53b1b59',
        'engine/Shopware/Plugins/Default/Core/CronRating/plugin.png' => 'a22d1e91258c79949260d36df58ef7181bbfb14f',
        'engine/Shopware/Plugins/Default/Core/CronStock/plugin.png' => '662cd04486bb52b01053621b17b853178ffd0092',
        'engine/Shopware/Plugins/Default/Core/HttpCache/plugin.png' => '8960434a05768403ded563d25144094b361c6dec',
        'engine/Shopware/Plugins/Default/Core/RestApi/plugin.png' => '9ed41ea8cc9fd5134b6a67f0c3fdf91ff2760f87',
        'engine/Shopware/Plugins/Default/Frontend/AdvancedMenu/plugin.png' => 'f87d631f5a8e21b33c9e77a195298f7cb5d4708b',
        'engine/Shopware/Plugins/Default/Frontend/CronRefresh/plugin.png' => '8774fd11b103398fdf9f0e8534700c000c367fec',
        'engine/Shopware/Plugins/Default/Frontend/InputFilter/plugin.png' => 'a7f0d12208c2842a5b7dd5ea2fc54cc7215ccd4f',
        'engine/Shopware/Plugins/Default/Frontend/Notification/plugin.png' => 'e6dc745ae80aca635e750fdc15f57c5c4274d9e4',
        'engine/Shopware/Plugins/Default/Frontend/RouterRewrite/plugin.png' => 'c7b67d58eeae4c13f5193d95a46c50081d44db55',
        'engine/Shopware/Plugins/Default/Frontend/Seo/plugin.png' => '9561bb6042eb66db59a036403d401f335b864a07',
        'engine/Shopware/Plugins/Default/Frontend/Statistics/plugin.png' => '083176202be3dbaa8bd146c6edb22705433f20bf',
        'engine/Shopware/Plugins/Default/Frontend/TagCloud/plugin.png' => 'e652e89f48b60d006ab5c453812c43119ce67554',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-01.png' => '2f77eda2c5f1efefa23be515056381afd2d5b2b4',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-02.png' => '1f6beb753d7377fd4a94144246a7aa85a2da25e0',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-03.png' => '201fb125f16b095c3548457ea288631720a2e3a2',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-04.png' => '74daadbea0044f4ea4c2dc58250b1a0e8ea94b92',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-05.png' => 'bd953648648116e3c49a63ce2a2949c825bf27e7',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-06.png' => 'bd953648648116e3c49a63ce2a2949c825bf27e7',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-07.png' => 'fe4e08efb2731ad0b101c3678cfacac42bfffc6c',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-08.png' => '28668e5b9831cc66cb8e80a891edabab6999c668',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-devices.png' => '13bc3aacb894b6ede4f0cc2a1d23869e07262852',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-keys.png' => 'fce34ee4443b1b042e5dd83a0ab7dc0635c092eb',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/importexport_plugin.png' => 'f597fe245c53a2ded2bdaa9f703eeb392bcefe1f',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/migration_plugin.png' => '62b99a9213199468a7d9e597b148ef71fba2e1a7',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/update_wizard/ekw.jpg' => '1ef9b874ce20fc10c550d3617043b21313808560',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/update_wizard/filter.jpg' => 'd645355e2576de32e1f72a278c0b8416822045bf',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/update_wizard/responsive.jpg' => '0da713900b965882d5ae8edee27c572557e6158e',
    ];

    /**
     * SHA-1 of the icon font files of Shopware 5.7.20 whose glyphs with logos are emptied
     * (build/branding/empty-icon-font-glyphs.php).
     */
    private const UPSTREAM_FONT_SHA1 = [
        'themes/Frontend/Responsive/frontend/_public/src/fonts/shopware.ttf' => '3309b26384e419cb606e45970c0c292a1c1c186e',
        'themes/Frontend/Responsive/frontend/_public/src/fonts/shopware.woff' => 'a48c594de61b757fd989eaffff3650054c0099c5',
    ];

    /**
     * Files of Shopware 5.7.20 removed because of their licence or because they show logos or photos of unclear
     * origin: Ext JS developer build with a commercial licence header (and its loader), the icon font scc.woff
     * (export with logos of third parties, licence not documented), the WOFF2 file of the icon font of the theme
     * "Responsive" (replaced by TTF and WOFF without logos) and unused screenshots with photos of unclear origin.
     */
    private const REMOVED_FILES = [
        'engine/Library/ExtJs/ext-all-dev.js',
        'engine/Library/ExtJs/bootstrap.js',
        'recovery/common/assets/fonts/scc.woff',
        'themes/Backend/ExtJs/backend/_resources/resources/themes/fonts/shopware/scc.woff',
        'themes/Frontend/Responsive/frontend/_public/src/fonts/shopware.woff2',
        'themes/Backend/ExtJs/backend/_resources/images/customer_stream/ekw_usage.jpg',
        'themes/Backend/ExtJs/backend/_resources/images/customer_stream/ekw_usage_de.jpg',
        'themes/Backend/ExtJs/backend/_resources/images/customer_stream/quick_view.jpg',
        'themes/Backend/ExtJs/backend/_resources/images/customer_stream/quick_view_de.jpg',
        'themes/Backend/ExtJs/backend/_resources/images/customer_stream/stream_view.jpg',
        'themes/Backend/ExtJs/backend/_resources/images/customer_stream/stream_view_de.jpg',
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
        yield 'theme logo tablet and desktop' => [$responsive . 'logos/logo--tablet.png', 186, 50];
        yield 'theme logo mobile' => [$responsive . 'logos/logo--mobile.png', 129, 28];
        yield 'theme preview' => ['themes/Frontend/Responsive/preview.png', 133, 98];
        yield 'backend menu logo' => [$ui . 'nuevo5-menu-logo.png', 38, 40];
        yield 'backend desktop watermark' => [$ui . 'nuevo5-desktop-watermark.png', 420, 420];
        yield 'backend desktop IE 9' => [$ui . 'background-compressed.jpg', 1920, 1280];
        yield 'icon sprite' => ['themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/core-icon-set.png', 82, 2031];
        yield 'icon sprite new' => ['themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/core-icon-set-new.png', 124, 1600];
        yield 'browser hint' => [$ui . 'logo-chrome.png', 24, 24];
        yield 'browser chrome' => [$ui . '32-chrome.png', 32, 32];
        yield 'browser firefox' => [$ui . '32-firefox.png', 32, 32];
        yield 'browser ie' => [$ui . '32-ie.png', 32, 32];
        yield 'browser safari' => [$ui . '32-safari.png', 32, 32];
        yield 'plugin badge' => [$ui . 'plugin_manager/certified_only.png', 25, 25];
        yield 'preset teaser de' => [$ui . 'emotion_preset_teaser_de.png', 800, 200];
        yield 'preset teaser en' => [$ui . 'emotion_preset_teaser_en.png', 800, 200];
        yield 'fixture api' => ['tests/Functional/Components/Api/fixtures/nuevo5_logo.png', 500, 500];
        yield 'fixture thumbnail' => ['tests/Functional/Components/Thumbnail/fixtures/sw_icon.png', 774, 768];
        yield 'fixture optimizer' => ['tests/Unit/Bundle/MediaBundle/fixtures/sw-icon.png', 32, 32];
        yield 'fixture cover 1' => ['tests/Functional/Bundle/StoreFrontBundle/fixtures/bienen_teaser.jpg', 242, 175];
        yield 'fixture cover 2' => ['tests/Functional/Bundle/StoreFrontBundle/fixtures/sasse-korn.jpg', 734, 550];
        yield 'fixture cover 3' => ['tests/Functional/Bundle/StoreFrontBundle/fixtures/test-spachtelmasse.jpg', 380, 276];
        yield 'icon sprite devices' => ['themes/Backend/ExtJs/backend/_resources/resources/themes/images/icons/extra-icon-set-devices.png', 16, 280];
        yield 'teaser import/export' => [$ui . 'importexport_plugin.png', 128, 128];
        yield 'teaser migration' => [$ui . 'migration_plugin.png', 128, 128];
        yield 'update wizard responsive' => [$ui . 'update_wizard/responsive.jpg', 278, 195];
        yield 'update wizard shopping worlds' => [$ui . 'update_wizard/ekw.jpg', 278, 195];
        yield 'update wizard filter' => [$ui . 'update_wizard/filter.jpg', 278, 195];
        yield 'editor media selection icon' => ['engine/Library/TinyMce/plugins/media_selection/assets/inbox-image.png', 20, 20];
        yield 'editor image placeholder' => ['engine/Library/TinyMce/plugins/media_selection/assets/placeholder-image.png', 259, 259];
        yield 'editor media flash' => ['engine/Library/TinyMce/themes/advanced/img/flash.gif', 20, 20];
        yield 'editor media quicktime' => ['engine/Library/TinyMce/themes/advanced/img/quicktime.gif', 16, 16];
        yield 'editor media realmedia' => ['engine/Library/TinyMce/themes/advanced/img/realmedia.gif', 37, 18];
        yield 'editor media shockwave' => ['engine/Library/TinyMce/themes/advanced/img/shockwave.gif', 21, 16];
        yield 'editor media windows media' => ['engine/Library/TinyMce/themes/advanced/img/windowsmedia.gif', 15, 15];
        foreach (['Backend/SwagUpdate', 'Core/Cron', 'Core/CronBirthday', 'Core/CronProductExport', 'Core/CronRating', 'Core/CronStock', 'Core/HttpCache', 'Core/RestApi', 'Frontend/AdvancedMenu', 'Frontend/CronRefresh', 'Frontend/InputFilter', 'Frontend/Notification', 'Frontend/RouterRewrite', 'Frontend/Seo', 'Frontend/Statistics', 'Frontend/TagCloud'] as $plugin) {
            yield 'plugin icon ' . $plugin => ['engine/Shopware/Plugins/Default/' . $plugin . '/plugin.png', 16, 16];
        }
    }

    #[DataProvider('provideReplacedImages')]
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
        static::assertDoesNotMatchRegularExpression('/edition|licen[cs]e/i', explode('namespace ', $this->read('recovery/install/src/Command/InstallCommand.php'), 2)[1]);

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
     * Visible texts of the snippets do not name Shopware: values of all .ini files under snippets (backend,
     * storefront, themes, newsletter, documents) and of the snippets of the default plugins. Not visible or
     * technical and therefore removed before the check: link targets (URLs) and the file name shopware.php.
     * Snippet names are not checked. Migrations 3007, 3011, 3012 and 3013 bring the texts into existing shops.
     */
    public function testSnippetsShowNoShopwareText(): void
    {
        $files = array_merge(
            $this->findProjectFiles('snippets', 'ini'),
            array_values(array_filter(
                $this->findProjectFiles('engine/Shopware/Plugins/Default', 'ini'),
                static function (string $file): bool {
                    return strpos($file, '/Snippets/') !== false;
                }
            ))
        );
        $found = [];

        foreach ($files as $file) {
            // Same mode as the snippet reader of the shop (Enlight_Config_Format_Ini)
            $sections = parse_ini_file(self::ROOT . $file, true);
            static::assertIsArray($sections, $file);

            foreach ($sections as $locale => $snippets) {
                foreach ((array) $snippets as $name => $value) {
                    $visible = preg_replace(['#https?://[^\s\'"\\\\]+#', '/\bshopware\.php\b/i'], ' ', (string) $value);
                    static::assertIsString($visible, $file);

                    if (!preg_match('/\bShopware\b/i', $visible) || isset(self::SNIPPETS_KEPT[$file][(string) $name])) {
                        continue;
                    }

                    $found[] = sprintf('%s [%s] %s', $file, $locale, $name);
                }
            }
        }

        static::assertSame([], $found, 'Visible "Shopware" in snippets. Replace it or add it with a reason to SNIPPETS_KEPT.');
    }

    /**
     * The defaults of the backend snippets in the Ext JS views ({s name="..."}default{/s}) do not name Shopware.
     * They are shown when a snippet is missing in the database and are written into it by the snippet tools.
     */
    public function testExtJsSnippetDefaultsShowNoShopwareText(): void
    {
        $files = array_merge(
            $this->findProjectFiles('themes/Backend/ExtJs/backend', 'js'),
            array_values(array_filter(
                $this->findProjectFiles('engine/Shopware/Plugins/Default', 'js'),
                static function (string $file): bool {
                    return strpos($file, '/Views/') !== false;
                }
            ))
        );
        $found = [];

        foreach ($files as $file) {
            preg_match_all('#\{s\s+name=["\']?([^"\'}\s]+)["\']?[^}]*\}(.*?)\{/s\}#s', $this->read($file), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $name, $default]) {
                $visible = preg_replace(['#https?://[^\s\'"\\\\]+#', '/\bshopware\.php\b/i'], ' ', $default);
                static::assertIsString($visible, $file);
                if (!preg_match('/\bShopware\b/i', $visible) || isset(self::EXTJS_DEFAULTS_KEPT[$file][$name])) {
                    continue;
                }
                $found[] = sprintf('%s {s name="%s"}', $file, $name);
            }
        }

        static::assertSame([], $found, 'Visible "Shopware" in a default of an Ext JS view. Replace it or add it with a reason to EXTJS_DEFAULTS_KEPT.');
    }

    /**
     * The texts of the web installer and of the updater (all languages) name nuevo5, not Shopware.
     */
    public function testInstallerAndUpdaterTextsShowNoShopwareText(): void
    {
        $files = array_merge(
            $this->findProjectFiles('recovery/install/data/lang', 'php'),
            $this->findProjectFiles('recovery/update/data/lang', 'php')
        );
        $found = [];

        foreach ($files as $file) {
            $texts = require self::ROOT . $file;
            static::assertIsArray($texts, $file);
            foreach ($texts as $key => $text) {
                $visible = preg_replace('#https?://[^\s\'"\\\\]+#', ' ', (string) $text);
                static::assertIsString($visible, $file);
                if (preg_match('/\bShopware\b/i', $visible)) {
                    $found[] = sprintf('%s: %s', $file, $key);
                }
            }
        }

        static::assertSame([], $found, 'Visible "Shopware" in installer or updater texts.');
    }

    /**
     * The console (bin/console, installer and updater on the command line) shows nuevo5 as application name, and
     * descriptions, help and messages of the commands do not name Shopware. Not checked: names of parameters,
     * services and classes (e.g. shopware.release.version, Shopware_CronJob_*), and the file name shopware.php.
     */
    public function testConsoleShowsNoShopwareText(): void
    {
        static::assertStringContainsString("parent::__construct('nuevo5', ", $this->read('engine/Shopware/Components/Console/Application.php'));
        static::assertStringContainsString("parent::__construct('nuevo5 Installer', ", $this->read('recovery/install/src/Console/Application.php'));
        static::assertStringContainsString("parent::__construct('nuevo5 Update', ", $this->read('recovery/update/src/Console/Application.php'));

        $files = array_merge(
            $this->findProjectFiles('engine/Shopware/Commands', 'php'),
            $this->findProjectFiles('engine/Shopware/Components/Console', 'php'),
            $this->findProjectFiles('recovery/install/src', 'php'),
            $this->findProjectFiles('recovery/update/src', 'php'),
            $this->findProjectFiles('recovery/common/src', 'php'),
            ['recovery/install/index.php']
        );
        $found = [];

        foreach ($files as $file) {
            foreach (token_get_all($this->read($file)) as $token) {
                if (!\is_array($token) || !\in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                    continue;
                }
                // a word "Shopware" that is not part of a parameter, service, class or file name
                if (!preg_match('/(?<![\w.\\\\\/$-])Shopware(?![\w.\\\\\/-])/i', preg_replace('/\bshopware\.php\b/i', ' ', $token[1]) ?? '')) {
                    continue;
                }
                foreach (self::CONSOLE_TEXTS_KEPT[$file] ?? [] as $kept => $reason) {
                    if (strpos($token[1], $kept) !== false) {
                        continue 2;
                    }
                }
                $found[] = sprintf('%s:%d', $file, $token[2]);
            }
        }

        static::assertSame([], $found, 'Visible "Shopware" in a console text. Replace it or add it with a reason to CONSOLE_TEXTS_KEPT.');
    }

    /**
     * Forum, help and questions lead to the GitHub Discussions of the project: the tile of the first run wizard,
     * the help menu (installation data, Migration 3013 for existing shops) and the welcome text of the installer.
     * Security notices stay on the project website.
     */
    public function testForumHelpAndQuestionsLeadToDiscussions(): void
    {
        $wizard = parse_ini_file(self::ROOT . 'snippets/backend/first_run_wizard/main.ini', true);
        static::assertIsArray($wizard);
        foreach (['en_GB', 'de_DE'] as $locale) {
            static::assertSame(self::DISCUSSIONS_URL, $wizard[$locale]['finish/links/forum'] ?? null, $locale);
        }
        static::assertStringContainsString('{s name="finish/links/forum"}' . self::DISCUSSIONS_URL . '{/s}', $this->read('themes/Backend/ExtJs/backend/first_run_wizard/view/main/finish.js'));

        $install = $this->read('_sql/install/latest.sql');
        static::assertStringContainsString("'Zum Forum',\t'window.open(\\'" . self::DISCUSSIONS_URL . "\\')'", $install);
        static::assertStringContainsString("'Onlinehilfe aufrufen',\t'window.open(\\'" . self::DISCUSSIONS_URL . "\\')'", $install);

        foreach ($this->findProjectFiles('recovery/install/data/lang', 'php') as $file) {
            static::assertStringContainsString('href="' . self::DISCUSSIONS_URL . '/categories/q-a"', $this->read($file), $file);
        }

        foreach (['snippets', 'recovery', 'themes/Backend', '_sql/install'] as $directory) {
            foreach (['ini', 'php', 'js', 'sql'] as $extension) {
                foreach ($this->findProjectFilesOptional($directory, $extension) as $file) {
                    static::assertStringNotContainsString('nuevo5.de/#mitwirken', $this->read($file), $file);
                }
            }
        }

        static::assertStringContainsString("'https://www.nuevo5.de/aktuelles/'", $this->read('engine/Shopware/Plugins/Default/Backend/SwagUpdate/Views/backend/swag_update/view/security_update_window.js'));
    }

    /**
     * Texts about the store, the account and licenses name the future nuevo5 store and a nuevo5 account, or are
     * neutral: values of all snippet files, install data and installer texts, defaults of the backend snippets in
     * the Ext JS views and the Ext JS locale files. Migration 3012 brings the same texts into existing shops.
     */
    public function testStoreAccountAndLicenseTextsNameNoServicesOfShopwareAg(): void
    {
        $found = [];

        $snippetFiles = array_merge(
            $this->findProjectFiles('snippets', 'ini'),
            array_values(array_filter(
                $this->findProjectFiles('engine/Shopware/Plugins/Default', 'ini'),
                static function (string $file): bool {
                    return strpos($file, '/Snippets/') !== false;
                }
            ))
        );
        foreach ($snippetFiles as $file) {
            // Same mode as the snippet reader of the shop (Enlight_Config_Format_Ini)
            $sections = parse_ini_file(self::ROOT . $file, true);
            static::assertIsArray($sections, $file);

            foreach ($sections as $locale => $snippets) {
                foreach ((array) $snippets as $name => $value) {
                    if (preg_match(self::SHOPWARE_SERVICE_TEXT, (string) $value)) {
                        $found[] = sprintf('%s [%s] %s', $file, $locale, $name);
                    }
                }
            }
        }

        foreach ($this->findProjectFiles('themes/Backend/ExtJs/backend', 'js') as $file) {
            preg_match_all('#\{s name=["\']?([^"\'}\s]+)["\']?[^}]*\}(.*?)\{/s\}#s', $this->read($file), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $name, $default]) {
                if (preg_match(self::SHOPWARE_SERVICE_TEXT, $default)) {
                    $found[] = sprintf('%s {s name="%s"}', $file, $name);
                }
            }
        }

        $lineFiles = array_merge(
            ['_sql/install/latest.sql', 'engine/Library/ExtJs/locale/ext-lang-de.js', 'engine/Library/ExtJs/locale/ext-lang-en_GB.js'],
            $this->findProjectFiles('recovery/install/data/sql', 'sql'),
            $this->findProjectFiles('recovery/install/data/lang', 'php'),
            $this->findProjectFilesOptional('recovery/update/data/lang', 'php')
        );
        foreach ($lineFiles as $file) {
            foreach (explode("\n", $this->read($file)) as $number => $line) {
                if (!preg_match(self::SHOPWARE_SERVICE_TEXT, $line) || $this->isKeptServiceText($file, $line)) {
                    continue;
                }
                $found[] = sprintf('%s:%d', $file, $number + 1);
            }
        }

        static::assertSame([], $found, 'Text about store, account or licenses of shopware AG. Name the nuevo5 store or a nuevo5 account, phrase it neutrally or add it with a reason to SHOPWARE_SERVICE_TEXT_KEPT.');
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
        foreach (Migrations_Migration3009::CHANGED_SNIPPETS as [$namespace, $name, $locale, , $new]) {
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

    /**
     * The replaced images must not be the files of Shopware 5.7.20 any more (SHA-1 of the upstream files:
     * logos of shopware AG, logos of third parties, screenshots and product photos of unclear origin).
     */
    public function testReplacedImagesAreNotTheUpstreamFiles(): void
    {
        foreach (self::UPSTREAM_IMAGE_SHA1 as $path => $sha1) {
            static::assertFileExists(self::ROOT . $path);
            static::assertNotSame($sha1, sha1_file(self::ROOT . $path), $path . ' is still the upstream file');
        }
    }

    public function testIconFontsWithLogosAreNotTheUpstreamFiles(): void
    {
        foreach (self::UPSTREAM_FONT_SHA1 as $path => $sha1) {
            static::assertFileExists(self::ROOT . $path);
            static::assertNotSame($sha1, sha1_file(self::ROOT . $path), $path . ' is still the upstream file');
        }
    }

    public function testRemovedFilesAreGone(): void
    {
        foreach (self::REMOVED_FILES as $path) {
            static::assertFileDoesNotExist(self::ROOT . $path);
        }
    }

    /**
     * The backend loads only the GPL-3.0 build of Ext JS; the developer build carried a commercial licence header.
     */
    public function testBackendLoadsOnlyTheGplBuildOfExtJs(): void
    {
        foreach (['themes/Backend/ExtJs/backend/base/header.tpl', 'themes/Backend/ExtJs/backend/ext_js/index.tpl'] as $template) {
            // Smarty comments may explain the removal; only the markup counts.
            $markup = (string) preg_replace('/\{\*.*?\*\}/s', '', $this->read($template));
            static::assertStringNotContainsString('ext-all-dev', $markup, $template);
            static::assertStringContainsString("ExtJs/ext-all.js'", $markup, $template);
        }
        static::assertStringContainsString('GNU General Public License Usage', substr($this->read('engine/Library/ExtJs/ext-all.js'), 0, 1000));
    }

    /**
     * Glyphs with logos of shopware AG and of third parties draw nothing in the icon font of the theme "Responsive";
     * installer, updater and backend no longer use the icon font scc.woff.
     */
    public function testIconFontsShowNoLogos(): void
    {
        $script = $this->read('build/branding/empty-icon-font-glyphs.php');
        static::assertSame(1, preg_match('/const MARK_GLYPHS = \[(.*?)\];/s', $script, $match));
        static::assertSame(69, preg_match_all("/0x([0-9A-F]{4}) => '([a-z0-9-]+)'/", $match[1], $glyphs, PREG_SET_ORDER));
        $names = array_column($glyphs, 2);
        foreach (['shopware', 'facebook', 'twitter', 'paypal', 'xing', 'youtube', 'instagram', 'github', 'danielbruce'] as $name) {
            static::assertContains($name, $names);
        }

        $svg = $this->read('themes/Frontend/Responsive/frontend/_public/src/fonts/shopware.svg');
        foreach ($glyphs as [, $codePoint, $name]) {
            static::assertMatchesRegularExpression(
                sprintf('/<glyph unicode="&#x%s;" glyph-name="%s"[^>]*? d=""/', strtolower($codePoint), preg_quote($name, '/')),
                $svg,
                $name
            );
        }

        static::assertStringNotContainsString('shopware.woff2', $this->read('themes/Frontend/Responsive/frontend/_public/src/less/_components/icon-set.less'));
        foreach ([
            'recovery/common/assets/styles/icons.css',
            'recovery/common/assets/styles/style.css',
            'themes/Backend/ExtJs/backend/_resources/resources/css/ext-all.css',
            'themes/Backend/ExtJs/backend/_resources/resources/themes/stylesheets/shopware-ui/_fonts.scss',
            'themes/Backend/ExtJs/backend/_resources/resources/themes/stylesheets/shopware-ui/modules/_first_run_wizard.scss',
        ] as $file) {
            static::assertStringNotContainsString('scc.woff?', $this->read($file), $file);
            static::assertDoesNotMatchRegularExpression('/font-family:\s*["\']scc["\']/', $this->read($file), $file);
        }
    }

    public function testInstallerUsesProjectColours(): void
    {
        $style = $this->read('recovery/common/assets/styles/style.css');

        foreach (['#2db3f7', '#1886d7', '#1fb3fb', '#1491e7', '#08a1e0'] as $upstreamBlue) {
            static::assertStringNotContainsStringIgnoringCase($upstreamBlue, $style);
        }
        static::assertStringContainsStringIgnoringCase('#0b6e69', $style);
    }

    public function testCaptchaFontShipsWithItsLicence(): void
    {
        $licence = $this->read('themes/Frontend/Responsive/frontend/_public/src/fonts/captcha-OFL.txt');

        static::assertStringContainsString('Copyright 2016 The Inter Project Authors', $licence);
        static::assertStringContainsString('SIL OPEN FONT LICENSE Version 1.1 - 26 February 2007', $licence);
        static::assertFileExists(self::ROOT . 'themes/Frontend/Responsive/frontend/_public/src/fonts/captcha.ttf');
    }

    public function testInstallDataLoadsNoImageFromShopwareDomains(): void
    {
        foreach (['_sql/install/latest.sql', '_sql/demo/latest.sql'] as $file) {
            static::assertDoesNotMatchRegularExpression('/<img[^>]+src=\\\\?["\']https?:\/\/[^"\'\\\\]*shopware/i', $this->read($file), $file);
        }
    }

    /**
     * Installation data, snippets, templates and installer texts link to no website of shopware AG (Migration 3011).
     * Allowed are origin notes in file headers (copyright, @license, @see) and the listed code comments.
     */
    public function testNoLinksToShopwareDomains(): void
    {
        $pattern = '~(?:https?:)?//[a-z0-9.-]*\bshopware(?:demo)?\.(?:com|de|ag)\b|\bwww\.shopware(?:demo)?\.|mailto:[^"\'\s]*@shopware\.~i';
        $originNote = '~shopware AG \(https?://www\.shopware\.de\)|@license\s+https?://(?:www\.)?shopware\.de/license|@link\s+https?://www\.shopware\.de/?\s*$~';
        // Code comments only, not shown to anyone: documentation links of the upstream code
        $allowed = [
            'themes/Backend/ExtJs/backend/base/component/Shopware.Notification.js' => "link: 'https://docs.shopware.com/'",
            'themes/Frontend/Responsive/frontend/_public/src/less/_variables/icons.less' => 'https://developers.shopware.com/styletile/components.html#icon-set',
        ];

        $files = ['_sql/install/latest.sql', '_sql/demo/latest.sql'];
        foreach (['recovery/install/data', 'snippets', 'themes', 'engine/Library/ExtJs/locale', 'engine/Shopware/Plugins/Default'] as $directory) {
            foreach (['ini', 'tpl', 'js', 'php', 'sql', 'less', 'scss', 'json', 'md'] as $extension) {
                foreach ($this->findProjectFilesOptional($directory, $extension) as $file) {
                    $files[] = $file;
                }
            }
        }

        $found = [];
        foreach ($files as $file) {
            foreach (explode("\n", $this->read($file)) as $number => $line) {
                if (!preg_match($pattern, $line) || preg_match($originNote, $line)) {
                    continue;
                }
                if (isset($allowed[$file]) && strpos($line, $allowed[$file]) !== false) {
                    continue;
                }
                $found[] = $file . ':' . ($number + 1);
            }
        }

        static::assertSame([], $found);
        static::assertGreaterThan(1000, \count($files));
    }

    public function testBackendStylesContainNoLogoOfShopwareAsDataUri(): void
    {
        $files = [
            'themes/Backend/ExtJs/backend/_resources/resources/css/ext-all.css',
            'themes/Backend/ExtJs/backend/_resources/resources/css/core-icon-set-new.css',
            'themes/Backend/ExtJs/backend/_resources/resources/themes/stylesheets/shopware-ui/widgets/_viewport.scss',
            'themes/Backend/ExtJs/backend/_resources/resources/themes/stylesheets/shopware-ui/variables/_viewport.scss',
        ];
        // PNG headers of the former data URIs: menu logo 38 x 40, desktop watermark 420 x 420
        foreach ($files as $file) {
            $content = $this->read($file);
            static::assertStringNotContainsString('iVBORw0KGgoAAAANSUhEUgAAACYAAAAo', $content, $file);
            static::assertStringNotContainsString('iVBORw0KGgoAAAANSUhEUgAAAaQAAAGk', $content, $file);
        }
        static::assertStringNotContainsString('.settings--premium-plugins { background: url("data:', $this->read($files[1]));
        static::assertSame(5, substr_count($this->read($files[0]), 'nuevo5-menu-logo.png'));
        static::assertSame(5, substr_count($this->read($files[0]), 'nuevo5-desktop-watermark.png'));
    }

    public function testNoLogosOfThirdPartiesInTemplates(): void
    {
        static::assertStringNotContainsString('data:image', $this->read('themes/Backend/ExtJs/backend/first_run_wizard/template/start.tpl'));

        $bookmarks = $this->read('themes/Frontend/Bare/frontend/blog/bookmarks.tpl');
        static::assertStringNotContainsString('icon--twitter', $bookmarks);
        static::assertStringNotContainsString('icon--facebook', $bookmarks);
        static::assertStringContainsString("{block name='frontend_blog_bookmarks_twitter'}", $bookmarks);
        static::assertStringContainsString("{block name='frontend_blog_bookmarks_facebook'}", $bookmarks);
    }

    public function testIconVariableOfShopwareMarkHasNoCharacter(): void
    {
        static::assertStringContainsString('@sw-icon-shopware: "";', $this->read('themes/Frontend/Responsive/frontend/_public/src/less/_variables/icons.less'));
        static::assertStringContainsString('glyph-name="shopware" d=""', $this->read('themes/Frontend/Responsive/frontend/_public/src/fonts/shopware.svg'));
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

    private function isKeptServiceText(string $file, string $line): bool
    {
        foreach (self::SHOPWARE_SERVICE_TEXT_KEPT[$file] ?? [] as $kept) {
            if (strpos($line, $kept) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> paths relative to the project root, possibly empty
     */
    private function findProjectFilesOptional(string $directory, string $extension): array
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

        return $files;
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
