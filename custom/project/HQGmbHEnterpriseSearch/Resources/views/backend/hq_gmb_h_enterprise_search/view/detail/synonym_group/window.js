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
Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.detail.synonymGroup.Window', {
    extend: 'Shopware.window.Detail',
    alias: 'widget.synonymGroup-detail-window',
    title: '{s name=synonymGroupDetail/title}Synonym group details{/s}',
    height: 600,
    width: 800,
    padding: '0 0 5'
});
