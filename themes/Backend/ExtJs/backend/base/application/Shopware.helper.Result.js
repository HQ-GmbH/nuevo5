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

/**
 * Answers of the server which report a failure, and deleting several records with one message at the end.
 */
//{block name="backend/component/helper/result"}
Ext.define('Shopware.helper.Result', {
    singleton: true,

    /**
     * Reason of a failure as given by the server. It is plain text: createGrowlMessage(), Ext.Msg and other places which
     * take HTML need it encoded with Ext.String.htmlEncode().
     *
     * @param { Ext.data.Operation|XMLHttpRequest|Object } source - operation, response of Ext.Ajax or decoded answer
     * @param { String } fallback - returned when the server gives no reason
     * @returns { String }
     */
    getMessage: function(source, fallback) {
        var answer = source || {},
            keys = [ 'message', 'errorMsg', 'error', 'msg' ],
            message, i;

        if (Ext.isFunction(answer.wasSuccessful)) {
            if (Ext.isString(answer.getError()) && answer.getError() !== '') {
                return answer.getError();
            }
            answer = answer.response || {};
        }
        if (Ext.isString(answer.responseText)) {
            answer = Ext.decode(answer.responseText, true) || {};
        }

        for (i = 0; i < keys.length; i++) {
            message = answer[keys[i]];
            if (Ext.isString(message) && message !== '') {
                return message;
            }
        }

        return fallback || '';
    },

    /**
     * Whether an answer of Ext.Ajax reports success. Answers without "success" or without JSON are failures.
     *
     * @param { XMLHttpRequest } response
     * @returns { Boolean }
     */
    isSuccessful: function(response) {
        var answer = Ext.decode(response && response.responseText || '', true);

        // Some actions answer with the id of the stored record
        return !!answer && !!answer.success && answer.success !== 'false';
    },

    /**
     * Deletes the records one by one and calls back once, after the last answer.
     *
     * @param { Ext.data.Model[] } records
     * @param { Function } callback - function(failed, message): records which are still there and the first reason
     * @param { Object } scope
     */
    destroyAll: function(records, callback, scope) {
        var me = this,
            queue = Ext.Array.clone(records),
            failed = [],
            message = '';

        var next = function() {
            var record = queue.shift();

            if (!record) {
                Ext.callback(callback, scope || me, [ failed, message ]);
                return;
            }

            record.destroy({
                callback: function(model, operation) {
                    if (!operation.wasSuccessful()) {
                        failed.push(record);
                        message = message || me.getMessage(operation);
                    }
                    next();
                }
            });
        };

        next();
    }
});
//{/block}
