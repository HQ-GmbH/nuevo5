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
 * Accessibility helpers of the storefront (docs/ROADMAP.md, R5; WCAG 2.1 AA).
 *
 *  - $.a11y.announce(text): status message for screen readers in the live region "#a11y--status"
 *    (frontend/index/index.tpl, WCAG 4.1.3), e.g. "added to the cart" or the number of products after filtering.
 *  - $.a11y.getFocusable($container): visible, focusable elements of a container.
 *  - $.a11y.trapFocus($container, event): keeps the Tab key inside a dialog (WCAG 2.4.3).
 *  - After loading a page with an error summary of a form ([data-error-summary]) the summary gets the focus
 *    (WCAG 3.3.1), so that keyboard and screen reader users find the errors first.
 *
 * Texts come from window.a11ySnippets (frontend/index/index.tpl, namespace "frontend/index/accessibility").
 * The dialog behaviour of the off-canvas menus is part of jquery.off-canvas-menu.js; in Phase F it moves into the
 * Vue components (docs/ROADMAP.md).
 */
;(function ($, window, document) {
    'use strict';

    var focusableSelector = [
        'a[href]',
        'area[href]',
        'button:not([disabled])',
        'input:not([disabled]):not([type="hidden"])',
        'select:not([disabled])',
        'textarea:not([disabled])',
        'iframe',
        '[tabindex]:not([tabindex="-1"])',
        '[contenteditable="true"]'
    ].join(','),
        announceTimer = null;

    function isVisible(el) {
        var style;

        if (!el.offsetWidth && !el.offsetHeight && !el.getClientRects().length) {
            return false;
        }

        style = window.getComputedStyle(el);

        return style.visibility !== 'hidden' && style.display !== 'none';
    }

    $.a11y = {

        /**
         * Texts for scripts, see frontend/index/index.tpl.
         *
         * @param {String} key
         * @param {String} fallback
         * @returns {String}
         */
        snippet: function (key, fallback) {
            var snippets = window.a11ySnippets || {};

            return (typeof snippets[key] === 'string' && snippets[key].length) ? snippets[key] : (fallback || '');
        },

        /**
         * Announces a status message in the polite live region. The region is emptied first, so that the same text
         * is announced again (e.g. adding the same product twice).
         *
         * @param {String} text
         */
        announce: function (text) {
            var $region = $('#a11y--status');

            text = $.trim(String(text || '').replace(/\s+/g, ' '));
            if (!text) {
                return;
            }

            if (!$region.length) {
                $region = $('<div>', {
                    'id': 'a11y--status',
                    'class': 'a11y--live-region',
                    'role': 'status',
                    'aria-live': 'polite',
                    'aria-atomic': 'true'
                }).appendTo('body');
            }

            $region.text('');
            window.clearTimeout(announceTimer);
            announceTimer = window.setTimeout(function () {
                $region.text(text);
            }, 100);

            $.publish('plugin/a11y/onAnnounce', [text]);
        },

        /**
         * @param {jQuery} $container
         * @returns {jQuery} visible, focusable elements in DOM order
         */
        getFocusable: function ($container) {
            return $container.find(focusableSelector).filter(function () {
                return isVisible(this);
            });
        },

        /**
         * Keeps the focus inside the container when Tab or Shift+Tab is pressed (focus trap of a modal dialog).
         *
         * @param {jQuery} $container
         * @param {jQuery.Event} event keydown event
         */
        trapFocus: function ($container, event) {
            var $focusable,
                first,
                last,
                active = document.activeElement;

            if (event.key !== 'Tab' && event.keyCode !== 9) {
                return;
            }

            $focusable = this.getFocusable($container);

            if (!$focusable.length) {
                event.preventDefault();
                $container.trigger('focus');
                return;
            }

            first = $focusable.get(0);
            last = $focusable.get($focusable.length - 1);

            if (event.shiftKey && (active === first || active === $container.get(0) || !$.contains($container.get(0), active))) {
                event.preventDefault();
                last.focus();
                return;
            }

            if (!event.shiftKey && (active === last || !$.contains($container.get(0), active))) {
                event.preventDefault();
                first.focus();
            }
        },

        /**
         * Name of a control for a dialog label: aria-label, title or the visible text.
         *
         * @param {jQuery} $el
         * @returns {String}
         */
        getName: function ($el) {
            var name = $el.attr('aria-label') || $el.attr('title') || $el.text();

            return $.trim(String(name || '').replace(/\s+/g, ' '));
        },

        /**
         * Activates an element with the keys Enter and Space, for elements that behave like buttons but are no
         * <button> (role="button").
         *
         * @param {jQuery.Event} event keydown event
         * @returns {Boolean} true if the key activates the element
         */
        isActivationKey: function (event) {
            var key = event.key;

            return key === 'Enter' || key === ' ' || key === 'Spacebar' || event.keyCode === 13 || event.keyCode === 32;
        }
    };

    $(function () {
        // WCAG 3.3.1: after a submit with errors, the error summary above the form gets the focus.
        var $summary = $('[data-error-summary="true"]').filter(function () {
            return isVisible(this);
        }).first();

        if ($summary.length) {
            $summary.trigger('focus');
        }

        // WCAG 4.1.3: announce "added to the cart" (off-canvas cart and modal mode of swAddArticle).
        $.subscribe('plugin/swAddArticle/onAddArticle', function (event, plugin, response) {
            var text = $('<div>').append($.parseHTML(String(response || ''))).find('.alert.is--success .alert--content, .alert.is--info .alert--content').first().text();

            $.a11y.announce(text || $.a11y.snippet('cartAdded', ''));
        });

        // WCAG 2.4.3 and 4.1.3: the variant switch (swAjaxVariant) replaces the buy box including the selection, so
        // the focus would fall back to the page. Put it back on the same selection field and announce price and
        // delivery time of the new variant.
        var variantField = null;

        $.subscribe('plugin/swAjaxVariant/onChange', function (event, plugin, values, $target) {
            var field = $target && $target.length ? $target[0] : null,
                active = document.activeElement;

            // Only when the selection had the keyboard focus (not after a click elsewhere on the page).
            variantField = field && field.name && active && $(active).closest('.configurator--form').length ? field.name : null;
        });

        $.subscribe('plugin/swAjaxVariant/onRequestData', function () {
            var $fields, $field, text;

            if (variantField) {
                $fields = $('.configurator--form [name]').filter(function () {
                    return this.name === variantField;
                });
                $field = $fields.filter(':checked');
                $field = $field.length ? $field.first() : $fields.first();

                if ($field.length) {
                    $field.trigger('focus');
                }
            }
            variantField = null;

            text = [
                $('.product--buybox .product--price.price--default .price--content').first().text(),
                $('.product--buybox .delivery--information .delivery--text').first().text()
            ].join(' ');
            $.a11y.announce(text);
        });

        // WCAG 4.1.3: number of products after changing a filter.
        $.subscribe('plugin/swListingActions/onGetFilterResultFinished', function (event, plugin, response) {
            var template = $.a11y.snippet('filterResults', '');

            if (!response || typeof response.totalCount === 'undefined' || isNaN(response.totalCount) || !template) {
                return;
            }

            $.a11y.announce(template.replace('%s', response.totalCount));
        });
    });
})(jQuery, window, document);
