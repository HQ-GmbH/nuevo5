/* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. */
$.plugin('swNotificationMessageClose', {

    defaults: {
        /**
         * @var selector for notification
         */
        notificationSelector: '.alert',

        /**
         * @var called url when x is pressed
         */
        link: ''
    },

    init: function () {
        this.applyDataAttributes();

        this.$alert = this.$el.closest(this.opts.notificationSelector);

        $.a11y.button(this.$el);
        this._on(this.$el, 'click', $.proxy(this.closeMessage, this));
    },

    closeMessage: function (event) {
        event.preventDefault();

        $.post(this.opts.link);
        this.$alert.fadeOut();
    }
});
