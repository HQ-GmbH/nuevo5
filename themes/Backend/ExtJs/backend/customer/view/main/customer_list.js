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
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 *
 * @category   Shopware
 * @package    Customer
 * @subpackage Controller
 * @version    $Id$
 * @author shopware AG
 */

// {namespace name="backend/customer/view/main"}
// {block name="backend/customer/view/main/customer_list"}

Ext.define('Shopware.apps.Customer.view.main.CustomerList', {
    extend: 'Shopware.grid.Panel',
    alias: 'widget.customer-list',

    configure: function() {
        return {
            displayProgressOnSingleDelete: false,

            /* {if {acl_is_allowed privilege=delete}} */
            deleteButton: true,
            deleteColumn: true,
            /* {else} */
            deleteButton: false,
            deleteColumn: false,
            /* {/if} */

            /* {if {acl_is_allowed privilege=detail}} */
            editColumn: true,
            /* {else} */
            editColumn: false,
            /* {/if} */

            /* {if {acl_is_allowed privilege=update}} */
            addButton: true,
            /* {else} */
            addButton: false,
            /* {/if} */

            columns: {
                active: { header: '{s name="active"}{/s}', width: 50 },
                id: { header: '{s name="id"}{/s}' },
                customerGroup: { header: '{s name="column/customer_group"}{/s}' },
                shop: { header: '{s name="shop"}{/s}' },
                number: { header: '{s name="column/number"}{/s}', renderer: 'htmlEncode' },
                email: { header: '{s name="email"}{/s}', renderer: this.mailRenderer, flex: 2 },
                salutation: { header: '{s name="salutation"}{/s}', renderer: this.salutationRenderer },
                title: { header: '{s name="title"}{/s}', renderer: 'htmlEncode', width: 70 },
                company: { header: '{s name="company"}{/s}', renderer: 'htmlEncode' },
                firstname: { header: '{s name="column/first_name"}{/s}', renderer: 'htmlEncode' },
                lastname: { header: '{s name="column/last_name"}{/s}', renderer: 'htmlEncode' },
                zipcode: { header: '{s name="zip_code"}{/s}', renderer: 'htmlEncode' },
                city: { header: '{s name="city"}{/s}', renderer: 'htmlEncode' },
                countryName: { header: '{s name="column/country"}{/s}' },
                firstLogin: { header: '{s name="first_login"}{/s}', renderer: this.dateRenderer },
                lastLogin: { header: '{s name="lastLogin"}{/s}', renderer: this.dateRenderer },
                accountMode: { header: '{s name="column/accountMode"}{/s}', renderer: this.accountModeRenderer },
                lockedUntil: { header: '{s name="lockedUntil"}{/s}', renderer: this.dateRenderer },
                birthday: { header: '{s name="birthday"}{/s}' }
            }
        };
    },

    initComponent: function() {
        var me = this;

        me.salutationStore = Ext.create('Shopware.apps.Base.store.Salutation').load({
            callback: function () {
                me.getView().refresh();
                me.setLoading(false);
            }
        });

        me.callParent(arguments);
    },

    salutationRenderer: function(value) {
        var me = this;
        if (me.salutationStore.count() === 0) {
            me.setLoading(true);
            return '';
        }
        return this.salutationStore.getByKey(value);
    },

    accountModeRenderer: function (value) {
        if (value) {
            return '{s name="accountModeGuest"}{/s}';
        }

        return '{s name="accountModeNormal"}{/s}';
    },

    mailRenderer: function(value) {
        value = Ext.util.Format.htmlEncode(value);
        return Ext.String.format('<a href="mailto:[0]" data-qtip="[1]">[0]</a>', value, Ext.String.htmlEncode(value));
    },

    _onEdit: function(view, rowIndex, colIndex, item, opts, record) {
        this.fireEvent('edit', record);
    },

    onAddItem: function(view, rowIndex, colIndex, item, opts, record) {
        this.fireEvent('create', record);
    },

    dateRenderer: function (value) {
        if (value && value instanceof Date) {
            if (value.getTime() > 0) {
                return Ext.Date.format(value, Ext.Date.defaultFormat)
            }
        }

        return '';
    }
});
// {/block}
