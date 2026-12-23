describe('Automatic articles of a shopping world', function() {
    var requests, resize, state;

    function world(name, articles, nextUrl) {
        var html = '<section class="emotion--container" data-emotion="true" id="' + name + '">';

        $.each(articles, function (index, article) {
            html += '<div class="emotion--element"><a href="/' + article + '" id="' + article + '">' + article + '</a></div>';
        });
        html += '</section>';
        if (nextUrl) {
            html += '<div class="emotion--autofill-more" data-emotion-autofill="true" data-url="' + nextUrl + '" data-devices="0,1"' +
                ' data-textLoading="loading" data-textLoaded="%d loaded" data-textLoadedOne="one loaded" data-textEnd="end" data-textError="failed">' +
                '<button type="button" class="emotion--autofill-button">more</button><p class="emotion--autofill-status" role="status"></p></div>';
        }

        return html;
    }

    function start() {
        $('body').html('<div class="content-main"></div><div class="emotion--wrapper" id="first" data-controllerUrl="/first" data-availableDevices="0,1"></div>');
        $('#first').swEmotionLoader();
        requests[0].success(world('world', ['a1', 'a2'], '/part/2'));
    }

    function status() {
        return $('.emotion--autofill-status').text();
    }

    beforeAll(function () {
        window.StateManager = {
            getCurrentState: function () { return state; },
            on: function (event, callback) { resize.push(callback); }
        };
        require('../frontend/_public/src/js/jquery.emotion.js');
        require('../frontend/_public/src/js/jquery.emotion-autofill.js');
        $.fn.swEmotion = function () { return this; };
        $.ajax = function (options) { requests.push(options); };
    });

    beforeEach(function () {
        requests = [];
        resize = [];
        state = 'xl';
        start();
    });

    it('moves the button behind the world and loads nothing on its own', function () {
        expect($('#first').next().is('.emotion--autofill-more')).toBe(true);
        expect($('.emotion--autofill-more').length).toBe(1);
        expect(requests.length).toBe(1);
    });

    it('loads the next part once, announces it and moves the focus', function () {
        $('button').trigger('focus').trigger('click').trigger('click');

        expect(requests.length).toBe(2);
        expect(requests[1].url).toBe('/part/2');
        expect($('button').attr('aria-busy')).toBe('true');
        // A busy area would keep back the status
        expect($('.emotion--autofill-status').closest('[aria-busy="true"]').length).toBe(0);
        expect($('button').prop('disabled')).toBe(false);
        expect(status()).toBe('loading');

        requests[1].success(world('second', ['b1', 'b2', 'b3'], '/part/3'));

        expect($('.emotion--autofill-more').length).toBe(1);
        expect($('#first').next().find('#second').length).toBe(1);
        expect($('#first').next().next().is('.emotion--autofill-more')).toBe(true);
        expect($('button').attr('aria-busy')).toBeUndefined();
        expect(status()).toBe('3 loaded');
        expect(document.activeElement.id).toBe('b1');

        $('button').trigger('click');
        expect(requests[2].url).toBe('/part/3');
        requests[2].success(world('third', ['c1']));

        expect($('button').length).toBe(0);
        expect(status()).toBe('one loaded');
        expect($('[data-emotion="true"]').map(function () { return this.id; }).get()).toEqual(['world', 'second', 'third']);
    });

    it('keeps the button after an error and tries again', function () {
        $('button').trigger('click');
        requests[1].error({ status: 500 });

        expect(status()).toBe('failed');
        expect($('button').attr('aria-disabled')).toBeUndefined();

        $('button').trigger('click');
        expect(requests.length).toBe(3);
        expect(requests[2].url).toBe('/part/2');
        requests[2].success(world('second', ['b1'], '/part/3'));

        expect(status()).toBe('one loaded');
        expect($('.emotion--wrapper').length).toBe(2);
    });

    it('ends if there are no articles any more', function () {
        $('button').trigger('click');
        requests[1].error({ status: 404 });

        expect($('button').length).toBe(0);
        expect(status()).toBe('end');
        expect($('.emotion--wrapper').length).toBe(1);

        $.each(resize, function (index, callback) { callback(); });
        expect(requests.length).toBe(2);
    });

    it('keeps the focus in place if the button disappears without new articles', function () {
        $('button').trigger('focus').trigger('click');
        requests[1].error({ status: 404 });

        expect(document.activeElement).toBe($('.emotion--autofill-status').get(0));
    });

    it('does not take the focus from another field', function () {
        $('body').append('<input id="search">');
        $('button').trigger('focus').trigger('click');
        $('#search').trigger('focus');
        requests[1].success(world('second', ['b1'], '/part/3'));
        expect(document.activeElement.id).toBe('search');

        $('button').trigger('click');
        requests[2].error({ status: 404 });
        expect(document.activeElement.id).toBe('search');
    });

    it('ends after an empty response', function () {
        $('button').trigger('click');
        requests[1].success('');

        expect($('button').length).toBe(0);
        expect(status()).toBe('end');
    });

    it('hides the button together with the world', function () {
        state = 'xs';
        $.each(resize, function (index, callback) { callback(); });
        expect($('.emotion--autofill-more').css('display')).toBe('none');

        state = 'l';
        $.each(resize, function (index, callback) { callback(); });
        expect($('.emotion--autofill-more').css('display')).not.toBe('none');
    });
});
