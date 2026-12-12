/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

/**
 * Shopware First Run Wizard - Demo data tab
 *
 * @category  Shopware
 * @package   Shopware
 * @copyright Copyright (c) shopware AG (http://www.shopware.de)
 */

//{namespace name="backend/first_run_wizard/main"}
//{block name="backend/first_run_wizard/view/main/demo_data"}

Ext.define('Shopware.apps.FirstRunWizard.view.main.DemoData', {
    extend: 'Ext.container.Container',

    /**
     * List of short aliases for class names. Most useful for defining xtypes for widgets.
     * @string
     */
    alias: 'widget.first-run-wizard-demo-data',

    /**
     * Name attribute used to generate event names
     */
    name: 'demo-data',

    overflowY: 'auto',

    snippets: {
        content: {
            title: '{s name="demo_data/content/title"}Demo Data{/s}',
            message: '{s name="demo_data/content/message"}Want to see Shopware in action right away? Install a demo data set. With it, you will be able to explore all the features that will make your Shopware shop an online success. Please note that demo data sets are for testing purposes only, and should not be installed in or modified for a production environment.{/s}',
            noPlugins: '{s name="demo_data/content/noPlugins"}No plugins found{/s}'
        },
        disclaimer: {
            title: '{s name="demo_data/disclaimer/title"}{/s}',
            text: '{s name="demo_data/disclaimer/text"}{/s}'
        },
        nuevo5: {
            commandText: '{s name="demo_data/nuevo5/command_text"}Install the demo data on the command line in the directory of the shop with <code>bin/console nuevo5:demodata:install</code>. <code>bin/console nuevo5:demodata:install --remove</code> removes them again.{/s}'
        }
    },

    /**
     * nuevo5: the demo data plugins came from the store of shopware AG. While it is disabled, the step explains
     * the console command nuevo5:demodata:install instead of listing store plugins.
     */
    storeDisabled: false,

    initComponent: function() {
        var me = this;

        me.storeDisabled = Shopware.app.Application.storeEnabled !== true;

        if (me.storeDisabled) {
            me.items = me.createCommandItems();
            me.callParent(arguments);

            return;
        }

        me.items = [
            {
                xtype: 'container',
                border: false,
                bodyPadding: 20,
                style: 'font-weight: 700; line-height: 20px;',
                html: '<h1>' + me.snippets.content.title + '</h1>'
            },
            {
                xtype: 'container',
                border: false,
                bodyPadding: 20,
                style: 'margin-bottom: 10px;',
                html: '<p>' + me.snippets.content.message + '</p>'
            },
            me.createDisclaimerNotice(),
            me.createStoreListing(),
            me.createNoResultMessage()
        ];

        me.callParent(arguments);
    },

    /**
     * nuevo5: title, message and the console command for the demo data of nuevo5
     *
     * @returns { Array }
     */
    createCommandItems: function() {
        var me = this;

        return [
            {
                xtype: 'container',
                border: false,
                style: 'font-weight: 700; line-height: 20px;',
                html: '<h1>' + me.snippets.content.title + '</h1>'
            },
            {
                xtype: 'container',
                border: false,
                style: 'margin-bottom: 10px;',
                html: '<p>' + me.snippets.content.message + '</p>'
            },
            {
                xtype: 'container',
                border: false,
                cls: 'nuevo5-demo-data-command',
                style: 'background: #eef5fb; border: 1px solid #b9d3ea; border-radius: 3px; padding: 12px 16px; line-height: 20px;',
                width: 632,
                html: '<p>' + me.snippets.nuevo5.commandText + '</p>'
            }
        ];
    },

    createDisclaimerNotice: function() {
        var me = this;

        me.disclaimerTitle = Ext.create('Ext.container.Container', {
            html: me.snippets.disclaimer.title,
            margin: '10 0 5 0',
            plain: true
        });

        me.disclaimerContainer = Ext.create('Ext.container.Container', {
            layout: 'fit',
            margin: '0 0 15 0',
            width: 632,
            items: [
                me.disclaimerTitle,
                {
                    xtype: 'panel',
                    autoScroll: true,
                    bodyPadding: 10,
                    height: 125,
                    html: me.snippets.disclaimer.text,
                    readOnly: true
                }
            ]
        });

        return me.disclaimerContainer;
    },

    createStoreListing: function() {
        var me = this;

        me.communityStore = Ext.create('Shopware.apps.FirstRunWizard.store.DemoPlugin');
        me.storeListing = Ext.create('Shopware.apps.PluginManager.view.components.Listing', {
            store: me.communityStore,
            scrollContainer: me,
            width: 632
        });

        me.communityStore.on('load', function(store, records) {
            if (Ext.isEmpty(records)) {
                me.content.setVisible(false);
                me.noResultMessage.setVisible(true);
            }
            me.storeListing.setLoading(false);
        });

        me.content = Ext.create('Ext.container.Container', {
            items: [
                me.storeListing
            ]
        });

        return me.content;
    },

    createNoResultMessage: function() {
        var me = this;

        me.noResultMessage = Ext.create('Ext.Component', {
            style: 'margin-top: 30px; font-size: 20px; text-align: center;',
            html: '<h2>' + me.snippets.content.noPlugins + '</h2>',
            hidden: true
        });

        return me.noResultMessage;
    },

    refreshData: function() {
        var me = this;

        if (me.storeDisabled) {
            return;
        }

        me.content.setVisible(true);
        me.noResultMessage.setVisible(false);
        me.storeListing.setLoading(true);
        me.storeListing.resetListing();
        me.communityStore.load();
    }
});

//{/block}
