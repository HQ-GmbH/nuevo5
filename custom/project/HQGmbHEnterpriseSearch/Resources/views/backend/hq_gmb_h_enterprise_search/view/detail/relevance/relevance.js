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

//{namespace name="backend/plugins/hq_enterprise_search/main"}

Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.detail.relevance.Relevance', {
    extend: 'Shopware.model.Container',
    alias: 'widget.relevance-detail-container',
    padding: 10,

    configure: function () {
        var me = this,
            fieldStore = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.SearchFields'),
            queryTypeStore = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.QueryType');
        fieldStore.load();
        queryTypeStore.load();

        return {
            controller: 'HQGmbHEnterpriseSearchRelevance',
            splitFields: false,
            fieldSets: {
                title: '',
                fields: {
                    name: {
                        fieldLabel: '{s name=relevanceDetail/name}name{/s}',
                        allowBlank: false
                    },
                    boost: {
                        fieldLabel: '{s name=relevanceDetail/boost}boost{/s}',
                        allowBlank: false
                    },
                    field: {
                        xtype: 'combobox',
                        internalId: 'fieldComboBox',
                        fieldLabel: '{s name=relevanceDetail/field}field{/s}',
                        store: fieldStore,
                        queryMode: 'local',
                        valueField: 'fieldName',
                        displayField: 'fieldName',
                        forceSelection: true,
                        allowBlank: false
                    },
                    queryType: {
                        xtype: 'combobox',
                        fieldLabel: '{s name=relevanceDetail/queryType}query type{/s}',
                        store: queryTypeStore,
                        queryMode: 'local',
                        valueField: 'type',
                        displayField: 'label',
                        forceSelection: true,
                        allowBlank: false
                    },
                    shopId: {
                        xtype: 'hiddenfield',
                        value: 1
                    },
                    active: {
                        fieldLabel: '{s name=relevanceDetail/active}active{/s}',
                    }
                }
            }
        };
    }
});
