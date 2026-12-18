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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.controller.Main', {
    extend: 'Enlight.app.Controller',

    refs: [
        { ref: 'fuzzyFormPanel', selector: 'HQGmbHEnterpriseSearch-main-window form[name=HQGmbHEnterpriseSearch-form-panel]' },
        { ref: 'shopCombo', selector: 'HQGmbHEnterpriseSearch-main-window field[name=shop-combo]' },
        { ref: 'synonymGroupGrid', selector: 'HQGmbHEnterpriseSearch-main-synonymGroups' },
        { ref: 'synonymGroupDetail', selector: 'synonymGroup-detail-container' },
        { ref: 'relevanceGrid', selector: 'HQGmbHEnterpriseSearch-main-relevance' },
        { ref: 'detailWindow', selector: 'relevance-detail-window' },
        { ref: 'previewGrid', selector: 'HQGmbHEnterpriseSearch-main-preview' },
        { ref: 'settingsContainer', selector: 'HQGmbHEnterpriseSearch-main-settings' }
    ],

    init: function () {
        var me = this;
        
        me.mainWindow = me.getView('main.Window').create({ }).show();
        
        me.onChangeShop();

        me.control({
            'HQGmbHEnterpriseSearch-main-window': {
                changeShop: me.onChangeShop,
                save: me.onSave
            },
            'HQGmbHEnterpriseSearch-main-synonymGroups': {
                'duplicate-synonymGroup-item': me.onDuplicateSynonymGroup
            }
        });

        Shopware.app.Application.on("relevance-save-successfully", function () {
            if(me.getDetailWindow()){
                me.getDetailWindow().close();
            }
        });
        Shopware.app.Application.addListener({
            'synonymgroups-before-add-item': me.onBeforeAddSynonymGroup,
            scope: me
        });
    },
    onChangeShop: function () {
        var me = this,
            shopStore = me.getShopCombo().store,
            shopId = me.getShopCombo().getValue();

        if (shopStore.isLoading() && !shopId) {
            shopStore.load({
                callback: function (records) {
                    shopId = records[0].get('id');
                    me.setShopId(shopId);
                }
            });
        } else {
            me.setShopId(shopId);
        }
    },
    setShopId: function (shopId) {
        var me = this,
            settingsContainer = me.getSettingsContainer(),
            synonymGroupStore = me.getSynonymGroupGrid().getStore(),
            relevanceStore = me.getRelevanceGrid().getStore(),
            previewStore = me.getPreviewGrid().getStore(),
            settingsStore = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.Settings');

        synonymGroupStore.getProxy().extraParams.shopId = shopId;
        synonymGroupStore.load();

        relevanceStore.load({
            callback: function (record) {  
                if (record !== null && record[0]) {
//                    console.log('record[0]: ', record[0]);
                    me.getFuzzyFormPanel().loadRecord(record[0]);
                } else {
//                    console.log('kein record[0]: ', record);
                    record = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.model.Relevance');
                    record.set('shopId', shopId);
                    record.set('active', true);
                    record.set('field', 'name');
                    record.set('name', 'name');
                    record.set('boost', 5);
                    record.set('queryType', 'match');
//                    console.log('jetzt record', record);

                    me.getFuzzyFormPanel().loadRecord(record);
                }
            }
        });

        previewStore.getProxy().extraParams.shopId = shopId;
        previewStore.load();

        settingsStore.getProxy().extraParams.shopId = shopId;
        settingsContainer.setLoading(true);
        
        settingsStore.load({
            callback: function (record) {  
                if (record !== null && record[0]) {
                    me.getFuzzyFormPanel().loadRecord(record[0]);
                } else {
                    record = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.model.Settings');
                    record.set('shopId', shopId);
                    record.set('phoneticType', 'koelnerphonetik');
                    record.set('searchOperation', 'or');
                    record.set('displaySupplier', true);
                    record.set('displayContent', true);
                    record.set('displayCategories', true);
                    record.set('displayArticleprices', true);
                    record.set('displayFilter', true);
                    record.set('displaySuggest', true);
                    record.set('displayResultSuggest', true);
                    record.set('displayUnit', false);
                    record.set('traceAjaxSearch', true);
                    record.set('suggestTermCount', 5);
                    record.set('suggestWordLength', 4);
                    record.set('fuzzyExpansions', 50);
                    record.set('prefixExpansions', 50);
                    record.set('categoryMaxItems', 5);
                    record.set('manufacturerMaxItems', 5);
                    record.set('contentMaxItems', 5);
                    record.set('blogMaxItems', 5);
                    record.set('emotionMaxItems', 5);
                    record.set('boostTopSeller', 0);
                    record.set('boostNew', 0);
                    me.getFuzzyFormPanel().loadRecord(record);
                }
                settingsContainer.setLoading(false);
            }
        });
    }, onSave: function () {
        var me = this,
            view = me.getFuzzyFormPanel(),
            form = view.getForm(),
            record = form.getRecord();
    
        form.updateRecord(record);
        
        view.setLoading(true);
        record.save({
            callback: function () {
                view.setLoading(false);
                Shopware.Notification.createGrowlMessage('{s name=controller/onSaveTitle}Saved{/s}', '{s name=controller/onSaveText}Configuration was saved.{/s}');
            }
        });
    },
    onDuplicateSynonymGroup: function (grid, view, record) {
        grid.setLoading(true);
        Ext.Ajax.request({
            url: '{url controller="HQGmbHEnterpriseSearchSynonyms" action="cloneSynonymGroup"}',
            method: 'POST',
            params: {
                synonymGroupId: record.get('id')
            },
            success: function (response) {
                var responseText = Ext.decode(response.responseText),
                    synonymGroupStore = grid.getStore(),
                    synonymGroupId;

                if (responseText.success) {
                    synonymGroupId = responseText.synonymGroupId;
                    synonymGroupStore.load({
                        callback: function () {
                            var newRecord = synonymGroupStore.getById(synonymGroupId);

                            grid.fireEvent(grid.eventAlias + '-edit-item', grid, newRecord);
                        }
                    });
                } else {
                    Shopware.Notification.createGrowlMessage('Error!', responseText.message);
                }
                grid.setLoading(false);
            }
        });
    },
    onBeforeAddSynonymGroup: function (controller, listing, record) {
        var me = this,
            shopId = me.getShopCombo().getValue();

        record.set('shopId', shopId);
    }
});

