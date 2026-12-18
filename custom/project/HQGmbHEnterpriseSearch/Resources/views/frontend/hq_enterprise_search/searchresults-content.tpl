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
<div class="main-search--results" id="es-suggest" aria-busy="false"
     data-search-url="{url controller="search"}"
     data-suggest-url="{url module="widgets" controller="EnterpriseSearch" action="search" fullPath _seo=$ajaxSeoSupport}"
     data-status-results="{"{s name='ajaxSearchStatusResults'}%count% Treffer für „%term%“.{/s}"|escape}"
     data-status-none="{"{s name='ajaxSearchStatusNone'}Keine Treffer für „%term%“.{/s}"|escape}"
     data-status-options="{"{s name='ajaxSearchStatusOptions'}%options% Vorschläge, Auswahl mit den Pfeiltasten nach oben und unten.{/s}"|escape}"
     data-label-price-unit="{"{s name='ListingBoxArticleContent' namespace='frontend/listing/box_article'}{/s}"|escape}"
     data-label-range-from="{"{s name='ListingFilterRangeFrom' namespace='frontend/listing/listing_actions'}{/s}"|escape}"
     data-label-range-to="{"{s name='ListingFilterRangeTo' namespace='frontend/listing/listing_actions'}{/s}"|escape}">
    {block name="frontend_hq_enterprise_search_searchresults-content"}
        <div class="block-group">

            {* Visible loading state; the popup is additionally marked with aria-busy *}
            {block name="frontend_hq_enterprise_search_searchresults_loading"}
                <div class="hq-es--loading is--hidden" aria-hidden="true">
                    <span class="hq-es--spinner"></span>
                    <span class="hq-es--loading-text">{s name='ajaxSearchLoading'}Suche läuft …{/s}</span>
                </div>
            {/block}

            {* Shown instead of an empty box; suggestions follow in the listbox group "terms" *}
            {block name="frontend_hq_enterprise_search_searchresults_no_results"}
                <div class="hq-es--no-results is--hidden" data-title="{"{s name='ajaxSearchNoResultsTitle'}Keine Treffer für „%term%“{/s}"|escape}">
                    <p class="hq-es--no-results-title">
                        <i class="icon--info" aria-hidden="true"></i>
                        <span class="hq-es--no-results-title-text"></span>
                    </p>
                    <p class="hq-es--no-results-hint">{s name='ajaxSearchNoResultsHint'}Prüfen Sie die Schreibweise oder versuchen Sie es mit einem allgemeineren oder kürzeren Suchbegriff.{/s}</p>
                </div>
            {/block}

            {block name="frontend_hq_enterprise_search_searchresults_listbox"}
                <div class="hq-es--listbox" role="listbox" aria-label="{"{s name='ajaxSearchListboxLabel'}Suchvorschläge{/s}"|escape}">
                    <div class="block block--products" role="none" data-no-image="{link file='frontend/_public/src/img/no-picture.jpg'}">
                        <div data-group="products" role="group">
                            <div class="es-title" role="presentation">{s name='ajaxSearchResultsProductsHeadline'}Produktvorschläge{/s}</div>
                            <ul class="list--products ajax--products product--box" role="none" data-empty="{"{s name='ajaxSearchResultsProductsNoData'}Keine Produktvorschläge vorhanden{/s}"|escape}"></ul>
                        </div>
                        <div data-group="terms" role="group">
                            <div class="es-title" role="presentation">{s name='ajaxSearchResultsSuggestionsHeadline'}Ähnliche Suchbegriffe{/s}</div>
                            <ul class="list--simple ajax--search-list" role="none" data-empty="{"{s name='ajaxSearchResultsSuggestionsNoData'}Keine ähnlichen Suchbegriffe vorhanden{/s}"|escape}"></ul>
                        </div>
                    </div>
                    <div class="block block--additional" role="none">
                        <div data-group="supplier" role="group">
                            <div class="es-title" role="presentation">{s name='ajaxSearchResultsSupplierHeadline'}Hersteller{/s}</div>
                            <ul class="list--simple list--supplier ajax--supplier-list" role="none" data-max="5" data-empty="{"{s name='ajaxSearchResultsSupplierNoData'}Keine Hersteller zu diesem Suchbegriff gefunden{/s}"|escape}"></ul>
                        </div>
                        <div data-group="content" role="group">
                            <div class="es-title" role="presentation">{s name='ajaxSearchResultsContentHeadline'}Inhalte{/s}</div>
                            <ul class="list--simple ajax--content-list" role="none" data-max="5" data-empty="{"{s name='ajaxSearchResultsContentNoData'}Keine Inhalte zu diesem Suchbegriff gefunden{/s}"|escape}"></ul>
                        </div>
                        <div data-group="category" role="group">
                            <div class="es-title" role="presentation">{s name='ajaxSearchResultsCategoryHeadline'}Kategorien{/s}</div>
                            <ul class="list--simple ajax--category-list" role="none" data-max="5" data-empty="{"{s name='ajaxSearchResultsCategoryNoData'}Keine Kategorien gefunden{/s}"|escape}"></ul>
                        </div>
                        <div data-group="blog" role="group">
                            <div class="es-title" role="presentation">{s name='ajaxSearchResultsBlogHeadline'}Blog Artikel{/s}</div>
                            <ul class="list--simple ajax--blog-list" role="none" data-max="5" data-empty="{"{s name='ajaxSearchResultsBlogNoData'}Keine Blog Artikel gefunden{/s}"|escape}"></ul>
                        </div>
                        <div data-group="emotion" role="group">
                            <div class="es-title" role="presentation">{s name='ajaxSearchResultsEmotionHeadline'}Einkaufswelten{/s}</div>
                            <ul class="list--simple ajax--emotion-list" role="none" data-max="5" data-empty="{"{s name='ajaxSearchResultsEmotionNoData'}Keine Einkaufswelten gefunden{/s}"|escape}"></ul>
                        </div>
                    </div>
                </div>
            {/block}

            {* Filters contain form controls and therefore live outside of the listbox *}
            {block name="frontend_hq_enterprise_search_searchresults_filter"}
                <div data-group="filter">
                    <div class="es-title">{s name='ajaxSearchResultsFilterHeadline'}Produktfilter{/s}</div>
                    <ul class="list--simple ajax--filter-list" data-empty="{"{s name='ajaxSearchResultsFilterNoData'}Keine Filter vorhanden{/s}"|escape}"></ul>
                </div>
            {/block}

            <div data-group="searchResultsLink">
                <a class="search--results-button" href="">
                    <i class="icon--arrow-right" aria-hidden="true"></i>
                    {s name='ajaxSearchResultsButton'}Zu den Suchergebnissen{/s}
                </a>
                <span class="search--results-count">
                    <span class="searchResultsCount"></span>
                    <span class="searchResultsCountText">{s namespace="frontend/search/ajax" name='SearchAjaxInfoResults'}{/s}</span>
                    <span class="searchResultsCountTerm"></span>
                </span>
            </div>
        </div>
    {/block}
</div>

{* Polite live region for the number of hits; kept outside the popup so it is never display:none *}
<div class="hq-es--status hq-es--visually-hidden" role="status" aria-live="polite" aria-atomic="true"></div>
