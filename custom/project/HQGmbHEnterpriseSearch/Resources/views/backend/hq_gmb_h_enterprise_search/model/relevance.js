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


Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.model.Relevance', {
    extend: 'Shopware.data.Model',

    configure: function () {
        return {
            controller: 'HQGmbHEnterpriseSearchRelevance',
            detail: 'Shopware.apps.HQGmbHEnterpriseSearch.view.detail.relevance.Relevance'
        };
    },

    fields: [
        { name: 'id', type: 'int' },
        { name: 'shopId', type: 'int' },
        { name: 'name', type: 'string' },
        { name: 'boost', type: 'number' },
        { name: 'field', type: 'string' },
        { name: 'queryType', type: 'string' },
        { name: 'active', type: 'bool' }
    ]
});

