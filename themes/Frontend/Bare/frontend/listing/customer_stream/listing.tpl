{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{* Sorting and changing layout *}
{block name="frontend_listing_top_actions"}
    {* Count of available product pages *}
    {$pages = 1}

    {if $criteria}
        {$pages = ceil($sNumberArticles / $criteria->getLimit())}
    {/if}

    {* Layout for the product boxes *}
    {$productBoxLayout = 'basic'}

    {if $sCategoryContent.productBoxLayout !== null && $sCategoryContent.productBoxLayout !== 'extend'}
        {$productBoxLayout = $sCategoryContent.productBoxLayout}
    {/if}

    {$countCtrlUrl = "{url module="widgets" controller="listing" action="listingCount" params=$ajaxCountUrlParams fullPath}"}

    {include file='frontend/listing/listing_actions.tpl'}
{/block}

{if $theme.sidebarFilter}
    <div class="sidebar-filter--loader">
        {include file="frontend/listing/actions/action-filter-panel.tpl"}
    </div>
{/if}

{block name="frontend_listing_listing_container"}
    <div class="listing--container">

        {block name="frontend_listing_no_filter_result"}
            <div class="listing-no-filter-result">
                {s name="noFilterResult" assign="snippetNoFilterResult"}Für die Filterung wurden keine Ergebnisse gefunden!{/s}
                {include file="frontend/_includes/messages.tpl" type="info" content=$snippetNoFilterResult visible=false}
            </div>
        {/block}

        {block name="frontend_listing_listing_content"}
            <div class="listing"
                 data-ajax-wishlist="true"
                 data-compare-ajax="true"
                    {if $theme.infiniteScrolling}
                        data-infinite-scrolling="true"
                        data-loadPreviousSnippet="{s name="ListingActionsLoadPrevious"}{/s}"
                        data-loadMoreSnippet="{s name="ListingActionsLoadMore"}{/s}"
                        data-categoryId="{$sCategoryContent.id}"
                        data-pages="{$pages}"
                        data-threshold="{$theme.infiniteThreshold}"
                        data-pageShortParameter="{$shortParameters.sPage}"
                    {/if}>

                {* Actual listing *}
                {block name="frontend_listing_list_inline"}
                    {foreach $sArticles as $sArticle}
                        {* The first products are in view, the others load when they come near *}
                        {include file="frontend/listing/box_article.tpl" imageLoading="{if $sArticle@index > 3}lazy{/if}"}
                    {/foreach}
                {/block}
            </div>
        {/block}
    </div>
{/block}

{* Paging *}
{block name="frontend_listing_bottom_paging"}
    <div class="listing--bottom-paging">
        {include file="frontend/listing/actions/action-pagination.tpl"}
    </div>
{/block}
