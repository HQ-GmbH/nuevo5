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
 */

/** @lends Ext.String */
//{block name="extjs/overrides/string"}
Ext.override(Ext.String, {
    /**
     * @var DOMParser _domParser
     */
    _domParser: new DOMParser(),

    /**
     * Return the text content of the element
     *
     * @returns string
     */
    getText: function(value) {
        var me = this;

        if (!value) {
            return '';
        }

        var elementNodes = me._domParser
            .parseFromString(Ext.String.format('<div>[0]</div>', value), "text/html")
            .documentElement
            .querySelectorAll('div');

        return me._getText(elementNodes);
    },

    /**
     * Elements that messages and titles may contain; of all others only the text remains.
     */
    _simpleElements: ('a abbr article b big blockquote br button caption center cite code col colgroup dd del div dl dt em fieldset figcaption figure font ' +
        'footer h1 h2 h3 h4 h5 h6 header hr i iframe img input ins kbd label legend li mark ol option p picture pre q s section select small ' +
        'source span strike strong sub sup table tbody td textarea tfoot th thead time tr tt u ul video').split(' '),

    /**
     * Markup for messages and titles: formatting and links stay, scripts and event attributes do not.
     *
     * @param { String } value
     * @returns { String }
     */
    simpleHtml: function(value) {
        var me = this, body;

        if (typeof value !== 'string' || value.indexOf('<') === -1) {
            return value;
        }

        body = me._domParser.parseFromString('<!DOCTYPE html><body>' + value, 'text/html').body;
        Ext.Array.each(Array.prototype.slice.call(body.querySelectorAll('*')), function(element) {
            if (me._simpleElements.indexOf(element.nodeName.toLowerCase()) === -1) {
                element.parentNode.replaceChild(document.createTextNode(element.textContent), element);
                return;
            }
            Ext.Array.each(Array.prototype.slice.call(element.attributes), function(attribute) {
                var name = attribute.name.toLowerCase(),
                    // Browsers skip control characters and spaces in the scheme of an address
                    address = attribute.value.replace(/[\u0000-\u0020]/g, '').toLowerCase(),
                    isAddress = ['href', 'src', 'action', 'formaction'].indexOf(name) !== -1;

                if (/^on/.test(name) || name === 'srcdoc' || (isAddress && /^[a-z][a-z0-9+.\-]*:/.test(address) &&
                    !/^(https?|mailto|tel|blob):|^data:image\/(png|jpe?g|gif|webp);/.test(address))) {
                    element.removeAttribute(attribute.name);
                }
            });
        });

        return body.innerHTML;
    },

    /**
     * Utility function for retrieving the text value of an array of DOM nodes
     *
     * @param { Array|Element } elem
     * @private
     */
    _getText: function(elem) {
        var node,
            ret = '',
            i = 0,
            nodeType = elem.nodeType;

        if (!nodeType) {
            while ((node = elem[i++])) {
                ret += this._getText(node);
            }
        } else if (nodeType === 1 || nodeType === 9 || nodeType === 11) {
            if (typeof elem.textContent === 'string') {
                return elem.textContent;
            } else {
                for (elem = elem.firstChild; elem; elem = elem.nextSibling) {
                    ret += this._getText(elem);
                }
            }
        } else if (nodeType === 3 || nodeType === 4) {
            return elem.nodeValue;
        }

        return ret;
    }
});
//{/block}