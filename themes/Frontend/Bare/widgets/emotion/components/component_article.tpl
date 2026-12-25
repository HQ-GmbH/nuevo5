{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="widget_emotion_component_product_panel"}
    {* A product that this shop does not show has no name; its box would be an empty link (WCAG 2.4.4) *}
    {if $Data && $Data.articleName}
        <div class="emotion--product{if $Data.no_border} is--no-border{/if}">
            {include file="frontend/listing/box_article.tpl" sArticle=$Data productBoxLayout="emotion" imageOnly=$Data.productImageOnly imageLoading="lazy"}
        </div>
    {/if}
{/block}