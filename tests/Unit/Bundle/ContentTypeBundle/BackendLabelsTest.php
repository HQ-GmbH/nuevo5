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
use Shopware\Components\Template\Security;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Labels and column headers of a content type are shown like all other labels of the classic backend.
 */
class BackendLabelsTest extends TestCase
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
     * @return iterable<string, array{string, string, string}> file, function and the line in it
     */
    public static function templates(): iterable
    {
        yield 'list' => ['view/list/content.js', 'createColumn', 'column.header = Ext.String.simpleHtml(column.header);'];
        yield 'detail' => ['view/detail/content.js', 'createModelField', 'field.fieldLabel = Ext.String.simpleHtml(field.fieldLabel);'];
    }

    #[DataProvider('templates')]
    public function testLabelIsCleaned(string $file, string $function, string $expected): void
    {
        $code = $this->render($file);

        static::assertStringContainsString($function . ': function () {', $code);
        static::assertStringContainsString($expected, $code);
    }

    private function render(string $file): string
    {
        $engine = new Enlight_Template_Manager();
        $engine->setCompileDir($this->compileDirectory);
        $engine->setTemplateDir(__DIR__ . '/../../../../themes/Backend/ExtJs');
        $engine->enableSecurity(new Security($engine, ['php_modifiers' => ['json_encode'], 'php_functions' => ['json_encode']]));
        $engine->registerPhpFunctionsAsModifiers(['json_encode']);
        $engine->registerPlugin('function', 'acl_is_allowed', static fn (): bool => true);
        $engine->assign(['controllerName' => 'CustomTest', 'listColumns' => [], 'detailFields' => []]);

        return (string) $engine->fetch('backend/content_type/' . $file);
    }
}
