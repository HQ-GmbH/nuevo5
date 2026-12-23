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

namespace Shopware\Tests\Functional\Components\Mail;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use Enlight_Template_Manager;
use Monolog\Handler\TestHandler;
use Nuevo5\AdminApi\MailTemplate\MailSampleData;
use Nuevo5\Components\Mail\BlockedMailCommandException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Logger;
use Shopware\Components\Template\Security;
use Shopware\Models\Mail\Mail;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware_Components_StringCompiler;
use Shopware_Components_TemplateMail;
use Throwable;

/**
 * Commands in mail templates (docs/backend/mail-templates.md, "Erlaubte Befehle").
 */
class MailTemplateRulesTest extends TestCase
{
    use ContainerTrait;

    private Enlight_Template_Manager $engine;

    private string $directory;

    protected function setUp(): void
    {
        $this->engine = clone $this->getContainer()->get('template');
        $this->directory = sys_get_temp_dir() . '/n5-mail-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testTextsOfTheInstallationStayTheSame(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $shop = ['sShop' => 'Beispielshop', 'sShopURL' => 'https://shop.example.org', 'sConfig' => $this->getContainer()->get('config')];
        $texts = [];
        foreach ($connection->fetchAllAssociative('SELECT * FROM s_core_config_mails ORDER BY id') as $mail) {
            foreach (['subject', 'frommail', 'fromname', 'content', 'contentHTML'] as $field) {
                $texts[$mail['name'] . ' ' . $field] = [(string) $mail[$field], $shop + MailSampleData::context((string) $mail['name'], [], 'Offen', 'Rechnung')];
            }
        }
        foreach ($connection->fetchAllAssociative('SELECT * FROM s_core_documents_box ORDER BY id') as $box) {
            foreach (['value', 'style'] as $field) {
                $texts[sprintf('document %s %s %s', $box['documentID'], $box['name'], $field)] = [(string) $box[$field], $shop + MailSampleData::context('sORDER', [], null, null)];
            }
        }
        static::assertGreaterThan(100, \count($texts));

        $before = new class($this->engine) extends Shopware_Components_StringCompiler {
            /**
             * As it was without own rules
             *
             * @param string               $value
             * @param array<string, mixed> $context
             */
            public function compileSmartyString($value, $context)
            {
                $template = $this->getView()->createTemplate('string:' . $value);
                $template->assign($context);

                return $template->fetch();
            }
        };
        $after = new Shopware_Components_StringCompiler($this->engine);
        $filled = 0;
        foreach ($texts as $name => [$text, $context]) {
            $expected = $before->compileString($text, $context);
            static::assertSame($expected, $after->compileString($text, $context), $name);
            $filled += trim((string) $expected) !== '' ? 1 : 0;
        }
        static::assertGreaterThan(80, $filled);
    }

    public function testTextsMayUseWhatPluginsRegister(): void
    {
        file_put_contents($this->directory . '/n5_part.tpl', 'part {$name}');
        $compiler = new Shopware_Components_StringCompiler($this->engine);
        // After the compiler is made, as in events of the mail
        $this->engine->registerPlugin('function', 'n5_function', static fn (array $params): string => 'f' . $params['value']);
        $this->engine->registerPlugin('modifier', 'n5_modifier', static fn (string $value): string => strrev($value));
        $this->engine->registerPlugin('block', 'n5_block', static fn (array $params, ?string $content): string => $content === null ? '' : '[' . $content . ']');
        $this->engine->registerClass('N5Dates', DateTimeImmutable::class);
        $this->engine->addTemplateDir($this->directory);

        $texts = [
            '{$name|upper} {$name|truncate:3:""} {$missing|default:"-"}' => 'ERIKA Eri -',
            '{$price|number_format:2:",":"."} {"a,b"|replace:",":";"}' => '1.234,50 a;b',
            '{strtoupper($name)} {count($list)} {$list|count} {in_array(2, $list)}' => 'ERIKA 2 2 1',
            '{foreach $list as $entry}{$entry}{if !$entry@last}, {/if}{/foreach}' => '1, 2',
            '{block name="n5"}{$name}{/block}' => 'Erika',
            '{include file="n5_part.tpl"}' => 'part Erika',
            '{include file="string:{$name}!"}' => 'Erika!',
            '{n5_function value=1} {$name|n5_modifier} {n5_block}x{/n5_block}' => 'f1 akirE [x]',
            '{N5Dates::ATOM} {DateTime::ATOM}' => DATE_ATOM . ' ' . DATE_ATOM,
            '{"<a>"|htmlspecialchars:ENT_QUOTES} {json_encode($list, JSON_FORCE_OBJECT)}' => '&lt;a&gt; {"0":1,"1":2}',
            'Hallo {name}' => 'Hallo Erika',
        ];
        foreach ($texts as $text => $expected) {
            static::assertSame($expected, $compiler->compileString($text, ['name' => 'Erika', 'price' => 1234.5, 'list' => [1, 2]]), $text);
        }
    }

