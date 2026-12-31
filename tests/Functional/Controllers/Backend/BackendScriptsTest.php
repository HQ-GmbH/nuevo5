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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Smarty;

/**
 * Scripts of the classic backend are templates; markup in them stays as it is.
 */
class BackendScriptsTest extends Enlight_Components_Test_Controller_TestCase
{
    #[DataProvider('scripts')]
    public function testScriptIsRendered(string $module, string $file, string $expected): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        // Added by the sign-in, which is off here
        $template = Shopware()->Template();
        $isMissing = !isset($template->registered_plugins[Smarty::PLUGIN_FUNCTION]['acl_is_allowed']);
        if ($isMissing) {
            $template->registerPlugin(Smarty::PLUGIN_FUNCTION, 'acl_is_allowed', static fn (): string => '1');
        }
        try {
            $this->dispatch('backend/' . $module . '/load/?f=' . $file);
        } finally {
            if ($isMissing) {
                $template->unregisterPlugin(Smarty::PLUGIN_FUNCTION, 'acl_is_allowed');
            }
        }
        $body = $this->Response()->getBody();

        static::assertIsString($body);
        static::assertStringContainsString($expected, $body);
        static::assertStringNotContainsString('{literal}', $body);
        static::assertStringNotContainsString('{/literal}', $body);
        static::assertStringNotContainsString('{s name=', $body);
    }

    public function testBaseComponentsShowPlainText(): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        $this->dispatch('backend/base?file=bootstrap&loggedIn=1');
        $body = $this->Response()->getBody();

        static::assertIsString($body);
        foreach ([
            'simpleHtml: function(value)',
            'Ext.override(Ext.tree.Column, {',
            'Ext.override(Ext.form.FieldSet, {',
            '{metaDescription:plainText}',
            "Ext.String.simpleHtml(attribute.get('label'))",
            'text: Ext.String.simpleHtml(text),',
            'text: Ext.String.simpleHtml(me.helpText),',
            'me.tinymce.setContent(me.cleanEditorHtml(html));',
            'if (/^on/.test(name) || ',
            // Uploads show the reason named by the server
            'Ext.String.htmlEncode(response.message)',
        ] as $expected) {
            static::assertStringContainsString($expected, $body);
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function scripts(): iterable
    {
        yield 'supplier' => ['supplier', 'view/main/detail', '{[this.plainText(values.description)]}'];
        yield 'suppliers' => ['supplier', 'view/main/list', 'target="_blank" rel="noopener">{1}</a>'];
        yield 'review' => ['vote', 'view/detail/vote', 'htmlEncode: true'];
        yield 'reviews' => ['vote', 'view/list/extensions/info', '{comment:htmlEncode}'];
        yield 'premium' => ['premium', 'view/premium/list', "renderer: 'htmlEncode'"];
        yield 'shopping world' => ['emotion', 'view/detail/elements/html', 'Ext.String.htmlEncode(text)'];
        yield 'customer address' => ['customer', 'view/detail/window', '{lastname:htmlEncode}'];
        yield 'customer addresses' => ['customer', 'view/address/list', "Ext.String.htmlEncode(record.get('company'))"];
        yield 'customers' => ['customer', 'view/main/customer_list', "renderer: 'htmlEncode'"];
        yield 'customer stream' => ['customer', 'view/customer_stream/preview', "Ext.String.htmlEncode(names.join(' '))"];
        yield 'order' => ['order', 'view/detail/overview', '{lastName:htmlEncode}'];
        yield 'orders' => ['order', 'view/list/list', "me.encodeTip(record.get('comment'))"];
        yield 'canceled orders' => ['CanceledOrder', 'view/tabs/order/orders', "Ext.String.htmlEncode(customer.get('lastname')"];
        yield 'blog comment' => ['blog', 'view/blog/detail/comments/info_panel', '{content:htmlEncode}'];
        yield 'blog comments' => ['blog', 'view/blog/detail/comments/grid', "renderer: 'htmlEncode'"];
        yield 'notification' => ['notification', 'view/notification/customer', "renderer: 'htmlEncode'"];
        yield 'newsletter recipients' => ['NewsletterManager', 'view/tabs/recipients', "Ext.String.htmlEncode(record.get('email'))"];
        yield 'shopping world import' => ['emotion', 'controller/detail', 'Ext.String.htmlEncode(result.message)'];
        yield 'customer' => ['customer', 'controller/detail', "form.action = '"];
        yield 'product feed' => ['ProductFeed', 'controller/feed', 'createRandomHash'];
        yield 'user' => ['UserManager', 'view/user/create', 'randomString'];
        yield 'review list' => ['vote', 'view/list/vote', 'Ext.String.htmlEncode('];
        yield 'supplier title' => ['supplier', 'view/main/edit', 'Ext.String.htmlEncode('];
        yield 'mail log' => ['MailLog', 'view/list/mail_log', 'Ext.String.htmlEncode('];
        yield 'order history' => ['order', 'view/detail/order_history', 'Ext.String.htmlEncode('];
        yield 'serial numbers' => ['article', 'view/esd/serials', 'Ext.String.htmlEncode('];
        yield 'assigned customer streams' => ['customer', 'view/customer_stream/preview', 'Ext.String.htmlEncode(item.name)'];
        yield 'customer streams' => ['customer', 'view/customer_stream/listing', 'Ext.String.htmlEncode('];
        yield 'categories' => ['category', 'view/category/tree', 'return Ext.String.htmlEncode(value);'];
        yield 'ESD' => ['article', 'controller/esd', 'Ext.String.htmlEncode(rawData.message)'];
        yield 'snippets' => ['snippet', 'controller/main', 'record.phantom = false;'];
        yield 'product properties' => ['article', 'view/detail/properties', 'Ext.String.htmlEncode(value.value)'];
        yield 'users' => ['UserManager', 'view/user/list', '{name:htmlEncode}'];
        yield 'order filter' => ['order', 'view/list/filter', '{description:htmlEncode}'];
        yield 'risk management' => ['RiskManagement', 'view/risk_management/panel', '{description:htmlEncode}'];
        yield 'shopping worlds' => ['emotion', 'view/list/grid', "Ext.String.htmlEncode(values.children[0].get('emotionGroup'))"];
        yield 'theme' => ['theme', 'view/list/theme', "/shop-themes', '_blank')"];
        yield 'partner' => ['partner', 'controller/partner', 'Ext.String.htmlEncode(mappingData[0])'];
        yield 'media replacement' => ['MediaManager', 'view/replace/upload', 'Ext.String.htmlEncode('];
        yield 'ESD upload' => ['article', 'view/esd/detail', 'Ext.String.htmlEncode('];
        yield 'album' => ['MediaManager', 'view/album/setting', '{value:htmlEncode}'];
    }
}
