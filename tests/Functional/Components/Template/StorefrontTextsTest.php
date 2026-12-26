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

namespace Shopware\Tests\Functional\Components\Template;

use Doctrine\DBAL\Connection;
use Enlight_Template_Manager;
use FilesystemIterator;
use Nuevo5\Components\Template\StorefrontTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RegexIterator;
use Shopware\Components\Template\Security;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;
use SmartyCompilerException;

/**
 * Texts within a page follow the rules for mail templates; a page never fails because of them
 * (docs/backend/mail-templates.md).
 */
class StorefrontTextsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Enlight_Template_Manager $engine;

    protected function setUp(): void
    {
        $this->engine = clone $this->getContainer()->get('template');
        $this->engine->assign('name', 'Erika');
    }

    /**
     * @return iterable<string, array{0: string, 1: string}> text and what the page shows
     */
    public static function texts(): iterable
    {
        yield 'plain' => ['Text', 'Text'];
        yield 'variable' => ['Hallo {$name|upper}', 'Hallo ERIKA'];
        yield 'condition' => ['{if $name}ja{else}nein{/if}', 'ja'];
        yield 'command left out' => ['vor {constant("PHP_VERSION")} nach {$name}', 'vor  nach Erika'];
        yield 'condition left out' => ['vor {if constant("PHP_VERSION")}ja{else}nein{/if} nach', 'vor nein nach'];
        yield 'loop left out' => ['vor {foreach constant("PHP_VERSION") as $a}ja{/foreach} nach', 'vor  nach'];
        yield 'command as text' => ['{literal}{constant("PHP_VERSION")}{/literal}', '{constant("PHP_VERSION")}'];
        yield 'comment' => ['a{* {constant("PHP_VERSION")} *}b', 'ab'];
        yield 'encoded' => ['base64:' . base64_encode('{constant("PHP_VERSION")}{$name}'), 'Erika'];
    }

    #[DataProvider('texts')]
    public function testPageAppearsWithoutCommandsThatAreNotAllowed(string $text, string $expected): void
    {
        static::assertSame($expected, StorefrontTexts::fetch($this->engine, $text));
        static::assertSame($expected, $this->page('{include file="string:$text"}', ['text' => $text]));
        static::assertSame($expected, $this->page('{include file="snippet:string:$text"}', ['text' => $text]));
        if (!str_starts_with($text, 'base64:')) {
            static::assertSame($expected, $this->page('{eval var=$text}', ['text' => $text]));
        }
    }

    public function testTemplateFilesAreNotConcerned(): void
    {
        $directory = sys_get_temp_dir() . '/n5-storefront-texts-' . getmypid();
        mkdir($directory);
        try {
            file_put_contents($directory . '/n5_part.tpl', '{constant("PHP_VERSION")} {$value}');
            $this->engine->addTemplateDir($directory);
            static::assertSame(PHP_VERSION . ' 1', $this->page('{include file="n5_part.tpl" value=1}'));
            // Included by a text
            static::assertSame('a ' . PHP_VERSION . ' 2', $this->page('{include file="string:$text"}', ['text' => 'a {include file="n5_part.tpl" value=2}']));
        } finally {
            unlink($directory . '/n5_part.tpl');
            rmdir($directory);
        }
        static::assertSame(PHP_VERSION, $this->page('{constant("PHP_VERSION")}'));
    }

    public function testMistakesAreReportedAsBefore(): void
    {
        $this->expectException(SmartyCompilerException::class);
        $this->page('{include file="string:$text"}', ['text' => 'a {if']);
    }

    public function testVariablesStayInTheText(): void
    {
        static::assertSame('1 0', $this->page('{$a=0}{include file="string:$text"} {$a}', ['text' => '{$a=1}{$a}']));
        static::assertSame('7', $this->page('{include file="string:$text" b=7}', ['text' => '{$b}']));
    }

    public function testSettingsOfTheShop(): void
    {
        $config = $this->getContainer()->get(Shopware_Components_Config::class);
        $shopName = $config->get('shopName');
        static::assertNotEmpty($shopName);
        $data = ['sConfig' => $config, 'text' => '{config name="shopName"}{$sConfig->shopName}{$sConfig.shopName}'];
        static::assertSame($shopName . $shopName . $shopName, $this->page('{include file="string:$text"}', $data));
    }

    public function testExceptionsOfTheShop(): void
    {
        $text = '{action module=widgets controller=index action=refreshStatistic}';
        $rules = fn (): bool => StorefrontTexts::firstBlocked(StorefrontTexts::engine($this->engine), $text) !== null;
        $policy = $this->engine->security_policy;
        static::assertInstanceOf(Security::class, $policy);
        static::assertTrue($rules());
        $policy->storefront_tags = ['action'];
        static::assertFalse($rules());

        static::assertSame('', $this->page('{include file="string:$text"}', ['text' => '{constant("PHP_VERSION")}']));
        $policy->storefront_rules = false;
        static::assertSame(PHP_VERSION, $this->page('{include file="string:$text"}', ['text' => '{constant("PHP_VERSION")}']));
    }

    public function testSnippetsFollowTheRules(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $shop = $this->getContainer()->get('shop');
        foreach (['n5One' => 'a {constant("PHP_VERSION")} {$name}', 'n5Two' => 'b {$name|upper}', 'n5Three' => '{if $name}c{/if} {0}'] as $name => $value) {
            $connection->insert('s_core_snippets', [
                'namespace' => 'frontend/n5_texts', 'name' => $name, 'value' => $value, 'shopID' => $shop->getId(),
                'localeID' => $shop->getLocale()->getId(), 'created' => '2026-01-01', 'updated' => '2026-01-01', 'dirty' => 1,
            ]);
        }
        $page = fn (string $name): string => $this->page('snippet:string:{s name="' . $name . '" namespace="frontend/n5_texts"}default{/s}', resource: '');
        static::assertSame('a  Erika', $page('n5One'));
        static::assertSame('b ERIKA', $page('n5Two'));
        // Default text in the template file
        static::assertSame(PHP_VERSION, $this->page('snippet:string:{s name="n5None" namespace="frontend/n5_texts"}{constant("PHP_VERSION")}{/s}', resource: ''));
    }

    /**
     * @param list<string> $snippets
     */
    #[DataProvider('snippetsInTemplates')]
    public function testSnippetsStayTextWithinATemplate(array $snippets, string $template, string $expected): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $shop = $this->getContainer()->get('shop');
        // The shop keeps the texts of a namespace that it has read
        $namespace = 'frontend/n5_parts_' . substr(sha1(implode('|', $snippets)), 0, 8);
        foreach ($snippets as $number => $value) {
            $connection->insert('s_core_snippets', [
                'namespace' => $namespace, 'name' => 'n5' . $number, 'value' => $value, 'shopID' => $shop->getId(),
                'localeID' => $shop->getLocale()->getId(), 'created' => '2026-01-01', 'updated' => '2026-01-01', 'dirty' => 1,
            ]);
            $template = str_replace('#' . $number, '{s name="n5' . $number . '" namespace="' . $namespace . '"}{/s}', $template);
        }
        static::assertSame($expected, $this->page('snippet:string:' . $template, resource: ''));
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: string, 2: string}>
     */
    public static function snippetsInTemplates(): iterable
    {
        yield 'text' => [['Preis {$name} 5 $'], '{$a="#0"}{$a}', 'Preis Erika 5 $'];
        yield 'variable without brackets' => [['Hallo $name'], '{$a="#0"}{$a}', 'Hallo Erika'];
        yield 'command in quotation marks' => [['a `$name|cat:constant("PHP_VERSION")`'], '{$a="#0"}{$a}', 'a name|cat:constant(PHP_VERSION)'];
        yield 'the same outside of a tag' => [['a `$name`'], '#0', 'a `$name`'];
        yield 'open tag' => [['{$a=\'', '\'}'], '#0 b #1', '$a=\' b \'}'];
        yield 'apostrophes' => [["it's {\$name}, it's"], '#0', "it's Erika, it's"];
    }

    /**
     * Between single quotation marks, the page would show the variable's text with its commands unread.
     */
    public function testThemesRunTheirTexts(): void
    {
        $files = new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../../../themes/Frontend', FilesystemIterator::SKIP_DOTS)), '/\.tpl$/');
        $found = [];
        foreach ($files as $file) {
            if (preg_match('~file=\'(?:string|eval):[^\']*\{?\$~', (string) file_get_contents((string) $file)) === 1) {
                $found[] = basename((string) $file);
            }
        }
        static::assertSame([], $found);
    }

    public function testTextsOfTheInstallationKeepWorking(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $engine = StorefrontTexts::engine($this->engine);
        $blocked = [];
        foreach ($connection->fetchAllAssociative("SELECT namespace, name, value FROM s_core_snippets WHERE value LIKE '%{%'") as $row) {
            if (StorefrontTexts::firstBlocked($engine, (string) $row['value'], true) !== null) {
                $blocked[] = $row['namespace'] . ' ' . $row['name'];
            }
        }
        $value = $connection->fetchOne("SELECT value FROM s_core_config_elements WHERE name = 'mainFeatures'");
        $texts = [(string) unserialize((string) $value, ['allowed_classes' => false])];
        foreach (['notice FROM s_core_countries', 'additionaldescription FROM s_core_paymentmeans', 'value FROM s_emotion_element_value'] as $source) {
            array_push($texts, ...$connection->fetchFirstColumn('SELECT ' . $source));
        }
        foreach (array_unique(array_filter($texts)) as $text) {
            if (StorefrontTexts::firstBlocked($engine, (string) $text) !== null) {
                $blocked[] = $text;
            }
        }
        static::assertSame([], $blocked);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $source, array $data = [], string $resource = 'string:'): string
    {
        $template = $this->engine->createTemplate($resource . $source, null, null, $this->engine, false);
        $template->assign($data);

        return $template->fetch();
    }
}
