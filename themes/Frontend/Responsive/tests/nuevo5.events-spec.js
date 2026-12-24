describe('Native events, focus and announcements', function () {
    var events, requests;

    function record(event) {
        events.push([event.type.slice(7), event.detail]);
    }

    function names() {
        return events.map(function (entry) {
            return entry[0];
        });
    }

    function isPlain(value) {
        return value === undefined || value === null || typeof value !== 'object' || value instanceof window.HTMLElement;
    }

    beforeAll(function () {
        window.controller = { ajax_cart: '/cart' };
        window.picturefill = function () {};
        window.a11ySnippets = { cartRemoved: 'removed %s', cartEmpty: 'empty', checkoutTotal: 'total %s', cartLoadError: 'not loaded', shippingError: 'not calculated' };
        window.StateManager = { on: function () {}, off: function () {}, registerListener: function () {}, updatePlugin: function () {} };
        $.fn.swFormPolyfill = function () {};
        ['overlay', 'loading-indicator', 'accessibility', 'off-canvas-menu', 'modal', 'collapse-cart', 'shipping-payment'].forEach(function (name) {
            require('../frontend/_public/src/js/jquery.' + name + '.js');
        });
        ['before-replace', 'after-replace', 'cart-changed', 'payment-changed', 'shipping-changed', 'dialog-opened', 'dialog-closed'].forEach(function (name) {
            document.addEventListener('nuevo5:' + name, record);
        });
    });

    beforeEach(function () {
        events = [];
        requests = [];
        $.fx.off = true;
        jest.useFakeTimers();
        jest.spyOn($, 'ajax').mockImplementation(function (options) {
            requests.push(options);
        });
        jest.spyOn($.a11y, 'announce').mockImplementation(function () {});
    });

    afterEach(function () {
        events.forEach(function (entry) {
            Object.keys(entry[1]).forEach(function (key) {
                expect(isPlain(entry[1][key])).toBe(true);
            });
        });
        jest.useRealTimers();
        jest.restoreAllMocks();
        $('body').empty();
    });

    describe('payment page', function () {
        function radio(name, value, checked) {
            return '<input type="radio" class="auto_submit" name="' + name + '" value="' + value + '" id="' + name + value + '"' + (checked ? ' checked="checked"' : '') + '>';
        }

        function page(payment, shipping, total) {
            return '<form id="shippingPaymentForm" action="/save">' +
                ['1', '2', '3'].map(function (id) { return radio('payment', id, id === payment); }).join('') +
                ['8', '9'].map(function (id) { return radio('sDispatch', id, id === shipping); }).join('') +
                '</form><div class="entry--total"><div class="entry--value"> ' + total + ' </div></div>';
        }

        function choose(id) {
            $('#' + id).prop('checked', true).trigger('focus').trigger('change');
        }

        beforeEach(function () {
            $('body').html('<div id="page">' + page('1', '8', '10 €') + '</div>');
            $('#page').swShippingPayment();
        });

        it('keeps the focus, tells the changes and announces the total', function () {
            choose('payment2');
            requests[0].success(page('2', '9', '12 €'));

            expect(document.activeElement.id).toBe('payment2');
            expect(names()).toEqual(['before-replace', 'after-replace', 'payment-changed', 'shipping-changed']);
            expect(events[0][1]).toEqual({ element: $('#page')[0], area: 'shipping-payment' });
            expect(events[2][1]).toEqual({ id: '2', previousId: '1' });
            expect($.a11y.announce.mock.calls).toEqual([['total  12 € ']]);
        });

        it('goes to the selected method if the focused one is gone', function () {
            choose('payment2');
            requests[0].success(page('1', '8', '10 €').replace(/<input[^>]*id="payment2">/, ''));

            expect(document.activeElement.id).toBe('payment1');
            expect(names()).toEqual(['before-replace', 'after-replace']);
        });

        it('leaves the focus alone if it is somewhere else', function () {
            $('body').append('<button id="other">x</button>');
            choose('payment2');
            $('#other').trigger('focus');
            requests[0].success(page('2', '8', '10 €'));

            expect(document.activeElement.id).toBe('other');
        });

        it('removes the loading indicator after quick changes and announces once', function () {
            choose('payment2');
            choose('payment3');
            choose('payment2');
            jest.advanceTimersByTime(50);
            requests[0].success(page('2', '8', '1 €'));
            requests[1].success(page('3', '8', '2 €'));
            jest.advanceTimersByTime(50);
            expect($('.js--loading-indicator')).toHaveLength(1);

            requests[2].success(page('2', '8', '3 €'));
            jest.advanceTimersByTime(50);
            $('.js--overlay').trigger('transitionend');

            expect($('.js--loading-indicator')).toHaveLength(0);
            expect($('.js--overlay')).toHaveLength(0);
            expect($.a11y.announce.mock.calls).toEqual([['total  3 € ']]);
        });

        it('closes the loading indicator if the request fails', function () {
            choose('payment2');
            jest.advanceTimersByTime(50);
            requests[0].error();

            expect($('.js--loading-indicator')).toHaveLength(0);
        });
    });

    describe('cart', function () {
        function cart(items) {
            return '<a href="#" class="close--off-canvas">close</a>' + (items.length ? items.map(function (id) {
                return '<div class="cart--item"><form action="/delete/' + id + '"><button type="submit" class="action--remove" id="remove' + id + '">x</button></form></div>';
            }).join('') + '<span class="prices--articles-amount">' + items.length + ' €*</span>' : '<div class="cart--item is--empty"></div>');
        }

        function remove(id, items) {
            $('#remove' + id).trigger('focus').trigger('click');
            requests.pop().success(cart(items));
        }

        beforeEach(function () {
            $('body').html('<ul><li class="navigation--entry entry--cart"><a href="#" class="cart--link">cart</a></li></ul><div class="container--ajax-cart" data-displayMode="offcanvas">' + cart(['a', 'b', 'c']) + '</div>');
            $('.container--ajax-cart').swCollapseCart();
        });

        afterEach(function () {
            $('.container--ajax-cart').data('plugin_swCollapseCart').destroy();
        });

        it('moves the focus to the next remove button and announces the amount', function () {
            remove('b', ['a', 'c']);
            expect(document.activeElement.id).toBe('removec');
            expect(names()).toEqual(['before-replace', 'after-replace', 'cart-changed']);
            expect(events[2][1]).toEqual({ reason: 'remove' });
            expect($.a11y.announce).toHaveBeenLastCalledWith('removed 2 €');

            remove('c', ['a']);
            expect(document.activeElement.id).toBe('removea');

            remove('a', []);
            expect(document.activeElement.className).toBe('close--off-canvas');
            expect($.a11y.announce).toHaveBeenLastCalledWith('empty');
        });

        it('leaves the focus alone if the user has moved on', function () {
            $('#removea').trigger('focus').trigger('click');
            $('.cart--link').trigger('focus');
            requests.pop().success(cart(['b', 'c']));

            expect(document.activeElement.className).toBe('cart--link');
        });

        it('calculates the shipping costs also after an item was removed, keeps the focus and announces the total', function () {
            function calculator(country, total) {
                return cart(['a']).replace('1 €*', total) + '<form class="table--shipping-costs" action="/shipping"><select name="sCountry" id="country">' +
                    ['2', '5'].map(function (id) { return '<option value="' + id + '"' + (id === country ? ' selected' : '') + '>' + id + '</option>'; }).join('') +
                    '</select><select name="sPayment" id="payment"><option value="1">1</option></select></form>';
            }

            $('#removeb').trigger('click');
            requests.pop().success(calculator('2', '10 €*'));
            $.a11y.announce.mockClear();

            $('#country').val('5').trigger('focus').trigger('change');
            expect(requests).toHaveLength(1);
            expect([requests[0].url, requests[0].data]).toEqual(['/shipping', 'sCountry=5&sPayment=1']);
            requests.pop().success('');
            requests[0].success(calculator('5', '14 €*'));
            requests.pop().complete();

            expect(document.activeElement.id).toBe('country');
            expect($.a11y.announce.mock.calls).toEqual([['total 14 €']]);

            // Loaded another time: still one request for a change
            $('#payment').trigger('change');
            expect(requests).toHaveLength(1);
        });

        it('shows a message instead of the loading indicator if the shipping calculator fails', function () {
            var $cart = $('.container--ajax-cart'),
                content = cart(['a']) + '<form class="table--shipping-costs" action="/shipping"><select name="sCountry" id="country"><option value="2">2</option><option value="5">5</option></select></form>';

            function change() {
                $cart.html(content);
                $('#country').val('5').trigger('focus').trigger('change');
                expect($cart.find('.icon--loading-indicator')).toHaveLength(1);
                requests.shift().error();
            }

            change();
            requests[0].success(content);
            requests.shift().complete();
            expect($cart.find('.icon--loading-indicator')).toHaveLength(0);
            expect($cart.find('[role="alert"]').text()).toBe('not calculated');
            expect([$('#country').val(), document.activeElement.id]).toEqual(['2', 'country']);

            // The cart cannot be loaded either
            change();
            requests[0].error();
            requests.shift().complete();
            expect($cart.find('.icon--loading-indicator')).toHaveLength(0);
            expect($cart.find('[role="alert"]').text()).toBe('not loaded');
        });

        it('tells when the off-canvas cart opens and closes', function () {
            var element = $('.container--ajax-cart')[0];

            $('.cart--link').trigger('click');
            expect(names()).toEqual(['dialog-opened', 'before-replace', 'after-replace']);
            expect(events[0][1]).toEqual({ element: element, type: 'off-canvas' });

            $('.container--ajax-cart').data('plugin_swCollapseCart').closeMenu();
            expect(names().pop()).toBe('dialog-closed');
        });

        it('can be destroyed and started again', function () {
            var $cart = $('.container--ajax-cart'),
                windowEvents = $._data(window, 'events'),
                listeners = windowEvents.popstate.length;

            $cart.data('plugin_swCollapseCart').destroy();
            expect((windowEvents.popstate || []).length).toBe(listeners - 1);
            expect($cart.data('plugin_swCollapseCart')).toBeUndefined();
            $('.cart--link').trigger('click');
            $.publish('plugin/swAddArticle/onBeforeAddArticle');
            expect(events).toEqual([]);

            $cart.swCollapseCart();
            $('.cart--link').trigger('click');
            expect(names()).toContain('dialog-opened');
            expect(requests).toHaveLength(1);
        });
    });

    it('has one overlay if a modal box is opened twice', function () {
        var clicked;

        $.modal.open('one', { animationSpeed: 0, closeOnOverlay: false });
        jest.advanceTimersByTime(50);
        $.modal.open('two', { animationSpeed: 0 });
        jest.advanceTimersByTime(50);
        expect($('.js--overlay')).toHaveLength(1);

        clicked = $('.js--overlay').trigger('click').trigger('transitionend');
        expect(clicked.hasClass('is--open')).toBe(false);
        expect($('.js--overlay')).toHaveLength(0);
        expect(names().filter(function (name) { return /dialog/.test(name); })).toEqual(['dialog-opened', 'dialog-closed']);

        $.modal.open('one', { animationSpeed: 0 });
        jest.advanceTimersByTime(50);
        $.modal.open('two', { animationSpeed: 0, overlay: false });
        $('.js--overlay').trigger('transitionend');
        expect($('.js--overlay')).toHaveLength(0);
        $.modal.close();
    });

    it('keeps a modal box that opens while the last one still fades out', function () {
        var transition = $.support.transition,
            closed = jest.fn(),
            $box;

        // As jquery.transit: stop() does not cancel the callback
        $.support.transition = 'transition';
        $.fn.transition = function (css, duration, easing, callback) {
            this.css(css);
            if (callback) {
                window.setTimeout(callback, duration);
            }

            return this;
        };

        try {
            $.modal.open('one', { additionalClass: 'first', onClose: closed });
            $.modal.close();
            // The other tests have removed it from the page
            $box = $.modal.open('two', { additionalClass: 'second' })._$modalBox;
            jest.advanceTimersByTime(1000);
            expect([$box.css('display'), $box.find('.content').text()]).toEqual(['block', 'two']);
            expect([$box.hasClass('first'), $box.hasClass('second')]).toEqual([false, true]);
            expect(closed).toHaveBeenCalledTimes(1);

            $.modal.close();
            jest.advanceTimersByTime(1000);
            expect([$box.css('display'), $box.find('.content').text(), $box.hasClass('second')]).toEqual(['none', '', false]);

            // Content from the server: the old one is gone before the answer arrives
            $.modal.open('three');
            $.modal.close();
            $.modal.open('/content', { mode: 'ajax' });
            expect([$box.css('display'), $box.find('.content').text()]).toEqual(['block', '']);
            $.ajax.mock.calls.pop()[1].success('four');
            jest.advanceTimersByTime(1000);
            expect([$box.css('display'), $box.find('.content').text()]).toEqual(['block', 'four']);
            $.modal.close();
            jest.advanceTimersByTime(1000);
        } finally {
            $.support.transition = transition;
            delete $.fn.transition;
        }
    });

    it('tells when a modal box opens, changes and closes', function () {
        var modal = $.modal.open('one', { animationSpeed: 0 });

        modal.setContent('two');
        modal.close();
        // Also without a fade, whose callback comes at once
        expect([modal._$modalBox.css('display'), modal._$content.text()]).toEqual(['none', '']);
        modal.close();

        expect(names().filter(function (name) { return /dialog/.test(name); })).toEqual(['dialog-opened', 'dialog-closed']);
        expect(names().slice(0, 5)).toEqual(['before-replace', 'after-replace', 'dialog-opened', 'before-replace', 'after-replace']);
    });
});
