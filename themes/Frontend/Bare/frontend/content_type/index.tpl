{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-26; see CHANGELOG.md and the Git history for details. *}
{extends file='frontend/index/index.tpl'}

{block name='frontend_index_header'}
    {include file='frontend/content_type/listing_header.tpl'}
{/block}

{block name="frontend_index_body_classes"}{$smarty.block.parent} is--content-type{/block}

{* Main content *}
{block name='frontend_index_content'}
    <h1>{$sType->getName()|escape}</h1>

    {''|snippet:'IndexDescription':$sType->getSnippetNamespaceFrontend()}

    <div class="blog--content block-group">
        {foreach from=$sItems item=sItem}
            {include file="frontend/content_type/listing/item.tpl" imageLoading="{if $sItem@index > 1}lazy{/if}"}
        {/foreach}

        {if $sTotal > 10}
            {include file="frontend/content_type/pagination.tpl"}
        {/if}
    </div>
{/block}
