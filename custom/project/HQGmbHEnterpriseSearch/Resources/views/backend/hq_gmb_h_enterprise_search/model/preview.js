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





Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.model.Preview', {
    extend: 'Shopware.data.Model',
    
    configure: function () {
        return {
            controller: 'HQGmbHEnterpriseSearchPreview',
            detail: 'Shopware.apps.HQGmbHEnterpriseSearch.view.detail.preview.Preview'
        };
    },

    fields: [
        { name: 'id', type: 'int' },
        { name: 'number', type: 'string' },
        { name: 'name', type: 'string' },
        { name: 'score', type: 'int', mapping: 'attributes.elastic_search.score' },
        { name: 'keywords', type: 'string', mapping: 'attributes.elastic_search.keywords' },
        { name: 'relevances', type: 'string', mapping: 'attributes.elastic_search.relevances' },
        { name: 'isTopSeller', type: 'bool', mapping: 'highlight' },
        { name: 'isNew', type: 'bool', mapping: 'attributes.marketing.isNew' },
        { name: 'explanation', mapping: 'attributes.explanation' }

    ]
});
