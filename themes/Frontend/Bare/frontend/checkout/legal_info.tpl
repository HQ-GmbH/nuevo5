{* nuevo5 – Copyright (c) 2026 HQ GmbH and contributors. SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{namespace name="frontend/detail/legal_info"}

{*
 * Guarantee notice and durability guarantee labels on the last order page (R2).
 * Labels per article of the basket: in Germany the label (Art. 246a § 1 Abs. 1 Satz 1 Nr. 11a EGBGB) has to be
 * provided immediately before the order is placed (§ 312j Abs. 2 BGB); design: Annex II of Implementing Regulation
 * (EU) 2025/1960. A PDF with notice and labels is attached to the order confirmation (GuaranteeNoticeAttachment).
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
