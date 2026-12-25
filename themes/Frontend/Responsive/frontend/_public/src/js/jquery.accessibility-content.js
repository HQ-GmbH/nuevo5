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
 * Accessibility of the content elements (docs/ROADMAP.md, R5; WCAG 2.1 AA): sliders, image gallery, shopping worlds,
 * tabs, collapsible panels, category menu on small screens, comparison and lightbox.
 *
 * Helpers for the plugins (and for plugins of others):
 *  - $.a11y.format(key, values, fallback): text with "%s" from window.a11ySnippets.
 *  - $.a11y.button($el, label): lets an element that is no <button> behave like one for keyboard and screen reader.
 *  - $.a11y.keepFocus($elements, callback): moves the focus on when the callback hides the focused control.
 *  - $.a11y.pauseControl($el, options): button that stops automatic movement (WCAG 2.2.2).
 *  - $.a11y.focusRegion($el, name): focus on an area that is no control itself (new content, target of a jump).
 *
 * Class names, options and events of the plugins stay as they are.
 */
;(function ($, window, document) {
    'use strict';

    var reducedMotion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

    $.extend($.a11y, {

        /**
         * @returns {Boolean}
         */
        prefersReducedMotion: function () {
            return !!(reducedMotion && reducedMotion.matches);
        },

        /**
         * @param {String} key
         * @param {Array} values replace "%s" one after the other
         * @param {String} fallback
         * @returns {String}
         */
        format: function (key, values, fallback) {
            var text = $.a11y.snippet(key, fallback);

            $.each(values, function (i, value) {
                text = text.replace('%s', function () {
                    return value;
                });
            });

            return $.trim(text);
        },

        /**
         * True if the element has the focus and the browser shows it, i.e. after using the keyboard.
         *
         * @param {HTMLElement} el
         * @returns {Boolean}
         */
        isKeyboardFocus: function (el) {
            try {
                return el.matches(':focus-visible');
            } catch (e) {
                return el === document.activeElement;
            }
        },

        /**
         * @param {jQuery} $el
         * @param {String} [label] name for screen readers, if the element has no text of its own
         * @returns {jQuery}
         */
        button: function ($el, label) {
            $el.each(function (i, el) {
                var $button = $(el);

                if (label) {
                    $button.attr('aria-label', label);
                }

                if ($button.is('button, input') || $button.data('a11y-button')) {
                    return;
                }

                $button.data({
                    'a11y-button': true,
                    'a11y-role': $button.attr('role') || null,
                    'a11y-level': $button.attr('aria-level') || null
                }).attr({ 'role': 'button', 'aria-level': null });
                if (!$button.is('a[href]')) {
                    $button.attr('tabindex', '0');
                }

                $button.on('keydown.a11yButton', function (event) {
                    if (event.target !== el || !$.a11y.isActivationKey(event)) {
                        return;
                    }

                    event.preventDefault();
                    el.click();
                });
            });

            return $el;
        },

        /**
         * @param {jQuery} $el
         * @returns {jQuery}
         */
        removeButton: function ($el) {
            $el.each(function (i, el) {
                var $button = $(el);

                if ($button.data('a11y-button')) {
                    // A heading becomes a heading again
                    $button.off('keydown.a11yButton').removeAttr('tabindex').attr({
                        'role': $button.data('a11y-role') || null,
                        'aria-level': $button.data('a11y-level') || null
                    });
                    $button.removeData('a11y-button a11y-role a11y-level');
                }
            });

            return $el;
        },

        /**
         * Runs the callback; if it hides the focused control, the first visible one of the others gets the focus.
         *
         * @param {jQuery[]} controls
         * @param {Function} callback
         */
        keepFocus: function (controls, callback) {
            var active = document.activeElement,
                hadFocus = controls.some(function ($control) {
                    return $control[0] === active;
                });

            callback();

            if (hadFocus && !$(active).is(':visible')) {
                $.a11y.focusFirst(controls.map(function ($control) {
                    return $control[0];
                }));
            }
        },

        /**
         * Focuses an area without adding it to the Tab order. The name is read out on arrival.
         *
         * @param {jQuery} $el
         * @param {String} [name]
         */
        focusRegion: function ($el, name) {
            if (!$el.length) {
                return;
            }

            if (!$el.is('a[href], button, input, select, textarea, [tabindex]')) {
                $el.attr('tabindex', '-1');
            }
            if (name) {
                $el.attr({ 'role': $el.attr('role') || 'group', 'aria-label': name });
            }

            $el[0].focus({ preventScroll: true });
        },

        /**
         * Button that stops and continues automatic movement. The movement also rests while an element inside has the
         * keyboard focus, and it only starts on request when the visitor prefers reduced motion.
         *
         * @param {jQuery} $el moving element, gets the button as its first child
         * @param {Object} options
         * @param {Function} options.start
         * @param {Function} options.stop
         * @returns {{isPaused: Function, destroy: Function}}
         */
        pauseControl: function ($el, options) {
            var stopped = $.a11y.prefersReducedMotion(),
                focused = false,
                $button = $('<button>', {
                    'type': 'button',
                    'class': 'a11y--pause'
                });

            function update() {
                $button
                    .toggleClass('is--stopped', stopped)
                    .attr('aria-label', stopped
                        ? $.a11y.snippet('motionStart', 'Start automatic movement')
                        : $.a11y.snippet('motionStop', 'Stop automatic movement'));
            }

            function isPaused() {
                return stopped || focused;
            }

            update();
            $button.on('click', function (event) {
                event.preventDefault();
                stopped = !stopped;
                // Started on request: the button itself keeps the focus and must not hold the movement.
                focused = false;
                update();
                options[stopped ? 'stop' : 'start']();
            });

            // Not a part of the slide: no dragging and no lightbox when the button is pressed.
            $button.on('mousedown touchstart', function (event) {
                event.stopPropagation();
            });

            $el.addClass('has--pause').prepend($button);
            $el.on('focusin.a11yPause', function (event) {
                if (event.target !== $button[0] && $.a11y.isKeyboardFocus(event.target) && !focused) {
                    focused = true;
                    options.stop();
                }
            });
            $el.on('focusout.a11yPause', function (event) {
                if (focused && !(event.relatedTarget && $.contains($el[0], event.relatedTarget))) {
                    focused = false;
                    if (!stopped) {
                        options.start();
                    }
                }
            });

            return {
                isPaused: isPaused,
                destroy: function () {
                    $button.remove();
                    $el.removeClass('has--pause').off('.a11yPause');
                }
            };
        }
    });

    /**
     * Tabs (swTabMenu) as in the ARIA pattern: one stop with Tab, the arrow keys change the tab (WCAG 2.1.1, 4.1.2).
     */
    function updateTabs(menu) {
        menu.$tabs.each(function (i, el) {
            var active = i === menu._index;

            $(el).attr({
                'aria-selected': active ? 'true' : 'false',
                'tabindex': active ? '0' : '-1'
            });
        });
    }

    function onTabKey(menu, event) {
        var step = { ArrowRight: 1, ArrowLeft: -1, Home: 0, End: 0 }[event.key],
            $visible = menu.$tabs.filter(':visible'),
            position = $visible.index(event.currentTarget),
            next;

        if (event.key === ' ') {
            event.preventDefault();
            event.currentTarget.click();
            return;
        }

        if (step === undefined || position < 0) {
            return;
        }

        event.preventDefault();
        next = step ? (position + step + $visible.length) % $visible.length : (event.key === 'Home' ? 0 : $visible.length - 1);
        menu.changeTab(menu.$tabs.index($visible[next]));
        $visible[next].focus();
    }

    function setupTabs(menu) {
        if (!menu.$tabs || !menu.$tabs.length || menu.$tabs.length !== menu.$container.length) {
            return;
        }

        menu.a11yTabs = true;
        menu.$tabContainer.attr('role', 'tablist');
        menu.$tabs.each(function (i, el) {
            var $tab = $(el),
                $panel = menu.$container.eq(i),
                id = $tab.attr('id') || 'tab--' + menu.getEventName('link-' + i).replace(/[^A-Za-z0-9_-]/g, '-'),
                panelId = $panel.attr('id') || id + '--panel';

            $tab.attr({ 'id': id, 'role': 'tab', 'aria-controls': panelId });
            $panel.attr({ 'id': panelId, 'role': 'tabpanel', 'aria-labelledby': id });
        });
        menu.$tabs.on('keydown.a11yTabs', function (event) {
            onTabKey(menu, event);
        });
        updateTabs(menu);
    }

    function removeTabs(menu) {
        if (!menu.a11yTabs) {
            return;
        }

        menu.a11yTabs = false;
        menu.$tabContainer.removeAttr('role');
        menu.$tabs.off('keydown.a11yTabs').removeAttr('role aria-selected aria-controls tabindex');
        menu.$container.removeAttr('role aria-labelledby');
    }

    $.a11y.tabs = { setup: setupTabs, update: updateTabs, remove: removeTabs };

    $(function () {
        var compareName = '',
            menuTrigger = null;

        // WCAG 4.1.3: the comparison changes in the top bar, far away from the button.
        $.subscribe('plugin/swProductCompareAdd/onAddArticleCompareSuccess', function (event, plugin, clickEvent, data) {
            if (String(data).indexOf('data-max-reached="true"') === -1) {
                $.a11y.announce($.a11y.snippet('compareAdded', ''));
            }
        });

        // WCAG 2.4.3: the menu with the pressed button closes, the dialog returns the focus to the trigger of the menu.
        $.subscribe('plugin/swProductCompareMenu/onStartCompareBefore', function (event, plugin) {
            $(plugin.opts.compareMenuSelector).find('[aria-expanded]').first().trigger('focus');
        });

        // WCAG 4.1.3: the text of the button changes for a moment only.
        $.subscribe('plugin/swAjaxWishlist/onTriggerRequestFinished', function (event, plugin, $target) {
            $.a11y.announce($target.attr('data-text') || plugin.opts.text);
        });

        // WCAG 2.4.3, 4.1.3: the pressed button disappears together with its entry.
        $.subscribe('plugin/swProductCompareMenu/onDeleteItem', function (event, plugin, clickEvent) {
            var $entry = $(clickEvent.currentTarget).closest(plugin.opts.compareEntrySelector),
                $next = $entry.next(plugin.opts.compareEntrySelector);

            $next = $next.length ? $next : $entry.prev(plugin.opts.compareEntrySelector);
            compareName = $.trim($entry.find('.compare--link').text());

            if ($next.length) {
                $next.find(plugin.opts.deleteCompareItemSelector).trigger('focus');
                $.a11y.announce($.a11y.format('compareRemoved', [compareName], ''));
            }
        });

        function onCompareEmpty(event, plugin) {
            if (!$(plugin.opts.compareMenuSelector).hasClass(plugin.opts.hiddenCls)) {
                return;
            }
            if (!document.activeElement || document.activeElement === document.body) {
                $.a11y.getFocusable($('.top-bar--navigation')).first().trigger('focus');
            }
            $.a11y.announce($.a11y.snippet('compareEmpty', ''));
        }

        $.subscribe('plugin/swProductCompareMenu/onDeleteItemSuccess', onCompareEmpty);
        $.subscribe('plugin/swProductCompareMenu/onDeleteCompareSuccess', onCompareEmpty);

        // WCAG 2.4.3, 4.1.3: the category menu on small screens replaces its content when a level is opened.
        function focusCategoryMenu(event, plugin) {
            var $overlay = $(plugin.opts.overlaySelector).last();

            $.a11y.focusRegion($overlay, $.trim($overlay.find('.category--headline').first().text()));
        }

        $.subscribe('plugin/swSubCategoryNav/onClickForwardButton', function (event, plugin, clickEvent) {
            if ($.contains(plugin.$sidebarWrapper[0], clickEvent.currentTarget)) {
                menuTrigger = clickEvent.currentTarget;
            }
        });
        $.subscribe('plugin/swSubCategoryNav/onSlideIn', focusCategoryMenu);
        $.subscribe('plugin/swSubCategoryNav/onSlideOut', focusCategoryMenu);
        $.subscribe('plugin/swSubCategoryNav/onSlideToMainMenu', function (event, plugin) {
            $.a11y.focusFirst([menuTrigger, $.a11y.getFocusable(plugin.$sidebarWrapper)[0]].filter(Boolean));
        });

        // WCAG 2.4.3: a jump to the reviews also moves the keyboard to their tab.
        $.subscribe('plugin/swJumpToTab/onClick', function () {
            $('[data-tabName="rating"]').filter('[role="tab"]').first().trigger('focus');
        });

        // WCAG 2.4.3: after a jump within the page the keyboard continues at its target.
        $.subscribe('plugin/swScrollAnimate/onClickElement', function (event, plugin) {
            if (plugin.$targetEl && plugin.$targetEl.length) {
                $.a11y.focusRegion(plugin.$targetEl.first());
            }
        });
    });
})(jQuery, window, document);
