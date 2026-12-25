{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="frontend_common_product_slider_item_config"}
    {$productBoxLayout = ($productBoxLayout) ? $productBoxLayout : ""}
    {$fixedImageSize = ($fixedImageSize) ? $fixedImageSize : ""}
{/block}

{block name="frontend_common_product_slider_item"}
    <div class="product-slider--item">
        {include file="frontend/listing/box_article.tpl" sArticle=$article productBoxLayout=$productBoxLayout fixedImageSize=$fixedImageSize imageLoading="lazy"}
    </div>
{/block}