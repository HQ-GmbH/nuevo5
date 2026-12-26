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

namespace Shopware\Tests\Unit\Components\Template;

use Enlight_Components_Snippet_Manager;
use Enlight_Components_Snippet_Namespace;
use Enlight_Components_Snippet_Resource;
use Enlight_Template_Default;
use Enlight_Template_Manager;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Smarty;
use Smarty_Internal_Runtime_Inheritance;
use SmartyException;

/**
 * Behaviour of Smarty 3.1 that nuevo5 keeps with Smarty 4 (see Enlight_Template_Manager,
 * Enlight_Template_Default, \Nuevo5\Components\Template\Inheritance, \Nuevo5\Components\Template\CodeFrame and
 * Enlight_Components_Snippet_Resource).
 */
#[AllowMockObjectsWithoutExpectations]
class Smarty4CompatibilityTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-smarty4-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/compile', 0777, true);
        mkdir($this->directory . '/a', 0777, true);
        mkdir($this->directory . '/b', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
    }

    public function testSmarty4IsUsed(): void
    {
        static::assertStringStartsWith('4.', Smarty::SMARTY_VERSION);
    }

    public function testExtendsBlockReplacesAppendsAndPrepends(): void
    {
        $this->writeTemplate('a', 'page.tpl', '{block name=title}T{/block}|{block name=body}B{/block}|{block name=foot}F{/block}');
        $template = $this->createTemplate($this->createManager(), 'page.tpl');

        $template->extendsBlock('title', 'X');
        $template->extendsBlock('body', '+', Enlight_Template_Default::BLOCK_APPEND);
        $template->extendsBlock('foot', '-', Enlight_Template_Default::BLOCK_PREPEND);

        static::assertSame('X|B+|-F', $template->fetch());
    }

    public function testExtendsTemplateIgnoresExtendsTagOfTheChild(): void
    {
        $this->writeTemplate('a', 'page.tpl', '{block name=title}T{/block}');
        $this->writeTemplate('a', 'other.tpl', 'OTHER');
        $this->writeTemplate('a', 'child.tpl', '{extends file="other.tpl"}{block name=title}C{$smarty.block.parent}{/block}');

        $template = $this->createTemplate($this->createManager(), 'page.tpl');
        $template->extendsTemplate('child.tpl');

        static::assertSame('CT', $template->fetch());
    }

    public function testBlocksReplaceBlocksOfIncludedTemplatesThatExtendOthers(): void
    {
        $this->writeTemplate('a', 'index.tpl', '{block name=header}{include file="header.tpl"}{/block}');
        $this->writeTemplate('a', 'base-header.tpl', '[{block name=meta}base{/block}|{block name=title}base{/block}]');
        $this->writeTemplate('a', 'header.tpl', '{extends file="base-header.tpl"}{block name=title}header{/block}');
        $this->writeTemplate('a', 'plugin.tpl', '{block name=meta}plugin{/block}');

        $template = $this->createTemplate($this->createManager(), 'index.tpl');
        $template->extendsTemplate('plugin.tpl');

        static::assertSame('[plugin|header]', $template->fetch());
    }

    public function testBlockInFunctionInsideBlock(): void
    {
        $this->writeTemplate(
            'a',
            'tree.tpl',
            '{block name=outer}{function name=tree level=0}{foreach $items as $item}{block name=item}<{$item}>{/block}{/foreach}{/function}{call name=tree items=[1,2]}{/block}'
        );
        $this->writeTemplate('a', 'override.tpl', '{block name=item}({$item}){/block}');

        $manager = $this->createManager();
        static::assertSame('<1><2>', $manager->fetch('tree.tpl'));

        $template = $this->createTemplate($manager, 'tree.tpl');
        $template->extendsTemplate('override.tpl');
        static::assertSame('(1)(2)', $template->fetch());
    }

    /**
     * Blocks that no template replaces take a shorter way (\Nuevo5\Components\Template\Inheritance::instanceBlock).
     * Every template is rendered with that way and with the one of Smarty.
     */
    #[DataProvider('provideBlocks')]
    public function testBlocksAreRenderedAsInSmarty(string $page, string $child, string $expected, ?string $expectedAlone = null): void
    {
        $this->writeTemplate('a', 'part.tpl', '{block name=part}<{block name=inner}{$smarty.template}{/block}>{/block}');
        $this->writeTemplate('a', 'page.tpl', $page);
        $this->writeTemplate('a', 'child.tpl', $child);
        $manager = $this->createManager();

        if ($expectedAlone !== null) {
            static::assertSame($expectedAlone, $manager->fetch('page.tpl'));
        }

        $template = $this->createTemplate($manager, 'page.tpl');
        $template->extendsTemplate('child.tpl');
        static::assertSame($expected, $template->fetch());

        $template = $this->createTemplate($manager, 'page.tpl');
        $template->extendsTemplate('child.tpl');
        $template->_loadInheritance();
        $template->inheritance = new Smarty_Internal_Runtime_Inheritance();
        static::assertSame($expected, $template->fetch());
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3?: string}>
     */
    public static function provideBlocks(): iterable
    {
        yield 'nested, outer block replaced' => [
            '{block name=o}1{block name=i}2{/block}3{/block}', '{block name=o}x{/block}', 'x', '123',
        ];
        yield 'nested, inner block replaced' => [
            '{block name=o}1{block name=i}2{/block}3{/block}', '{block name=i}x{$smarty.block.parent}x{/block}', '1x2x3',
        ];
        yield 'new block within a replaced block' => [
            '{block name=o}1{/block}', '{block name=o}{$smarty.block.parent}[{block name=new}n{/block}]{/block}', '1[n]',
        ];
        yield 'append and prepend to nested blocks' => [
            '{block name=o}1{block name=i}2{/block}{block name=j}3{/block}{/block}',
            '{block name=i append}+{/block}{block name=j prepend}-{/block}',
            '12+-3',
        ];
        yield 'hidden block without child' => ['a{block name=h hide}h{$smarty.block.child}{/block}b', '{block name=x}{/block}', 'ab', 'ab'];
        yield 'hidden block with child' => ['a{block name=h hide}h{$smarty.block.child}{/block}b', '{block name=h}c{/block}', 'ahcb'];
        yield 'place for the child' => ['{block name=c}1{$smarty.block.child}2{/block}', '{block name=c}x{/block}', '1x2', '12'];
        yield 'block in an included file' => [
            '{block name=o}{include file="part.tpl"}|{$smarty.template}{/block}', '{block name=x}{/block}', '<part.tpl>|page.tpl', '<part.tpl>|page.tpl',
        ];
        yield 'replaced block in an included file' => [
            '{block name=o}{include file="part.tpl"}|{$smarty.template}{/block}',
            '{block name=inner}{$smarty.template}+{$smarty.block.parent}{/block}',
            '<child.tpl+part.tpl>|page.tpl',
        ];
        yield 'name of a block from a variable' => [
            '{foreach [1,2] as $n}{block name="b$n"}{$n}{/block}{/foreach}', '{block name=b2}x{/block}', '1x', '12',
        ];
        yield 'block with assign' => ['{block name=v assign=w}1{/block}{$w}{$w}', '{block name=x}{/block}', '11', '11'];
    }

    public function testChangedTemplateIsCompiledAgain(): void
    {
        $this->writeTemplate('a', 'part.tpl', '{block name=part}1{/block}');
        $this->writeTemplate('a', 'page.tpl', '{block name=o}{include file="part.tpl"}{/block}');
        static::assertSame('1', $this->createManager()->fetch('page.tpl'));

        $this->writeTemplate('a', 'part.tpl', '{block name=part}2{/block}');
        touch($this->directory . '/a/part.tpl', time() + 10);
        clearstatcache();
        static::assertSame('2', $this->createManager()->fetch('page.tpl'));
    }

    public function testDirectoryAddedLaterReplacesBlocks(): void
    {
        $this->writeTemplate('a', 'page.tpl', '{block name=o}{include file="part.tpl"}{/block}');
        $this->writeTemplate('a', 'part.tpl', '{block name=part}theme{/block}');
        $this->writeTemplate('c', 'part.tpl', '{extends file="parent:part.tpl"}{block name=part}plugin+{$smarty.block.parent}{/block}');
        $manager = $this->createManager();
        static::assertSame('theme', $manager->fetch('page.tpl'));

        $manager->setTemplateDir([$this->directory . '/c', $this->directory . '/a']);
        static::assertSame('plugin+theme', $manager->fetch('page.tpl'));
    }

    public function testLineBreaksAsInSmarty31(): void
    {
        $manager = $this->createManager();
        $manager->registerPlugin(Smarty::PLUGIN_BLOCK, 'wrap', static function ($params, $content) {
            return $content;
        });

        $source = "a{* comment *}\nb|{wrap}c{/wrap}\nd|{include file=\"string:e\"}\nf";
        static::assertSame("a\nb|c\nd|e\nf", $manager->fetch('string:' . $source));

        $this->writeTemplate('a', 'first-line.tpl', "\n\nx{block name=b}{/block}");
        static::assertSame("\nx", $manager->fetch('first-line.tpl'));
    }

    public function testParentResourceLoadsTemplateOfTheNextDirectory(): void
    {
        $this->writeTemplate('a', 'page.tpl', '{extends file="parent:page.tpl"}{block name=b}A{$smarty.block.parent}{/block}');
        $this->writeTemplate('b', 'page.tpl', '{block name=b}B{/block}');

        static::assertSame('AB', $this->createManager()->fetch('page.tpl'));
    }

    public function testParentResourceWithUnknownPathThrowsException(): void
    {
        $this->writeTemplate('a', 'page.tpl', '{extends file="parent:missing.tpl"}');

        $this->expectException(SmartyException::class);
        $this->expectExceptionMessage('Unknown path');

        $this->createManager()->fetch('page.tpl');
    }

    public function testPhpFunctionsCanBeRegisteredAsModifiersAndReplaced(): void
    {
        $manager = $this->createManager();
        $manager->registerPhpFunctionsAsModifiers(['strtoupper', 'trim', 'truncate', 'not_a_function_name']);

        static::assertSame('ABC', $manager->fetch('string:{"abc"|strtoupper}'));
        // A plugin of the same name replaces the PHP function, as with Smarty 3.1.
        $manager->registerPlugin(Smarty::PLUGIN_MODIFIER, 'trim', static function ($value) {
            return '[' . $value . ']';
        });
        static::assertSame('[x]', $manager->fetch('string:{"x"|trim}'));
        // Plugin files are not replaced by PHP functions.
        static::assertSame('ab', $manager->fetch('string:{"abc"|truncate:2:""}'));
    }

    public function testModifierPluginKeepsPriorityOverPhpFunctionOfTheSameName(): void
    {
        mkdir($this->directory . '/plugins-before');
        mkdir($this->directory . '/plugins-after');
        file_put_contents(
            $this->directory . '/plugins-before/modifier.lcfirst.php',
            '<?php function smarty_modifier_lcfirst($value) { return "before:" . $value; }'
        );
        file_put_contents(
            $this->directory . '/plugins-after/modifier.ucwords.php',
            '<?php function smarty_modifier_ucwords($value) { return "after:" . $value; }'
        );

        $manager = $this->createManager();
        $manager->addPluginsDir($this->directory . '/plugins-before');
        $manager->registerPhpFunctionsAsModifiers(['lcfirst', 'ucwords']);
        // A plugin directory added later still replaces the PHP function, as with Smarty 3.1.
        $manager->addPluginsDir($this->directory . '/plugins-after');

        static::assertSame('before:X|after:x', $manager->fetch('string:{"X"|lcfirst}|{"x"|ucwords}'));
    }

    public function testFunctionCallsInExpressionsCallThePhpFunction(): void
    {
        $manager = $this->createManager();
        $manager->registerPhpFunctionsAsModifiers(['date', 'str_pad']);

        // "date" has a modifier plugin (Enlight); in an expression the PHP function is called.
        $result = @$manager->fetch('string:{date("Y", 0)}|{str_pad("1", 3, "0", 0)}');

        static::assertSame(date('Y', 0) . '|001', $result);
    }

    public function testScriptNameIsNotAssigned(): void
    {
        $this->createManager();

        static::assertArrayNotHasKey('SCRIPT_NAME', Smarty::$global_tpl_vars);
    }

    public function testSnippetResourceReplacesSnippetsInAllTemplates(): void
    {
        $this->writeTemplate('a', 'frontend/page.tpl', '{block name=b}{s name="Hello"}Hallo{/s}{/block}');
        $this->writeTemplate('a', 'frontend/child.tpl', '{block name=b append} {s name="World" namespace="other"}Welt{/s}{/block}');

        $manager = $this->createManager();

        $template = $this->createTemplate($manager, 'frontend/page.tpl');
        $template->extendsTemplate('frontend/child.tpl');

        static::assertSame('frontend/page:Hello other:World', $template->fetch());
    }

    /**
     * Template manager as set up by the template bridge (with the snippet resource as default
     * resource); snippets return "<namespace>:<name>".
     */
    private function createManager(): Enlight_Template_Manager
    {
        $manager = new Enlight_Template_Manager();
        $manager->setCompileDir($this->directory . '/compile');
        $manager->setTemplateDir([$this->directory . '/a', $this->directory . '/b']);

        $snippets = static::createStub(Enlight_Components_Snippet_Manager::class);
        $snippets->method('getNamespace')->willReturnCallback(function ($namespace) {
            $snippetNamespace = $this->createMock(Enlight_Components_Snippet_Namespace::class);
            $snippetNamespace->method('get')->willReturnCallback(static function ($name) use ($namespace) {
                return $namespace . ':' . $name;
            });

            return $snippetNamespace;
        });

        $resource = new Enlight_Components_Snippet_Resource($snippets);
        $manager->registerResource('snippet', $resource);
        $manager->setDefaultResourceType('snippet');
        $resource->registerOn($manager);

        return $manager;
    }

    private function createTemplate(Enlight_Template_Manager $manager, string $name): Enlight_Template_Default
    {
        $template = $manager->createTemplate($name);
        static::assertInstanceOf(Enlight_Template_Default::class, $template);

        return $template;
    }

    private function writeTemplate(string $directory, string $name, string $content): void
    {
        $file = $this->directory . '/' . $directory . '/' . $name;
        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0777, true);
        }
        file_put_contents($file, $content);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        ) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }
}
