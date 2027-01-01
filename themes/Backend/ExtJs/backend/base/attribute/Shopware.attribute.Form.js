/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * @category    Shopware
 * @package     Base
 * @subpackage  Attribute
 * @version     $Id$
 * @author      shopware AG
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 */

//{namespace name="backend/attributes/main"}
//{block name="backend/base/attribute/form"}
Ext.define('Shopware.attribute.Form', {
    extend: 'Ext.form.Panel',
    layout: 'anchor',
    alias: 'widget.shopware-attribute-form',
    cls: 'shopware-attribute-form',
    bodyStyle: {
        background: 'transparent'
    },
    autoScroll: false,
    mixins: { helper: 'Shopware.model.Helper' },
    defaults: { anchor: '100%' },
    border: false,
    fieldSetPadding: 10,
    fields: [],

    /**
     * @required
     * @var string|null
     * @example s_articles_attributes
     */
    table: null,

    /**
     * Disable to deactivate translation plugin
     * @boolean
     */
    allowTranslation: true,

    /**
     * Ext.tab.Panel
     */
    tabPanel: null,

    /**
     * Ext.form.Panel
     */
    translationForm: null,

    /**
     * @var boolean
     */
    configLoaded: false,

    /**
     * @var Shopware.form.Translation|null
     */
    translationPlugin: null,

    /**
     * Stored values by field name. Selection fields load the records of their value afterwards. Nobody removed what they
     * never showed (no permission, deleted record, failed request), so it goes back unchanged when saving, see
     * getSubmitValues(). The fields, their stores and the way they load are only observed.
     * @private
     */
    storedValues: null,

    /** @private Running requests for the stored values */
    pendingLoads: 0,

    initComponent: function() {
        var me = this;

        me.typeHandlers = me.registerTypeHandlers();

        me.initTabChange();
        me.initTranslation();
        me.loadConfig();

        // refresh translation plugin after panel expanded to display translation icons
        me.on('expand', function() {
            me.refreshTranslationPlugin();
        });

        // refresh translation after form showed. special case for tab panels
        me.on('show', function() {
            me.refreshTranslationPlugin();
        });

        me.callParent(arguments);
        me.initStoredValues();
    },

    initTabChange: function() {
        var me = this;

        if (!me.tabPanel) {
            return;
        }

        me.on('config-loaded', function() {
            me.tabPanel.setActiveTab(0);
        }, me, { single: true });
    },

    initTranslation: function() {
        var me = this;

        if (!me.allowTranslation) {
            return;
        }

        me.translationPlugin = Ext.create('Shopware.form.Translation', {
            translationType: me.table
        });
        me.plugins = [me.translationPlugin];
    },

    loadAttribute: function(foreignKey, callback) {
        var me = this;
        callback = callback ? callback : Ext.emptyFn;
        me.storedValues = { };
        me.loadFailed = false;

        if (!foreignKey) {
            me.disableForm(true);
            callback();
            return;
        }

        if (!me.configLoaded) {
            me.on('config-loaded', function() {
                me.loadAttribute(foreignKey, callback);
            }, me, { single: true });
            return;
        }

        if (me.fields.length <= 0) {
            callback();
            return;
        }

        try {
            me.disableForm(false);
        } catch (e) { }

        me.resetFields();

        me.setLoading(true);
        me.pendingLoads++;

        me.load({
            url: '{url controller=AttributeData action=loadData}',
            params: {
                _foreignKey: foreignKey,
                _table: me.table
            },
            success: function() {
                me.pendingLoads--;
                me.loadFailed = false;
                me.setLoading(false);
                try {
                    me.refreshTranslationPlugin(foreignKey);
                } catch (e) { }

                callback();
            },
            failure: function() {
                me.pendingLoads--;
                me.loadFailed = true;
                me.setLoading(false);
                me.resetFields();
                callback();
            }
        });
    },

    disableForm: function(disabled) {
        var me = this;

        if (me.fields.length <= 0) {
            return;
        }
        me.setDisabled(disabled);
    },

    resetFields: function() {
        var me = this;
        var fields = me.getForm().getFields();

        Ext.each(fields.items, function(field) {
            try {
                field.setValue(typeof field.defaultValue === 'undefined' ? null : field.defaultValue);
            } catch (e) {
            }
        });
    },

    saveAttribute: function(foreignKey, callback) {
        var me = this, callbackFn = Ext.emptyFn;

        if (Ext.isFunction(callback)) {
            callbackFn = callback;
        }

        if (!foreignKey) {
            callbackFn(false);
            return;
        }

        if (me.fields.length > 0 && (me.pendingLoads > 0 || me.loadFailed)) {
            // The fields are still empty, saving them would remove the stored values
            Shopware.Notification.createGrowlMessage('', '{s name="not_saved"}{/s}');
            callbackFn(false);
            return;
        }

        if (!me.getForm().isValid()) {
            callbackFn(false);
            return;
        }
        if (me.fields.length <= 0) {
            callbackFn(false);
            return;
        }

        me.submit({
            url: '{url controller=AttributeData action=saveData}',
            params: {
                _table: me.table,
                _foreignKey: foreignKey
            },
            getParams: function() {
                return Ext.apply({ }, me.getSubmitValues(), Ext.form.action.Action.prototype.getParams.call(this));
            },
            success: function() {
                callbackFn(true);
            },
            failure: function() {
                callbackFn(false);
            }
        });
    },

    /** @private */
    initStoredValues: function() {
        var me = this, form = me.getForm(), basic = Ext.form.Basic.prototype,
            observe = function() { Ext.iterate(me.storedValues, me.observeField, me); },
            listen = function(method) {
                Ext.each(['mousedown', 'touchstart', 'keydown'], function(name) { document[method](name, observe, true); });
            };

        me.storedValues = { };
        me.observedFields = [];
        form.setValues = function(values) {
            if (Ext.isArray(values)) {
                return basic.setValues.call(form, values);
            }
            // One after the other: an error in the field of a plugin does not stop the others
            Ext.iterate(values, me.setStoredValue, me);
            return form;
        };
        form.isValid = function() {
            try {
                return basic.isValid.call(form);
            } catch (e) {
                // basic.isValid() has suspended the layouts
                Ext.resumeLayouts(true);
                return me.getWorkingFields('validate').every(function(field) { return field.validate(); });
            }
        };
        // What the fields show after an answer and before the user does something
        me.mon(Ext.Ajax, 'requestcomplete', function() { Ext.defer(observe, 1); });
        listen('addEventListener');
        me.on('destroy', function() { listen('removeEventListener'); });
    },

    /** @private */
    setStoredValue: function(name, value) {
        var me = this, form = me.getForm(), field = form.findField(name), values = { }, stored;

        if (!field) {
            return;
        }
        stored = me.storedValues[name] = { field: field, value: value, shown: false, shownIds: [] };
        if (!Ext.Array.contains(me.observedFields, field)) {
            me.observedFields.push(field);
            Ext.each([field, field.combo], function(source) {
                if (source && source.on) {
                    source.on('change', function(changed, newValue) { me.addShownValue(name, newValue); });
                }
            });
            if (field.store && field.store.isStore) {
                me.mon(field.store, 'datachanged', function() { me.observeField(name); });
                me.mon(field.store, 'load', function(store, records) { me.addLoadedRecords(name, store, records || []); });
            }
        }
        values[name] = value;
        try {
            Ext.form.Basic.prototype.setValues.call(form, values);
        } catch (e) {
            stored.valueAfterError = me.readValue(field);
            setTimeout(function() { throw e; }, 0);
        }
        me.observeField(name);
    },

    /** @private */
    readValue: function(field) {
        try {
            return field.getValue();
        } catch (e) { }
    },

    /** @private */
    observeField: function(name) {
        var stored = this.storedValues[name];

        this.addShownValue(name, stored ? this.readValue(stored.field) : null);
    },

    /** @private */
    addShownValue: function(name, value) {
        var stored = this.storedValues[name], combo = stored ? stored.field.combo || stored.field : null;

        // Typed text without a record is only a search
        if (!stored || Ext.isEmpty(value) || (combo.valueModels === null && String(value) !== String(stored.value))) {
            return;
        }
        stored.shown = true;
        stored.shownIds = Ext.Array.union(stored.shownIds, String(value).match(/\d+/g) || []);
    },

    /**
     * Loaded records count as shown, even if the field of a plugin leaves them out on purpose. Searches do not.
     * @private
     */
    addLoadedRecords: function(name, store, records) {
        var stored = this.storedValues[name], params = (store.lastOptions || { }).params || { }, ids;

        if (stored && !('query' in params)) {
            ids = this.getIds(stored.value) || [];
            stored.shownIds = stored.shownIds.concat(
                records.map(function(record) { return String(record.get('id')); }),
                records.length >= ids.length ? ids : []
            );
        }
    },

    /** @private The ids of a list like "|1|2|", null for all other formats */
    getIds: function(value) {
        return Ext.isString(value) && /^\|(\d+\|)+$/.test(value) ? value.slice(1, -1).split('|') : null;
    },

    /** @private */
    getWorkingFields: function(method) {
        return this.getForm().getFields().items.filter(function(field) {
            try {
                field[method]();
                return true;
            } catch (e) { }
        });
    },

    /** @private */
    getSubmitValues: function() {
        var me = this, form = me.getForm(), values, fields;

        try {
            values = form.getValues(false, false, true);
        } catch (e) {
            fields = me.getWorkingFields('getSubmitData');
            values = form.getValues.call({ getFields: function() { return { items: fields }; } }, false, false, true);
        }
        Ext.iterate(me.storedValues, function(name, stored) {
            if (fields && !Ext.Array.contains(fields, stored.field)) {
                values[name] = stored.value;
            } else if (name in values) {
                values[name] = me.keepStoredValue(stored, values[name]);
            }
        });

        return values;
    },

    /** @private */
    keepStoredValue: function(stored, value) {
        var me = this, field = stored.field, storedIds = me.getIds(stored.value), valueIds = me.getIds(value), ids;

        if ('valueAfterError' in stored && Ext.encode(me.readValue(field)) === Ext.encode(stored.valueAfterError)) {
            return stored.value;
        }
        // Nothing was stored (e.g. "[]" or "0"), or a plain field like text and date: it shows its value at once
        if (!/[^\s|\[\]{ }"'0:.,-]/.test(stored.value || '') || (field instanceof Ext.form.field.Base && !field.store)) {
            return value;
        }
        if (!storedIds || (!valueIds && !Ext.isEmpty(value))) {
            // All or nothing
            return Ext.isEmpty(value) && !stored.shown && !Ext.Array.contains(stored.shownIds, String(stored.value)) ? stored.value : value;
        }
        ids = (valueIds || []).slice();
        Ext.each(storedIds, function(id, index) {
            if (!Ext.Array.contains(stored.shownIds, id) && !Ext.Array.contains(valueIds || [], id)) {
                // Behind the entry it followed so far
                while (--index >= 0 && !Ext.Array.contains(ids, storedIds[index])) { }
                ids.splice(index < 0 ? 0 : ids.lastIndexOf(storedIds[index]) + 1, 0, id);
            }
        });

        return ids.length ? '|' + ids.join('|') + '|' : value;
    },

    refreshTranslationPlugin: function(foreignKey) {
        var me = this;

        if (foreignKey) {
            me._translationConfig.translationKey = foreignKey;
        }

        if (me.translationForm) {
            me.translationForm.translationPlugin.initTranslationFields(me.translationForm);
            return;
        }

        if (!me.translationPlugin || !me.allowTranslation) {
            return;
        }

        me.translationPlugin.initTranslationFields(me);
    },

    loadConfig: function() {
        var me = this;

        me.configLoaded = false;
        me.store = Ext.create('Shopware.store.AttributeConfig');
        me.store.getProxy().extraParams = { table: me.table };
        me.store.load(function(attributes) {
            me.fields = me.createFields(attributes);
            me.removeAll();
            me.add(me.createFieldSet(me.fields));
            me.configLoaded = true;
            me.refreshTranslationPlugin();
            me.fireEvent('config-loaded', me.fields);
        });
    },

    createFieldSet: function(fields) {
        var me = this, items, hidden = false;

        items = fields;
        if (fields.length <= 0) {

            /*{if !{acl_is_allowed resource=attributes privilege=read}}*/
            hidden = true;

            me.fireEvent('hide-attribute-field-set');

            /*{/if}*/

            items = [me.createNotification()];
        }

        me.fieldSet = Ext.create('Ext.form.FieldSet', {
            title: '{s name="attribute_form_title"}{/s}',
            defaults: { anchor: '100%' },
            layout: 'anchor',
            background: 'transparent',
            hidden: hidden,
            items: [{
                xtype: 'container',
                padding: me.fieldSetPadding,
                defaults: me.defaults,
                layout: 'anchor',
                items: items
            }]
        });
        return me.fieldSet;
    },

    createNotification: function() {
        var me = this;

        me.moduleButton = Ext.create('Ext.button.Button', {
            text: '{s name="configure_now"}{/s}',
            cls: 'primary attribute-notification-button configure-button',
            margin: 4,
            handler: function() {
                Shopware.app.Application.addSubApplication({
                    name: 'Shopware.apps.Attributes',
                    params: {
                        table: me.table
                    }
                });
            }
        });

        me.reloadButton = Ext.create('Ext.button.Button', {
            text: '{s name="reload"}{/s}',
            cls: 'secondary attribute-notification-button',
            handler: function() {
                me.loadConfig();
            }
        });

        var notification = Ext.create('Ext.Component', {
            cls: 'attribute-notification',
            padding: 10,
            html: '{s name="notification"}{/s}'
        });

        return Ext.create('Ext.container.Container', {
            items: [notification, me.moduleButton, me.reloadButton]
        });
    },

    createFields: function(attributes) {
        var me = this, fields = [];

        Ext.each(attributes, function(attribute) {
            var field = {
                name: '__attribute_' + attribute.get('columnName'),
                translatable: attribute.get('translatable'),
                fieldLabel: Ext.String.simpleHtml(attribute.get('label')),
                supportText: Ext.String.simpleHtml(attribute.get('supportText')),
                helpText: Ext.String.simpleHtml(attribute.get('helpText')),
                labelWidth: 155,
                value: attribute.get('defaultValue'),
                readOnly: attribute.get('readonly')
            };
            var handler = me.getTypeHandler(attribute);

            if (handler && attribute.get('displayInBackend')) {
                fields.push(handler.create(field, attribute));
            }
        });

        return fields;
    },

    getTypeHandler: function(attribute) {
        var me = this;
        var found = null;

        Ext.each(me.typeHandlers, function(handler) {
            if (handler.supports(attribute)) {
                found = handler;
                return false;
            }
        });
        return found;
    },

    registerTypeHandlers: function() {
        return [
            Ext.create('Shopware.attribute.ShopFieldHandler'),
            Ext.create('Shopware.attribute.ProductStreamFieldHandler'),
            Ext.create('Shopware.attribute.PremiumFieldHandler'),
            Ext.create('Shopware.attribute.EmotionFieldHandler'),
            Ext.create('Shopware.attribute.MailFieldHandler'),
            Ext.create('Shopware.attribute.PaymentFieldHandler'),
            Ext.create('Shopware.attribute.DispatchFieldHandler'),
            Ext.create('Shopware.attribute.CustomerFieldHandler'),
            Ext.create('Shopware.attribute.CustomerStreamFieldHandler'),
            Ext.create('Shopware.attribute.FormFieldHandler'),
            Ext.create('Shopware.attribute.PartnerFieldHandler'),
            Ext.create('Shopware.attribute.NewsletterFieldHandler'),
            Ext.create('Shopware.attribute.OrderDetailFieldHandler'),
            Ext.create('Shopware.attribute.ProductFeedFieldHandler'),
            Ext.create('Shopware.attribute.VoucherFieldHandler'),
            Ext.create('Shopware.attribute.PropertyOptionFieldHandler'),
            Ext.create('Shopware.attribute.CategoryFieldHandler'),
            Ext.create('Shopware.attribute.MediaFieldHandler'),
            Ext.create('Shopware.attribute.ProductFieldHandler'),
            Ext.create('Shopware.attribute.BlogFieldHandler'),
            Ext.create('Shopware.attribute.CountryFieldHandler'),
            Ext.create('Shopware.attribute.BooleanFieldHandler'),
            Ext.create('Shopware.attribute.DateFieldHandler'),
            Ext.create('Shopware.attribute.DateTimeFieldHandler'),
            Ext.create('Shopware.attribute.FloatFieldHandler'),
            Ext.create('Shopware.attribute.HtmlFieldHandler'),
            Ext.create('Shopware.attribute.IntegerFieldHandler'),
            Ext.create('Shopware.attribute.StringFieldHandler'),
            Ext.create('Shopware.attribute.NoUrlFieldHandler'),
            Ext.create('Shopware.attribute.TextAreaFieldHandler'),
            Ext.create('Shopware.attribute.ComboBoxFieldHandler'),
            Ext.create('Shopware.attribute.SingleSelectionFieldHandler'),
            Ext.create('Shopware.attribute.MultiSelectionFieldHandler')
        ];
    }
});
//{/block}
