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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.detail.synonymGroup.Synonyms', {
    extend: 'Shopware.grid.Panel',
    alias: 'widget.HQGmbHEnterpriseSearch-synonyms-grid',
    title: '{s name=synonyms/title}Synonyms{/s}',
    height: 300,

    configure: function () {
        return {
            rowEditing: true,
            pagingbar: false,
            columns: {
                name: {
                    header: '{s name=synonyms/nameColumn}Synonym{/s}'
                }
            }
        };
    },

    createDeleteColumn: function () {
        var me = this;
        var column = me.callParent(arguments);

        column.tooltip = '{s name=synonyms/actionColumn/deleteSynonym}Delete synonym{/s}';

        return column;
    },

    createEditColumn: function () {
        var me = this;
        var column = me.callParent(arguments);

        column.handler = function (view, rowIndex, colIndex, item, opts, record) {
            me.rowEditor.startEdit(record, 1);
        };
        column.tooltip = '{s name=synonyms/actionColumn/editSynonym}Edit synonym{/s}';

        return column;
    },

    createAddButton: function () {
        var me = this;

        var button = me.callParent(arguments);

        button.handler = function () {
            var record = Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.model.Synonyms', {});
            me.getStore().add(record);
            me.rowEditor.startEdit(record, 1);
        };

        return button;
    }
});
