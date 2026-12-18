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
//{block name="backend/analytics/store/navigation" append}
//
Ext.define('Shopware.apps.Analytics.HQGmbHEnterpriseSearch.store.Navigation', {

    override: 'Shopware.apps.Analytics.store.Navigation',
    constructor: function (config) {
        this.root.children.push({
            id: 'hq_enterprise_search_search',
            text: '{s name="navigation/label"}Enterprise Search Statistics{/s}',
            store: 'analytics-store-hq_enterprise_search_search',
            iconCls: 'sprite-magnifier',
            comparable: true,
            leaf: true,
            multiShop: true
        });
        this.callParent([config]);
    },
});
//{/block}