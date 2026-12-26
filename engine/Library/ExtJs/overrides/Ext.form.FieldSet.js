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

/** @lends Ext.form.FieldSet# */
//{block name="extjs/overrides/field_set"}
Ext.override(Ext.form.FieldSet, {
    initComponent: function() {
        this.title = Ext.String.simpleHtml(this.title);
        this.callOverridden(arguments);
    },

    /**
     * Titles may be formatted, but contain no scripts.
     */
    setTitle: function(title) {
        return this.callOverridden([Ext.String.simpleHtml(title)]);
    }
});
//{/block}
