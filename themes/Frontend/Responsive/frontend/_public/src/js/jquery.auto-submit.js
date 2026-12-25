/* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. */
(function($) {
    'use strict';

    /**
     * Shopware Auto Submit Plugin
     *
     * @example
     *
     * HTML:
     *
     * <form method="GET" action="URL">
     *     <input type="checkbox" name="item1" value="1" data-auto-submit="true" />
     *     <input type="radio" name="item2" value="2" data-auto-submit="true" />
     *     <select name="item3" data-auto-submit="true">
     *         <option value="opt1" selected="selected">My option 1</option>
     *         <option value="opt2">My option 2</option>
     *         <option value="opt3">My option 3</option>
     *     </select>
     * </form>
     *
     * JS:
     *
     * $('form *[data-auto-submit="true"]').autoSubmit();
     *
     * If you now change either an input or an option in the select, the form will be submitted.
     *
     */
    $.plugin('swAutoSubmit', {

        defaults: {

            /**
             * Decide if loading indicator is shown until the form is submitted.
             *
             * @property loadingindicator
             * @type {Boolean}
             */
            loadingindicator: true
        },

        /**
         * Default plugin initialisation function.
         * Registers an event listener on the change event.
         * When it's triggered, the parent form will be submitted.
         *
         * @public
         * @method init
         */
        init: function () {
            var me = this;

            me.applyDataAttributes();

            me.$form = $(me.$el.parents('form')[0]);

            // Will be automatically removed when destroy() is called.
            me._on(me.$el, 'change', $.proxy(me.onChange, me));

            if (me.$el.is('select')) {
                me._on(me.$el, 'keydown', $.proxy(me.onKeyDown, me));
                me._on(me.$el, 'blur', $.proxy(me.submitPending, me));
            }

            $.publish('plugin/swAutoSubmit/onRegisterEvents', [me]);
        },

        /**
         * nuevo5 (R5, WCAG 3.2.2): in a closed select every arrow key is a change. The form is then only submitted
         * with Enter or when the field is left, otherwise nothing but the next option could be reached.
         */
        onKeyDown: function (event) {
            var me = this;

            if (event.key === 'Enter' && me.isPending) {
                event.preventDefault();
                me.submitPending();
                return;
            }

            if (event.altKey || event.key === 'Enter' || event.key === ' ' || event.key === 'Tab') {
                return;
            }

            // The change follows directly after the key; a selection in the open list comes later.
            me.isStepping = true;
            window.setTimeout(function () {
                me.isStepping = false;
            }, 0);
        },

        onChange: function () {
            var me = this;

            if (!me.isStepping) {
                me.isPending = false;
                me.onChangeSelection();
                return;
            }

            if (!me.isPending) {
                $.a11y.announce($.a11y.snippet('selectConfirm', ''));
            }
            me.isPending = true;
        },

        submitPending: function () {
            var me = this;

            if (me.isPending) {
                me.isPending = false;
                me.onChangeSelection();
            }
        },

        onChangeSelection: function () {
            var me = this;

            if (me.opts.loadingindicator) {
                $.loadingIndicator.open({
                    closeOnClick: false
                });
            }

            $.publish('plugin/swAutoSubmit/onChangeSelection', [me]);
            me.$form.submit();
        }
    });
})(jQuery);
