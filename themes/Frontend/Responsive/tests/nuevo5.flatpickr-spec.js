var fs = require('fs'),
    path = require('path'),
    library = fs.readFileSync(path.join(__dirname, '../frontend/_public/vendors/js/flatpickr/flatpickr.min.js'), 'utf8');

describe('flatpickr on demand', function () {
    var requests, status;

    function FakeRequest() {}

    FakeRequest.prototype = {
        open: function (method, url, async) {
            this.async = async;
            requests.push({ url: url, async: async, request: this });
        },
        send: function () {
            this.status = status;
            this.responseText = library;
        }
    };

    function start() {
        jest.isolateModules(function () {
            require('../frontend/_public/src/js/nuevo5.flatpickr.js');
        });
    }

    function clean() {
        ['flatpickr', 'Flatpickr', '_flatpickr'].forEach(function (name) {
            var property = Object.getOwnPropertyDescriptor(window, name);

            if (property && property.configurable) {
                delete window[name];
            } else if (property) {
                window[name] = undefined;
            }
        });
        [$.fn, window.HTMLElement.prototype, window.NodeList.prototype, window.HTMLCollection.prototype].forEach(function (object) {
            delete object.flatpickr;
        });
        ['fp_incr', 'fp_isUTC', 'fp_toUTC'].forEach(function (name) {
            delete Date.prototype[name];
        });
    }

    beforeEach(function () {
        requests = [];
        status = 200;
        window.XMLHttpRequest = FakeRequest;
        window.datePickerLibrary = '/theme/flatpickr.min.js?1';
        // The scripts of the library run in the window of the test
        jest.spyOn($, 'globalEval').mockImplementation(function (code) {
            window.eval(code);
        });
        clean();
    });

    afterEach(function () {
        jest.restoreAllMocks();
        $('body').empty();
    });

    it('loads nothing while no one needs it', function () {
        start();
        $.extend({}, $.fn);

        expect('flatpickr' in $.fn).toBe(true);
        expect(requests).toEqual([]);
    });

    it('loads once with the first access, by any of its names', function () {
        $('body').html('<input id="date" value="2026-12-24">');
        start();

        var instance = $('#date').flatpickr({ dateFormat: 'Y-m-d' });

        expect(instance.selectedDates[0].getFullYear()).toBe(2026);
        expect(typeof window.flatpickr).toBe('function');
        expect(typeof window.Flatpickr.localize).toBe('function');
        expect(document.getElementById('date').flatpickr).toBe(window.HTMLElement.prototype.flatpickr);
        expect(new Date(2026, 11, 31).fp_incr(1).getFullYear()).toBe(2027);
        expect(requests.length).toBe(1);
        expect(requests[0].async).toBe(false);
        expect(requests[0].url).toBe('/theme/flatpickr.min.js?1');
    });

    it('keeps the functions a plugin brings', function () {
        var own = function () {};

        start();
        window.flatpickr = own;
        $.fn.flatpickr = own;
        expect(window.flatpickr).toBe(own);
        expect(requests.length).toBe(0);

        expect(typeof document.body.flatpickr).toBe('function');
        expect(requests.length).toBe(1);
        expect(window.flatpickr).toBe(own);
        expect($.fn.flatpickr).toBe(own);
    });

    it('replaces a flatpickr from before the theme script, as the theme did when it contained the library', function () {
        var earlier = function () {};

        window.flatpickr = earlier;
        start();
        $('body').html('<input id="date" value="2026-12-24">');

        expect($('#date').flatpickr({}).selectedDates.length).toBe(1);
        expect(window.flatpickr).not.toBe(earlier);
    });

    it('starts beside global functions of an earlier script tag', function () {
        var date = Object.getOwnPropertyDescriptor(window.Date.prototype, 'fp_toUTC'),
            define = jest.spyOn(Object, 'getOwnPropertyDescriptor').mockImplementation(function (object, name) {
                return object === window && name === 'Flatpickr' ?
                    { value: 1, configurable: false } : Reflect.getOwnPropertyDescriptor(object, name);
            });

        expect(date).toBeUndefined();
        expect(start).not.toThrow();
        define.mockRestore();
        expect(typeof $.fn.flatpickr).toBe('function');
    });

    it('serves the jQuery of the theme when a plugin has replaced the global one', function () {
        var other = function () {};

        other.fn = {};
        start();
        window.jQuery = other;
        try {
            expect(typeof $.fn.flatpickr).toBe('function');
            expect(window.jQuery).toBe(other);
            expect(other.fn.flatpickr).toBeUndefined();
        } finally {
            window.jQuery = $;
        }
    });

    it('asks for the file only once when it cannot be loaded', function () {
        jest.spyOn(console, 'error').mockImplementation(function () {});
        status = 404;
        start();

        expect($.fn.flatpickr).toBeUndefined();
        expect(window.flatpickr).toBeUndefined();
        expect(requests.length).toBe(1);
    });

    it('lets jQuery wait when the page has a date field', function () {
        var hold = jest.spyOn($, 'holdReady').mockImplementation(function () {});

        $('body').html('<input data-datepicker="true">');
        start();

        expect(hold.mock.calls).toEqual([[true]]);
        expect(requests[0].async).toBe(true);
        requests[0].request.onloadend();
        expect(hold.mock.calls).toEqual([[true], [false]]);
        expect(typeof $.fn.flatpickr).toBe('function');
        expect(requests.length).toBe(1);
    });

    it('does not run the library twice when something needs it earlier', function () {
        jest.spyOn($, 'holdReady').mockImplementation(function () {});
        $('body').html('<input data-datepicker="true">');
        start();
        window.flatpickr.changed = true;
        requests[0].request.onloadend();

        expect(window.flatpickr.changed).toBe(true);
        expect($.globalEval).toHaveBeenCalledTimes(1);
    });

    it('keeps the date field as a text field when the file cannot be loaded', function () {
        jest.spyOn(console, 'error').mockImplementation(function () {});
        window.StateManager = { on: function () {}, off: function () {} };
        status = 0;
        $('body').html('<input id="date" value="2026-12-24">');
        start();
        require('../frontend/_public/src/js/jquery.accessibility.js');
        require('../frontend/_public/src/js/jquery.datepicker.js');
        $('#date').swDatePicker();

        expect($('#date').data('plugin_swDatePicker').flatpickr.selectedDates).toEqual([]);
        expect($('#date').val()).toBe('2026-12-24');
    });

    it('finds the file beside the compiled script when a template does not name it', function () {
        window.datePickerLibrary = undefined;
        $('body').html('<script id="main-script" type="text/plain"></script>');
        document.getElementById('main-script').src = 'http://localhost/shop/web/cache/1700000000_abc.js';
        start();
        expect(typeof window.flatpickr).toBe('function');

        expect(requests[0].url).toBe('http://localhost/shop/themes/Frontend/Responsive/frontend/_public/vendors/js/flatpickr/flatpickr.min.js?1700000000');
    });
});
