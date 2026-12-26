{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{* Paging which will be included in the "listing/listing_actions.tpl" *}
{namespace name="frontend/listing/listing_actions"}

{block name='frontend_listing_actions_paging_inner'}
    {* Page 1 is the address of the category itself, unless that one shows a shopping world. The attribute tells the filter to
       treat the link like the others; a copy of the script in an own theme that does not know it follows the plain link. *}
    {if !empty($sCategoryContent.firstPageParams) && empty($sCategoryContent.firstPageParams.sPage)}
        {$firstPageAttributes = "href=\"{$baseUrl}\" data-first-page-link=\"true\""}
    {else}
        {$firstPageAttributes = "href=\"{$baseUrl}?{$shortParameters.sPage}=1\" data-action-link=\"true\""}
    {/if}
    <div class="listing--paging panel--paging">

        {* Pagination label *}
        {block name='frontend_listing_actions_paging_label'}{/block}

        {* Pagination - Frist page *}
        {block name="frontend_listing_actions_paging_first"}
            {if $sPage > 1}
                {s name="ListingLinkFirst" assign="snippetListingLinkFirst"}{/s}
                <a {$firstPageAttributes} title="{$snippetListingLinkFirst|escape}" aria-label="{$snippetListingLinkFirst|escape}" class="paging--link paging--prev">
                    <i class="icon--arrow-left"></i>
                    <i class="icon--arrow-left"></i>
                </a>
            {/if}
        {/block}

        {* Pagination - Previous page *}
        {block name='frontend_listing_actions_paging_previous'}
            {if $sPage > 1}
                {s name="ListingLinkPrevious" assign="snippetListingLinkPrevious"}{/s}
                <a {if $sPage == 2}{$firstPageAttributes}{else}href="{$baseUrl}?{$shortParameters.sPage}={$sPage-1}" data-action-link="true"{/if} title="{$snippetListingLinkPrevious|escape}" aria-label="{$snippetListingLinkPrevious|escape}" class="paging--link paging--prev">
                    <i class="icon--arrow-left"></i>
                </a>
            {/if}
        {/block}

        {* Pagination - current page *}
        {block name='frontend_listing_actions_paging_numbers'}
            {if $pages > 1}
                <a title="{$sCategoryContent.name|escape}" aria-current="page" class="paging--link is--active">{s name="ListingTextSite" assign="snippetListingTextSite"}{/s}<span class="is--visually-hidden">{$snippetListingTextSite} </span>{$sPage}</a>
            {/if}
        {/block}

        {* Pagination - Next page *}
        {block name='frontend_listing_actions_paging_next'}
            {if $sPage < $pages}
                {s name="ListingLinkNext" assign="snippetListingLinkNext"}{/s}
                <a href="{$baseUrl}?{$shortParameters.sPage}={$sPage+1}" title="{$snippetListingLinkNext|escape}" aria-label="{$snippetListingLinkNext|escape}" class="paging--link paging--next" data-action-link="true">
                    <i class="icon--arrow-right"></i>
                </a>
            {/if}
        {/block}

        {* Pagination - Last page *}
        {block name="frontend_listing_actions_paging_last"}
            {if $sPage < $pages}
                {s name="ListingLinkLast" assign="snippetListingLinkLast"}{/s}
                <a href="{$baseUrl}?{$shortParameters.sPage}={$pages}" title="{$snippetListingLinkLast|escape}" aria-label="{$snippetListingLinkLast|escape}" class="paging--link paging--next" data-action-link="true">
                    <i class="icon--arrow-right"></i>
                    <i class="icon--arrow-right"></i>
                </a>
            {/if}
        {/block}

        {* Pagination - Number of pages *}
        {block name='frontend_listing_actions_count'}
            {if $pages > 1}
                <span class="paging--display">
                    {s name="ListingTextFrom"}{/s} <strong>{$pages}</strong>
                </span>
            {/if}
        {/block}

        {* Products per page selection *}
        {block name='frontend_listing_actions_items_per_page'}
            {include file="frontend/listing/actions/action-per-page.tpl"}
        {/block}
    </div>
{/block}
