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






Ext.define('Shopware.apps.Analytics.HQGmbHEnterpriseSearch.store.navigation.Search', {
    extend: 'Ext.data.Store',
    alias: 'widget.analytics-store-hq_enterprise_search_search',
    remoteSort: true,

    fields: [
        'shopId',
        'shopName',
        'searchTerm',
        'firstSearchDate',
        'lastSearchDate',
        'searchesCount',
        'resultsCount',
        'suggestions',
        'minScore','avgScore','maxScore'
    ],

    proxy: {
        type: 'ajax',

        url: '{url controller=HQGmbHEnterpriseSearchStatistics action=getStatistics}',

        reader: {
            type: 'json',
            root: 'data',
            totalProperty: 'total'
        }
    },

    constructor: function(config) {
        var me = this;
        config.fields = me.fields;

//        if (config.shopStore) {
//            config.shopStore.each(function(shop) {
//                config.fields.push('total' + shop.data.id);
//            });
//        }

        me.callParent(arguments);
    }
});
