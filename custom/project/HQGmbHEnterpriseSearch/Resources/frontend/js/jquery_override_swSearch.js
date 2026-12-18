/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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
;
(function ($, StateManager, window) {

    $.overridePlugin('swSearch', {

        init: function () {
            var me = this;

            $.publish('plugin/swSearch/hqgmbh/beforeInit', [me]);

            me.superclass.init.apply(this, arguments);

            me.opts.minLength = 3;
            me.opts.searchDelay = 250;

            me.opts.selector = {
                'form': '.main-search--form',
                'field': '.main-search--field',
                'results': '#es-suggest', //vorher .main--search-results. besser die id nehmen
                'resultsButton': '.search--results-button',
                'list': {
                    'additional': '.block--additional',
                    'products': '.block--products',
                    'filter': '.block--filters'
                },
                'filter': {
                    'facetContainer': '.filter--facet-container'
                },

                'itemFocus': '.has--focus',
                'sticky': {
                    'menu': '.stickyMenu',
                    'entryTrigger': '.entry--trigger'
                },
                //for kidstheme, form container is 1 div higher
                'form_kt': '#header--searchform',

                'searchResultsCount': '.searchResultsCount',
                'searchResultsCountTerm': '.searchResultsCountTerm',
                'searchResultsNoResult': '.search--results-no-result'
            };

            me.opts.class = {
                'itemFocus': 'has--focus',
                'hidden': 'is--hidden',
                'highlighted': 'is--highlighted',
                'searchDisplay': 'searchDisplay',
                'searchActive': 'searchActive',
                'synonymEmotion': 'hq_es--emotion-container'
            };

            me.opts.filter = {
                'type': 'value',
                'titleSelector': '.filter-panel--title',
                'titleClass': 'filter-panel--title',
                'panelSelector': '.filter-panel--label',
                'panelClass': 'filter-panel--label',
                'collapseCls': 'is--collapsed'
            };

            var convertUrlToRelativeUrl = function (url) {
                url = url.replace('https:', '');
                url = url.replace('http:', '');

                return url;
            };

            me.opts.suggestUrl = convertUrlToRelativeUrl($(me.opts.selector.results).data('suggestUrl'));
            me.opts.searchUrl = $(me.opts.selector.results).data('searchUrl');
            me.opts.filterUrl = '';

            me.opts.searchTerm = '';

            me.opts.loadedSearchTerm = '';

            me.opts.searchModalOpenend = false;

            me.opts.keyBoardNavigation = true;

            me.opts.currentFocuesElement = false;

            me.opts.highlightInput = true;

            me.opts.keyMap = {
                'UP': 38,
                'DOWN': 40,
                'LEFT': 37,
                'RIGHT': 39,
                'ENTER': 13
            };

            me.opts.listMap = {
                'additional': $(me.opts.selector.list.additional),
                'products': $(me.opts.selector.list.products),
                'filters': $(me.opts.selector.list.filters),
                'ajax': {
                    'products': '.ajax--products',
                    'filter': '.ajax--filter-list',
                    'search': '.ajax--search-list',
                    'supplier': '.ajax--supplier-list',
                    'content': '.ajax--content-list',
                    'category': '.ajax--category-list',
                    'blog': '.ajax--blog-list',
                    'emotion': '.ajax--emotion-list',
                    'synonyms': '.ajax--synonym-groups'
                }
            };

            me.filterURL = me.opts.filterUrl || window.controller.ajax_search;
            me.opts.noImageUrl = $(me.opts.selector.list.products).data('no-image');

            // default searchable list for keyboard navigation
            me.opts.listActive = me.opts.listMap.additional;

            me.$searchField.on('focus', $.proxy(me.onSearchFieldClick, me));

            // Recalculate Window heights and scrollbar
            window.StateManager.on('resize', $.proxy(me.onResize, me));

            $.publish('plugin/swSearch/hqgmbh/afterInit', [me]);
        },

        registerListeners: function () {
            var me = this,
                    opts = me.opts,
                    $searchField = me.$searchField,
                    $formElement = me.$searchField.closest('form');

            me._on($searchField, 'keyup', $.proxy(me.onKeyUp, me));
            me._on($searchField, 'keydown', $.proxy(me.onKeyDown, me));
            me._on(me.$toggleSearchBtn, 'click', $.proxy(me.onClickSearchEntry, me));
            me._on($formElement, 'submit', $.proxy(me.onSubmit, me));
//            $.subscribe('plugin/swRangeSlider/onRegisterEvents', [ me ]);

            StateManager.registerListener({
                state: 'xs',
                enter: function () {
                    if (opts.activeOnStart) {
                        me.openMobileSearch();
                    }
                },
                exit: function () {
                    me.closeMobileSearch();
                }
            });

            $.publish('plugin/swSearch/onRegisterEvents', [me]);
        },

        registerFilterEvents: function () {
            var me = this;
            var elm;
            var title;
            var panel;
            var checkbox;
            var range;

            me.$filterelements = $("#es-suggest .ajax--filter-list .filter-panel");
            me.$rangefilter = $("#es-suggest .ajax--filter-list .filter-panel.filter--range.facet--price");
            me.$rangeslider = $("#es-suggest *[data-range-slider='true']");
            me.$filtersiblings = me.$filterelements.siblings('*[data-filter-type]');

            //add rangeslider
            StateManager.addPlugin(me.$rangeslider, 'swRangeSlider');
            $(me.$filterelements).each(function (i, elm) {
                title = $(elm).find(me.opts.filter.titleSelector);
                panel = $(elm).find(me.opts.filter.panelSelector);
                checkbox = $(elm).find('.filter-panel--input > input');
                range = $(elm).find('*[data-range-slider="true"]').find('.range-slider--handle');

                me._on(title, 'click', $.proxy(me.toggleCollapse, me, elm));
                me._on(checkbox, 'change', $.proxy(me.triggerFilterSearchRequest, me, elm));
                me._on(range, 'mouseup', $.proxy(me.triggerFilterSearchRequest, me, elm));
                me._on(range, 'touchend', $.proxy(me.triggerFilterSearchRequest, me, elm));
            });

            $.publish('plugin/swFilterComponent/onRegisterEvents', [me]);
        },

        // if all images loaded then resize Window
        registerResizeEvents: function () {
            var me = this;

            $(me.$results.find('img')).one("load", $.proxy(me.onImagesLoaded, me)).each(function () {
                me.imageLoadingTimeStart = performance.now();
//                console.log(this," imageloading start");
                if (this.complete) {
                    $(this).trigger('load');
                }
            });
        },

        onKeyDown: function (event) {
            var me = this,
                    opts = me.opts,
                    keyMap = opts.keyMap,
                    keyCode = event.which,
                    navKeyPressed = opts.keyBoardNavigation && (keyCode === keyMap.UP || keyCode === keyMap.DOWN || keyCode === keyMap.LEFT || keyCode === keyMap.RIGHT || keyCode === keyMap.ENTER);

            $.publish('plugin/swSearch/hqgmbh/onKeyDown', [me, keyCode, navKeyPressed]);

            // default behaviour for left, right and enter key
            if ((keyCode == keyMap.LEFT || keyCode == keyMap.RIGHT || keyCode == keyMap.ENTER) && !me.selectedItemByKeyboardNavigation()) {
                return true;
            }

            // prevent keyboard navigation trigger, if input focus is still active
            if (navKeyPressed && me.opts.searchModalOpenend) {
                me.onKeyboardNavigation(keyCode);
                event.preventDefault();
                return false;
            }

            return true;
        },

        onKeyboardNavigation: function (keyCode) {
            var me = this,
                    opts = me.opts,
                    keyMap = opts.keyMap,
                    $listAdditionalContent = opts.listActive,
                    $activeList,
                    $nextList,
                    $activeItem,
                    $nextItem;

            $.publish('plugin/swSearch/hqgmbh/onKeyboardNavigation', [me, $activeList, $nextList, $activeItem, $nextItem]);

            if (keyCode === keyMap.DOWN) {

                // select first item
                if (!$listAdditionalContent.find(opts.selector.itemFocus).length) {
                    $listAdditionalContent.find('li').first().addClass(opts.class.itemFocus);
                    return;
                }

                $activeItem = $listAdditionalContent.find('li' + opts.selector.itemFocus);
                $nextItem = $activeItem.next('li').first();

                // check if another list is available
                if (!$nextItem.length) {
                    $activeList = $activeItem.closest('*[data-group]');
                    $nextList = $activeList.next();

                    if ($nextList.length) {
                        $nextItem = $nextList.find('li').first();
                    }
                }

                // jump to first
                if (!$nextItem.length) {
                    $activeItem.removeClass(opts.class.itemFocus);
                    $listAdditionalContent.find('li').first().addClass(opts.class.itemFocus);
                    return;
                }

                $activeItem.removeClass(opts.class.itemFocus);
                $nextItem.addClass(opts.class.itemFocus);
            }

            if (keyCode === keyMap.UP) {

                // select first item
                if (!$listAdditionalContent.find(opts.selector.itemFocus).length) {
                    $listAdditionalContent.find('li').last().addClass(opts.class.itemFocus);
                    return;
                }

                $activeItem = $listAdditionalContent.find('li' + opts.selector.itemFocus);
                $nextItem = $activeItem.prev('li').first();

                // check if another list is available
                if (!$nextItem.length) {
                    $activeList = $activeItem.closest('*[data-group]');
                    $nextList = $activeList.prev();

                    if ($nextList.length) {
                        $nextItem = $nextList.find('li').last();
                    }
                }

                // jump to last
                if (!$nextItem.length) {
                    $activeItem.removeClass(opts.class.itemFocus);
                    $listAdditionalContent.find('li').last().addClass(opts.class.itemFocus);
                    return;
                }

                $activeItem.removeClass(opts.class.itemFocus);
                $nextItem.addClass(opts.class.itemFocus);
            }

            if (keyCode === keyMap.RIGHT || keyCode === keyMap.LEFT) {

                if (opts.listActive === opts.listMap.additional) {

                    // rest active class for products
                    opts.listMap.additional.find(opts.selector.itemFocus).removeClass(opts.class.itemFocus);

                    // activate new list
                    opts.listActive = opts.listMap.products;

                    // select first item from new list
                    opts.listActive.find('li').first().addClass(opts.class.itemFocus);

                    return;
                }

                // rest active class for products
                opts.listMap.products.find(opts.selector.itemFocus).removeClass(opts.class.itemFocus);

                // activate new list
                opts.listActive = opts.listMap.additional;

                // select first item from new list
                opts.listActive.find('li').first().addClass(opts.class.itemFocus);
            }

            if (keyCode === keyMap.ENTER) {
                var $selectedItem = me.selectedItemByKeyboardNavigation();

                if (!$selectedItem) {
                    return;
                }

                var $link = $selectedItem.find('a');

                if (!$link.attr('href').length) {
                    return;
                }

                window.location = $link.attr('href');
            }
        },

        selectedItemByKeyboardNavigation: function () {
            var me = this;

            $.publish('plugin/swSearch/hqgmbh/onSelectedItemKeyboardNavigation', [me]);

            var $results = me.$el.find(me.opts.selector.results),
                    $selectedItem = $results.find(me.opts.selector.itemFocus);

            if (!$selectedItem.length) {
                return false;
            }

            return $selectedItem;
        },

        onSearchFieldClick: function () {
            var me = this;

            $.publish('plugin/swSearch/hqgmbh/onSearchFieldClick', [me]);

            if (!me.opts.searchTerm || me.opts.searchTerm != me.opts.loadedSearchTerm) {
                return;
            }

            if (!me.opts.searchTerm.length) {
                return;
            }

            me.displayModal();
        },

        onImagesLoaded: function () {
            var me = this;
            var t2;

            t2 = performance.now();
//            console.log(this,"imageloading complete: It took "+ (t2 - me.imageLoadingTimeStart) +" milliseconds.");

            $.publish('plugin/swSearch/hqgmbh/onImagesLoaded', [me]);

        },

        onResize: function () {
            var me = this;

            if (!me.opts.searchModalOpenend) {
                return;
            }

            $.publish('plugin/swSearch/hqgmbh/onResize', [me]);

        },

        triggerSearchRequest: function (searchTerm) {
            var me = this;
            $.publish('plugin/swSearch/hqgmbh/onTriggerSearchRequest', [me, searchTerm]);

            me.opts.searchTerm = searchTerm;
            me.lastSearchTerm = searchTerm;
            searchTerm = $.trim(searchTerm);
            if (searchTerm.length <= 0) {
                me.closeResult(false);
                return;
            }

            if (me.lastSearchAjax) {
                me.lastSearchAjax.abort();
            }

            me.lastSearchAjax = $.ajax({
                'url': me.opts.suggestUrl,
                'data': {
                    'q': searchTerm
                },
                'success': function (response) {
                    me.compareResult(response);
                }
            });
        },

        triggerFilterSearchRequest: function (elm, event) {
            var me = this;
            var searchterm = me.lastSearchTerm;
            var data = {};
            var $checkbox;
            var optionarr = [];
            $.publish('plugin/swSearch/hqgmbh/triggerFilterSearchRequest', [me, searchterm]);

            if (searchterm.length <= 0) {
                me.closeResult(false);
                return;
            }
            if (me.lastSearchAjax) {
                me.lastSearchAjax.abort();
            }

            me.$filterelements.each(function () {
                if ($(this).hasClass('facet--price')) {
                    data["min"] = parseFloat($(this).find('*[data-range-slider="true"] .range-info--min ~ .range-info--label').text().replace(',', '.'));
                    data["max"] = parseFloat($(this).find('*[data-range-slider="true"] .range-info--max ~ .range-info--label').text().replace(',', '.'));
                } else {
                    $(this).find('.filter-panel--option').each(function (index) {
                        $checkbox = $(this).find('.filter-panel--input > input');
                        if ($checkbox.prop("checked")) {
                            optionarr.push(parseInt($checkbox.val()));
                        }
                    });
                    if (optionarr.length) {
                        data[$(this).data('field-name')] = optionarr.join('|');
                    }
                }

                optionarr = [];
            });

            data['q'] = searchterm;
            me.lastSearchAjax = $.ajax({
                'url': me.opts.suggestUrl,
                'data': data,
                'success': function (response) {
                    me.compareResult(response);
                }
            });
        },

        compareResult: function (response) {
            var me = this,
                    rawSearchTerm = me.$el.find(me.opts.selector.field).val(),
                    searchTerm = $.trim(rawSearchTerm);

            $.publish('plugin/swSearch/hqgmbh/compareResult', [me, rawSearchTerm, searchTerm, response]);

            if (response.term != searchTerm) {
                return;
            }

            me.opts.loadedSearchTerm = searchTerm;

            // reset default searchable list for keyboard navigation
            me.opts.listActive = me.opts.listMap.additional;

            me.showResult(response);
            me.showFilterResult(response, response.elasticConfig.displayFilter);
            me.registerResizeEvents();
            me.displayModal();
        },

        showResult: function (response) {
            var me = this;

            $.publish('plugin/swSearch/hqgmbh/onShowResult', [me, response]);

            if (!response.totalCount
                    && (!response.manufacturerSuggestion.length || !response.elasticConfig.displaySupplier)
                    && (!response.contentSuggestion.length || !response.elasticConfig.displayContent)
                    && (!response.categorySuggestion.length || !response.elasticConfig.displayCategories)
                    && (!response.blogSuggestion.length || !response.elasticConfig.displayBlogs)
                    && (!response.emotionSuggestion.length || !response.elasticConfig.displayEmotions)
                    ) {
                $(me.opts.selector.searchResultsCount).parent().parent().hide();
                me.$el.find(me.opts.selector.results).find('.list--products.product--box:not(.ajax--products)').show();
            } else if (!response.totalCount) {
                $(me.opts.selector.searchResultsCount).parent().parent().hide();
                me.$el.find(me.opts.selector.results).find('.list--products.product--box:not(.ajax--products)').hide();
            } else {
                $(me.opts.selector.searchResultsCount).parent().parent().show();
                me.$el.find(me.opts.selector.results).find('.list--products.product--box:not(.ajax--products)').hide();
            }

            //render left Side
            me.renderSupplierList(response.manufacturerSuggestion, response.elasticConfig.displaySupplier, response.filterManufacturer, response.elasticConfig.manufacturerMaxItems);
            me.renderContentList(response.contentSuggestion, response.elasticConfig.displayContent);
            me.renderCategoryList(response.categorySuggestion, response.elasticConfig.displayCategories, response.productCategory, response.elasticConfig.categoryMaxItems);
            me.renderBlogList(response.blogSuggestion, response.elasticConfig.displayBlogs);
            me.renderEmotionList(response.emotionSuggestion, response.elasticConfig.displayEmotions);

            //render right Side
            me.renderProductList(response.products, response.elasticConfig.displayArticleprices, response.totalCount, response.elasticConfig.displayUnit);
            me.renderSearchList(response.searchSuggestion, response.elasticConfig.displaySuggest);
            me.renderResponseButton(response.term);

            if (!StateManager.isCurrentState('xs')) {
                $('body').on(me.getEventName('click touchstart'), $.proxy(me.onClickBody, me));
            }
        },

        onClickBody: function (event) {
            var me = this
                    , target = event.target
                    , pluginEl = me.$el[0]
                    , resultsEl = me.$results[0];
            if (target === pluginEl || target === resultsEl || $.contains(pluginEl, target) || $.contains(resultsEl, target)) {
                return;
            }
            // so that onClickBody will always work
//            $body.off(me.getEventName('click touchstart'));
            me.closeMobileSearch();
        },

        showFilterResult: function (response, display) {
            var me = this,
                    filterfacets = response.searchResultFacets,
                    facetname = "",
                    fieldname = "",
                    fieldlabel = "",
                    filterhtmlbeg = "<div class='facet-panel--body panel--body filter--facet-container'>",
                    filterhtmlend = "</div>",
                    filterhtmlinner = "",
                    filterhtml = "",
                    options = "",
                    baseContainer = $(me.opts.listMap.ajax.filter),
                    paneloptionhtml = "";

            if (!display) {
                var $group = baseContainer.closest('*[data-group]');
                $group.addClass(me.opts.class.hidden);
                return;
            }

            for (var item in filterfacets) {
                facetname = filterfacets[item].facetName;
                fieldname = filterfacets[item].fieldName;
                fieldlabel = filterfacets[item].label;
                options = filterfacets[item].values;

                if (fieldname == "cf") {
                    paneloptionhtml = me.addFilterValueTree(me, options, 0, null, "", fieldname, filterfacets[item].active);
                    filterhtmlinner += "<div class='filter-panel filter--value-tree facet--" + facetname + "'\n\
                                        data-filter-type='value-tree'\n\
                                        data-facet-name='" + facetname + "'\n\
                                        data-field-name='" + fieldname + "'>\n\
                                            <div class='filter-panel--flyout'>";
                    filterhtmlinner += $('<label>', {
                        class: me.opts.filter.titleClass,
                        text: fieldlabel
                    }).prop('outerHTML');
                    filterhtmlinner += "<span class='filter-panel--icon'></span>\n\
                                                <div class='filter-panel--content'>\n\
                                                    " + paneloptionhtml + "\n\
                                                </div>\n\
                                            </div>\n\
                                        </div>";
                } else if (fieldname == "s") {
                    var indicator = "value-list";
                    paneloptionhtml = me.addFilterMultiSelection(options, fieldname);

                    filterhtmlinner += "<div class='filter-panel filter--multi-selection filter--facet-value-list facet--" + facetname + "'\n\
                                        data-filter-type='value-tree'\n\
                                        data-facet-name='" + facetname + "'\n\
                                        data-field-name='" + fieldname + "'>\n\
                                            <div class='filter-panel--flyout'>";
                    filterhtmlinner += $('<label>', {
                        class: me.opts.filter.titleClass,
                        text: fieldlabel
                    }).prop('outerHTML');
                    filterhtmlinner += "<span class='filter-panel--icon'></span>\n\
                                                <div class='filter-panel--content input-type--" + indicator + "'>\n\
                                                    <ul class='filter-panel--option-list'>\n\
                                                        " + paneloptionhtml + "\n\
                                                    </ul>\n\
                                                </div>\n\
                                            </div>\n\
                                        </div>";
                } else if (facetname == "price") {
                    var startMin = filterfacets[item].activeMin,
                            startMax = filterfacets[item].activeMax,
                            rangeMin = filterfacets[item].min,
                            rangeMax = filterfacets[item].max,
                            minFieldName = filterfacets[item].minFieldName,
                            maxFieldName = filterfacets[item].maxFieldName,
                            label = filterfacets[item].label,
                            active = filterfacets[item].active,
                            suffix = filterfacets[item].suffix,
                            roundPretty = 'false',
                            format = response.elasticConfig.currencyFormat,
                            stepCount = 100,
                            digits = 2,
                            stepCurve = 'linear',
                            html = "",
                            addDisabled = false;

                    if (!active || startMin == 0) {
                        addDisabled = true;
                    }

                    html = $('<div>', {
                        class: 'filter-panel filter--range facet--' + facetname
                    });
                    html.attr('data-filter-type', 'range').attr('data-facet-name', facetname).attr('data-field-name', facetname);
                    html.html($('<div>', {
                        class: 'filter-panel--flyout',
                        html: $('<label>', {
                            class: 'filter-panel--title',
                            text: label
                        }).add($('<span>', {
                            class: 'filter-panel--icon'
                        })).add($('<div>', {
                            class: 'filter-panel--content',
                            html: $('<div>', {
                                class: 'range-slider',
                                html: $('<input>', {
                                    type: 'hidden',
                                    id: minFieldName,
                                    name: minFieldName,
                                    value: startMin
                                }).add($('<input>', {
                                    type: 'hidden',
                                    id: maxFieldName,
                                    name: maxFieldName,
                                    value: startMax
                                })).add($('<div>', {
                                    class: 'filter-panel--range-info',
                                    html: $('<span>', {
                                        class: 'range-info--min',
                                        text: 'von '
                                    }).add($('<label>', {
                                        class: 'range-info--label',
                                        for : minFieldName,
                                        text: startMin
                                    })).add($('<span>', {
                                        class: 'range-info--max',
                                        text: 'bis '
                                    })).add($('<label>', {
                                        class: 'range-info--label',
                                        for : maxFieldName,
                                        text: startMax
                                    }))
                                }))
                            })
                        }))
                    }));
                    if (addDisabled) {
                        html.find('input#' + minFieldName).attr('disabled', 'disabled');
                        html.find('input#' + maxFieldName).attr('disabled', 'disabled');
                    }
                    html.find('.range-slider').attr('data-range-slider', true).attr('data-roundPretty', roundPretty)
                            .attr('data-labelFormat', format).attr('data-suffix', suffix)
                            .attr('data-stepCount', stepCount).attr('data-stepCurve', stepCurve)
                            .attr('data-startMin', startMin).attr('data-digits', digits)
                            .attr('data-startMax', startMax).attr('data-rangeMin', rangeMin)
                            .attr('data-rangeMax', rangeMax);
                    html.find('div.filter-panel--range-info label:nth-of-type(1)').attr('data-range-label', 'min');
                    html.find('div.filter-panel--range-info label:nth-of-type(2)').attr('data-range-label', 'max');

                    filterhtmlinner = filterhtmlinner + html.prop('outerHTML');
                }
            }
            if (filterhtmlinner) {
                filterhtml = filterhtmlbeg + filterhtmlinner + filterhtmlend;
            }
            $.publish('plugin/swSearch/hqgmbh/onShowFilterResult', [me, response]);
            me.renderFilterList(filterhtml);
            me.registerFilterEvents();

        },

        addFilterValueTree: function (me, options, level, parent, treehtml, fieldname, itemactive) {
            var levelstr = "";
            var disablespan = "";
            var disableinput = "";
            var disabled = false;
            var inputhtml = "";

            if (level > 0) {
                levelstr = "sub-lvel level--" + level;
            }
            treehtml += "<ul class='filter-panel--option-list" + levelstr + "'>";
            for (var option in options) {
                if (!options[option].active && itemactive) {
                    disabled = true;
                }
                if (disabled) {
                    disablespan = "is--disabled";
                    disableinput = "disabled";
                }
                if (options[option].active) {
                    disableinput = "checked";
                }
                treehtml += "<li class='filter-panel--option value-tree--option'>\n\
                                    <div class='option--container value-tree--container'>\n\
                                        <span class='filter-panel--input filter-panel--checkbox " + disablespan + "'>";
                inputhtml = $('<input>', {
                    type: 'checkbox',
                    id: "hqes__" + fieldname + "__" + options[option].id,
                    name: "hqes__" + fieldname + "__" + options[option].id,
                    value: options[option].id
                });
                if (disableinput) {
                    inputhtml.attr(disableinput, '');
                }
                inputhtml = inputhtml.prop('outerHTML');
                treehtml += inputhtml;
                treehtml += "<span class='input--state checkbox--state'>&nbsp;</span>\n\
                                        </span>";
                treehtml += $('<label>', {
                    class: 'filter-panel--label value-tree--label',
                    for : "hqes__" + fieldname + "__" + options[option].id,
                    text: options[option].label
                }).prop('outerHTML');
                treehtml += "</div>";
                if (!option.values) {
                    me.addFilterValueTree(me, option.values, (level + 1), option.id, "", "", "");
                }
                treehtml += "</li>";

                disabled = false;
                disablespan = "";
                disableinput = "";
            }
            treehtml += "</ul>";
            return treehtml;
        },

        addFilterMultiSelection: function (options, fieldname) {
            var inputtype = "checkbox";
            var disableinput = "";
            var multiselectionhtml = "";
            var inputhtml = "";

            for (var option in options) {
                if (options[option].active) {
                    disableinput = "checked";
                }
                multiselectionhtml += "<li class='filter-panel--option'>\n\
                                        <div class='option--container'>\n\
                                            <span class='filter-panel--input filter-panel--" + inputtype + "'>";
                inputhtml = $('<input>', {
                    type: inputtype,
                    id: "hqes__" + fieldname + "__" + options[option].id,
                    name: "hqes__" + fieldname + "__" + options[option].id,
                    value: options[option].id
                });
                if (disableinput) {
                    inputhtml.attr(disableinput, '');
                }
                inputhtml = inputhtml.prop('outerHTML');
                multiselectionhtml += inputhtml;
                multiselectionhtml += "<span class='input--state " + inputtype + "--state'>&nbsp;</span>\n\
                                            </span>";
                multiselectionhtml += $('<label>', {
                    class: 'filter-panel--label',
                    for : "hqes__" + fieldname + "__" + options[option].id,
                    text: options[option].label
                }).prop('outerHTML');
                multiselectionhtml += "</div>\n\
                                       </li>";
                disableinput = "";
            }
            return multiselectionhtml;
        },

        renderProductList: function (matches, displayprice, count, displayunit) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.products);

            $.publish('plugin/swSearch/hqgmbh/onRenderProductList', [me, matches]);

            me.resetBaseContainer(baseContainer);

            if (!matches.length) {
                me.generateEmptyText(baseContainer, true);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            $.each(matches, function (i, match) {
                var $item = me.createProductItem(match, displayprice, displayunit);

                $.publish('plugin/swSearch/hqgmbh/renderProduct', [me, $item, match, baseContainer]);

                baseContainer.append($item);
            });
            $(me.opts.selector.searchResultsCount).text(count);
        },

        renderFilterList: function (match) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.filter),
                    $item = match;

            $.publish('plugin/swSearch/hqgmbh/onRenderFilterList', [me, match]);

            me.resetBaseContainer(baseContainer);

            if (!(match).length) {
                me.generateEmptyText(baseContainer, false);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            baseContainer.append($item);
            $.publish('plugin/swSearch/hqgmbh/renderFilter', [me, $item, match, baseContainer]);
            me.$el.find(me.opts.selector.filter.facetContainer).show();
        },

        createProductItem: function (match, displayprice, displayunit) {
            var me = this;
            var image = match.cover;

            $.publish('plugin/swSearch/hqgmbh/onCreateProductItem', [me, match]);

            if (!match.cover) {
                image = me.opts.noImageUrl;
            }

            var $item = $('<li>', {
                html: $('<a>', {
                    class: 'product-link',
                    href: match.link,
                    title: match.title,
                    html: $('<div>', {
                        class: 'image',
                        html: $('<a>', {
                            href: match.link,
                            title: match.title,
                            html: $('<img>', {
                                src: image,
                                alt: match.title,
                                class: 'image hq--search-image'
                            })
                        })
                    }).add($('<div>', {
                        class: 'description',
                        html: $('<a>', {
                            href: match.link,
                            title: match.title,
                            html: match.highlighted
                        }).add($('<span>', {
                            html: match.shortDescription
                        }))
                    }))
                })
            });
            var $price = $('<div>', {
                class: 'product--price',
                html: $('<span>', {
                    class: 'price--default is--nowrap',
                    text: me.decodeEntities(match.calcPriceFormatted) + ' *'
                })
            });
            var $priceUnit = "";
            if (match.purchaseUnit && match.unitName) {
                $priceUnit = $('<div>', {
                    class: 'price--unit',
                    html: $('<span>', {
                        class: 'price--label label--purchase-unit',
                        text: 'Inhalt:'
                    }).add($('<span>', {
                        class: 'is--nowrap',
                        text: ' ' + match.purchaseUnit + ' ' + match.unitName
                    }))
                });
            }
            if (match.calcPriceFormatted && displayprice) {
                $($item).find('div.description').append($price.prop('outerHTML'));
            }
            if (match.unitName && match.purchaseUnit && displayunit) {
                $($item).find('div.description').append($priceUnit.prop('outerHTML'));
            }
            return $item;
        },

        renderSearchList: function (matches, display) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.search);

            $.publish('plugin/swSearch/hqgmbh/onRenderSearchList', [me, matches]);

            me.resetBaseContainer(baseContainer);

            if (!display) {
                var $group = baseContainer.closest('*[data-group]');
                $group.addClass(me.opts.class.hidden);
                return;
            }
            if (matches == null || !matches.length) {
                me.generateEmptyText(baseContainer, false);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            $.each(matches, function (i, match) {
                var $item = $('<li>', {
                    html: $('<a>', {
                        href: me.opts.searchUrl + '?q=' + match.encoded,
                        html: match.highlighted
                    })
                });

                $.publish('plugin/swSearch/hqgmbh/renderSearch', [me, $item, match, baseContainer]);

                baseContainer.append($item);
            });
        },

        renderSupplierList: function (matches, display, filterMatches, maxSupplierCount) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.supplier),
                    imageClass = "",
                    $item,
                    newMatch;

            if (!Array.isArray(filterMatches)) {
                filterMatches = [];
            }
            if (filterMatches.length) {
                newMatch = filterMatches;
            } else {
                newMatch = matches;
            }

            $.publish('plugin/swSearch/hqgmbh/onRenderSupplierList', [me, newMatch]);

            me.resetBaseContainer(baseContainer);

            if (!display) {
                var $group = baseContainer.closest('*[data-group]');
                $group.addClass(me.opts.class.hidden);
                return;
            }
            if (!newMatch.length) {
                me.generateEmptyText(baseContainer, false);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            $.each(newMatch, function (i, match) {
                if (i < maxSupplierCount) {
                    if (match.cover) {
                        imageClass = "hq_es--has-image";
                    }
                    $item = $('<li>', {
                        class: imageClass,
                        html: $('<a>', {
                            href: match.link,
                            title: match.title
                        })
                    });
                    if (match.cover) {
                        $item.find('a').html("<img src='" + match.cover + "' alt='" + match.title + "'/>");
                    } else {
                        $item.find('a').html(match.highlighted);
                    }

                    $.publish('plugin/swSearch/hqgmbh/renderSupplier', [me, $item, match, baseContainer]);

                    baseContainer.append($item);
                    imageClass = $item = "";
                }
            });
        },

        renderContentList: function (matches, display) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.content);

            $.publish('plugin/swSearch/hqgmbh/onRenderContentList', [me, matches]);

            me.resetBaseContainer(baseContainer);

            if (!display) {
                var $group = baseContainer.closest('*[data-group]');
                $group.addClass(me.opts.class.hidden);
                return;
            }
            if (!matches.length) {
                me.generateEmptyText(baseContainer, false);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            $.each(matches, function (i, match) {

                var $item = $('<li>', {
                    html: $('<a>', {
                        href: match.link,
                        html: match.highlighted,
                        title: match.title
                    })
                });

                $.publish('plugin/swSearch/hqgmbh/renderContent', [me, $item, match, baseContainer]);

                baseContainer.append($item);
            });
        },

        renderCategoryList: function (matches, display, productCategory, maxCountCat) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.category),
                    newMatch = [];

            $.publish('plugin/swSearch/hqgmbh/onRenderCategoryList', [me, matches]);

            me.resetBaseContainer(baseContainer);

            var removeKeys = [];
            var duplicate = -1;

            if (!Array.isArray(productCategory)) {
                productCategory = [];
            }
            this.removeItem(matches);
            this.removeItem(productCategory);

            $.each(matches, function (i) {
                $.each(productCategory, function (k) {
                    if (matches[i].title == productCategory[k].title) {
                        duplicate = k;
                    }
                });
                //dont display duplicate category if link is not correct (duplicate category, no seo url)
                if (duplicate >= 0 || matches[i].link.search("sCategory") !== -1) {
                    removeKeys.push(duplicate);
                }
                duplicate = -1;
            });
            $.each(removeKeys, function (i) {
                productCategory.splice(removeKeys[i], 1);
            });

            newMatch = matches.concat(productCategory);

            if (!display) {
                var $group = baseContainer.closest('*[data-group]');
                $group.addClass(me.opts.class.hidden);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            if (!newMatch.length) {
                me.generateEmptyText(baseContainer, false);
                return;
            }
            $.each(newMatch, function (i, match) {
                if (i < maxCountCat) {
                    var $item = $('<li>', {
                        html: $('<a>', {
                            href: match.link,
                            html: match.highlighted,
                            title: match.title
                        })
                    });

                    $.publish('plugin/swSearch/hqgmbh/renderCategory', [me, $item, match, baseContainer]);

                    baseContainer.append($item);
                }
            });
        },

        renderBlogList: function (matches, display) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.blog);

            $.publish('plugin/swSearch/hqgmbh/onRenderBlogList', [me, matches]);

            me.resetBaseContainer(baseContainer);

            if (!display) {
                var $group = baseContainer.closest('*[data-group]');
                $group.addClass(me.opts.class.hidden);
                return;
            }
            if (!matches.length) {
                me.generateEmptyText(baseContainer, false);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            $.each(matches, function (i, match) {

                var $item = $('<li>', {
                    html: $('<a>', {
                        href: match.link,
                        html: match.title,
                        title: match.title
                    })
                });

                $.publish('plugin/swSearch/hqgmbh/renderBlog', [me, $item, match, baseContainer]);

                baseContainer.append($item);
            });
        },

        renderEmotionList: function (matches, display) {
            var me = this,
                    baseContainer = $(me.opts.listMap.ajax.emotion);

            $.publish('plugin/swSearch/hqgmbh/onRenderEmotionList', [me, matches]);

            me.resetBaseContainer(baseContainer);

            if (!display) {
                var $group = baseContainer.closest('*[data-group]');
                $group.addClass(me.opts.class.hidden);
                return;
            }
            if (!matches.length) {
                me.generateEmptyText(baseContainer, false);
                return;
            } else {
                baseContainer.closest('*[data-group]').show();
            }

            $.each(matches, function (i, match) {

                var $item = $('<li>', {
                    html: $('<a>', {
                        href: match.link,
                        html: match.title,
                        title: match.title
                    })
                });

                $.publish('plugin/swSearch/hqgmbh/renderEmotion', [me, $item, match, baseContainer]);

                baseContainer.append($item);
            });
        },

        renderResponseButton: function (term) {
            var me = this,
                    resultsLink = me.opts.searchUrl + '?q=' + term;
            $(me.opts.selector.resultsButton).attr('href', resultsLink);
            $(me.opts.selector.searchResultsCountTerm).text('"' + term + '"');
        },

        open: function (elm, closeSiblings) {
            var me = this;

            if (closeSiblings) {
                $(elm).siblings('*[data-filter-type]').removeClass(me.opts.filter.collapseCls);
            }

            $(elm).addClass(me.opts.filter.collapseCls);

            $.publish('plugin/swSearch/onFilterOpen', [me, elm]);
        },

        /**
         * Closes the component flyout panel.
         */
        close: function (elm) {
            var me = this;

            $(elm).removeClass(me.opts.filter.collapseCls);

            $.publish('plugin/swSearch/onFilterClose', [me, elm]);
        },

        /**
         * Toggles the viewed state of the component.
         */
        toggleCollapse: function (elm) {
            var me = this;
            var shouldOpen = !$(elm).hasClass(me.opts.filter.collapseCls);

            if ($(elm).hasClass('is--disabled')) {
                me.close(elm);
                return;
            }

            if (shouldOpen) {
                me.open(elm, true);
            } else {
                me.close(elm);
            }

            $.publish('plugin/swSearch/onFilterToggleCollapse', [me, shouldOpen, this]);
        },

        resetBaseContainer: function (baseContainer) {
            var me = this;

            $.publish('plugin/swSearch/hqgmbh/onResetBaseContainer', [me, baseContainer]);

            baseContainer.empty();

            var $group = baseContainer.closest('*[data-group]');
            $group.removeClass(me.opts.class.hidden);
        },

        generateEmptyText: function (baseContainer, isProducts) {

            var me = this,
                    maxCount = baseContainer.data('max'),
                    $group = baseContainer.closest('*[data-group]'),
                    $emptyItem;

            $.publish('plugin/swSearch/hqgmbh/onGenerateEmptyText', [me, baseContainer]);

            if (!maxCount) {
                $group.addClass(me.opts.class.hidden);
            }
            $emptyItem = $('<li>', {
                class: 'entry--empty',
                html: $('<i>', {
                    class: 'icon--info'
                }).add($('<span>', {
                    html: baseContainer.data('empty')
                }))
            });
            if (isProducts) {
                $(me.opts.selector.searchResultsCount).text("0");
            }

            baseContainer.html($emptyItem);
            baseContainer.parent().hide();
        },

        displayModal: function () {
            var me = this,
                    $storyTellingPlugin = $('.emotion-storytelling').data('plugin_swStoryTelling'),
                    $pageWrap = $('.page-wrap'),
                    additionalListLength,
                    additionalListHeaderLength;

            $.publish('plugin/swSearch/hqgmbh/onDisplayModal', [me, $storyTellingPlugin, $pageWrap]);

            if (me.opts.searchModalOpenend) {
                return;
            }

            if ($(me.opts.selector.form_kt).length) {
                $(me.opts.selector.form_kt).addClass(me.opts.class.highlighted);
            } else {
                //Stickymenu
                if ($(me.opts.selector.sticky.menu).length) {
                    $(me.opts.selector.sticky.menu).addClass('hq_es--searchActive');
                }
                if (me.opts.highlightInput) {
                    me.$el.find(me.opts.selector.form).addClass(me.opts.class.highlighted);
                }
            }

            //Wenn alles nicht angezeigt werden soll -> entferne leere zusätzliche Box
            additionalListLength = $(me.opts.selector.results).find(me.opts.selector.list.additional).children("div[data-group]").length;
            additionalListHeaderLength = $(me.opts.selector.results).find(me.opts.selector.list.additional).children("div[data-group].is--hidden").length;
            if (additionalListLength === additionalListHeaderLength) {
                $(me.opts.selector.results).addClass("remove--additional-block");
            }

            if ($pageWrap.css('transform') && $storyTellingPlugin) {
                $pageWrap.removeAttr('style');
                $storyTellingPlugin.isOffCanvas = true;
            }

            me.$el.find(me.opts.selector.results).addClass('is--open');

            me.opts.searchModalOpenend = true;
        },

        closeResult: function (modalclose) {
            var me = this;
            var $eventTrigger = me.$el.find(me.opts.selector.sticky.entryTrigger);
            var $mainForm = me.$el.find(me.opts.selector.form);
            var classSerachActive = me.opts.class.searchActive;
            var classSerachDisplay = me.opts.class.searchDisplay;
            var $storyTellingPlugin = $('.emotion-storytelling').data('plugin_swStoryTelling');

            $.publish('plugin/swSearch/hqgmbh/onCloseResult', [me, $storyTellingPlugin]);

            me.$el.find(me.opts.selector.results).removeClass('is--open');
            if (modalclose) {
                // ifs with hasclass maybe not needed
                if ($eventTrigger.hasClass(classSerachActive)) {
                    $eventTrigger.removeClass(classSerachActive);
                }
                if ($mainForm.hasClass(classSerachDisplay)) {
                    $mainForm.removeClass(classSerachDisplay);
                }
            }

            if ($(me.opts.selector.form_kt).length) {
                $(me.opts.selector.form_kt).removeClass(me.opts.class.highlighted);
            } else {
                if ($mainForm.hasClass(me.opts.class.highlighted)) {
                    $mainForm.removeClass(me.opts.class.highlighted);
                }
                //Stickymenu
                if ($(me.opts.selector.sticky.menu).length) {
                    $(me.opts.selector.sticky.menu).removeClass('hq_es--searchActive');
                }
            }

            if ($storyTellingPlugin) {
                $storyTellingPlugin.isOffCanvas = false;
            }

            me.opts.searchModalOpenend = false;
        },

        decodeEntities: function (encodedString) {
            var textArea = document.createElement('textarea');
            textArea.innerHTML = encodedString;
            return textArea.value;
        },

        removeItem: function (arr) {
            var delIndex = 0;

            $.each(arr, function (i) {
                if (arr[i].link.search("sCategory") !== -1) {
                    delIndex = i;
                }
            });
            if (delIndex) {
                arr.splice(delIndex, 1);
            }
        }
    });
})(jQuery, StateManager, window);

