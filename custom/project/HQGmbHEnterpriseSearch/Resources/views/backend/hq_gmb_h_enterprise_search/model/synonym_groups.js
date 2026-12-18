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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.model.SynonymGroups', {
    extend: 'Shopware.data.Model',

    configure: function () {
        return {
            controller: 'HQGmbHEnterpriseSearchSynonyms',
            detail: 'Shopware.apps.HQGmbHEnterpriseSearch.view.detail.synonymGroup.SynonymGroup'
        };
    },

    fields: [
        { name: 'id', type: 'int' },
        { name: 'shopId', type: 'int' },
        { name: 'groupName', type: 'string' },
        { name: 'active', type: 'boolean' },
        { name: 'normalSearchValidFrom', type: 'date', dateFormat: 'd.m.Y', useNull: true },
        { name: 'normalSearchValidFromTime', type: 'date', dateFormat: 'H:i', useNull: true },
        { name: 'normalSearchValidTo', type: 'date', dateFormat: 'd.m.Y', useNull: true },
        { name: 'normalSearchValidToTime', type: 'date', dateFormat: 'H:i', useNull: true },
        { name: 'normalSearchRedirectUrl', type: 'string'},
        { name: 'normalSearchEmotionId', type: 'int' },
        { name: 'normalSearchProductStreamId', type: 'int' },
        { name: 'normalSearchBanner', type: 'string' },
        { name: 'normalSearchLink', type: 'string' },
        { name: 'normalSearchHeader', type: 'string' },
        { name: 'normalSearchDescription', type: 'string' },
        { name: 'ajaxSearchBanner', type: 'string' },
        { name: 'ajaxSearchLink', type: 'string' },
        { name: 'ajaxSearchHeader', type: 'string' },
        { name: 'ajaxSearchDescription', type: 'string' }
    ],

    associations: [
        {
            relation: 'OneToMany',

            type: 'hasMany',
            model: 'Shopware.apps.HQGmbHEnterpriseSearch.model.Synonyms',
            name: 'getSynonyms',
            associationKey: 'synonyms'
        },
        {
            relation: 'ManyToOne',
            field: 'ajaxSearchBanner',

            type: 'hasMany',
            model: 'Shopware.apps.Base.model.Media',
            name: 'getMedia1',
            associationKey: 'media'
        },
        {
            relation: 'ManyToOne',
            field: 'normalSearchBanner',

            type: 'hasMany',
            model: 'Shopware.apps.Base.model.Media',
            name: 'getMedia2',
            associationKey: 'media'
        },
        {
            relation: 'ManyToOne',
            field: 'shopId',

            type: 'hasMany',
            model: 'Shopware.apps.Base.model.Shop',
            name: 'getShop',
            associationKey: 'shop'
        }
    ]
});
