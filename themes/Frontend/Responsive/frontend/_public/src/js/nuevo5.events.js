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
 * Native events of the storefront on document, prefix "nuevo5:". They tell plugins about changes of the page without
 * jQuery and stay when jQuery goes; list and rules: docs/handbuch/storefront-ereignisse.md.
 *
 * The details contain plain data and DOM elements only, never jQuery objects or plugin instances. This helper is
 * internal, plugins only listen to the events.
 */
(function (window, document) {
    'use strict';

    window.nuevo5Events = {

        /**
         * @param {String} name - without the prefix
         * @param {Object} detail - plain data and DOM elements
         */
        dispatch: function (name, detail) {
            document.dispatchEvent(new window.CustomEvent('nuevo5:' + name, { detail: detail }));
        },

        /**
         * The content of the element is about to be replaced or removed.
         *
         * @param {HTMLElement|undefined} element
         * @param {String} area
         */
        beforeReplace: function (element, area) {
            if (element) {
                this.dispatch('before-replace', { element: element, area: area });
            }
        },

        /**
         * The new content is in the page and the components of the theme are set up.
         *
         * @param {HTMLElement|undefined} element
         * @param {String} area
         */
        afterReplace: function (element, area) {
            if (element) {
                this.dispatch('after-replace', { element: element, area: area });
            }
        }
    };
})(window, document);
