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
 * Loads flatpickr (vendors/js/flatpickr) only when a page needs a calendar.
 *
 * - The page contains a date field: the file is loaded beside the start of the page, and jQuery waits with its "ready"
 *   functions, so all plugins start in the usual order.
 * - Something else uses flatpickr (a date field that comes later, a plugin): the first access to one of its names loads
 *   the file synchronously. So "flatpickr(…)", "$(…).flatpickr(…)" and "new Flatpickr(…)" work as if it was always there.
 * - A script after this one sets its own flatpickr: its functions stay. A flatpickr from before gives way, as it did when
 *   the theme contained the library.
 * - If the file cannot be loaded, the names are undefined and nothing asks for it again on this page.
 */
(function (window, document, $) {
    'use strict';

    var libraryPath = 'themes/Frontend/Responsive/frontend/_public/vendors/js/flatpickr/flatpickr.min.js',
        mainScript = document.currentScript || document.getElementById('main-script'),
        names = [
            [window, ['flatpickr', 'Flatpickr', '_flatpickr']],
            [$.fn, ['flatpickr']],
            [window.HTMLElement.prototype, ['flatpickr']],
            [window.HTMLCollection.prototype, ['flatpickr']],
            [window.NodeList.prototype, ['flatpickr']],
            [window.Date.prototype, ['fp_incr', 'fp_isUTC', 'fp_toUTC']]
        ],
        earlier = [],
        hasFailed = false,
        isLoaded = false;

    function eachName(callback) {
        names.forEach(function (entry) {
            entry[1].forEach(function (name) {
                callback(entry[0], name);
            });
        });
    }

    /**
     * Address with the version of the theme, from datepicker-config.tpl. Templates that do not know it yet: beside the
     * compiled script of the theme.
     */
    function getUrl() {
        var match;

        if (window.datePickerLibrary) {
            return window.datePickerLibrary;
        }

        match = /^(.*\/)web\/cache\/(\d*)[^/]*$/.exec((mainScript && mainScript.src) || '');

        return match ? match[1] + libraryPath + '?' + match[2] : '/' + libraryPath;
    }

    function isEarlier(object, name, value) {
        return earlier.some(function (entry) {
            return entry[0] === object && entry[1] === name && entry[2] === value;
        });
    }

    function run(code) {
        var own = [],
            currentJQuery = window.jQuery;

        if (isLoaded) {
            return;
        }
        isLoaded = true;

        // What a plugin has set in the meantime counts more, as if it had been set after flatpickr was loaded.
        eachName(function (object, name) {
            var property = Object.getOwnPropertyDescriptor(object, name);

            if (property && property.get) {
                delete object[name];
            } else if (property && !isEarlier(object, name, property.value)) {
                own.push([object, name, property.value]);
            }
        });

        // The library adds itself to the global jQuery. That has to be the one of the theme, even if a plugin has replaced it.
        window.jQuery = $;
        $.globalEval(code + '\n//# sourceURL=flatpickr.min.js', { nonce: (mainScript && mainScript.nonce) || undefined });
        window.jQuery = currentJQuery;

        own.forEach(function (entry) {
            entry[0][entry[1]] = entry[2];
        });
    }

    function load(async, callback) {
        var request = new window.XMLHttpRequest();

        function onEnd() {
            if (request.status === 200) {
                run(request.responseText);
            } else {
                hasFailed = true;
                window.console.error('flatpickr could not be loaded: ' + getUrl());
            }
            if (callback) {
                callback();
            }
        }

        if (async) {
            request.onloadend = onEnd;
        }
        try {
            request.open('GET', getUrl(), async);
            if (async) {
                // The other plugins of the page wait for the answer
                request.timeout = 10000;
            }
            request.send();
        } catch (error) {
            // A failed synchronous request throws, status is 0 then.
        }
        if (!async) {
            onEnd();
        }
    }

    eachName(function (object, name) {
        var property = Object.getOwnPropertyDescriptor(object, name);

        // Global functions of a script tag before this one: they cannot become a getter, the library overwrites them.
        if (property && !property.configurable) {
            earlier.push([object, name, property.value]);
            return;
        }

        Object.defineProperty(object, name, {
            configurable: true,
            enumerable: false,
            get: function () {
                if (!isLoaded && !hasFailed) {
                    load(false);
                }

                return isLoaded ? object[name] : undefined;
            },
            set: function (value) {
                Object.defineProperty(this || window, name, { value: value, writable: true, enumerable: true, configurable: true });
            }
        });
    });

    if (document.querySelector('[data-datepicker="true"]')) {
        $.holdReady(true);
        load(true, function () {
            $.holdReady(false);
        });
    }
})(window, document, jQuery);
