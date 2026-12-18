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

Ext.define('Shopware.apps.HQGmbHEnterpriseSearch.view.main.Preview', {
     extend: 'Shopware.grid.Panel',
    alias: 'widget.HQGmbHEnterpriseSearch-main-preview',
    store: Ext.create('Shopware.apps.HQGmbHEnterpriseSearch.store.Preview'),

    configure: function () {
        var me = this;
        return {
            columns: {
                name: {
                    header: '{s name=preview/previewNameColumn}Product name{/s}'
                },
                number: {
                    header: '{s name=preview/numberColumn}Number{/s}',
                    flex: 0.5
                },
                keywords: {
                    header: '{s name=preview/keywordsColumn}Keywords (Factor * Relevance){/s}',
                    renderer: me.renderKeywords
                },
                score: {
                    header: '{s name=preview/scoreColumn}Score{/s}',
                    flex: 0.25
                }
            },
            addButton: false,
            deleteButton: false
        };
    },
    renderKeywords: function (value, meta, record) {
        var me = this,
            result = '',
            keywords = value.split(','),
            relevances = record.get('relevances').split(',');

        if (record.get('isTopSeller')) {
            result += '<strong>{s name=preview/isTopSeller}Topseller{/s}</strong>, ';
        }

        if (record.get('isNew')) {
            result += '<strong>{s name=preview/isNew}New{/s}</strong>, ';
        }

        Ext.Array.each(keywords, function (id, i) {
            var keyword = me.getKeyword(id);
            if (!keyword) {
                return;
            }

            result += keyword.word + ' (';
            result += keyword.relevance + ' * ';
            result += relevances[i] / keyword.relevance;
            result += ')';
            if (i + 1 < keywords.length) {
                result += ', ';
            }
        });

        return result;
    },

    getKeyword: function (id) {
        var keywords = this.store.proxy.reader.rawData.keywords;

        if (!keywords) {
            return;
        }

        for (var index = 0; index < keywords.length; ++index) {
            if (keywords[index].id == id) {
                return keywords[index];
            }
        }
    },

    createActionColumnItems: function () {
        var items = [];

        items.push(
            {
                action: 'edit',
                cls: 'editBtn',
                iconCls: 'sprite-pencil',
                handler: function (view, rowIndex, colIndex, item, opts, record) {
                    Shopware.app.Application.addSubApplication({
                        name: 'Shopware.apps.Article',
                        action: 'detail',
                        params: {
                            articleId: record.get('id')
                        }
                    });
                }
            }
        );

        return items;
    }
});
