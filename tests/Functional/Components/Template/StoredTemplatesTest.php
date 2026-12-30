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
use Nuevo5\Components\Config\SecretSettingNames;
use Nuevo5\Components\Form\FormErrorText;
use Nuevo5\Components\Mail\MailTemplateEngine;
use Nuevo5\Components\Template\StoredTemplates;
use Nuevo5\Components\Template\StorefrontTexts;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Document;
use Shopware_Components_StringCompiler;
use SmartyException;
use Symfony\Component\Form\FormError;

/**
 * Texts of documents, product exports and SEO addresses follow the rules for mail templates (docs/backend/mail-templates.md).
 */
class StoredTemplatesTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Enlight_Template_Manager $engine;

    protected function setUp(): void
    {
        $this->engine = clone $this->getContainer()->get('template');
    }

    protected function tearDown(): void
    {
        $this->getContainer()->reset(SecretSettingNames::class);
    }

    public function testUsesVariablesAndPluginsOfTheEngine(): void
    {
        $this->engine->assign('name', 'Erika');
        static::assertSame('ERIKA', StoredTemplates::fetch($this->engine, '{$name|upper}'));
        // Also what is added later
        $this->engine->registerPlugin('modifier', 'n5_late', static fn (string $value): string => strrev($value));
        $this->engine->assign('name', 'Anna');
        static::assertSame('annA x', StoredTemplates::fetch($this->engine, '{$name|n5_late} {$more}', ['more' => 'x']));
        static::assertSame('Beate', StoredTemplates::fetch($this->engine, '{$name}', ['name' => 'Beate']));
        static::assertSame('Anna', $this->engine->fetch('string:{$name}'));
    }

    public function testFollowsTheRulesForMails(): void
    {
        $this->expectException(SmartyException::class);
        StoredTemplates::fetch($this->engine, '{constant("PHP_VERSION")}');
    }

    public function testTemplatesComeFromNoStream(): void
    {
        $this->engine->assign('name', 'Erika');
        $mail = MailTemplateEngine::create($this->engine);
        $renderers = [
            'mail' => static fn (string $text): string => (string) $mail->fetch('string:' . $text),
            'stored text' => fn (string $text): string => StoredTemplates::fetch($this->engine, $text),
            'text on a page' => fn (string $text): string => StorefrontTexts::fetch($this->engine, $text),
        ];
        foreach ($renderers as $place => $render) {
            static::assertSame('Hallo Erika', $render('Hallo {include file="string:{$name}"}'), $place);
            $message = '';
            try {
                $render('{include file="stream:name"}');
            } catch (SmartyException $exception) {
                $message = $exception->getMessage();
            }
            static::assertStringContainsString('Template resource type "stream" is not allowed', $message, $place);
        }
    }

    public function testTheShopItselfKeepsItsRules(): void
    {
        StoredTemplates::fetch($this->engine, 'text');
        static::assertSame(PHP_VERSION, $this->engine->fetch('string:{constant("PHP_VERSION")}'));
    }

    public function testTextsOfTheInstallationKeepWorking(): void
    {
        foreach (['category', 'link', 'image', 'articleImages', 'shippingcost', 'property', 'format'] as $modifier) {
            // Of the product export
            $this->engine->registerPlugin('modifier', $modifier, static fn (mixed $value): string => '');
        }
        $connection = $this->getContainer()->get(Connection::class);
        $texts = $connection->fetchFirstColumn('SELECT CONCAT_WS("\n", header, body, footer) FROM s_export');
        foreach ($connection->fetchAllNumeric('SELECT value, style FROM s_core_documents_box') as $box) {
            array_push($texts, ...$box);
        }
        $seo = $connection->fetchFirstColumn('SELECT value FROM s_core_config_elements WHERE name LIKE "%RouterTemplate%" OR name IN ("sROUTERARTICLETEMPLATE", "sROUTERCATEGORYTEMPLATE", "seostaticurls")');
        foreach ($seo as $value) {
            $texts[] = (string) unserialize((string) $value, ['allowed_classes' => false]);
        }
        static::assertGreaterThan(20, \count($texts));
        foreach ($texts as $text) {
            StoredTemplates::createTemplate($this->engine, (string) $text)->compileTemplateSource();
        }
    }

    public function testSecretSettingsAreEmpty(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_config_elements', [
            'form_id' => (int) $connection->fetchOne('SELECT MIN(id) FROM s_core_config_forms WHERE plugin_id IS NULL'),
            'name' => 'n5TestPassword', 'value' => serialize('n5-value'), 'label' => 'n5', 'type' => 'password', 'required' => 0, 'position' => 0, 'scope' => 0,
        ]);
        $this->getContainer()->reset(SecretSettingNames::class);
        $config = $this->getContainer()->get('config');
        $config->offsetSet('n5TestPassword', 'n5-value');
        $context = ['sConfig' => $config];
        $texts = ['{config name="n5TestPassword"}', '{$sConfig.n5TestPassword}', '{$sConfig->get("n5TestPassword")}', '{$sConfig->n5TestPassword}'];
        foreach ($texts as $text) {
            static::assertSame('[]', StoredTemplates::fetch($this->engine, '[' . $text . ']', $context), $text);
            static::assertSame('[]', (new Shopware_Components_StringCompiler($this->engine))->compileString('[' . $text . ']', $context), $text);
        }
        $shopName = $config->get('shopName');
        static::assertNotEmpty($shopName);
        static::assertSame($shopName . $shopName, (new Shopware_Components_StringCompiler($this->engine))->compileString('{config name="shopName"}{$sConfig.sSHOPNAME}', $context));
    }

    public function testValuesOfFormErrorsAreText(): void
    {
        $error = new FormError('The value "{x} < y" is not valid. {"a"|upper}', 'The value {{ value }} is not valid. {"a"|upper}', ['{{ value }}' => '"{x} < y"']);
        static::assertSame('The value "{x} < y" is not valid. A', FormErrorText::render($error, $this->engine, false));
        static::assertSame('The value &quot;{x} &lt; y&quot; is not valid. A', FormErrorText::render($error, $this->engine));
        static::assertSame('A', FormErrorText::render(new FormError('{"a"|upper}'), $this->engine));
    }

    public function testDocumentShowsTextsOfTheOrder(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->update('s_order', ['customercomment' => 'Bitte <i>klingeln</i> & warten'], ['id' => 57]);
        $connection->update('s_order_billingaddress', ['company' => 'Muster & Söhne <GmbH>'], ['orderID' => 57]);
        $document = Shopware_Components_Document::initDocument(57, 1, ['_renderer' => 'html', '_preview' => true, 'docComment' => 'Mit <b>Dank</b>']);
        $html = $document->renderHtml();

        static::assertStringContainsString('Bitte &lt;i&gt;klingeln&lt;/i&gt; &amp; warten', $html);
        static::assertStringContainsString('Muster &amp; Söhne &lt;GmbH&gt;', $html);
        // Text of the shop, may contain markup
        static::assertStringContainsString('Mit <b>Dank</b>', $html);
    }
}
