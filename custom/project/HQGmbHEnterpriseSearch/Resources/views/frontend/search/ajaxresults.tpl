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
{if !$sSearchResults.sResults}
    <div class="list--entry block block-group result--item">{s name="SearchAjaxNoResults" namespace="frontend/search/ajax"}{/s}</div>
{else}
    {*            <ul class="ajax-results--list block-group">*}
    {foreach $sSearchResults.sResults as $search_result}

        {* Each product in the search result *}
        {block name="search_ajax_list_entry"}
            <div class="list--entry block block-group result--item">
                <a class="search-result--link" href="{$search_result.link}" title="{$search_result.name|escape}">

                    {* Product image *}
                    {block name="search_ajax_list_entry_media"}
                        <span class="entry--media block">
                            {if $search_result.image.thumbnails[0]}
                                <img srcset="{$search_result.image.thumbnails[0].sourceSet}" alt="{$search_result.name|escape}" class="media--image"
                                     >
                            {else}
                                <img src="{link file='frontend/_public/src/img/no-picture.jpg'}" alt="{"{s name='ListingBoxNoPicture'}{/s}"|escape}"
                                     class="media--image">
                            {/if}
                        </span>
                    {/block}

                    {* Product name *}
                    {block name="search_ajax_list_entry_name"}
                        <span class="entry--name block">
                            {$search_result.name|escapeHtml}
                        </span>
                    {/block}

                    {* Product price *}
                    {block name="search_ajax_list_entry_price"}
                        <span class="entry--price block">
                            {$sArticle = $search_result}
                            {*reset pseudo price value to prevent discount boxes*}
                            {$sArticle.has_pseudoprice = 0}

                            {block name="search_ajax_list_entry_price_main"}
                                {include file="frontend/listing/product-box/product-price.tpl"}
                            {/block}

                            {block name="search_ajax_list_entry_price_unit"}
                                {include file="frontend/search/product-price-unit.tpl"}
                            {/block}
                        </span>
                    {/block}
                </a>
            </div>
        {/block}
    {/foreach}

    {* Link to show all founded products using the built-in search *}
    {block name="search_ajax_all_results"}
        <div class="entry--all-results block-group result--item">

            {* Link to the built-in search *}
            {block name="search_ajax_all_results_link"}
                <a href="{url controller="search"}?sSearch={$sSearchRequest.sSearch|urlencode}" class="search-result--link entry--all-results-link b
                   lock">
                    <i class="icon--arrow-right"></i>
                    {s name="SearchAjaxLinkAllResults"}{/s}
                </a>
            {/block}

            {* Result of all founded products *}
            {block name="search_ajax_all_results_number"}
                <span class="entry--all-results-number block">
                    {$sSearchResults.sArticlesCount} {s name='SearchAjaxInfoResults'}{/s}
                </span>
            {/block}
        </div>
    {/block}
    {*            </ul>*}
{/if}