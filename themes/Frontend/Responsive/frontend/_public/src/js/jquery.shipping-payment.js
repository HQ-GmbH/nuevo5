/* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-24; see CHANGELOG.md and the Git history for details. */
(function($) {
    'use strict';

    $.plugin('swShippingPayment', {

        defaults: {

            formSelector: '#shippingPaymentForm',

            radioSelector: 'input.auto_submit[type=radio]',

            submitSelector: 'input[type=submit]',

            totalSelector: '.entry--total .entry--value'
        },

        /**
         * Plugin constructor.
         */
        init: function () {
            var me = this;

            me.applyDataAttributes();
            me.registerEvents();
        },

        /**
         * Registers all necessary event listener.
         */
        registerEvents: function () {
            var me = this;

            me.$el.on('change', me.opts.radioSelector, $.proxy(me.onInputChanged, me));

            $.publish('plugin/swShippingPayment/onRegisterEvents', [me]);
        },

        /**
         * Called on change event of the radio fields.
         */
        onInputChanged: function () {
            var me = this,
                form = me.$el.find(me.opts.formSelector),
                url = form.attr('action'),
                data = form.serialize() + '&isXHR=1';

            // Quick changes: only the answer to the last request closes the loading indicator and announces the total.
            me._pendingRequests = (me._pendingRequests || 0) + 1;

            $.publish('plugin/swShippingPayment/onInputChangedBefore', [me]);

            $.loadingIndicator.open();

            $.ajax({
                type: 'POST',
                url: url,
                data: data,
                success: function(res) {
                    var focused = me.getFocusedField(),
                        previous = me.getSelection(),
                        isLast = --me._pendingRequests === 0;

                    window.nuevo5Events.beforeReplace(me.$el[0], 'shipping-payment');

                    me.$el.empty().html(res);
                    me.$el.find('input[type="submit"][form], button[form]').swFormPolyfill();
                    if (isLast) {
                        $.loadingIndicator.close();
                    }
                    window.picturefill();
                    me.restoreFocus(focused);

                    $.publish('plugin/swShippingPayment/onInputChanged', [me]);

                    window.nuevo5Events.afterReplace(me.$el[0], 'shipping-payment');
                    me.dispatchChanges(previous);

                    if (isLast) {
                        me.announceTotal();
                    }
                },
                error: function () {
                    if (--me._pendingRequests === 0) {
                        $.loadingIndicator.close();
                    }
                }
            });
        },

        /**
         * Payment and shipping method as rendered by the server, not the current choice in the form.
         *
         * @returns {{payment: (String|null), shipping: (String|null)}}
         */
        getSelection: function () {
            var $radios = this.$el.find('input[type=radio]').filter(function () {
                return this.defaultChecked;
            });

            return {
                payment: $radios.filter('[name="payment"]').val() || null,
                shipping: $radios.filter('[name="sDispatch"]').val() || null
            };
        },

        /**
         * Tells which method the server has changed; a new payment method can change the shipping method as well.
         *
         * @param {{payment: (String|null), shipping: (String|null)}} previous
         */
        dispatchChanges: function (previous) {
            var current = this.getSelection();

            $.each(['payment', 'shipping'], function (index, type) {
                if (current[type] !== previous[type]) {
                    window.nuevo5Events.dispatch(type + '-changed', { id: current[type], previousId: previous[type] });
                }
            });
        },

        /**
         * @returns {{id: String, name: String, value: String}|null} the focused field, if it is about to be replaced
         */
        getFocusedField: function () {
            var active = document.activeElement;

            if (!active || !$.contains(this.$el[0], active)) {
                return null;
            }

            return { id: active.id, name: active.name, value: active.value };
        },

        /**
         * WCAG 2.4.3: the same field again, otherwise the selected method.
         *
         * @param {{id: String, name: String, value: String}|null} focused
         */
        restoreFocus: function (focused) {
            var $fields,
                $sameName,
                candidates;

            if (!focused) {
                return;
            }

            $fields = this.$el.find('input, select, textarea, button, a');
            $sameName = $fields.filter(function () {
                return focused.name && this.name === focused.name;
            });

            candidates = [].concat(
                $fields.filter(function () {
                    return focused.id && this.id === focused.id;
                }).get(),
                $sameName.filter(function () {
                    return this.value === focused.value;
                }).get(),
                $sameName.filter(':checked').get(),
                $fields.filter('[name="payment"]:checked').get()
            );

            $.a11y.focusFirst(candidates);
        },

        /**
         * WCAG 4.1.3: the new total for screen readers.
         */
        announceTotal: function () {
            var total = this.$el.find(this.opts.totalSelector).first().text();

            if ($.trim(total)) {
                $.a11y.announce($.a11y.snippet('checkoutTotal').replace('%s', function () {
                    return total;
                }));
            }
        },

        /**
         * Destroy method of the plugin.
         * Removes attached event listener.
         */
        destroy: function() {
            var me = this;

            me.$el.off('change', me.opts.radioSelector);

            me._destroy();
        }
    });
})(jQuery);
