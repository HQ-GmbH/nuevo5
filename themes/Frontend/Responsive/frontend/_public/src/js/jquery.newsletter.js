/* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-22; see CHANGELOG.md and the Git history for details. */
(function ($) {
    'use strict';

    $.plugin('swNewsletter', {

        defaults: {
            unsubscribeCaptchaRequired: false,

            captchaSelector: 'input[name="sCaptcha"]',

            captchaFormSelector: '.newsletter--captcha-form',

            checkMailSelector: '.newsletter--checkmail',

            additionalFormSelector: '.newsletter--additional-form',

            privacySelector: '.privacy-information',

            formSelector: 'form',

            submitButtonSelector: 'button[type=submit]'
        },

        init: function () {
            var me = this;

            me.applyDataAttributes();

            me.$checkMail = me.$el.find(me.opts.checkMailSelector);
            me.$addionalForm = me.$el.find(me.opts.additionalFormSelector);
            me.$captchaForm = me.$el.find(me.opts.captchaFormSelector);
            // Already there without the picture of the captcha
            me.$captchaField = me.$captchaForm.find(me.opts.captchaSelector);
            me.$privacy = me.$el.find(me.opts.privacySelector);
            me.$privacyCheckbox = me.$privacy.find('input[type="checkbox"][required]');
            me.$form = me.$el.find(me.opts.formSelector);

            me._on(me.$checkMail, 'change', $.proxy(me.refreshAction, me));
            $.subscribe(me.getEventName('plugin/swCaptcha/onSendRequestSuccess'), $.proxy(me.onCaptchaLoaded, me));

            me._on(me.$form, 'submit', $.proxy(me.submit, me));

            $.publish('plugin/swNewsletter/onRegisterEvents', [me]);

            me.$checkMail.trigger('change');
        },

        refreshAction: function (event) {
            var me = this,
                $el = $(event.currentTarget),
                val = $el.val();

            if (val === '-1') {
                me.$addionalForm.hide();
                // Consent is needed to subscribe only
                me.$privacy.hide();
                me.$privacyCheckbox.prop('required', false).removeAttr('aria-required');
                if (!me.opts.unsubscribeCaptchaRequired) {
                    me.$captchaForm.hide();
                    if (me.$captchaField) {
                        me.$captchaField.prop('required', false);
                        me.$captchaField.removeAttr('aria-required');
                    }
                }
            } else {
                me.$addionalForm.show();
                me.$privacy.show();
                me.$privacyCheckbox.prop('required', true).attr('aria-required', 'true');
                if (!me.opts.unsubscribeCaptchaRequired) {
                    me.$captchaForm.show();
                    if (me.$captchaField) {
                        me.$captchaField.attr('required', true);
                        me.$captchaField.attr('aria-required', true);
                    }
                }
            }

            $.publish('plugin/swNewsletter/onRefreshAction', [me]);
        },

        submit: function() {
            var me = this;

            me.$el.find(me.opts.submitButtonSelector).attr('disabled', 'disabled').addClass('disabled');
        },

        onCaptchaLoaded: function () {
            var me = this;
            me.$captchaField = me.$captchaForm.find(me.opts.captchaSelector);
            me.$checkMail.trigger('change');
        },

        destroy: function () {
            this._destroy();
        }
    });
}(jQuery));
