{*
   nuevo5 – modified version of Shopware 5
   Copyright (c) HQ GmbH and contributors

   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

   Licensed under the GNU Affero General Public License, version 3, with the
   nuevo5 plugin exception; see
   LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
   This program is distributed WITHOUT ANY WARRANTY; see license.txt.

   "Shopware" is a registered trademark of shopware AG. This project is
   not an official product of shopware AG.
*}
{extends file='parent:frontend/index/header-typ-2.tpl'} 

{block name='frontend_index_search_innerform'}
    {$smarty.block.parent}
    <div class='main-search--filter-container' style='display:none;'></div>
{/block}

{block name='frontend_index_search_results'}
    <div class="main-search--results" id="es-suggest" data-search-url="{url controller="search"}" data-suggest-url="{url module="widgets" controller="EnterpriseSearch" action="search" fullPath _seo=$ajaxSeoSupport}">
        <div class="block-group">
            <div class="block block--products" data-no-image="{link file='frontend/_public/src/img/no-picture.jpg'}">
                {* no search results *}
                <ul class="list--products product--box">
                    <li class="search--results-no-result">{s namespace="frontend/search/ajax" name="SearchAjaxNoResults"}{/s}</li>
                </ul>
                <div data-group="products">
                    <div class="es-title">{s name='ajaxSearchResultsProductsHeadline'}Produktvorschläge{/s}</div>
                    <ul class="list--products ajax--products product--box" data-empty="{s name='ajaxSearchResultsProductsNoData'}Keine Produktvorschläge vorhanden{/s}"></ul>
                </div>
                <div data-group="terms">
                    <div class="es-title">{s name='ajaxSearchResultsSuggestionsHeadline'}Ähnliche Suchbegriffe{/s}</div>
                    <ul class="list--simple ajax--search-list" data-empty="{s name='ajaxSearchResultsSuggestionsNoData'}Keine ähnlichen Suchbegriffe vorhanden{/s}"></ul>
                </div>
                <div data-group="filter">
                    <div class="es-title">{s name='ajaxSearchResultsFilterHeadline'}Produktfilter{/s}</div>
                    <ul class="list--simple ajax--filter-list" data-empty="{s name='ajaxSearchResultsFilterNoData'}Keine Filter vorhanden{/s}"></ul>
                </div>
            </div>
            <div class="block block--additional">
                <div data-group="supplier">
                    <div class="es-title">{s name='ajaxSearchResultsSupplierHeadline'}Hersteller{/s}</div>
                    <ul class="list--simple list--supplier ajax--supplier-list" data-max="5" data-empty="{s name='ajaxSearchResultsSupplierNoData'}Keine Hersteller zu diesem Suchbegriff gefunden{/s}"></ul>
                </div>
                <div data-group="content">
                    <div class="es-title">{s name='ajaxSearchResultsContentHeadline'}Inhalte{/s}</div>
                    <ul class="list--simple ajax--content-list" data-max="5" data-empty="{s name='ajaxSearchResultsContentNoData'}Keine Inhalte zu diesem Suchbegriff gefunden{/s}"></ul>
                </div>
                <div data-group="category">
                    <div class="es-title">{s name='ajaxSearchResultsCategoryHeadline'}Kategorien{/s}</div>
                    <ul class="list--simple ajax--category-list" data-max="5" data-empty="{s name='ajaxSearchResultsCategoryNoData'}Keine Kategorien gefunden{/s}"></ul>
                </div>
                <div data-group="blog">
                    <div class="es-title">{s name='ajaxSearchResultsBlogHeadline'}Blog Artikel{/s}</div>
                    <ul class="list--simple ajax--blog-list" data-max="5" data-empty="{s name='ajaxSearchResultsBlogNoData'}Keine Blog Artikel gefunden{/s}"></ul>
                </div>
                <div data-group="emotion">
                    <div class="es-title">{s name='ajaxSearchResultsEmotionHeadline'}Einkaufswelten{/s}</div>
                    <ul class="list--simple ajax--emotion-list" data-max="5" data-empty="{s name='ajaxSearchResultsEmotionNoData'}Keine Einkaufswelten gefunden{/s}"></ul>
                </div>
            </div>
                <div data-group="searchResultsLink">
                <a class="search--results-button" href="">
                    <i class="icon--arrow-right"></i>
                    {s name='ajaxSearchResultsButton'}Zu den Suchergebnissen{/s}
                </a>
                <span class="search--results-count">
                    <span class="searchResultsCount"></span>
                    <span class="searchResultsCountText">{s namespace="frontend/search/ajax" name='SearchAjaxInfoResults'}{/s}</span>
                    <span class="searchResultsCountTerm"></span>
                </span>
                </div>
                </div>
                </div>

{/block}