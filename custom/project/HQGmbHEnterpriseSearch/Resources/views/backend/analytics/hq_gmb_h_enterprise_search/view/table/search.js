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




//{namespace name="backend/plugins/hq_enterprise_search/analytics"}
Ext.define('Shopware.apps.Analytics.HQGmbHEnterpriseSearch.view.table.Search', {
    extend: 'Shopware.apps.Analytics.view.main.Table',
    alias: 'widget.analytics-table-hq_enterprise_search_search',

    initComponent: function () {
        var me = this;

        me.columns = {
            items: me.getColumns(),
            defaults: {
                flex: 1,
                sortable: true
            }
        };

//        me.initStoreIndices('total', 'Anzahl: [0]');

        me.callParent(arguments);
    },
    linkRenderer: function (value, metaData, record) {
        var shopId = record.get('shopId');

        return '<a target="_blank" rel="noopener" href="{url module=frontend controller=search action=index}?sSearch=' + encodeURIComponent(value) +
            '&amp;__shop=' + shopId + '">' + Ext.String.htmlEncode(value) + '</a>';
    },
    shopRenderer: function (value, metaData, record) {
        return Ext.String.htmlEncode(value || '{s name="table/deletedShop"}Deleted shop, no.{/s} ' + record.get('shopId'));
    },
    getColumns: function () {
        var me = this;
        return [
            {
                dataIndex: 'searchTerm',
                text: '{s name="table/term"}term{/s}',
                renderer: me.linkRenderer
            },
            {
                dataIndex: 'shopName',
                text: '{s name="table/shop"}shop{/s}',
                renderer: me.shopRenderer
            },
            {
                dataIndex: 'resultsCount',
                text: '{s name="table/results"}results{/s}'
            },
            {
                dataIndex: 'firstSearchDate',
                text: '{s name="table/firstSearchDate"}first search{/s}'
            },
            {
                dataIndex: 'lastSearchDate',
                text: '{s name="table/lastSearchDate"}last search{/s}'
            },
            {
                dataIndex: 'minScore',
                text: '{s name="table/minScore"}min. score{/s}'
            },
            {
                dataIndex: 'avgScore',
                text: '{s name="table/avgScore"}avg. score{/s}'
            },
            {
                dataIndex: 'maxScore',
                text: '{s name="table/maxScore"}max. score{/s}'
            },
            {
                dataIndex: 'searchesCount',
                text: '{s name="table/searchCount"}searches{/s}'
            },
            {
                dataIndex: 'suggestions',
                text: '{s name="table/suggestions"}suggestions{/s}'
            }
        ];
    }
});