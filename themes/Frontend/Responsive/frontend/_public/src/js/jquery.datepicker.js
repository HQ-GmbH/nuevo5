/* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. */
(function ($, window) {
    /**
     * Global date picker component.
     * Renders a calender dialog to select a single date, multiple dates or a date range.
     * Is used on an input element which holds the value of the picker.
     * By default there will be generated a display value field and a hidden input field.
     * The display value field holds the alternate date format for better usability.
     */
    $.plugin('swDatePicker', {

        defaults: {

            /**
             * Modes:
             * single - A single date selection
             * multiple - Select multiple dates in one picker
             * range - Select a date range in one picker
             */
            mode: 'single',

            /**
             * If true, dates will be parsed, formatted, and displayed in UTC.
             * Pre loading date strings with timezones is recommended but not necessary.
             */
            utc: false,

            /**
             * Wrap: see https://chmln.github.io/flatpickr/options/
             */
            wrap: false,

            /**
             * Position the calendar inside the wrapper and next to the input element.
             */
            static: false,

            /**
             * Enables week numbers
             */
            weekNumbers: false,

            /**
             * Allow manual datetime input
             */
            allowInput: false,

            /**
             * Clicking on input opens the date picker.
             * Disable if you wish to open the calendar manually with the open() method.
             */
            clickOpens: true,

            /**
             * Display time picker in 24 hour mode
             */
            time_24hr: true,

            /**
             * Enables the time picker functionality
             */
            enableTime: false,

            /**
             * Set to true to hide the calendar.
             * Use for a time picker along with enableTime.
             */
            noCalendar: false,

            /**
             * More date format chars at https://chmln.github.io/flatpickr/#dateformat
             */
            dateFormat: 'Y-m-d',

            /**
             * The date format for the time.
             * Is added to dateFormat when enableTime option is set to true.
             */
            timeFormat: ' H:i:S',

            /**
             * Hides the original input and creates a new one for a different display value.
             */
            altInput: true,

            /**
             * The name attribute of an additional input field for storing the single start value of a range.
             * Only working with mode "range".
             */
            rangeStartInput: null,

            /**
             * The name attribute of an additional input field for storing the single end value of a range.
             * Only working with mode "range".
             */
            rangeEndInput: null,

            /**
             * The created altInput element will have this class.
             */
            altInputClass: 'flatpickr-input form-control input',

            /**
             * Used as the displayed value when altInput is set to true.
             */
            altFormat: 'F j, Y',

            /**
             * Used as the displayed value when altInput is set to true.
             */
            altTimeFormat: ' - H:i',

            /**
             * Format of the names of the days for screen readers. By default the weekday and altFormat.
             */
            ariaDateFormat: null,

            /**
             * Define the symbol which is used to separate multiple dates.
             * Only necessary for mode "multiple".
             * The default separator of the flatpickr is ";".
             */
            multiDateSeparator: null,

            /**
             * Either a date string or a date object.
             * Used for initial value.
             */
            defaultDate: null,

            /**
             * The minimum date that user can pick (inclusive).
             */
            minDate: null,

            /**
             * The maximum date that user can pick (inclusive).
             */
            maxDate: null,

            /**
             * Define an array of dates which can be selected.
             * You can also pass a coma separated list via data attribute.
             * All other dates are disabled.
             */
            enabledDates: null,

            /**
             * Date parser that transforms a given string to a date object.
             */
            parseDate: null,

            /**
             * Submit the parent form of the date picker input on date change.
             */
            autoSubmit: false
        },

        init: function (el, options) {
            var me = this,
                globalConfig = window.datePickerGlobalConfig || {};

            /**
             * The defaults are additionally set by global configs including localization.
             */
            me.opts = $.extend({}, me.defaults, globalConfig, options);

            me.applyDataAttributes(true);

            /**
             * Holds the suspend events status.
             */
            me.suspended = false;

            me.opts.ariaDateFormat = me.opts.ariaDateFormat || 'l, ' + me.opts.altFormat;

            /**
             * Fix for the flatpickr plugin to handle datetime formatting correctly.
             */
            if (me.opts.enableTime) {
                me.opts.dateFormat = me.opts.dateFormat + me.opts.timeFormat;
                me.opts.altFormat = me.opts.altFormat + me.opts.altTimeFormat;
            }

            /**
             * On range mode the min and max values can be stored separately in additional hidden inputs.
             */
            if (me.opts.mode === 'range' && me.opts.rangeStartInput !== null) {
                me.$rangeStartInput = $('[name="' + me.opts.rangeStartInput + '"]');
            }

            if (me.opts.mode === 'range' && me.opts.rangeEndInput !== null) {
                me.$rangeEndInput = $('[name="' + me.opts.rangeEndInput + '"]');
            }

            me.initFlatpickr();
            me.registerEvents();

            $.publish('plugin/swDatePicker/onInit', [me]);
        },

        /**
         * Prepares the config for the flatpickr plugin and initializes it.
         */
        initFlatpickr: function () {
            var me = this,
                config = $.extend({}, me.opts);

            // Set basic value
            me.currentValue = me.$el.val();

            /**
             * Convert the initial value to flatpickr friendly format if custom separator is used.
             */
            if (me.opts.mode === 'multiple' && me.opts.multiDateSeparator !== null) {
                me.$el.val(me.convertMultiSeparatorToFlatpickr(me.$el.val()));
            }

            /**
             * Prepares the enabled dates.
             * You can also pass a coma separated list via data attribute.
             */
            if (me.opts.enabledDates !== null) {
                if (typeof me.opts.enabledDates === 'string') {
                    me.opts.enabledDates = me.opts.enabledDates.split(',');
                }

                config.enable = me.opts.enabledDates;
            }

            /**
             * Event handler api of the flatpickr plugin.
             */
            config.onReady = $.proxy(me.onPickerReady, me);
            config.onChange = $.proxy(me.onPickerChange, me);
            config.onOpen = $.proxy(me.onPickerOpen, me);
            config.onClose = $.proxy(me.onPickerClose, me);
            config.onDayCreate = [].concat(config.onDayCreate || [], $.proxy(me.onDayCreate, me));
            config.onMonthChange = [].concat(config.onMonthChange || [], $.proxy(me.onMonthChange, me));
            config.onYearChange = [].concat(config.onYearChange || [], $.proxy(me.onMonthChange, me));

            // Without the library (loading failed) the field stays a text field and the other plugins still start.
            me.flatpickr = $.fn.flatpickr ? me.$el.flatpickr(config) : me.createEmptyPicker();
            me.initAccessibility();

            /**
             * Convert value to custom separator after flatpickr was integrated.
             */
            if (me.opts.mode === 'multiple' && me.opts.multiDateSeparator !== null) {
                me.$el.val(me.convertMultiSeparator(me.$el.val()));
            }

            /**
             * Set the flatpickr range value from the separate min and max inputs.
             */
            if (me.opts.mode === 'range') {
                me.setDatePickerValFromInputs();
                me.setStartInputVal();
                me.setEndInputVal();
            }

            $.publish('plugin/swDatePicker/onInitFlatpickr', [me, me.flatpickr, config]);
        },

        createEmptyPicker: function () {
            var me = this,
                picker = { selectedDates: [], config: {}, isMobile: true, mobileInput: me.$el[0] };

            picker.formatDate = function (date) {
                return date;
            };
            $.each(['open', 'close', 'clear', 'set', 'setDate', 'redraw', 'destroy'], function (i, method) {
                picker[method] = $.noop;
            });

            return picker;
        },

        registerEvents: function () {
            var me = this;

            me._on(me.$el, 'clear', $.proxy(me.onInputClear, me));
            me._on(me.$el, 'change', $.proxy(me.onInputChange, me));

            if (me.$rangeStartInput) {
                me._on(me.$rangeStartInput, 'clear', $.proxy(me.onRangeInputClear, me, me.$rangeStartInput));
                me._on(me.$rangeStartInput, 'change', $.proxy(me.onInputChange, me));
            }

            if (me.$rangeEndInput) {
                me._on(me.$rangeEndInput, 'clear', $.proxy(me.onRangeInputClear, me, me.$rangeEndInput));
                me._on(me.$rangeEndInput, 'change', $.proxy(me.onInputChange, me));
            }

            $.subscribe(me.getEventName('plugin/swOffcanvasMenu/onCloseMenu'), $.proxy(me.close, me));
            $.subscribe(me.getEventName('plugin/swOffcanvasMenu/onBeforeOpenMenu'), $.proxy(me.close, me));

            $.publish('plugin/swDatePicker/onRegisterEvents', [me]);
        },

        open: function () {
            var me = this;

            me.flatpickr.open();
        },

        close: function () {
            var me = this;

            me.flatpickr.close();
        },

        onInputClear: function () {
            var me = this;

            me.flatpickr.clear();

            $.publish('plugin/swDatePicker/onInputClear', [me]);
        },

        /**
         * Prevents change events on the inputs when events are suspended.
         */
        onInputChange: function (event) {
            var me = this;

            if (me.suspended) {
                event.preventDefault();
                event.stopPropagation();
                return false;
            }

            $.publish('plugin/swDatePicker/onInputChange', [me]);
        },

        /**
         * Clears the separate range input fields and resets the picker values.
         * Especially used via the clear event by the filter facets.
         */
        onRangeInputClear: function ($input) {
            var me = this;

            $input.val('');
            me.$el.trigger('change');

            me.setDatePickerValFromInputs();

            $.publish('plugin/swDatePicker/onRangeInputClear', [me]);
        },

        onPickerReady: function () {
            var me = this;

            $.publish('plugin/swDatePicker/onPickerReady', [me]);
        },

        onPickerChange: function () {
            var me = this;

            if (me.opts.mode === 'range') {
                me.setStartInputVal();
                me.setEndInputVal();
            }

            /**
             * Convert value to custom separator.
             */
            if (me.opts.mode === 'multiple' && me.opts.multiDateSeparator !== null) {
                me.$el.val(me.convertMultiSeparator(me.$el.val()));
            }

            $.publish('plugin/swDatePicker/onPickerChange', [me]);
        },

        onPickerOpen: function () {
            var me = this;

            me.currentValue = me.$el.val();
            me.updateExpanded(true);

            $.publish('plugin/swDatePicker/onPickerOpen', [me]);
        },

        onPickerClose: function () {
            var me = this;

            /**
             * Submits the parent form when the autoSubmit option is set.
             */
            if (me.opts.autoSubmit && me.currentValue !== me.$el.val()) {
                me.$el.parents('form').submit();
            }

            me.updateExpanded(false);

            // nuevo5 (R5, WCAG 2.4.3): with the keyboard the focus returns to the field instead of getting lost.
            if (!me.usesKeyboard) {
                me.$el.parent().find('input.flatpickr-input').blur();
            } else if (me.isInCalendar(document.activeElement)) {
                me.focusInput();
            }

            $.publish('plugin/swDatePicker/onPickerClose', [me]);
        },

        /**
         * nuevo5 (R5, WCAG 2.1.1, 2.4.3, 4.1.2): the calendar as a dialog that is used with the keyboard. The field
         * opens it with arrow down, Enter or Space; inside, the arrow keys move by day and week, Home and End within
         * the week, Page up and Page down by month (with Shift by year), Enter or Space selects, Escape closes.
         */
        initAccessibility: function () {
            var me = this,
                fp = me.flatpickr,
                id = 'datepicker--' + me.getEventName('calendar').replace(/[^A-Za-z0-9_-]/g, '-'),
                input;

            if (!fp || !$.a11y) {
                return;
            }

            if (fp.isMobile) {
                // Native date field of the device; flatpickr gives it a positive tabindex and no name.
                fp.mobileInput.removeAttribute('tabindex');
                me.copyName(fp.mobileInput);
                return;
            }

            input = fp._input;
            me.copyName(input);

            fp.calendarContainer.id = id;
            $(fp.calendarContainer).attr({
                'role': 'dialog',
                'aria-label': $.a11y.snippet('dateCalendar', 'Calendar')
            });
            $(input).attr({
                'role': 'combobox',
                'aria-haspopup': 'dialog',
                'aria-expanded': 'false',
                'aria-controls': id
            });

            if (fp.monthNav) {
                me.initMonthNavButton(fp.prevMonthNav, 'datePreviousMonth', 'Previous month');
                me.initMonthNavButton(fp.nextMonthNav, 'dateNextMonth', 'Next month');
                $(fp.currentYearElement).attr('aria-label', $.a11y.snippet('dateYear', 'Year'));
                $(fp.weekdayContainer).attr('aria-hidden', 'true');
            }

            $.each({ hourElement: 'dateHour', minuteElement: 'dateMinute', secondElement: 'dateSecond' }, function (el, key) {
                $(fp[el] || []).attr({ 'tabindex': '0', 'aria-label': $.a11y.snippet(key, key.substr(4)) });
            });
            $(fp.amPM || []).attr({ 'tabindex': '0', 'role': 'button' });

            // Capture phase: before the key handler of flatpickr and before the panel around the field.
            input.addEventListener('keydown', $.proxy(me.onInputKeyDown, me), true);
            input.addEventListener('focus', function (event) {
                if (me.returnsFocus) {
                    event.stopImmediatePropagation();
                }
            }, true);
            fp.calendarContainer.addEventListener('keydown', $.proxy(me.onCalendarKeyDown, me), true);
            fp.calendarContainer.addEventListener('keyup', $.proxy(me.onCalendarKeyUp, me), true);
            $([input, fp.calendarContainer]).on('mousedown', function (event) {
                // A selection with the keyboard is passed on to flatpickr as a mouse event, see selectDay()
                if (event.originalEvent && event.originalEvent.isTrusted) {
                    me.usesKeyboard = false;
                }
            });
        },

        /**
         * The visible field has no label of its own, it takes over name and state of the original field.
         */
        copyName: function (input) {
            var me = this,
                id = me.$el.attr('id'),
                labelIds = id ? $('label').filter(function () {
                    return this.htmlFor === id;
                }).map(function (i, label) {
                    label.id = label.id || id + '--label' + (i || '');
                    $(label).off('click.a11yDate').on('click.a11yDate', function () {
                        input.focus();
                    });

                    return label.id;
                }).get().join(' ') : '';

            $.each({
                'aria-labelledby': me.$el.attr('aria-labelledby') || labelIds,
                'aria-label': me.$el.attr('aria-label'),
                'aria-describedby': me.$el.attr('aria-describedby'),
                'aria-invalid': me.$el.attr('aria-invalid'),
                'aria-required': me.$el.attr('aria-required') || (me.$el.prop('required') ? 'true' : '')
            }, function (name, value) {
                if (value) {
                    input.setAttribute(name, value);
                }
            });
        },

        initMonthNavButton: function (el, key, fallback) {
            $(el).attr({ 'role': 'button', 'tabindex': '0', 'aria-label': $.a11y.snippet(key, fallback) });
            $(el).find('svg').attr('aria-hidden', 'true');
        },

        updateExpanded: function (expanded) {
            var fp = this.flatpickr;

            if (fp && fp._input && fp.calendarContainer) {
                fp._input.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            }
        },

        isInCalendar: function (el) {
            var fp = this.flatpickr;

            return !!(fp && fp.calendarContainer && el && fp.calendarContainer.contains(el));
        },

        /**
         * Focus on the field without opening the calendar again.
         */
        focusInput: function () {
            var me = this;

            me.returnsFocus = true;
            me.flatpickr._input.focus();
            me.returnsFocus = false;
        },

        /**
         * Called by flatpickr for every day, also while it is being created.
         */
        onDayCreate: function (selectedDates, value, fp, day) {
            var isDisabled = day.classList.contains('disabled') || day.classList.contains('notAllowed');

            day.setAttribute('role', 'button');
            day.setAttribute('aria-pressed', day.classList.contains('selected') ? 'true' : 'false');

            if (isDisabled) {
                day.setAttribute('aria-disabled', 'true');
            }
            if (day.classList.contains('today')) {
                day.setAttribute('aria-current', 'date');
            }
        },

        onMonthChange: function () {
            var me = this,
                fp = me.flatpickr;

            if (fp && fp.isOpen && me.usesKeyboard) {
                $.a11y.announce(me.getMonthName());
            }
        },

        getMonthName: function () {
            var fp = this.flatpickr;

            return fp.l10n.months.longhand[fp.currentMonth] + ' ' + fp.currentYear;
        },

        onInputKeyDown: function (event) {
            var me = this,
                fp = me.flatpickr,
                isOpenKey = event.key === 'ArrowDown' || event.key === 'ArrowUp' ||
                    (!fp.config.allowInput && (event.key === 'Enter' || event.key === ' '));

            me.usesKeyboard = true;

            if (event.key === 'Tab') {
                // The next field follows, not the calendar.
                if (fp.isOpen) {
                    fp.close();
                }
                return;
            }

            if (event.key === 'Escape' && fp.isOpen) {
                event.preventDefault();
                event.stopPropagation();
                fp.close();
                return;
            }

            if (isOpenKey) {
                event.preventDefault();
                event.stopPropagation();
                fp.open();
                me.focusCalendar();
            }
        },

        onCalendarKeyDown: function (event) {
            var me = this,
                fp = me.flatpickr,
                target = event.target,
                key = event.key,
                isActivation = $.a11y.isActivationKey(event);

            me.usesKeyboard = true;

            if (key === 'Tab') {
                event.stopPropagation();
                me.updateTabStop();
                $.a11y.trapFocus($(fp.calendarContainer), event);
                return;
            }

            if (key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                fp.close();
                return;
            }

            if (target.dateObj) {
                if (isActivation) {
                    event.preventDefault();
                    event.stopPropagation();
                    me.selectDay(target);
                } else if (me.moveByKey(target.dateObj, event)) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                return;
            }

            if (isActivation && (fp.prevMonthNav === target || fp.nextMonthNav === target)) {
                event.preventDefault();
                event.stopPropagation();
                fp.changeMonth(fp.prevMonthNav === target ? -1 : 1, true, false);

                // The arrow disappears at the first and the last possible month.
                if (!$(target).is(':visible')) {
                    me.focusCalendar();
                }
                return;
            }

            if (target === fp.currentYearElement && (key === 'ArrowUp' || key === 'ArrowDown')) {
                event.preventDefault();
                event.stopPropagation();
                fp.changeYear(fp.currentYear + (key === 'ArrowUp' ? 1 : -1));
                return;
            }

            if (target === fp.amPM && isActivation) {
                event.preventDefault();
                target.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
                return;
            }

            // Arrow keys in the other fields of the calendar must not move the days.
            if (key.indexOf('Arrow') === 0) {
                event.stopPropagation();
            }
        },

        /**
         * flatpickr removes the focus from the field for the year as soon as it has four digits.
         */
        onCalendarKeyUp: function (event) {
            var fp = this.flatpickr,
                year = fp.currentYearElement;

            if (event.target !== year) {
                return;
            }

            if (!/^\d$/.test(event.key) && event.key !== 'Enter') {
                event.stopPropagation();
                return;
            }

            window.setTimeout(function () {
                if (fp.isOpen && document.activeElement === document.body) {
                    year.focus();
                }
            }, 0);
        },

        moveByKey: function (date, event) {
            var me = this,
                firstDay = me.flatpickr.l10n.firstDayOfWeek,
                weekday = (date.getDay() - firstDay + 7) % 7,
                months = event.shiftKey ? 12 : 1,
                target = new Date(date.getTime());

            switch (event.key) {
                case 'ArrowLeft':
                    return me.focusDate(target.fp_incr(-1), -1);
                case 'ArrowRight':
                    return me.focusDate(target.fp_incr(1), 1);
                case 'ArrowUp':
                    return me.focusDate(target.fp_incr(-7), -1);
                case 'ArrowDown':
                    return me.focusDate(target.fp_incr(7), 1);
                case 'Home':
                    return me.focusDate(target.fp_incr(-weekday), 1);
                case 'End':
                    return me.focusDate(target.fp_incr(6 - weekday), -1);
                case 'PageUp':
                    return me.focusDate(me.addMonths(target, -months), -1);
                case 'PageDown':
                    return me.focusDate(me.addMonths(target, months), 1);
            }

            return false;
        },

        addMonths: function (date, months) {
            var target = new Date(date.getFullYear(), date.getMonth() + months, 1),
                lastDay = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate();

            target.setDate(Math.min(date.getDate(), lastDay));

            return target;
        },

        /**
         * Next day that can be selected, searched in the given direction and then in the other one.
         */
        findEnabledDate: function (date, direction) {
            var fp = this.flatpickr,
                min = fp.config.minDate,
                max = fp.config.maxDate,
                start = date,
                found = null;

            if (min && start < min) {
                start = min;
            }
            if (max && start > max) {
                start = max;
            }

            [direction, -direction].some(function (step) {
                var current = new Date(start.getFullYear(), start.getMonth(), start.getDate()),
                    i = 0;

                // Ten years are enough for a filter with a few single days.
                for (; i < 3660; i++) {
                    if (fp.isEnabled(current)) {
                        found = current;
                        return true;
                    }
                    current = current.fp_incr(step);
                }
                return false;
            });

            return found;
        },

        /**
         * Focus on the given day, or on the next one that can be selected. Shows its month before.
         */
        focusDate: function (date, direction) {
            var me = this,
                fp = me.flatpickr,
                target = me.findEnabledDate(date, direction),
                hasNewMonth,
                day;

            if (!target) {
                return true;
            }

            hasNewMonth = target.getMonth() !== fp.currentMonth || target.getFullYear() !== fp.currentYear;
            if (hasNewMonth) {
                fp.currentYear = target.getFullYear();
                fp.currentMonth = target.getMonth();
                fp.redraw();
            }

            day = me.findDay(target);
            if (day) {
                me.updateTabStop(day);
                day.focus();

                if (fp.config.mode === 'range' && fp.selectedDates.length === 1) {
                    // Shows the range up to this day, as with the mouse.
                    day.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
                }
            }

            return true;
        },

        findDay: function (date) {
            var time = new Date(date.getTime()).setHours(0, 0, 0, 0);

            return Array.prototype.filter.call(this.flatpickr.days.childNodes, function (day) {
                return new Date(day.dateObj.getTime()).setHours(0, 0, 0, 0) === time;
            })[0];
        },

        /**
         * Focus on the selected day, today or the first day that can be selected in the month shown.
         */
        focusCalendar: function () {
            var me = this,
                fp = me.flatpickr,
                first;

            if (!fp.days) {
                $.a11y.getFocusable($(fp.calendarContainer)).first().trigger('focus');
                return;
            }

            first = fp.selectedDateElem || fp.todayDateElem;
            if (first && !document.contains(first)) {
                first = null;
            }

            me.focusDate(first ? first.dateObj : new Date(fp.currentYear, fp.currentMonth, 1), 1);
        },

        /**
         * One day is reached with the Tab key, the others with the arrow keys.
         */
        updateTabStop: function (day) {
            var fp = this.flatpickr,
                $days = $(fp.days ? fp.days.childNodes : []),
                $enabled = $days.not('.disabled, .notAllowed'),
                $day = $(day || $days.filter(document.activeElement)[0] || $days.filter('.selected')[0] ||
                    $enabled.not('.prevMonthDay')[0] || $enabled[0]);

            $days.filter('[tabindex="0"]').not($day).attr('tabindex', '-1');
            $day.attr('tabindex', '0');
        },

        selectDay: function (day) {
            var me = this,
                fp = me.flatpickr,
                date = new Date(day.dateObj.getTime());

            day.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));

            // flatpickr draws the days again and may lose the focus: it stays on the day, or returns to the field.
            if (fp.isOpen && !me.isInCalendar(document.activeElement)) {
                me.focusDate(date, 1);
            } else if (!fp.isOpen && document.activeElement === document.body) {
                me.focusInput();
            }
        },

        setStartInputVal: function (value) {
            var me = this;

            if (me.$rangeStartInput) {
                var val = value || me.flatpickr.selectedDates[0] || '',
                    altVal = val;

                if (val && val !== '') {
                    val = me.formatDate(val);
                    altVal = me.formatDate(altVal, me.opts.altFormat);
                }

                me.$rangeStartInput.val(val);

                /**
                 * Stores the visual display value in an additional data attribute.
                 */
                if (me.opts.altFormat) {
                    me.$rangeStartInput.attr('data-display-value', altVal);
                }
            }

            $.publish('plugin/swDatePicker/onSetStartInputVal', [me]);
        },

        setEndInputVal: function (value) {
            var me = this;

            if (me.$rangeEndInput) {
                var val = value || me.flatpickr.selectedDates[1] || '',
                    altVal = val;

                if (val && val !== '') {
                    val = me.formatDate(val);
                    altVal = me.formatDate(altVal, me.opts.altFormat);
                }

                me.$rangeEndInput.val(val);

                /**
                 * Stores the visual display value in an additional data attribute.
                 */
                if (me.opts.altFormat) {
                    me.$rangeEndInput.attr('data-display-value', altVal);
                }
            }

            $.publish('plugin/swDatePicker/onSetEndInputVal', [me]);
        },

        setDatePickerValFromInputs: function () {
            var me = this,
                values = [];

            if (me.$rangeStartInput && me.$rangeStartInput.val().length > 0) {
                values.push(me.$rangeStartInput.val());
            }

            if (me.$rangeEndInput && me.$rangeEndInput.val().length > 0) {
                values.push(me.$rangeEndInput.val());
            }

            me.flatpickr.setDate(values);

            $.publish('plugin/swDatePicker/onSetDatePickerValFromInputs', [me]);
        },

        getRangeStartValue: function () {
            var me = this;

            if (!me.$rangeStartInput) {
                return null;
            }

            $.publish('plugin/swDatePicker/onGetRangeStartValue', [me]);

            return me.$rangeStartInput.val();
        },

        getRangeEndValue: function () {
            var me = this;

            if (!me.$rangeEndInput) {
                return null;
            }

            $.publish('plugin/swDatePicker/onGetRangeEndValue', [me]);

            return me.$rangeEndInput.val();
        },

        /**
         * Suspend change events from firing on all picker input fields.
         */
        suspendEvents: function () {
            var me = this;

            me.suspended = true;

            $.publish('plugin/swDatePicker/onSuspendEvents', [me]);
        },

        /**
         * Resume change events firing on all picker input fields.
         */
        resumeEvents: function () {
            var me = this;

            me.suspended = false;

            $.publish('plugin/swDatePicker/onResumeEvents', [me]);
        },

        /**
         * Converts the submit value format from flatpickr with multi selection to system friendly format.
         */
        convertMultiSeparator: function (value) {
            var me = this;

            if (me.opts.multiDateSeparator === null) {
                return value;
            }

            var convertValue = value.split('; ').join(me.opts.multiDateSeparator);

            $.publish('plugin/swDatePicker/onConvertMultiSeparator', [me, convertValue]);

            return convertValue;
        },

        /**
         * Converts the submit value with multi selection back to flatpickr friendly format.
         */
        convertMultiSeparatorToFlatpickr: function (value) {
            var me = this;

            if (me.opts.multiDateSeparator === null) {
                return value;
            }

            var convertValue = value.split(me.opts.multiDateSeparator).join('; ');

            $.publish('plugin/swDatePicker/onConvertMultiSeparatorToFlatpickr', [me, convertValue]);

            return convertValue;
        },

        formatDate: function (date, dateFormat) {
            var me = this;

            if (!date) {
                return false;
            }

            dateFormat = dateFormat || me.opts.dateFormat;

            var formattedDate = me.flatpickr.formatDate(date, dateFormat);

            $.publish('plugin/swDatePicker/onFormatDate', [me, formattedDate, dateFormat, date]);

            return formattedDate;
        },

        destroy: function () {
            var me = this;

            $.unsubscribe(me.getEventName('plugin/swOffcanvasMenu/onCloseMenu'));
            $.unsubscribe(me.getEventName('plugin/swOffcanvasMenu/onBeforeOpenMenu'));

            me.flatpickr.destroy();

            me._destroy();

            $.publish('plugin/swDatePicker/onDestroy', [me]);
        }

    });
})(jQuery, window);
