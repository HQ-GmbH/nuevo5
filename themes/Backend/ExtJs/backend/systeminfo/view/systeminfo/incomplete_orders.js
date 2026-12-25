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

//{namespace name="backend/systeminfo/view"}

/**
 * Orders whose saving was aborted, with a link to each order. Hidden if there are none.
 */
//{block name="backend/systeminfo/view/systeminfo/incomplete_orders"}
Ext.define('Shopware.apps.Systeminfo.view.systeminfo.IncompleteOrders', {
    extend: 'Ext.container.Container',
    alias: 'widget.systeminfo-main-incomplete-orders',
    hidden: true,
    style: 'margin: 15px;',

    snippets: {
        text: '{s name="orders/incomplete"}These orders are incomplete because saving them was aborted. They may have been paid nevertheless: compare the transaction number with your payment provider, then complete or cancel the order. The log of the shop names the cause.{/s}',
        order: '{s name="orders/order"}Order [0] of [1]{/s}',
        transaction: '{s name="orders/transaction"}Transaction number{/s}',
        reasons: {
            no_items: '{s name="orders/no_items"}No items{/s}',
            no_address: '{s name="orders/no_address"}Billing address is missing{/s}'
        }
    },

    initComponent: function () {
        var me = this;

        me.callParent(arguments);
        Ext.Ajax.request({
            url: '{url controller="Systeminfo" action="getIncompleteOrders"}',
            success: function (response) {
                var orders = (Ext.JSON.decode(response.responseText, true) || {}).data || [];

                if (me.isDestroyed || orders.length === 0) {
                    return;
                }
                me.add(Shopware.Notification.createBlockMessage(me.snippets.text, 'error'));
                me.add(Ext.Array.map(orders, me.createRow, me));
                me.show();
            }
        });
    },

    createRow: function (order) {
        var me = this,
            text = [me.snippets.reasons[order.reason] || order.reason];

        if (order.transactionId) {
            text.push(me.snippets.transaction + ' ' + order.transactionId);
        }

        return {
            xtype: 'container',
            layout: 'hbox',
            margin: '5 0 0 0',
            items: [{
                xtype: 'button',
                cls: 'small',
                text: Ext.String.htmlEncode(Ext.String.format(me.snippets.order, order.number, order.orderTime)),
                handler: function () {
                    Shopware.app.Application.addSubApplication({
                        name: 'Shopware.apps.Order',
                        params: {
                            orderId: order.id
                        }
                    });
                }
            }, {
                xtype: 'component',
                margin: '5 0 0 10',
                html: Ext.String.htmlEncode(text.join(', '))
            }]
        };
    }
});
//{/block}
