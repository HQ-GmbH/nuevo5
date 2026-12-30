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

namespace Shopware\Tests\Unit\Bundle\ContentTypeBundle;

use Enlight_Template_Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Components\Template\Security;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The templates of the classic backend contain the fields of a content type as a JavaScript expression.
 */
class BackendTemplatesTest extends TestCase
{
    private string $compileDirectory;

    protected function setUp(): void
    {
        $this->compileDirectory = sys_get_temp_dir() . '/nuevo5-content-type-' . bin2hex(random_bytes(6));
        mkdir($this->compileDirectory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->compileDirectory);
    }

    /**
     * @return iterable<string, array{string, string, string}> file, variable and property in the JavaScript
     */
    public static function templates(): iterable
    {
        yield 'model' => ['model/content.js', 'modelFields', 'fields'];
        yield 'list' => ['view/list/content.js', 'listColumns', 'columns'];
        yield 'detail' => ['view/detail/content.js', 'detailFields', 'fieldSets'];
    }

    #[DataProvider('templates')]
    public function testFieldsKeepTheirCharacters(string $file, string $variable, string $property): void
    {
        $fields = [
            'plain' => ['label' => 'Titel', 'required' => true, 'width' => 5, 'none' => null],
            'quotes' => ['label' => 'Rock\'n\'Roll "live"'],
            'backslash' => ['label' => 'C:\new\\', 'pattern' => '^\d+$'],
            'brackets' => ['label' => 'a < b & c > d </script>'],
            'umlauts' => ['label' => 'Größe – Übersicht €'],
            'lines' => ['label' => "eins\nzwei\u{2028}drei"],
            'braces' => ['label' => '{$name}'],
        ];

        foreach ([$fields, array_values($fields), []] as $value) {
            $code = $this->render($file, [$variable => $value]);

            static::assertStringNotContainsString('JSON.parse', $code);
            // JSON is a JavaScript expression as it is; it has to be alone in its line
            static::assertSame(1, preg_match('/^\s*' . $property . ': ([\[{].*[\]}]),?$/m', $code, $match), $code);
            static::assertStringNotContainsString('<', $match[1]);
            static::assertMatchesRegularExpression('/^[\x20-\x7e]+$/', $match[1]);
            static::assertSame($value, json_decode($match[1], true, 512, JSON_THROW_ON_ERROR));
        }
    }

    public function testTitleOfTheWindowsKeepsItsCharacters(): void
    {
        $type = (new Type())->setName('Rock\'n\'Roll "live" \\ Größe')->setInternalName('test');
        foreach (['view/list/window.js', 'view/detail/window.js'] as $file) {
            $code = $this->render($file, ['type' => $type]);

            static::assertStringContainsString('title: \'Rock\\\'n\\\'Roll \\"live\\" \\\\ Größe\',', $code);
        }
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function render(string $file, array $variables): string
    {
        $engine = new Enlight_Template_Manager();
        $engine->setCompileDir($this->compileDirectory);
        $engine->setTemplateDir(\dirname(__DIR__, 4) . '/themes/Backend/ExtJs');
        $engine->enableSecurity(new Security($engine, ['php_modifiers' => ['json_encode'], 'php_functions' => ['json_encode']]));
        $engine->registerPhpFunctionsAsModifiers(['json_encode']);
        $engine->registerPlugin('function', 'acl_is_allowed', static fn (): bool => true);
        $engine->registerPlugin('modifier', 'snippet', static fn (string $text): string => $text);
        $engine->assign(['controllerName' => 'CustomTest'] + $variables);

        return (string) $engine->fetch('backend/content_type/' . $file);
    }
}
