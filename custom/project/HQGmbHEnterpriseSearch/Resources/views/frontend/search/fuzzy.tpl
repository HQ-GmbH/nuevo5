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
{extends file="parent:frontend/search/fuzzy.tpl"}

{block name='frontend_search_headline'}
    {if $HQGmbHEnterpriseSearchSynonymGroups[0].normalSearchEmotionId || $HQGmbHEnterpriseSearchSynonymGroups[0].normalSearchProductStreamId}
        <h1 class="search--headline">
            {s name='HQGmbHEnterpriseSearch/searchHeadline'}Die folgenden Produkte wurden zu „{$sRequests.sSearch|escape}“ gefunden!{/s}
        </h1>
    {else}
        {$smarty.block.parent}
    {/if}

{/block}

{block name='frontend_index_content'}
    <div class="content search--content">

        {block name='frontend_search_info_messages'}
            {if !$HQGmbHEnterpriseSearchSynonymGroups}
                {if !$sSearchResults.sArticles}
                    {if $sRequests.sSearchOrginal}

                        {* No results found *}
                        {block name='frontend_search_message_no_results'}
                            {s name="SearchFuzzyHeadlineNoResult" assign="snippetSearchFuzzyHeadlineNoResult"}{/s}
                            {include file="frontend/_includes/messages.tpl" type="warning" content=$snippetSearchFuzzyHeadlineNoResult}
                            {include file="frontend/hq_enterprise_search/search/no_results.tpl"}
                        {/block}
                    {else}

                        {* Given search term is too short *}
                        {block name='frontend_search_message_shortterm'}
                            {s name="SearchFuzzyInfoShortTerm" assign="snippetSearchFuzzyInfoShortTerm"}{/s}
                            {include file="frontend/_includes/messages.tpl" type="error" content=$snippetSearchFuzzyInfoShortTerm}
                        {/block}
                    {/if}
                {/if}
            {/if}
            {if $HQGmbHEnterpriseSearchSynonymGroups[0].normalSearchEmotionId}
                {include file="frontend/hq_enterprise_search/search/synonym_emotion.tpl"}
            {/if}
        {/block}

        {if $sSearchResults.sArticles}
            {* Listing varibles *}
            {block name="frontend_search_variables"}
                {$sArticles = $sSearchResults.sArticles}
                {$sNumberArticles = $sSearchResults.sArticlesCount}
                {$sTemplate = "listing"}
                {$sBoxMode = "table"}
                {$showListing = true}
                {$pages = ceil($sNumberArticles / $criteria->getLimit())}
                {$countCtrlUrl = "{url module="widgets" controller="listing" action="listingCount" params=$ajaxCountUrlParams fullPath}"}
            {/block}

            {block name='frontend_search_headline'}
                <h1 class="search--headline">
                    {s name='SearchHeadline'}{/s}
                </h1>
            {/block}

            {block name="frontend_search_sidebar"}
                {include file='frontend/listing/sidebar.tpl'}
            {/block}

            {block name="frontend_search_results"}
                {if $HQGmbHEnterpriseSearchSynonymGroups[0].normalSearchProductStreamId}
                    {include file="frontend/hq_enterprise_search/search/synonym_product_stream.tpl"}
                {else}
                    <div class="search--results">
                        {include file='frontend/listing/listing.tpl'}
                    </div>
                {/if}
            {/block}
        {/if}
    </div>
{/block}
