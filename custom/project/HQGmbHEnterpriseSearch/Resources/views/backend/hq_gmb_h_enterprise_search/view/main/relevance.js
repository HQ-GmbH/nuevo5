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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.main.Relevance', {
    extend: 'Shopware.grid.Panel',
    alias: 'widget.HQGmbHEnterpriseSearch-main-relevance',


    store: Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.Relevance'),

    initComponent: function () {
        var me = this;
        me.callParent(arguments);

    },

    configure: function () {
        var me = this;

        return {
            detailWindow: 'Shopware.apps.HQGmbHEnterpriseSearch.view.detail.relevance.Window',
            columns: {
                name: { header: '{s name=relevance/relevanceNameColumn}Name{/s}' },
                boost: { header: '{s name=relevance/relevanceBoostColumn}Boost{/s}' },
                field: { header: '{s name=relevance/relevanceFieldColumn}Field{/s}' },
                queryType: { header: '{s name=relevance/relevanceQueryTypeColumn}Type{/s}' },
                active: { header: '{s name=relevance/relevanceActiveColumn}Active{/s}' }
            }
        };
    }
});

