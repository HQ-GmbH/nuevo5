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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\MailTemplate\MailPreviewSettings;
use Nuevo5\AdminApi\MailTemplate\MailSampleData;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\MailTemplate\MailVariables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SmartyCompilerException;

/**
 * Input, invented data and settings of the mail templates (docs/backend/mail-templates.md).
 */
class MailTemplateTest extends TestCase
{
    public function testInputKeepsTextsAndTrimsShortFields(): void
    {
        $checked = MailTemplateInput::check([
            'name' => ' Own template ', 'subject' => ' Hello ', 'fromMail' => '{config name=mail}', 'content' => "Text \n", 'isHtml' => true,
        ], ['name', 'subject'], true);

        static::assertSame([], $checked['errors']);
        static::assertSame(['name' => 'Own template', 'subject' => 'Hello', 'fromMail' => '{config name=mail}', 'content' => "Text \n", 'isHtml' => true], $checked['values']);
    }

    /**
     * @param array<string, mixed>        $body
     * @param array{0: string, 1: string} $expected
     */
    #[DataProvider('invalidInput')]
    public function testRefusesInvalidInput(array $body, bool $nameAllowed, array $expected): void
    {
        static::assertSame([['field' => $expected[0], 'code' => $expected[1]]], MailTemplateInput::check($body, [], $nameAllowed)['errors']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool, 2: array{0: string, 1: string}}>
     */
    public static function invalidInput(): iterable
    {
        yield 'name of a template of the shop' => [['name' => 'x'], false, ['name', 'readOnly']];
        yield 'empty name' => [['name' => ' '], true, ['name', 'required']];
        yield 'empty subject' => [['subject' => null], true, ['subject', 'required']];
        yield 'long subject' => [['subject' => str_repeat('ä', 256)], true, ['subject', 'length']];
        yield 'line break in the subject' => [['subject' => "a\r\nBcc: b@example.org"], true, ['subject', 'invalid']];
        yield 'line break in the sender' => [['fromName' => "a\nb"], true, ['fromName', 'invalid']];
        yield 'sender' => [['fromMail' => 'no address'], true, ['fromMail', 'invalid']];
        yield 'switch' => [['isHtml' => 1], true, ['isHtml', 'type']];
        yield 'text' => [['content' => ['a']], true, ['content', 'type']];
        yield 'type of the template' => [['mailtype' => 2], true, ['mailtype', 'unknown']];
        yield 'stored data' => [['context' => []], true, ['context', 'unknown']];
    }

    public function testRequiredFields(): void
    {
        static::assertSame(
            [['field' => 'name', 'code' => 'required'], ['field' => 'subject', 'code' => 'required']],
            MailTemplateInput::check([], ['name', 'subject'], true)['errors']
        );
    }

    /**
     * The shop stores the data of the last customer in the template.
     */
    public function testSampleDataHasNothingOfTheStoredMail(): void
    {
        $context = MailSampleData::context('sPLUGINMAIL', [
            'customerName' => 'Petra Geheim',
            'sUser' => ['billing_lastname' => 'Geheim', 'email' => 'petra@secret.test', 'phone' => '0171 999', 'newsletter' => '0', 'age' => 47],
            'positions' => [
                'SW4711' => ['name' => 'Private article', 'price' => '99.95', 'link' => 'https://secret.test/a'],
                'SW4712' => ['name' => 'Other article', 'price' => '9.95', 'link' => 'https://secret.test/b'],
            ],
            'petra@secret.test' => 'as a key',
            'note' => 'Call Petra',
            'date' => '2024-03-05',
            'empty' => '',
            'nothing' => null,
            'yes' => true,
            'tags' => ['Geheim', 'Petra'],
        ]);

        $text = (string) json_encode($context, JSON_UNESCAPED_UNICODE);
        foreach (['Petra', 'petra', 'Geheim', 'secret', '0171', '4711', '4712', '99.95', '2024', '47', 'Private'] as $secret) {
            static::assertStringNotContainsString($secret, $text);
        }
        // The variables of the plugin are still known
        static::assertSame(['customerName', 'sUser', 'positions', 'note', 'date', 'empty', 'nothing', 'yes', 'tags'], array_keys($context));
        static::assertSame(MailSampleData::RECIPIENT, $context['sUser']['email']);
        static::assertSame('Mustermann', $context['sUser']['billing_lastname']);
        static::assertSame('0', $context['sUser']['newsletter']);
        static::assertCount(1, $context['positions']);
        static::assertSame(['name', 'price', 'link'], array_keys($context['positions'][0]));
        static::assertNull($context['nothing']);
        static::assertTrue($context['yes']);
    }

    public function testKnownTemplatesKeepFieldsOfPlugins(): void
    {
        $context = MailSampleData::context('sORDER', [
            'sOrderDetails' => [['articlename' => 'Private', 'pluginField' => 'Private']],
            'billingaddress' => ['lastname' => 'Private', 'pluginField' => 'Private'],
            'sShop' => 'Private',
        ]);

        static::assertCount(2, $context['sOrderDetails']);
        foreach ($context['sOrderDetails'] as $position) {
            static::assertArrayHasKey('pluginField', $position);
        }
        static::assertArrayHasKey('pluginField', $context['billingaddress']);
        static::assertArrayNotHasKey('sShop', $context);
        static::assertStringNotContainsString('Private', (string) json_encode($context));
    }

    /**
     * The reader adds up the sample order, so it has to be right to the cent.
     */
    public function testAmountsOfTheSampleOrderAddUp(): void
    {
        $cents = static fn (mixed $value): int => (int) round((float) str_replace(',', '.', (string) $value) * 100);
        $order = MailSampleData::context('sORDER', []);
        $positions = $net = 0;
        foreach ($order['sOrderDetails'] as $position) {
            static::assertSame($cents($position['amount']), (int) $position['quantity'] * $cents($position['price']));
            static::assertSame($cents($position['amountnet']), $cents((float) $position['netprice'] * (int) $position['quantity']));
            $positions += $cents($position['amount']);
            $net += $cents($position['amountnet']);
        }
        $total = $cents($order['sAmountNumeric']);
        static::assertSame($total, $cents($order['sAmount']));
        static::assertSame($total, $positions + $cents($order['sShippingCosts']));
        static::assertSame($cents($order['sAmountNet']), $cents($order['sAmountNetNumeric']));
        static::assertSame($total, $cents($order['sAmountNet']) + $cents(array_sum($order['sTaxRates'])), 'net and tax');

        $state = MailSampleData::context('sORDERSTATEMAIL1', []);
        static::assertSame($total, $cents($state['sOrder']['invoice_amount']));
        static::assertSame($cents($order['sAmountNet']), $cents($state['sOrder']['invoice_amount_net']));
        static::assertSame($cents($state['sOrder']['invoice_amount_net']), $net + $cents($state['sOrder']['invoice_shipping_net']));
        static::assertSame($total, array_sum(array_map(static fn (array $position): int => $cents($position['invoice']), $state['sOrderDetails'])) + $cents($state['sOrder']['invoice_shipping']));
    }

    public function testStateTemplatesUseTheNameOfTheState(): void
    {
        $context = MailSampleData::context('sORDERSTATEMAIL7', [], 'Fully shipped');

        static::assertSame('Fully shipped', $context['sOrder']['status_description']);
        static::assertSame('Mustermann', $context['sUser']['billing_lastname']);
    }

    public function testVariablesHaveTextToInsert(): void
    {
        $variables = array_column(MailVariables::describe(
            ['sOrder' => ['ordernumber' => '20003'], 'items' => [['name' => 'Article', 'parts' => [['size' => 'L']]]], 'a.b' => 'x'],
            new MailPreviewSettings(static fn (string $name): string => 'value of ' . $name)
        ), null, 'path');

        static::assertSame('{$sOrder.ordernumber}', $variables['sOrder.ordernumber']['insert']);
        static::assertSame('20003', $variables['sOrder.ordernumber']['example']);
        static::assertSame("{foreach \$items as \$item}\n{\$item.name}\n{/foreach}", $variables['items']['insert']);
        static::assertSame('{$item.name}', $variables['items[].name']['insert']);
        static::assertSame("{foreach \$item.parts as \$item2}\n{\$item2.size}\n{/foreach}", $variables['items[].parts']['insert']);
        static::assertSame('{$item2.size}', $variables['items[].parts[].size']['insert']);
        static::assertArrayNotHasKey('a.b', $variables);
        static::assertSame('{config name=shopName}', $variables['shopName']['insert']);
        static::assertSame('{include file="string:{config name=emailheaderhtml}"}', $variables['emailheaderhtml']['insert']);
    }

    public function testSettingsShowOnlyWhatBelongsIntoMails(): void
    {
        $settings = new MailPreviewSettings(static fn (string $name): string => 'value of ' . $name);

        static::assertSame('value of sSHOPNAME', $settings['sSHOPNAME']);
        static::assertSame('value of shopName', $settings->config(['name' => 'shopName']));
        static::assertSame([], $settings->hidden());
        static::assertSame('[mailerPassword]', $settings->config(['name' => 'mailerPassword']));
        static::assertSame('[mailer_Password]', $settings->__get('mailer_Password'));
        static::assertSame('[shopName]', $settings->config(['name' => 'shopName', 'namespace' => 'SomePlugin']));
        static::assertSame(['mailerPassword', 'mailer_Password', 'shopName'], $settings->hidden());
        static::assertSame('[]', json_encode($settings));
    }

    public function testErrorsNameLineAndReasonWithoutTheTemplate(): void
    {
        $syntax = MailTemplateError::fromThrowable('content', new SmartyCompilerException('Syntax error in template "eval:Hello {if}"  on line 3 "Hello {if}" missing if condition', 0, null, 3));
        static::assertSame(['field' => 'content', 'code' => 'syntax', 'line' => 3, 'message' => '"Hello {if}" missing if condition'], $syntax->toArray());

        $blocked = MailTemplateError::fromThrowable('subject', new SmartyCompilerException("Syntax error in template \"eval:x\"  on line 1 \"x\" modifier 'array_map' not allowed by security setting", 0, null, 1));
        static::assertSame('blocked', $blocked->reason);
    }
}
