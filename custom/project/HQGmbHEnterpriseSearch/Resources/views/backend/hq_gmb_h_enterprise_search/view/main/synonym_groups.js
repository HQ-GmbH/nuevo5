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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.main.SynonymGroups', {
    extend: 'Shopware.grid.Panel',
    alias: 'widget.HQGmbHEnterpriseSearch-main-synonymGroups',

    store: Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.SynonymGroups'),

    configure: function () {
        return {
            detailWindow: 'Shopware.apps.HQGmbHEnterpriseSearch.view.detail.synonymGroup.Window',
            columns: {
                groupName: { header: '{s name=synonymGroups/groupNameColumn}Group name{/s}' },
                active: { header: '{s name=synonymGroups/activeColumn}Active{/s}' }
            }
        };
    },

    createActionColumnItems: function () {
        var me = this,
            items;
        items = me.callParent(arguments);
        items.push(
            {
                action: 'duplicateSynonymGroup',
                iconCls: 'sprite-duplicate-article',
                tooltip: '{s name=synonymGroups/actionColumn/duplicateSynonymGroup}duplicate synonym group{/s}',
                handler: function (view, rowIndex, colIndex, item, opts, record) {
                    me.fireEvent('duplicate-synonymGroup-item', me, view, record);
                }
            }
        );

        return items;
    },

    createDeleteColumn: function () {
        var me = this,
            column;

        column = me.callParent(arguments);
        column.tooltip = '{s name=synonymGroups/actionColumn/deleteSynonymGroup}delete synonym group{/s}';

        return column;
    },

    createEditColumn: function () {
        var me = this,
            column;

        column = me.callParent(arguments);
        column.tooltip = '{s name=synonymGroups/actionColumn/editSynonymGroup}edit synonym group{/s}';

        return column;
    }
});