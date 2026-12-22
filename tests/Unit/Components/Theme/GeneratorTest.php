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

namespace Shopware\Tests\Unit\Components\Theme;

use Enlight_Event_EventManager;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Theme\Generator;
use Shopware\Components\Theme\PathResolver;
use Shopware\Models\Shop\Template;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Texts of a new theme are taken over as they are and never become code.
 */
class GeneratorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5generator' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testTextsAreTakenOver(): void
    {
        $key = 'N5Unit' . bin2hex(random_bytes(4));
        $texts = [
            'name' => "Kaiser's \"Theme\" \\ \$DESCRIPTION\$",
            'description' => "a\nSHOPWARE_SHOPWARE_EODEOD;\nthrow new \\Exception('code');",
            'author' => '$LICENSE$',
            'license' => '',
        ];
        $parent = static::createStub(Template::class);
        $parent->method('getTemplate')->willReturn('Responsive');

        $this->generator()->generateTheme(['template' => $key] + $texts, $parent);

        $class = $this->load($key);
        static::assertSame('Responsive', $class->getExtend());
        static::assertSame($texts['name'], $class->getName());
        static::assertSame("a\n;\nthrow new \\Exception('code');", $class->getDescription());
        static::assertSame('$LICENSE$', $class->getAuthor());
        static::assertSame('', $class->getLicense());
        static::assertFileExists($this->directory . '/' . $key . '/preview.png');
        static::assertDirectoryExists($this->directory . '/' . $key . '/frontend/_public/src/less');
    }

    public function testWithoutParent(): void
    {
        $key = 'N5Unit' . bin2hex(random_bytes(4));

        $this->generator()->generateTheme(['template' => $key, 'name' => 'Test', 'description' => '', 'author' => '', 'license' => '']);

        static::assertNull($this->load($key)->getExtend());
    }

    private function load(string $key): \Shopware\Components\Theme
    {
        require_once $this->directory . '/' . $key . '/Theme.php';
        $class = 'Shopware\\Themes\\' . $key . '\\Theme';
        $theme = new $class();
        static::assertInstanceOf(\Shopware\Components\Theme::class, $theme);

        return $theme;
    }

    private function generator(): Generator
    {
        $paths = static::createStub(PathResolver::class);
        $paths->method('getFrontendThemeDirectory')->willReturn($this->directory);
        $events = static::createStub(Enlight_Event_EventManager::class);
        $events->method('filter')->willReturnArgument(1);

        return new Generator($paths, new Filesystem(), $events);
    }
}
