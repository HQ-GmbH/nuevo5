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

use PHPUnit\Framework\TestCase;

/**
 * Neutral branding: no logos of shopware AG, no offer of commercial Shopware editions,
 * no document logo loaded from servers of shopware AG.
 */
class NeutralBrandingTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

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

    private function read(string $path): string
    {
        $content = file_get_contents(self::ROOT . $path);
        static::assertIsString($content, $path);

        return $content;
    }
}
