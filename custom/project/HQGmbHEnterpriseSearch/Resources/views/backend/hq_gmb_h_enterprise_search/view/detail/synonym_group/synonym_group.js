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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.detail.synonymGroup.SynonymGroup', {
    extend: 'Shopware.model.Container',
    alias: 'widget.synonymGroup-detail-container',
    padding: '10 20 10 10',

    configure: function () {
        var emotionStore = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.Emotions'),
                productStreamStore = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.ProductStreams'),
                emotionModel = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.model.Emotions'),
                productStreamModel = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.model.ProductStreams');

        emotionModel.set('id', -1);
        emotionModel.set('name', '{s name=synonymGroupDetail/noShoppingWorld}Don´t use a shopping world{/s}');
        productStreamModel.set('id', -1);
        productStreamModel.set('name', '{s name=synonymGroupDetail/noProductStream}Don´t use a product stream{/s}');

        emotionStore.load({
            callback: function () {
                emotionStore.insert(0, emotionModel);
            }
        });
        productStreamStore.load({
            callback: function () {
                productStreamStore.insert(0, productStreamModel);
            }
        });

        return {
            controller: 'HQGmbHEnterpriseSearchSynonyms',
            associations: ['synonyms'],
            splitFields: false,
            fieldSets: [
                {
                    title: '{s name=synonymGroupDetail/generalFieldSet}General settings (On Settings Change, the Searchindex must be reindexed.){/s}',
                    fields: {
                        groupName: {
                            fieldLabel: '{s name=synonymGroups/groupNameColumn}Group name{/s}',
                            allowBlank: false
                        },
                        shopId: {
                            fieldLabel: '{s name=synonymGroupDetail/shop}Shop{/s}',
                            allowBlank: false
                        },
                        active: {
                            fieldLabel: '{s name=synonymGroups/activeColumn}Active{/s}',
                            allowBlank: false
                        }
                    }
                },
                {
                    title: '{s name=synonymGroupDetail/normalFieldSet}Settings for search page{/s}',
                    fields: {
                        normalSearchValidFrom: {
                            fieldLabel: '{s name=synonymGroupDetail/timeControl/startDate}Start date{/s}',
                            xtype: 'datefield',
                            anchor: '50%',
                            submitFormat: 'd.m.Y'
                        },
                        normalSearchValidFromTime: {
                            fieldLabel: '{s name=synonymGroupDetail/timeControl/startTime}Start time{/s}',
                            xtype: 'timefield',
                            submitFormat: 'H:i',
                            format: 'H:i',
                            anchor: '50%'
                        },
                        normalSearchValidTo: {
                            fieldLabel: '{s name=synonymGroupDetail/timeControl/endDate}End date{/s}',
                            xtype: 'datefield',
                            anchor: '50%',
                            submitFormat: 'd.m.Y'
                        },
                        normalSearchValidToTime: {
                            fieldLabel: '{s name=synonymGroupDetail/timeControl/endTime}End time{/s}',
                            xtype: 'timefield',
                            submitFormat: 'H:i',
                            format: 'H:i',
                            anchor: '50%'
                        },
                        normalSearchRedirectUrl: {
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchRedirectUrl}Redirect to this URL{/s}',
                            xtype: 'textfield'
                        },
                        normalSearchEmotionId: {
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchEmotionId}Shopping world for the search page{/s}',
                            xtype: 'combobox',
                            store: emotionStore,
                            queryMode: 'local',
                            valueField: 'id',
                            displayField: 'name',
                            forceSelection: true,
                            pageSize: 25
                        },
                        normalSearchProductStreamId: {
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchProductStreamId}ProductStream for the search page{/s}',
                            xtype: 'combobox',
                            store: productStreamStore,
                            queryMode: 'local',
                            valueField: 'id',
                            displayField: 'name',
                            forceSelection: true,
                            pageSize: 25
                        },
                        normalSearchBanner: {
                            hidden: true,
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchBanner}Banner for the search page{/s}',
                            albumId: [-1, -2, -3, -11]
                        },
                        normalSearchLink: {
                            hidden: true,
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchLink}Link for the banner to a specific page{/s}'
                        },
                        normalSearchHeader: {
                            hidden: true,
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchHeader}Headline for the banner{/s}',
                            xtype: 'tinymce'
                        },
                        normalSearchDescription: {
                            hidden: true,
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchDescription}Description for the banner{/s}',
                            xtype: 'tinymce'
                        }
                    }
                },
                {
                    title: '{s name=synonymGroupDetail/ajaxFieldSet}Settings for ajax search{/s}',
                    hidden: true,
                    fields: {
                        ajaxSearchBanner: {
                            fieldLabel: '{s name=synonymGroupDetail/ajaxSearchBanner}Banner for the ajax search{/s}',
                            albumId: [-1, -2, -3, -11]
                        },
                        ajaxSearchLink: {
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchLink}Link for the banner to a specific page{/s}'
                        },
                        ajaxSearchHeader: {
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchHeader}Headline for the banner{/s}',
                            xtype: 'tinymce'
                        },
                        ajaxSearchDescription: {
                            fieldLabel: '{s name=synonymGroupDetail/normalSearchDescription}Description for the banner{/s}',
                            xtype: 'tinymce'
                        }
                    }
                }
            ]
        };
    }
});
