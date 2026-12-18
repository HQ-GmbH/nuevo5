/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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
//{namespace name=backend/plugins/hq_enterprise_search/main}
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.main.Window', {
    extend: 'Enlight.app.Window',

    alias: 'widget.HQGmbHEnterpriseSearch-main-window',

    minWidth: 800,
    minHeight: 300,

    layout: 'border',

    overflowY: 'auto',

    initComponent: function () {
        var me = this,
            topToolbar = me.getTopToolbar(),
            bottomToolbar = me.getBottomToolbar(),
            tabPanel;

        me.title = '{s name=window/title}Intelligent Search{/s}';

        tabPanel = Ext.create('Ext.tab.Panel', {
            items: [
                {
                    title: '{s name=window/tab/settings}Default settings{/s}',
                    xtype: 'HQGmbHEnterpriseSearch-main-settings'
                },
                {                    
                    title: '{s name=window/tab/synonyms}Synonym groups / promotions{/s}',
                    xtype: 'HQGmbHEnterpriseSearch-main-synonymGroups'
                },
                {
                    title: '{s name=window/tab/relevance}Relevance / fields{/s}',
                    xtype: 'HQGmbHEnterpriseSearch-main-relevance'
                },
                {
                    title: '{s name=window/tab/preview}Preview{/s}',
                    xtype: 'HQGmbHEnterpriseSearch-main-preview'
                }
            ]
        });

        me.formPanel = Ext.create('Ext.form.Panel', {
            minHeight: 462,

            layout: 'fit',
            region: 'center',

            name: 'HQGmbHEnterpriseSearch-form-panel',
            items: [tabPanel],
            border: false
        });

        me.dockedItems = [topToolbar];
        me.dockedItems.push(bottomToolbar);
        me.items = [me.formPanel];

        me.callParent(arguments);
    },

    /**
     * Creates the grid toolbar with the shop picker
     *
     * @return [Ext.toolbar.Toolbar] grid toolbar
     */
    getTopToolbar: function () {
        var me = this,
            shopStore = Ext.create('Shopware.apps.Base.store.Shop'),
            shopCombo,
            toolbar;

        shopStore.filters.clear();
        shopStore.load({
            callback: function (records) {
                shopCombo.setValue(records[0].get('id'));
            }
        });

        shopCombo = Ext.create('Ext.form.field.ComboBox', {
            fieldLabel: '{s name=window/chooseShop}Choose shop{/s}',
            store: shopStore,
            labelWidth: 80,
            name: 'shop-combo',
            margin: '3px 6px 3px 0',
            queryMode: 'local',
            valueField: 'id',
            editable: false,
            displayField: 'name',
            listeners: {
                'select': function () {
                    if (this.store.getAt('0')) {
                        me.fireEvent('changeShop');
                    }
                }
            }
        });

        toolbar = Ext.create('Ext.toolbar.Toolbar', {
            dock: 'top',
            ui: 'shopware-ui',
            items: [
                '->',
                shopCombo
            ]
        });

        return toolbar;
    },

    /**
     * Creates buttons shown in form panel
     *
     * @return array
     */
    getBottomToolbar: function () {
        var me = this,
            toolbar;

        toolbar = Ext.create('Ext.toolbar.Toolbar', {
            ui: 'shopware-ui',
            dock: 'bottom',
            cls: 'shopware-toolbar',
            items: [
                '->',
                {
                    text: '{s name=window/save}Save{/s}',
                    action: 'save',
                    cls: 'primary',
                    formBind: true,
                    handler: function () {
                        me.fireEvent('save');
                    }
                }
            ]
        });

        return toolbar;
    }

    
});
