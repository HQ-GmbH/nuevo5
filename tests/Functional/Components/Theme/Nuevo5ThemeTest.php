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

namespace Shopware\Tests\Functional\Components\Theme;

use Doctrine\DBAL\Connection;
use Enlight_Template_Manager;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Compiler;
use Shopware\Components\Theme\Inheritance;
use Shopware\Components\Theme\Installer;
use Shopware\Components\Theme\PathResolver;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Themes\Nuevo5\Theme;
use Smarty_Internal_Template;

/**
 * Theme "nuevo5": registration and inheritance, configuration (fields, defaults, conversion header off), LESS
 * compilation and the conversion header template.
 */
class Nuevo5ThemeTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const THEME_DIR = __DIR__ . '/../../../../themes/Frontend/';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->getContainer()->get(Installer::class)->synchronize();
    }

    public function testThemeIsRegisteredBetweenResponsiveAndNewThemes(): void
    {
        $template = $this->getTemplate();

        static::assertSame('Nuevo5', $template->getTemplate());
        $parent = $template->getParent();
        static::assertInstanceOf(Template::class, $parent);
        static::assertSame('Responsive', $parent->getTemplate());
        static::assertInstanceOf(Template::class, $parent->getParent());
        static::assertSame('Bare', $parent->getParent()->getTemplate());

        $hierarchy = $this->getContainer()->get(Inheritance::class)->buildInheritances($template);
        static::assertSame(
            ['Nuevo5', 'Responsive', 'Bare'],
            array_map(static function (Template $item): string {
                return $item->getTemplate();
            }, $hierarchy['full'])
        );
    }

    public function testThemeClassExtendsResponsive(): void
    {
        require_once self::THEME_DIR . 'Nuevo5/Theme.php';
        $theme = new Theme();

        static::assertSame('Responsive', $theme->getExtend());
        static::assertTrue($theme->useInheritanceConfig());
        static::assertSame('Nuevo5', $theme->getTemplate());
    }

    public function testConfigurationHasConversionHeaderFieldsSwitchedOffByDefault(): void
    {
        $defaults = $this->getDefaults($this->getTemplate());

        static::assertArrayHasKey('n5UspActive', $defaults);
        static::assertFalse($defaults['n5UspActive']);
        for ($index = 1; $index <= Theme::USP_COUNT; ++$index) {
            static::assertSame('', $defaults['n5Usp' . $index . 'Text'], 'Text ' . $index);
            static::assertSame('', $defaults['n5Usp' . $index . 'Link'], 'Link ' . $index);
            static::assertSame('icon--check', $defaults['n5Usp' . $index . 'Icon'], 'Icon ' . $index);
        }
        static::assertArrayNotHasKey('n5Usp4Text', $defaults);
    }

    public function testConfigurationInheritsResponsiveFieldsWithNuevo5Defaults(): void
    {
        $defaults = $this->getDefaults($this->getTemplate());

        foreach (Theme::COLOR_DEFAULTS + Theme::FONT_DEFAULTS as $name => $value) {
            static::assertArrayHasKey($name, $defaults, $name);
            static::assertSame($value, $defaults[$name], $name);
        }
        // Fields of Responsive and Bare that keep their defaults
        static::assertTrue($defaults['offcanvasCart']);
        static::assertSame('frontend/_public/src/img/logos/logo--tablet.png', $defaults['desktopLogo']);

        // The theme Responsive keeps its own defaults (accessible colours since R5, 2026-12-19; Shopware: #D9400B)
        $responsive = $this->getDefaults($this->getTemplate('Responsive'));
        static::assertSame('#B93709', $responsive['brand-primary']);
        static::assertSame(14, $responsive['font-size-base']);
        static::assertArrayNotHasKey('n5UspActive', $responsive);
    }

    public function testConversionHeaderFieldsAreNotPassedToLess(): void
    {
        $lessCompatible = $this->connection->fetchFirstColumn(
            'SELECT e.name FROM s_core_templates_config_elements e
             INNER JOIN s_core_templates t ON t.id = e.template_id
             WHERE t.template = :template AND e.name LIKE :prefix AND e.less_compatible = 1',
            ['template' => 'Nuevo5', 'prefix' => 'n5Usp%']
        );

        static::assertSame([], $lessCompatible);
    }

    public function testBackendLabelsAndFrontendTextBlocksAreRegistered(): void
    {
        $iniFiles = [
            'themes/nuevo5/backend/config' => 'backend/config.ini',
            'themes/nuevo5/frontend/index/nuevo5_usp' => 'frontend/index/nuevo5_usp.ini',
        ];
        foreach ($iniFiles as $namespace => $file) {
            $ini = parse_ini_file(self::THEME_DIR . 'Nuevo5/_private/snippets/' . $file, true, INI_SCANNER_RAW);
            static::assertIsArray($ini);
            static::assertSame(array_keys($ini['de_DE']), array_keys($ini['en_GB']), $file);

            // Snippets of a theme are written to the database when the theme is registered for the first time
            $values = $this->connection->fetchAllKeyValue(
                'SELECT s.`name`, s.`value` FROM s_core_snippets s INNER JOIN s_core_locales l ON l.id = s.localeID
                 WHERE s.`namespace` = ? AND l.locale = ?',
                [$namespace, 'de_DE']
            );
            $expected = $ini['de_DE'];
            ksort($expected);
            ksort($values);
            static::assertSame($expected, $values, $namespace);
        }
    }

    public function testLessCompiles(): void
    {
        $shop = $this->getContainer()->get(ModelManager::class)->getRepository(Shop::class)->getActiveDefault();
        $compiler = $this->getContainer()->get(Compiler::class);
        $pathResolver = $this->getContainer()->get(PathResolver::class);
        $timestamp = 'n5test' . random_int(100000, 999999);
        $file = $pathResolver->getCssFilePath($shop, $timestamp);

        try {
            $compiler->compileLess($timestamp, $this->getTemplate(), $shop);
            static::assertFileExists($file);
            $css = (string) file_get_contents($file);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }

        static::assertStringContainsString('.n5-usp-bar', $css);
        static::assertStringContainsString("font-family:'Space Grotesk'", $css);
        static::assertStringContainsString('SpaceGrotesk-wght.woff2', $css);
        static::assertStringContainsString('#0B6E69', $css);
        static::assertStringContainsString(':focus-visible', $css);
        static::assertStringNotContainsString('fonts.googleapis', $css);
        static::assertMatchesRegularExpression('/@font-face\{[^}]*font-weight:300 700/', $css);
    }

    public function testConversionHeaderIsPrependedToTheTopBarOnly(): void
    {
        $topBar = (string) file_get_contents(self::THEME_DIR . 'Nuevo5/frontend/index/topbar-navigation.tpl');

        static::assertStringContainsString('{extends file="parent:frontend/index/topbar-navigation.tpl"}', $topBar);
        static::assertStringContainsString("{block name='frontend_index_top_bar_main' prepend}", $topBar);
        static::assertSame(1, preg_match_all('/\{block name=/', $topBar));

        // Checkout, register, error and minimal pages hide the top bar by overriding this block of index.tpl. With
        // Smarty 3.1 and 4 an append/prepend of the same block in a theme between Bare and these pages shows it again.
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::THEME_DIR . 'Nuevo5', FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'tpl') {
                continue;
            }
            static::assertStringNotContainsString('frontend_index_top_bar_container', (string) file_get_contents($file->getPathname()), $file->getPathname());
        }
        static::assertFileDoesNotExist(self::THEME_DIR . 'Nuevo5/frontend/index/index.tpl');
    }

    public function testConversionHeaderIsHiddenByDefault(): void
    {
        $html = $this->renderUspBar($this->getDefaults($this->getTemplate()));

        static::assertStringNotContainsString('n5-usp-bar', $html);
    }

    public function testConversionHeaderShowsListWithFilledBenefitsOnly(): void
    {
        $config = $this->getDefaults($this->getTemplate());
        $config['n5UspActive'] = true;
        $config['n5Usp1Text'] = 'Versand in 1–3 Werktagen';
        $config['n5Usp1Icon'] = 'icon--truck';
        $config['n5Usp1Link'] = '/versand';
        $config['n5Usp3Text'] = 'Persönliche <Beratung>';
        $config['n5Usp3Link'] = 'javascript:alert(1)';

        $html = $this->renderUspBar($config);

        static::assertMatchesRegularExpression('/<ul class="n5-usp-bar--list" aria-label="[^"]+">/', $html);
        static::assertSame(2, substr_count($html, '<li class="n5-usp-bar--entry">'));
        static::assertStringContainsString('<a class="n5-usp-bar--link" href="/versand">', $html);
        static::assertStringContainsString('<i class="icon--truck" aria-hidden="true"></i>', $html);
        static::assertStringContainsString('Persönliche &lt;Beratung&gt;', $html);
        static::assertStringNotContainsString('javascript:', $html);
    }

    public function testConversionHeaderWithoutTextsShowsNothing(): void
    {
        $config = $this->getDefaults($this->getTemplate());
        $config['n5UspActive'] = true;

        static::assertStringNotContainsString('n5-usp-bar', $this->renderUspBar($config));
    }

    /**
     * @param array<string, mixed> $theme
     */
    private function renderUspBar(array $theme): string
    {
        $template = $this->getContainer()->get('template');
        static::assertInstanceOf(Enlight_Template_Manager::class, $template);
        $directories = $template->getTemplateDir();
        $template->setTemplateDir([
            self::THEME_DIR . 'Nuevo5/',
            self::THEME_DIR . 'Responsive/',
            self::THEME_DIR . 'Bare/',
        ]);

        try {
            $tpl = $template->createTemplate('frontend/index/nuevo5-usp-bar.tpl', null, null, $template);
            static::assertInstanceOf(Smarty_Internal_Template::class, $tpl);
            $tpl->assign('theme', $theme);

            return $tpl->fetch();
        } finally {
            $template->setTemplateDir($directories);
        }
    }

    private function getTemplate(string $name = 'Nuevo5'): Template
    {
        $models = $this->getContainer()->get(ModelManager::class);
        $models->clear();
        $template = $models->getRepository(Template::class)->findOneBy(['template' => $name]);
        static::assertInstanceOf(Template::class, $template, $name);

        return $template;
    }

    /**
     * @return array<string, mixed> element name => default value
     */
    private function getDefaults(Template $template): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT name, default_value FROM s_core_templates_config_elements WHERE template_id = ?',
            [$template->getId()]
        );

        $values = [];
        foreach ($rows as $name => $value) {
            $values[(string) $name] = unserialize((string) $value, ['allowed_classes' => false]);
        }

        return $values;
    }
}
