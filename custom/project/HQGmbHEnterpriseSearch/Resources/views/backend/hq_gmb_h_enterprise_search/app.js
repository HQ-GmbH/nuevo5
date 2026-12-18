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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch',{
   extend: 'Enlight.app.SubApplication',
    name: 'Shopware.apps.HQGmbHEnterpriseSearch',
    loadPath: '{url action=load}',
    bulkLoad: true,
    controllers: [ 'Main' ],
    views: [
        'main.Window',
        'main.Settings',
        'main.Relevance',
        'main.Preview',
        'main.SynonymGroups',
        'detail.relevance.Relevance',
        'detail.relevance.Window',
        'detail.synonymGroup.SynonymGroup',
        'detail.synonymGroup.Synonyms',
        'detail.synonymGroup.Window'
    ],
    models: [ 
        'Preview', 
        'Emotions', 
        'QueryType', 
        'Relevance', 
        'SearchFields',
        'Settings',
        'SynonymGroups',
        'Synonyms',
        'ProductStreams'
    ],
    stores: [ 
        'Preview', 
        'Emotions', 
        'QueryType', 
        'Relevance', 
        'SearchFields',
        'Settings',
        'SynonymGroups',
        'Synonyms',
        'ProductStreams'
    ],
    launch: function () {
        return this.getController('Main').mainWindow;
    } 
});