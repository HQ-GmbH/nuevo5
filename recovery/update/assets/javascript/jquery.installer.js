;(function($, undefined) {
    "use strict";

    var progressConfig = [
        {
            requestUrl: 'unpack',
            counterText: installerTranslations.counterTextUnpack
        },
        {
            requestUrl: 'applyMigrations',
            counterText: installerTranslations.counterTextMigrations
        },
        {
            requestUrl: 'importSnippets',
            counterText: installerTranslations.counterTextSnippets,
            finalFcnt: function() {
                $('.primary').removeClass('invisible');

                $('.progress .progress-bar').width("100%");
                $('#start-ajax').hide();

                $('.progress').removeClass('progress-info').addClass('progress-success').removeClass('active');
                $(window).unbind('beforeunload');
                refreshCounterText(2, installerTranslations.updateSuccess, false);

                $('#forward-button').trigger('click');
            }
        }
    ], counter = 1, configLen = progressConfig.length;

    var format = function(str) {
        for (var i = 1; i < arguments.length; i++) {
            str = str.replace('%' + (i - 1), arguments[i]);
        }
        return str;
    };

    var refreshCounterText = function(step, stepText, showSuffix) {
        var len = configLen, suffix, container = $('.counter-text');

        showSuffix = (showSuffix !== undefined) ? showSuffix : true;
        suffix = (showSuffix) ? '...' : '';

        container.find('.counter-numbers').html(format('%0 / %1', step, len));
        container.find('.counter-content').html(stepText + suffix);

        return true;
    };

    // The same box for all errors, in the language of the updater
    var showError = function(message, details) {
        $(window).unbind('beforeunload');
        $('.alert-error').show().empty()
            .append($('<h2>').text(installerTranslations.errorTitle))
            .append($('<p>').text(message || ''))
            .append($('<p>').text(installerTranslations.errorHint))
            .append($('<h3>').text(installerTranslations.errorDetails))
            .append($('<pre>').text(details));
    };

    var startProgress = function(config) {
        var currentConfig = config.shift(),
            progressBar = $('.progress .progress-bar');

        $('.progress').addClass('active');
        progressBar.width("0%");
        refreshCounterText(counter, currentConfig.counterText || '');
        counter++;

        currentConfig.maxCount = 0;
        doRequest(0, currentConfig, config);
    };

    var doRequest = function(offset, currentConfig, config) {
        var maxCount = currentConfig.maxCount,
            progressBar = $('.progress .progress-bar');

        $.ajax({
            url: currentConfig.requestUrl,
            data: { offset: offset, total: currentConfig.maxCount }
        }).done(function(data) {
            if (!data.success) {
                showError(data.errorMsg, JSON.stringify(data));

                return;
            }

            offset = data.offset;
            if (data.total) {
                maxCount = data.total;
                currentConfig.maxCount = maxCount;
            }

            var progress = offset / maxCount * 100;

            progress = progress + "%";
            progressBar.width(progress);

            if (data.valid) {
                doRequest(offset, currentConfig, config);
            } else {
                if (config.length > 0) {
                    startProgress(config);
                } else {
                    currentConfig.finalFcnt.apply(window);
                }
            }
        });
    };

    $(document).ajaxError(function(event, jqxhr, settings, exception) {
        $('body').removeClass('auto');

        // A step before this one is open, the page behind the address explains it
        if (jqxhr.status === 409 && jqxhr.responseJSON && jqxhr.responseJSON.redirect) {
            $(window).unbind('beforeunload');
            window.location.href = jqxhr.responseJSON.redirect;
            return;
        }

        showError(exception, settings.url + '\n' + (jqxhr.responseText || ''));
        return;
    });

    $(document).ready(function() {
        // Set js class on the html tag
        $('html').removeClass('no-js').addClass('js');
        $.updateMenu();

        var $button = $('#start-ajax').click(function() {
            startProgress(progressConfig);
            $('#start-ajax').hide();
            $('.secondary').hide();
            $('.counter-text').removeClass('hidden').next('.progress-text').addClass('hidden');

            $(window).bind('beforeunload', function() {
                return installerTranslations.leaveWarning;
            });
        });

        if ($("body").hasClass("auto")) {
            $button.trigger('click');
        }

        $('.language-selection').bind('change', function() {
            var $this = $(this),
                form = $this.parents('form'),
                action = form.find('.hidden-action').val();

            form.attr('action', action).trigger('submit');
        });

        $('.primary').bind('click', function(event) {
            var $this = $(this),
                form = $this.parents('form');

            if(!$.checkForm(form)) {
                event.preventDefault();
                return false;
            }
        });

        $('.secondary').bind('click', function() {
            var active = $('.navi-tabs li.active'),
                prev = active.prev('li');

            prev.addClass('active');
        });

        $('input').bind('keyup', function() {
            var required = $(this).attr('required');
            if(required) {
                var $this = $(this);

                if(!$this.val().length) {
                    $this.removeClass('inline-success').addClass('inline-error');
                } else {
                    $this.removeClass('inline-error').addClass('inline-success');
                }
            }

            var active = $('.navi-tabs li.active'),
                next = active.next('li');

            next.removeClass('disabled');
        });
        $('select').bind('change', function() {
            if(!$.checkForm($(this).parents('form'))) {
                return false;
            }
            var active = $('.navi-tabs li.active'),
                next = active.next('li');

            next.removeClass('disabled');
        });

    });

    $.updateMenu = function() {
        var $currentListEntry = $('.navigation--list .navigation--entry.is--active'),
            beforeElements = $currentListEntry.prevAll();

        $.each(beforeElements, function(index, value) {
            $(value).addClass('is--complete');
        });
    };

    $.checkForm = function(form) {
        var inputs = form.find('input'),
            selects = form.find('select'),
            success = true;

        $.each(inputs, function(i, input) {
            var $input = $(input);

            if(!success) { return false; }

            if($input.hasClass('allowBlank')) {
                return success;
            }

            if($input.val().length === 0) {
                success = false;
            }
        });

        $.each(selects, function(i, select) {
            var $select = $(select);

            if(!success) { return false; }

            if($select.hasClass('allowBlank')) {
                return false;
            }

            if($select.val().length === 0) {
                success = false;
            }
        });

        return success;
    };
})(jQuery);
