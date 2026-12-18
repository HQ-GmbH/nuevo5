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
//1
//2
//3
//4
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.model.Settings', {
    extend: 'Shopware.data.Model',

    configure: function () {
        return {
            controller: 'HQGmbHEnterpriseSearchSettings',
            detail: 'Shopware.apps.HQGmbHEnterpriseSearch.view.main.Settings'
        };
    },

    fields: [
        { name: 'id', type: 'int' },
        { name: 'shopId', type: 'int' },
        { name: 'fuzziness', type: 'int' },
        { name: 'fuzzyPrefixLength', type: 'int' },
        { name: 'fuzzyExpansions', type: 'int' },
        { name: 'prefixExpansions', type: 'int' },
        { name: "replaceDefault", type: "boolean" },
        { name: "categoryMaxItems", type: "int" },
        { name: "manufacturerMaxItems", type: "int" },
        { name: "contentMaxItems", type: "int" },
        { name: "blogMaxItems", type: "int" },
        { name: "emotionMaxItems", type: "int" },
        { name: "boostTopSeller", type: 'number' },
        { name: "boostNew", type: 'number' },
        { name: "suggestTermCount", type: "int" },
        { name: "suggestWordLength", type: "int" },
        { name: "phoneticType", type: "string" },
        { name: "traceAjaxSearch", type: "boolean" },
        { name: "searchOperation", type: "string" },
        { name: "hidePossibleResults", type: "boolean" },
        { name: "displaySupplier", type: "boolean" },
        { name: "displayContent", type: "boolean" },
        { name: "displayCategories", type: "boolean" },
        { name: "displayBlogs", type: "boolean" },
        { name: "displayEmotions", type: "boolean" },
        { name: "displayArticleprices", type: "boolean" },
        { name: "displayFilter", type: "boolean" },
        { name: "displaySuggest", type: "boolean" },
        { name: "displayResultSuggest", type: "boolean" },
        { name: "displayUnit", type: "boolean" }
    ]
});