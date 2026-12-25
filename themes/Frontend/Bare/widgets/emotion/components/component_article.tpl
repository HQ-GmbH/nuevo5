{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="widget_emotion_component_product_panel"}
    {if $Data}
        <div class="emotion--product{if $Data.no_border} is--no-border{/if}">
            {include file="frontend/listing/box_article.tpl" sArticle=$Data productBoxLayout="emotion" imageOnly=$Data.productImageOnly imageLoading="lazy"}
        </div>
    {/if}
{/block}