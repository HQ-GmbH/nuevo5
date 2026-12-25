{extends file="frontend/listing/product-box/box-basic.tpl"}
{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}

{namespace name="frontend/listing/box_article"}

{block name='frontend_listing_box_article_description'}{/block}

{block name='frontend_listing_box_article_actions'}{/block}

{block name='frontend_listing_box_article_price'}
    <div class="product--price-outer">
        <div class="product--price">

            {* Discount price *}
            {block name='frontend_listing_box_article_price_discount'}
                {if $sArticle.has_pseudoprice}
                    <span class="price--pseudo">

                        {block name='frontend_listing_box_article_price_discount_before'}
                            {s name="priceDiscountLabel" namespace="frontend/detail/data"}{/s}
                        {/block}

                        <span class="price--discount is--nowrap">
                            <span class="is--visually-hidden">{s name="A11yOldPrice" namespace="frontend/index/accessibility"}{/s}</span>
                            {$sArticle.pseudoprice|currency}
                            {s name="Star"}{/s}
                        </span>

                        {block name='frontend_listing_box_article_price_discount_after'}
                            {s name="priceDiscountInfo" namespace="frontend/detail/data"}{/s}
                        {/block}
                    </span>
                {/if}
            {/block}

            {* Default price *}
            {block name='frontend_listing_box_article_price_default'}
                <span class="price--default is--nowrap{if $sArticle.has_pseudoprice} is--discount{/if}">
                    {if $sArticle.priceStartingFrom}{s name='ListingBoxArticleStartsAt'}{/s} {/if}
                    {$sArticle.price|currency}
                    {s name="Star"}{/s}
                </span>
            {/block}

            {* Lowest price of the last 30 days (§ 11 PAngV) *}
            {block name='frontend_listing_box_article_price_lowest_30_days'}
                {if $sArticle.has_pseudoprice && $sArticle.lowestPrice30Days}
                    <div class="price--lowest-30-days">
                        {s name="priceLowest30DaysLabel" namespace="frontend/detail/data"}{/s}
                        <span class="is--nowrap">{$sArticle.lowestPrice30Days.price|currency} {s name="Star"}{/s}</span>
                    </div>
                {elseif $sArticle.has_pseudoprice && $sArticle.perishableNotice}
                    {* Reduction because of imminent spoilage or end of shelf life (§ 11 Abs. 4 Nr. 2 PAngV) *}
                    <div class="price--perishable-notice">{$sArticle.perishableNotice|escape}</div>
                {/if}
            {/block}

            {* Regulation price (manual entry, only if no automatic value exists) *}
            {block name='frontend_listing_box_article_price_regulation'}
                {if $sArticle.regulationPrice && !$sArticle.lowestPrice30Days}
                    <div class="price--regulation">

                        {block name='frontend_listing_box_article_price_regulation_before'}
                            {s name="priceRegulationLabel" namespace="frontend/detail/data"}{/s}
                        {/block}

                        {$sArticle.regulationPrice|currency}{s name="Star" namespace="frontend/listing/box_article"}{/s}

                        {block name='frontend_listing_box_article_price_regulation_after'}
                            {s name="priceRegulationInfo" namespace="frontend/detail/data"}{/s}
                        {/block}
                    </div>
                {/if}
            {/block}
        </div>
    </div>
{/block}
