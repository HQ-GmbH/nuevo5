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
 *  - $.a11y.addDescription($field, id), $.a11y.removeDescription($field, id): parts of aria-describedby.
 */
;(function ($) {
    'use strict';

    var fieldCounter = 0;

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
     * Element the error text follows: the frame of a select, the label of a checkbox, the group of a date.
     */
    function getErrorAnchor($field) {
        var $group = $field.closest('.register--birthdate, .profile--birthdate'),
            $label;

        if ($group.length) {
            return $group.children().last();
        }

        if ($field.is('[type="checkbox"], [type="radio"]')) {
            $label = $field.closest('.checkbox').length ? $field.closest('.checkbox') : $field;

            return $label.siblings('label').length ? $label.siblings('label').last() : $label;
        }

        return $field.closest('.select-field, .js--fancy-select, .flatpickr-wrapper').length
            ? $field.closest('.select-field, .js--fancy-select, .flatpickr-wrapper').last()
            : $field;
    }

    $.extend($.a11y, {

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
        // WCAG 4.1.2: the address windows have no title, so their first heading names the dialog.
        $.subscribe('plugin/swModal/onOpen', function (event, modal) {
            var $box = modal._$modalBox,
                $heading;

            if ($box.attr('aria-labelledby') || $box.attr('aria-label')) {
                return;
            }

            $heading = modal._$content.find('h1, h2, h3, [role="heading"], .panel--title').filter(function () {
                return $.trim($(this).text()).length > 0;
            }).first();

            if ($heading.length) {
                $heading.attr('id', $heading.attr('id') || 'modal--heading');
                $box.attr('aria-labelledby', $heading.attr('id'));
            }
        });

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
    });
})(jQuery);
