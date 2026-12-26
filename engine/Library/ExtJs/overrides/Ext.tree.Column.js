/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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

/** @lends Ext.tree.Column# */
//{block name="extjs/overrides/tree_column"}
Ext.override(Ext.tree.Column, {
    /**
     * `allowHtml` keeps the markup of a column without an own renderer.
     */
    initComponent: function() {
        var me = this;

        if (me.allowHtml === true && !me.renderer) {
            me.renderer = function(value) {
                return value;
            };
        }
        me.callOverridden(arguments);
    },

    /**
     * Names in a tree are plain text, as in grid columns.
     */
    defaultRenderer: function(value) {
        return typeof value === 'string' ? Ext.String.htmlEncode(value) : value;
    }
});
//{/block}
