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



//{namespace name="backend/plugins/hq_enterprise_search/main"}

Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.main.Settings', {
    extend: 'Shopware.model.Container',
    alias: 'widget.HQGmbHEnterpriseSearch-main-settings',
    record: Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.model.Settings'),

    style: {
        background: '#ebedef'
    },

    configure: function () {
        var me = this;
        return {
            controller: 'HQGmbHEnterpriseSearchSettings',
            fieldSets: [
                {
                    title: '{s name="settings/general"}general{/s}',
                    fields: {
                        replaceDefault: {
                            fieldLabel: '{s name="settings/replace_default"}replace default{/s}',
                            xtype: 'checkbox',
                            helpText: '{s name="settings/replace_detault_hint"}Replace previous searchqueries. <br/> <b>Attention</b>: Depending on plugin load order, this might effekt other plugins aswell. If this option is activ, then the Searchoperator AND only works with own added Relevances{/s}'
                        },
                        phoneticType: {
                            fieldLabel: '{s name="settings/phonetic_type"}phonetic matching{/s}',
                            xtype: 'combo',
                            store: [
                                [ 'soundex', '{s name="settings/phonetic_type/soundex"}Soundex{/s}' ],
                                [ 'metaphone', '{s name="settings/phonetic_type/metaphone"}Metaphone{/s}' ],
                                [ 'koelnerphonetik', '{s name="settings/phonetic_type/koelnerphonetik"}Koelner Phonetic{/s}' ]
                            ],
                            forceSelection: true,
                            helpText: '{s name="settings/phonetic_hint"}the search process{/s}'
                        },
                        traceAjaxSearch: {
                            fieldLabel: '{s name="settings/trace_ajax_search"}log ajax search{/s}',
                            xtype: 'checkbox',
                            value: true,
                            helpText: '{s name="settings/trace_ajax_search_hint"}Save searchterms from users{/s}'
                        },
                        searchOperation: {
                            fieldLabel: '{s name="settings/search_operation"}Searchoperation{/s}',
                            xtype: 'combo',
                            store: [
                                [ 'and', '{s name="settings/search_operation/and"}And{/s}' ],
                                [ 'or', '{s name="settings/search_operation/or"}Or{/s}' ]
                            ],
                            helpText: '{s name="settings/search_operation_hint"}AND/OR - Searchoperation for the ajax search{/s}'
                        },
                        hidePossibleResults: {
                            fieldLabel: '{s name="settings/hide_possible_results"}Hide possible results{/s}',
                            xtype: 'checkbox',
                            value: false,
                            helpText: '{s name="settings/hide_possible_results_hint"}Hide possible results for filters{/s}'
                        }
                    }
                },
                
                {
                    title: '{s name="settings/display"}display{/s}',
                    fields: {
                        displaySupplier: {
                            fieldLabel: '{s name="settings/display/supplier"}Display suppliers{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/supplier_hint"}Display suppliers in the ajax search{/s}'
                        },
                        displayContent: {
                            fieldLabel: '{s name="settings/display/contents"}Display content{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/contents_hint"}Display content in the ajax search{/s}'
                        },
                        displayCategories: {
                            fieldLabel: '{s name="settings/display/categories"}Display categories{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/categories_hint"}Display categories in the ajax search{/s}'
                        },
                        displayBlogs: {
                            fieldLabel: '{s name="settings/display/blogs"}Display blogarticle{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/blogs_hint"}Display blogarticle in the ajax search{/s}'
                        },
                        displayEmotions: {
                            fieldLabel: '{s name="settings/display/emotions"}Display emotions{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/emotions_hint"}Display emotions in the ajax search{/s}'
                        },
                        displayArticleprices: {
                            fieldLabel: '{s name="settings/display/articleprice"}Display articleprice{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/articleprice_hint"}Display articleprices in the ajax search{/s}'
                        },
                        displayFilter: {
                            fieldLabel: '{s name="settings/display/filter"}Display Filter{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/filter_hint"}Display filter in the ajax search{/s}'
                        },
                        displaySuggest: {
                            fieldLabel: '{s name="settings/display/suggest"}Display suggests{/s}',
                            xtype: 'checkbox',
                            checked: true,
                            helpText: '{s name="settings/display/suggest_hint"}Display suggests in the ajax search{/s}'
                        },
                        displayResultSuggest: {
                            fieldLabel: '{s name="settings/display/result_suggest"}Display suggests in result page{/s}',
                            xtype: 'checkbox',
                            checked: true
                        },
                        displayUnit: {
                            fieldLabel: '{s name="settings/display/unit"}Display unit in result page{/s}',
                            xtype: 'checkbox',
                            checked: false
                        }
                    }
                },

                {
                    title: '{s name="settings/fuzzy_queries"}fuzzy queries{/s}',
                    fields: {
                        fuzziness: {
                            fieldLabel: '{s name="settings/fuzzy_queries/fuzziness"}fuzziness{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 0,
                            maxValue: 2,
                            value: 0,
                            helpText: '{s name="settings/fuzzy_queries/fuzziness_hint"}Damerau-Levenstein-Distance, Allowed values: 0=AUTO,1,2{/s}'
                        },
                        fuzzyPrefixLength: {
                            fieldLabel: '{s name="settings/fuzzy_queries/prefix_length"}prefixLength{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 0,
                            value: 0,
                            helpText: "{s name='settings/fuzzy_queries/prefix_length_hint'}don't change first X characters generating fuzzied terms{/s}"
                        },
                        fuzzyExpansions: {
                            fieldLabel: '{s name="settings/fuzzy_queries/max_expansions"}max expansions{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 1,
                            maxValue: 500,
                            value: 50,
                            helpText: '{s name="settings/fuzzy_queries/max_expansions_hint"}max number of terms created for fuzzy search{/s}'
                        }
                    }
                },
                {
                    title: '{s name="settings/prefix_queries"}prefix queries{/s}',
                    fields: {
                        prefixExpansions: {
                            fieldLabel: '{s name="settings/prefix_queries/max_expansion"}max expansions{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 1,
                            maxValue: 500,
                            value: 50,
                            helpText: '{s name="settings/prefix_queries/max_expansion_hint"}max number of suffixes created of last search term{/s}'
                        }
                    }
                },
                {
                    title: '{s name="settings/suggestion"}search term suggestion{/s}',
                    fields: {
                        suggestTermCount: {
                            fieldLabel: '{s name="settings/suggestion/suggest_term_count"}count{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 1,
                            maxValue: 10,
                            value: 5,
                            helpText: '{s name="settings/suggestion/suggest_term_count_hint"}Number of alternative terms suggested{/s}'
                        },
                        suggestWordLength: {
                            fieldLabel: '{s name="settings/suggestion/suggest_word_length"}min. word length{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 2,
                            value: 4,
                            helpText: '{s name="settings/suggestion/suggest_word_length_hint"}minimum length needed to suggestet terms{/s}'
                        }
                    }

                },
                {
                    title: '{s name="settings/additional"}additional options{/s}',
                    fields: {
                        categoryMaxItems: {
                            fieldLabel: '{s name="settings/additional/category_max_items"}Maximale Anzahl Kategorien{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 0,
                            value: 5
                        },
                        manufacturerMaxItems: {
                            fieldLabel: '{s name="settings/additional/manufacturer_max_items"}Maximale Anzahl Hersteller{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 0,
                            value: 5
                        },
                        contentMaxItems: {
                            fieldLabel: '{s name="settings/additional/content_max_items"}Maximale Anzahl Inhalte{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 0,
                            value: 5
                        },
                        blogMaxItems: {
                            fieldLabel: '{s name="settings/additional/blog_max_items"}Maximale Anzahl Blogs{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 0,
                            value: 5
                        },
                        emotionMaxItems: {
                            fieldLabel: '{s name="settings/additional/emotion_max_items"}Maximale Anzahl Einkaufswelten{/s}',
                            xtype: 'numberfield',
                            allowDecimals: false,
                            minValue: 0,
                            value: 5
                        },
                        boostTopSeller: {
                            fieldLabel: '{s name="settings/additional/boost_topseller"}boost topseller{/s}',
                            xtype: 'numberfield',
                            helpText: '{s name="settings/zero_disable"}0 to disable{/s}',
                            minValue: 0,
                            value: 0
                        },
                        boostNew: {
                            fieldLabel: '{s name="settings/additional/boost_new"}boost new articles{/s}',
                            xtype: 'numberfield',
                            helpText: '{s name="settings/zero_disable"}0 to disable{/s}',
                            minValue: 0,
                            value: 0
                        }
                    }
                }
            ]
        };
    },

    initComponent: function () {
        var me = this;
        me.callParent(arguments);

    }


});