    #[DataProvider('blockedTexts')]
    public function testBlockedCommandStopsTheMailAndIsNamed(string $text, string $command): void
    {
        try {
            // What the shop has compiled before must not be used
            $this->engine->fetch('string:' . "Line\n" . $text);
        } catch (Throwable) {
        }
        $logger = $this->getContainer()->get('corelogger');
        static::assertInstanceOf(Logger::class, $logger);
        $handler = new TestHandler();
        $logger->pushHandler($handler);
        $level = ob_get_level();
        try {
            $this->templateMail()->loadValues(new Enlight_Components_Mail(), $this->mail("Line\n" . $text));
            static::fail('The mail was made');
        } catch (BlockedMailCommandException $exception) {
            static::assertSame([$command, 2, 'n5Mail', 'content'], [$exception->command, $exception->templateLine, $exception->template, $exception->field]);
            static::assertStringContainsString('"' . $command . '" is not allowed in mail templates', $exception->getMessage());
            static::assertTrue($handler->hasErrorThatContains('The mail "n5Mail" cannot be created'));
        } finally {
            $logger->popHandler();
        }
        static::assertSame($level, ob_get_level());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function blockedTexts(): iterable
    {
        yield 'function' => ['{array_map("strrev", ["a"])|count}', 'array_map'];
        yield 'modifier' => ['{["b"]|array_filter:"strrev"|count}', 'array_filter'];
        yield 'constant by name' => ['{constant("PHP_VERSION")}', 'constant'];
        yield 'constant' => ['{PHP_VERSION}', 'PHP_VERSION'];
        yield 'static class' => ['{DateTimeImmutable::ATOM}', 'DateTimeImmutable'];
        yield 'static class by variable' => ['{$a::ATOM}', 'dynamic static class'];
        yield 'tag' => ['{fetch file="n5"}', 'fetch'];
    }

    public function testBlockedCommandInAnIncludedFileNamesTheFile(): void
    {
        file_put_contents($this->directory . '/n5_blocked.tpl', "x\ny\n{print_r(1, true)}");
        $this->engine->addTemplateDir($this->directory);
        try {
            (new Shopware_Components_StringCompiler($this->engine))->compileString('{include file="n5_blocked.tpl"}', ['a' => 1]);
            static::fail('The mail was made');
        } catch (BlockedMailCommandException $exception) {
            static::assertSame(['print_r', 3, 'n5_blocked.tpl'], [$exception->command, $exception->templateLine, $exception->templateFile]);
        }
    }

    public function testSeveralTextsShareIncludedFiles(): void
    {
        file_put_contents($this->directory . '/n5_part.tpl', 'part {$name}');
        file_put_contents($this->directory . '/n5_base.tpl', '{block name="n5_text"}base{/block}');
        file_put_contents($this->directory . '/n5_child.tpl', '{extends file="n5_base.tpl"}{block name="n5_text" append} {include file="n5_part.tpl"}{/block}');
        $this->engine->addTemplateDir($this->directory);
        $compiler = new Shopware_Components_StringCompiler($this->engine);

        foreach (['1', '2', '3'] as $text) {
            static::assertSame(
                $text . ':base part Erika;base part Erika;',
                $compiler->compileString($text . ':{foreach [1, 2] as $entry}{include file="n5_child.tpl"};{/foreach}', ['name' => 'Erika'])
            );
        }
    }

    public function testManyTextsDoNotFillTheMemory(): void
    {
        $compiler = new Shopware_Components_StringCompiler($this->engine);
        $compiler->compileString('{$name|upper}', ['name' => 'Erika']);
        gc_collect_cycles();
        gc_disable();
        try {
            $before = memory_get_usage();
            for ($i = 0; $i < 200; ++$i) {
                $compiler->compileString('{$name|upper}', ['name' => 'Erika']);
            }
            static::assertLessThan(4 * 1024 * 1024, memory_get_usage() - $before);
        } finally {
            gc_enable();
        }
    }

    public function testShopCanAllowMore(): void
    {
        $policy = $this->engine->security_policy;
        static::assertInstanceOf(Security::class, $policy);
        $policy->mail_functions = ['array_filter'];
        $policy->mail_static_classes = [DateTimeImmutable::class];
        $policy->mail_constants = ['PHP_VERSION'];
        $compiler = new Shopware_Components_StringCompiler($this->engine);

        static::assertSame('1 1', $compiler->compileString('{array_filter([0, 1])|count} {[0, 1]|array_filter|count}', ['a' => 1]));
        static::assertSame(PHP_VERSION . ' ' . DATE_ATOM, $compiler->compileString('{PHP_VERSION} {DateTimeImmutable::ATOM}', ['a' => 1]));
        $this->expectException(BlockedMailCommandException::class);
        $compiler->compileString('{array_map("strrev", ["a"])|count}', ['a' => 1]);
    }

    public function testRulesApplyWithoutAPolicyOfTheShop(): void
    {
        $this->engine->disableSecurity();
        $compiler = new Shopware_Components_StringCompiler($this->engine);

        static::assertSame('ERIKA', $compiler->compileString('{strtoupper($name)}', ['name' => 'Erika']));
        static::assertNull($this->engine->security_policy);
        $this->expectException(BlockedMailCommandException::class);
        $compiler->compileString('{array_map("strrev", ["a"])|count}', ['a' => 1]);
    }

    private function templateMail(): Shopware_Components_TemplateMail
    {
        $templateMail = new Shopware_Components_TemplateMail();
        $templateMail->setStringCompiler(new Shopware_Components_StringCompiler($this->engine));

        return $templateMail;
    }

    private function mail(string $content): Mail
    {
        $mail = new Mail();
        $mail->setName('n5Mail');
        $mail->setSubject('Subject');
        $mail->setFromMail('info@example.org');
        $mail->setFromName('Shop');
        $mail->setContent($content);
        $mail->setIsHtml(false);

        return $mail;
    }
}
