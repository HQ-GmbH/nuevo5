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
 * Accessibility of forms, address windows and the mobile search (docs/ROADMAP.md, R5; WCAG 2.1 AA).
 *
 *  - $.a11y.setFieldError($field, message): error text directly at the field, linked with aria-describedby, as in
 *    frontend/_includes/form_field_error.tpl (WCAG 3.3.1).
 *  - $.a11y.getFieldLabel($field): name of the field for a message.
 *  - $.a11y.clearFieldError($field): removes the text and the state again.
 *  - $.a11y.afterClick(callback): changes the height of a form only after the click that took the focus away.
 *  - $.a11y.addDescription($field, id), $.a11y.removeDescription($field, id): parts of aria-describedby.
 */
;(function ($) {
    'use strict';

    var fieldCounter = 0,
        isMouseDown = false,
        waiting = [];

    // Capture phase: before the field loses the focus and even if a plugin stops the event.
    document.addEventListener('mousedown', function () {
        isMouseDown = true;
    }, true);
    ['mouseup', 'dragend', 'keydown'].forEach(function (name) {
        document.addEventListener(name, function () {
            isMouseDown = false;
            // After the click that belongs to this mouse button
            window.setTimeout(function () {
                waiting.splice(0).forEach(function (callback) {
                    callback();
                });
            }, 0);
        }, true);
    });

    function getDescriptions($field) {
        return ($field.attr('aria-describedby') || '').split(/\s+/).filter(Boolean);
    }

    function getLabel($field) {
        var id = $field.attr('id'),
            ids = ($field.attr('aria-labelledby') || '').split(/\s+/).filter(Boolean),
            text = '';

        if (ids.length) {
            text = ids.map(function (labelId) {
                return $(document.getElementById(labelId)).text();
            }).join(' ');
        } else if ($field.attr('aria-label')) {
            text = $field.attr('aria-label');
        } else if (id) {
            text = $('label').filter(function () {
                return this.htmlFor === id;
            }).first().text();
        }

        // Without the star of required fields; the text of a checkbox can be a whole paragraph.
        text = $.trim(text.replace(/\*/g, '').replace(/\s+/g, ' '));

        return text.length > 80 ? text.substr(0, 80) + '…' : text;
    }

    /**
     * Element the error text follows: the frame of a select, the label of a checkbox, the group of a date. In the
     * consents of the checkout checkbox and label are in two columns.
     */
    function getErrorAnchor($field) {
        var $group = $field.closest('.register--birthdate, .profile--birthdate'),
            $label;

        if ($group.length) {
            return $group.children().last();
        }

        if ($field.closest('.row--tos').length) {
            $label = $field.closest('.row--tos').find('label').filter(function () {
                return this.htmlFor === $field.attr('id');
            });

            if ($label.length) {
                return $label.last();
            }
        }

        if ($field.is('[type="checkbox"], [type="radio"]')) {
            $label = $field.closest('.checkbox').length ? $field.closest('.checkbox') : $field;

            return $label.siblings('label').length ? $label.siblings('label').last() : $label;
        }

        return $field.closest('.select-field, .js--fancy-select, .flatpickr-wrapper').length
            ? $field.closest('.select-field, .js--fancy-select, .flatpickr-wrapper').last()
            : $field;
    }

    /**
     * Marks a consent of the checkout (terms, services, digital goods) that was not given, or removes the mark.
     */
    function markConsent(field, isInvalid) {
        var $field = $(field),
            $row = $field.closest('.row--tos');

        $row.toggleClass('has--error', isInvalid);
        $row.find('label').toggleClass('has--error', isInvalid);

        if (isInvalid) {
            $.a11y.setFieldError($field, $.a11y.snippet('checkboxRequired', 'Please tick this box to continue.'));
        } else {
            $.a11y.clearFieldError($field);
        }
    }

    function isConsent(field) {
        return $(field).is('#confirm--form .row--tos input[type="checkbox"]');
    }

    // Capture phase: "invalid" does not bubble. The text at the checkbox replaces the balloon of the browser, which would
    // cover it; without the balloon the browser neither sets the focus nor scrolls to the field.
    document.addEventListener('invalid', function (event) {
        var field = event.target;

        if (isConsent(field)) {
            event.preventDefault();
            markConsent(field, true);

            if (field.form.querySelector('input:invalid, select:invalid, textarea:invalid') === field) {
                field.focus({ preventScroll: true });
                window.scroll(0, $(field).offset().top - (window.innerHeight / 2));
            }
        }
    }, true);

    document.addEventListener('change', function (event) {
        if (isConsent(event.target) && event.target.checked) {
            markConsent(event.target, false);
        }
    });

    $.extend($.a11y, {

        /**
         * A field loses the focus while the mouse button goes down. If a text appears or disappears at this moment, the
         * button under the pointer moves away and the click is lost, so the change waits until the click is done.
         *
         * @param {Function} callback
         */
        afterClick: function (callback) {
            if (isMouseDown || waiting.length) {
                waiting.push(callback);
            } else {
                callback();
            }
        },

        /**
         * Name of a form field for a message.
         *
         * @param {jQuery} $field
         * @returns {String}
         */
        getFieldLabel: getLabel,

        addDescription: function ($field, id) {
            var ids = getDescriptions($field);

            if (ids.indexOf(id) === -1) {
                $field.attr('aria-describedby', ids.concat(id).join(' '));
            }
        },

        removeDescription: function ($field, id) {
            var ids = getDescriptions($field).filter(function (current) {
                return current !== id;
            });

            $field.attr('aria-describedby', ids.length ? ids.join(' ') : null);
        },

        /**
         * @param {jQuery} $field
         * @param {String} [message] without a message the field is only marked as invalid
         */
        setFieldError: function ($field, message) {
            var id = $field.attr('id'),
                errorId,
                $error;

            $field.attr('aria-invalid', 'true');

            if (!message) {
                return;
            }

            if (!id) {
                fieldCounter += 1;
                id = 'a11y--field-' + fieldCounter;
                $field.attr('id', id);
            }

            errorId = id + '--error';
            $error = $(document.getElementById(errorId));

            // A message of the server stays, it says more than the general text.
            if (!$error.length) {
                $error = $('<span>', { 'class': 'field--error', 'id': errorId, 'data-client-error': 'true' }).append(
                    $('<i>', { 'class': 'icon--cross', 'aria-hidden': 'true' }),
                    $('<span>', { 'class': 'field--error-prefix', 'text': $.a11y.snippet('fieldErrorPrefix', 'Error:') }),
                    document.createTextNode(' '),
                    $('<span>', { 'class': 'field--error-text' })
                ).insertAfter(getErrorAnchor($field));
            }

            $error.find('.field--error-text').text(message);
            $.a11y.addDescription($field, errorId);
        },

        /**
         * @param {jQuery} $field
         */
        clearFieldError: function ($field) {
            $field.each(function (i, el) {
                var $el = $(el),
                    errorId = el.id + '--error',
                    $error = el.id ? $(document.getElementById(errorId)) : $(),
                    // The message of the server is out of date as soon as the value was changed.
                    isChanged = !$el.is('input:not([type="checkbox"]), textarea') || el.value !== el.defaultValue;

                if (!isChanged && $error.length && !$error.attr('data-client-error')) {
                    return;
                }

                $error.remove();
                $el.removeAttr('aria-invalid');
                $.a11y.removeDescription($el, errorId);
            });
        }
    });

    $(function () {
        // WCAG 4.1.2: state of the button that shows the search on small screens.
        function updateSearchToggle(event, plugin) {
            plugin.$toggleSearchBtn.attr('aria-expanded', plugin.$el.hasClass(plugin.opts.activeCls) ? 'true' : 'false');
        }

        $.subscribe('plugin/swSearch/onOpenMobileSearch', updateSearchToggle);
        $.subscribe('plugin/swSearch/onCloseMobileSearch', updateSearchToggle);
        $('.entry--search > .entry--trigger').each(function () {
            $(this).attr({
                'role': 'button',
                'aria-expanded': $(this).closest('.entry--search').hasClass('is--active') ? 'true' : 'false'
            });
        });

        // WCAG 3.3.1: the server has rejected the order, e.g. without the consent to the terms.
        var $invalid = $('#confirm--form [aria-invalid="true"]:visible').first();

        if ($invalid.length) {
            window.scroll(0, $invalid.offset().top - (window.innerHeight / 2));
            $invalid.trigger('focus');
        }
    });
})(jQuery);
