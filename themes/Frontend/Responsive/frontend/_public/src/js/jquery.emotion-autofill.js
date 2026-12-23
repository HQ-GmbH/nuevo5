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
 * Button "load more articles" of a shopping world whose free areas are filled automatically
 * (widgets/emotion/index.tpl, block "widgets/emotion/index/autofill_more").
 *
 * The button moves out of the world, because the world has a fixed height in the mode "resize". A click adds another
 * ".emotion--wrapper" before the button; swEmotionLoader loads the articles, builds their grid and follows the changes
 * of the viewport. The address of the next part comes with the response.
 *
 * Accessibility: nothing is loaded without a click; the status stays in the document and is read out (WCAG 4.1.3);
 * after loading the first new article gets the focus, or the status if there is none (WCAG 2.4.3). Whoever went on to
 * another part of the page meanwhile stays there.
 */
;(function ($) {
    'use strict';

    var moreSelector = '[data-emotion-autofill="true"]',
        partAttribute = 'data-autofill-part';

    $.plugin('swEmotionAutofill', {

        defaults: {
            /**
             * Address of the next part
             */
            url: '',

            /**
             * Numbers of the devices on which the world is shown, as in "data-availableDevices"
             */
            devices: '',

            textLoading: '',

            /**
             * Contains "%d" for the number of articles
             */
            textLoaded: '',
            textLoadedOne: '',
            textEnd: '',
            textError: '',

            buttonSelector: '.emotion--autofill-button',
            statusSelector: '.emotion--autofill-status',
            elementSelector: '.emotion--element',

            /**
             * Wrapper of the shopping world to which the button belongs
             */
            $wrapper: null
        },

        init: function () {
            var me = this;

            // Without conversion: "0" and "0,1" have to stay texts
            me.applyDataAttributes(false, ['$wrapper']);

            me.$button = me.$el.find(me.opts.buttonSelector);
            me.$status = me.$el.find(me.opts.statusSelector);
            me.$part = null;
            me.isLoading = false;

            me.registerEvents();
        },

        registerEvents: function () {
            var me = this;

            me._on(me.$button, 'click', $.proxy(me.onClick, me));

            $.subscribe(me.getEventName('plugin/swEmotionLoader/onLoadEmotionFinished'), $.proxy(me.onLoaded, me));
            $.subscribe(me.getEventName('plugin/swEmotionLoader/onLoadEmotionFailed'), $.proxy(me.onFailed, me));
            $.subscribe(me.getEventName('plugin/swEmotionLoader/onShowEmotion'), $.proxy(me.onToggle, me, true));
            $.subscribe(me.getEventName('plugin/swEmotionLoader/onHideEmotion'), $.proxy(me.onToggle, me, false));

            $.publish('plugin/swEmotionAutofill/onRegisterEvents', [me]);
        },

        onClick: function () {
            var me = this,
                loader;

            if (me.isLoading) {
                return;
            }

            me.isLoading = true;
            // The button keeps the focus, so it is not disabled
            // "aria-busy" only at the button: a busy area around the status would keep it back
            me.$button.attr({ 'aria-busy': 'true', 'aria-disabled': 'true' });
            me.$status.text(me.opts.textLoading);

            if (me.$part) {
                // The last attempt failed
                loader = me.$part.data('plugin_swEmotionLoader');
                loader.loadEmotion();
                return;
            }

            me.$part = $('<div>', { 'class': 'emotion--wrapper' })
                .attr('data-controllerUrl', me.opts.url)
                .attr('data-availableDevices', me.opts.devices)
                .attr('data-ajax', 'true')
                .attr(partAttribute, 'true')
                .insertBefore(me.$el);
            me.$part.swEmotionLoader();

            $.publish('plugin/swEmotionAutofill/onLoad', [me, me.$part]);
        },

        onLoaded: function (event, loader) {
            var me = this,
                $part = me.$part,
                takeFocus = me.isLoading && me.hasFocus(),
                $link,
                $next,
                count;

            if (!me.isCurrentPart(loader)) {
                return;
            }

            count = $part.find(me.opts.elementSelector).length;
            $next = $part.find(moreSelector);
            me.opts.url = $next.attr('data-url') || '';
            $next.remove();

            me.$part = null;
            me.stopLoading(count === 1 ? me.opts.textLoadedOne : me.opts.textLoaded.replace('%d', count));
            $link = $part.find(me.opts.elementSelector).find('a[href]').first();
            if (takeFocus && $link.length) {
                $link.trigger('focus');
            }
            if (!me.opts.url) {
                me.removeButton();
            }

            $.publish('plugin/swEmotionAutofill/onLoaded', [me, $part, count]);
        },

        onFailed: function (event, loader, xhr) {
            var me = this;

            if (!me.isCurrentPart(loader)) {
                return;
            }

            if (xhr && xhr.status === 404) {
                me.end(loader);
            } else {
                me.stopLoading(me.opts.textError);
            }

            $.publish('plugin/swEmotionAutofill/onFailed', [me, xhr]);
        },

        /**
         * Meanwhile there are fewer articles.
         */
        end: function (loader) {
            var me = this;

            // The loader must not ask again when the viewport changes
            loader.availableDevices = [];
            loader.$el.remove();
            me.$part = null;
            me.stopLoading(me.opts.textEnd);
            me.removeButton();
        },

        /**
         * Whether the focus is still at the button. Some browsers do not focus a button that is clicked, nothing has the
         * focus then.
         */
        hasFocus: function () {
            var active = document.activeElement;

            return !active || active === document.body || active === this.$button.get(0);
        },

        /**
         * The focus must not get lost together with the button.
         */
        removeButton: function () {
            var me = this;

            if (me.$button.is(document.activeElement)) {
                me.$status.attr('tabindex', '-1').trigger('focus');
            }
            me.$button.remove();
        },

        /**
         * The button is only visible together with its shopping world.
         */
        onToggle: function (visible, event, loader) {
            var me = this;

            // The loader hides a wrapper after an empty response, without any other event
            if (!visible && me.isLoading && me.isCurrentPart(loader) && loader.isLoading === false) {
                me.end(loader);
                return;
            }

            if (me.opts.$wrapper && loader.$el.is(me.opts.$wrapper)) {
                me.$el.css('display', visible ? '' : 'none');
            }
        },

        isCurrentPart: function (loader) {
            return !!this.$part && loader.$el.is(this.$part);
        },

        stopLoading: function (text) {
            var me = this;

            me.isLoading = false;
            me.$button.removeAttr('aria-busy aria-disabled');
            me.$status.text(text);
        },

        destroy: function () {
            var me = this;

            $.unsubscribe(me.getEventName('plugin/swEmotionLoader/onLoadEmotionFinished'));
            $.unsubscribe(me.getEventName('plugin/swEmotionLoader/onLoadEmotionFailed'));
            $.unsubscribe(me.getEventName('plugin/swEmotionLoader/onShowEmotion'));
            $.unsubscribe(me.getEventName('plugin/swEmotionLoader/onHideEmotion'));

            me._destroy();
        }
    });

    $.subscribe('plugin/swEmotionLoader/onInitEmotion', function (event, loader) {
        var $more;

        // The button of a further part is taken over by the one that loaded it
        if (loader.$el.is('[' + partAttribute + ']')) {
            return;
        }

        $more = loader.$el.find(moreSelector);
        if ($more.length) {
            $more.insertAfter(loader.$el).swEmotionAutofill({ $wrapper: loader.$el });
        }
    });
}(jQuery));
