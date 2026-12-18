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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.store.Settings', {
    extend: 'Shopware.store.Listing',

    configure: function () {
        return {
            controller: 'HQGmbHEnterpriseSearchSettings'
        };
    },

    model: 'Shopware.apps.HQGmbHEnterpriseSearch.model.Settings'
});