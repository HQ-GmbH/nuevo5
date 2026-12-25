{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="widgets_listing_top_seller"}
    {if $sCharts|@count}
        {block name="widgets_listing_top_seller_panel"}
            <div class="topseller panel has--border is--rounded">
                {block name="widgets_listing_top_seller_panel_inner"}

                    {block name="widgets_listing_top_seller_title"}
                        <div class="topseller--title panel--title is--underline" role="heading" aria-level="2">
                            {s name="TopsellerHeading" namespace=frontend/plugins/index/topseller}{/s}
                        </div>
                    {/block}

                    {block name="widgets_listing_top_seller_slider"}
                        {include file="frontend/_includes/product_slider.tpl" articles=$sCharts productSliderCls="topseller--content panel--body"}
                    {/block}
                {/block}
            </div>
        {/block}
    {/if}
{/block}