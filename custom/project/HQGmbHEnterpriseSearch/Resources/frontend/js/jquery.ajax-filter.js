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
//;
//(function ($, StateManager) {
//    'use strict';
//    $.plugin('hqgmbhAjaxFilter', {
//        alias: 'ajaxFilter',
//        defaults: {
//
//            /**
//             * Selector for FacetPanel Visibility/Collapse 
//             */
//            facetPanelToggleSelector: ".expander",
//            facetPanelBodySelector: ".facet-panel--body",
//            filterSelector: "[data-ajax-filter-type]",
//            searchFormSelector: ".main-search--form",
//            searchFieldSelector: ".main-search--field",
//            filterContainerSelector: '.main-search--filter-container'
//
//        },
//        init: function () {
////            debugger;
//            var me = this,
//                $el = me.$el,
//                opts = me.opts;
//            console.log("Init AjaxSearch");
//            console.log(me);
//            me.applyDataAttributes();
//            me.$facetPanelToggle = $el.find(opts.facetPanelToggleSelector);
//            me.$facetPanelBody = $el.find(opts.facetPanelBodySelector);
//            me.$searchForm = $(opts.searchFormSelector).first();
//            me.$searchField = me.$searchForm.find(opts.searchFieldSelector)
//            me.$filterContainer = me.$searchForm.find(opts.filterContainerSelector);
////            me.$filterContainer.empty();
//            me.addListeners();
//            me.initFilters();
//            if (StateManager.isCurrentState([ 'xs', 's' ])) {
//                this.toggleFacetPanelVisibility(false);
//            }
//
//
//
//        },
//        initFilters: function () {
//            var me = this;
//            me.$filters = me.$facetPanelBody.find(me.opts.filterSelector);
//            me.$filters.hqgmbhAjaxFilterComponent();
//            me._on(me.$filters, 'onChange', $.proxy(me.onFilterChange, me));
//
//        },
//        onFilterChange: function (event, filterPlugin, inputEl) {
//            var me = this;
//            console.log("Filter OnFilterChange")
//            console.log(event, filterPlugin, inputEl)
//            var fieldName = filterPlugin.fieldName;
//            var values = filterPlugin.collectValueList();
//            me.addToSearchForm(fieldName, values[fieldName].join("|"));
//            me.triggerAjaxSearch();
//        },
//        triggerAjaxSearch: function () {
//            var me = this;
//            console.log('trigger search');
//            $.publish('plugin/hqgmbhAjaxFilter/requestSearchRequest', [ me ]);
//        },
//        addToSearchForm: function (fieldName, fieldValue) {
//            var me = this;
//            var element = me.$filterContainer.find('input[name=' + fieldName + ']');
//            if (fieldValue) {
//                if (element.length == 0) {
//                    element = $('<input>', {
//                        type: 'hidden',
//                        name: fieldName,
//                        value: fieldValue
//                    });
//                    me.$filterContainer.append(element)
//                } else {
//                    element.val(fieldValue);
//                    element.attr('disabled', !(fieldValue + ''));//disable if empty
//                }
//            } else if (element.length > 0) {
//                element.remove();
//            }
//        },
//        addListeners: function () {
//            var me = this;
//            me._on(me.$facetPanelToggle, 'click', $.proxy(me.toggleFacetPanelVisibility, me, undefined));
//        },
//        toggleFacetPanelVisibility: function (visible) {
//            var me = this;
//            console.log(arguments);
//            if (visible === undefined) {
//                me.$facetPanelBody.toggle();
//                var icon = me.$facetPanelToggle.find('i');
//                icon.toggleClass('icon--plus icon--minus');
//            } else {
//                me.$facetPanelBody.toggle(visible);
//                var icon = me.$facetPanelToggle.find('i');
//                icon.toggleClass('icon--plus', !visible);
//                icon.toggleClass('icon--minus', visible);
//            }
//        },
//        destroy: function () {
//            console.log("destroy");
////            $.unsubscribe('plugin/swLiveSearch/onResponseSearchRequest');
//
//            /** @deprecated updated to 'sw' prefixed version */
////            $.unsubscribe('plugin/liveSearch/onResponseSearchRequest');
//
//            this._destroy();
//        }
//
//    });
//    $.subscribe('plugin/swSearch/onSearchResponse',
//        function (event, searchPlugin, callback, additionalParams) {
////            debugger;
////            console.log("filterplugin onsearchresponse", searchPlugin);
////            console.log("filterevent onsearchresponse", event);
////            console.log("filterme onsearchresponse", callback);
//            $(searchPlugin.$el).find(".search-results--panel").hqgmbhAjaxFilter();
//            $(searchPlugin.$el).find(".search-results--panel [data-infinite-scrolling-container='true']").hqgmbhInfiniteScrollingContainer();
//        }
//    );
//})(jQuery, StateManager);
