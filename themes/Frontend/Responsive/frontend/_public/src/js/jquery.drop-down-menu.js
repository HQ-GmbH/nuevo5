/* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. */
(function($) {
    'use strict';

    $.plugin('swDropdownMenu', {

        defaults: {
            activeCls: 'js--is--dropdown-active',
            preventDefault: true,
            closeOnBody: true,
            blockedElements: '.service--link, .compare--list, .compare--entry, .compare--group-list a,' +
            '.compare--link, .btn--item-delete, .compare--icon-remove, .navigation--link, ' +
            '.blocked--link'
        },

        init: function () {
            var me = this;

            me._on(me.$el, 'touchstart click', $.proxy(me.onClickMenu, me));
            // nuevo5 (R5, WCAG 2.1.1): Escape closes the menu and returns the focus to its trigger.
            me._on(me.$el, 'keydown', $.proxy(me.onKeyDown, me));

            $.publish('plugin/swDropdownMenu/onRegisterEvents', [me]);
        },

        onClickMenu: function (event) {
            var me = this;

            me.applyDataAttributes();
            if ($(event.target).is(me.opts.blockedElements)) {
                return;
            }

            if (me.opts.preventDefault) {
                event.preventDefault();
            }

            me.$el.toggleClass(me.opts.activeCls);
            me.updateExpanded();

            if (me.opts.closeOnBody) {
                event.stopPropagation();
                $('body').on(me.getEventName('touchstart click'), $.proxy(me.onClickBody, me));
            }

            $.publish('plugin/swDropdownMenu/onClickMenu', [me, event]);
        },

        onClickBody: function(event) {
            var me = this;

            if ($(event.target).is(me.opts.blockedElements)) {
                return;
            }

            event.preventDefault();

            $('body').off(me.getEventName('touchstart click'));

            me.$el.removeClass(me.opts.activeCls);
            me.updateExpanded();

            $.publish('plugin/swDropdownMenu/onClickBody', [me, event]);
        },

        /**
         * Keeps aria-expanded of the trigger (if the menu has one) in sync with the open state.
         */
        updateExpanded: function () {
            var me = this;

            me.$el.find('[aria-expanded]').first().attr('aria-expanded', me.$el.hasClass(me.opts.activeCls) ? 'true' : 'false');
        },

        onKeyDown: function (event) {
            var me = this;

            if (event.key !== 'Escape' || !me.$el.hasClass(me.opts.activeCls)) {
                return;
            }

            me.$el.removeClass(me.opts.activeCls);
            me.updateExpanded();
            $('body').off(me.getEventName('touchstart click'));
            me.$el.find('[aria-expanded]').first().trigger('focus');
        },

        destroy: function () {
            var me = this;

            me._destroy();
        }
    });
})(jQuery);
