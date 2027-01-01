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

//{namespace name="backend/base/stored_value_combo_box"}

/**
 * Combo box with "forceSelection" for a stored value that can be missing in the list, e.g. without the right to read the
 * record or if it was deleted. Ext.form.field.ComboBox empties the field in this case and the stored value would be lost
 * when saving. This class shows a neutral text and keeps the value until the user chooses another entry.
 */
//{block name="backend/base/component/Shopware.form.field.StoredValueComboBox"}
Ext.define('Shopware.form.field.StoredValueComboBox', {
    extend: 'Ext.form.field.ComboBox',
    alias: 'widget.shopware-stored-value-combobox',
    forceSelection: true,

    setValue: function(value, doSelect) {
        var me = this,
            // getValue() took over what the user typed: only a search
            typed = me.valueModels === null && me.getRawValue() === String(value);

        if (Ext.isPrimitive(value) && value && value !== '0' && !typed && !me.store.loading) {
            value = me.getStoredRecord(value) || value;
        }

        return me.callParent([value, doSelect]);
    },

    /**
     * @private
     * @returns { Ext.data.Model|null } the entry of the list, the record shown so far or a substitute outside of the store
     */
    getStoredRecord: function(value) {
        var me = this,
            store = me.store,
            matches = function(record) {
                return String(record.get(me.valueField)) === String(value);
            },
            index = store.findBy(matches),
            shown = (me.valueModels || [])[0],
            text = '{s name="not_loaded"}{/s}',
            data = {};

        if (index !== -1) {
            return store.getAt(index);
        }
        if (shown && shown.isModel && !shown.isStoredValueSubstitute && matches(shown)) {
            return shown;
        }
        if (store.getCount() > 0) {
            text = '{s name="unavailable"}{/s}';
        }
        data[me.valueField] = value;
        data[me.displayField] = text.replace('[0]', function() {
            return String(value);
        });
        shown = Ext.create(store.model, data);
        shown.isStoredValueSubstitute = true;

        return matches(shown) ? shown : null;
    }
});
//{/block}
