{* nuevo5 – Copyright (c) 2026 HQ GmbH and contributors. SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{namespace name="frontend/detail/legal_info"}

{*
 * Guarantee notice and durability guarantee labels on the last order page (R2).
 * Implementing Regulation (EU) 2025/1960: labels are shown per article of the basket.
 *}
{block name="frontend_checkout_legal_info"}
    {if {config name="nuevo5GuaranteeNoticeActive"}}
        {include file="frontend/_includes/guarantee_notice.tpl"}
    {/if}

    {if {config name="nuevo5GuaranteeLabelActive"}}
        {foreach $sBasket.content as $sBasketItem}
            {$itemLabel = $sBasketItem.additional_details.nuevo5_guarantee_label}
            {if $itemLabel}
                <div class="legal-info legal-info--guarantee-label">
                    <p class="legal-info--title">{$sBasketItem.articlename|escape}</p>
                    {include file="frontend/_includes/guarantee_label.tpl" guaranteeLabel=$itemLabel guaranteeYears=$sBasketItem.additional_details.nuevo5_guarantee_years}
                </div>
            {/if}
        {/foreach}
    {/if}
{/block}
