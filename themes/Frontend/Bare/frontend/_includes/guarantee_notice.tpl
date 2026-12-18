{* nuevo5 – Copyright (c) 2026 HQ GmbH and contributors. SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{namespace name="frontend/detail/legal_info"}

{*
 * Harmonised notice on the legal guarantee (Implementing Regulation (EU) 2025/1960).
 * The graphic is the unchanged EU template, stored locally and configured by path.
 *}
{block name="frontend_includes_guarantee_notice"}
    {$guaranteeNoticeImage = {config name="nuevo5GuaranteeNoticeImage"}}
    {if $guaranteeNoticeImage}
        {s name="GuaranteeNoticeAlt" assign="snippetGuaranteeNoticeAlt"}{/s}
        {$guaranteeNoticeAlt = {config name="nuevo5GuaranteeNoticeAlt"}}
        {if !$guaranteeNoticeAlt}{$guaranteeNoticeAlt = $snippetGuaranteeNoticeAlt}{/if}
        <section class="legal-info legal-info--guarantee-notice" aria-label="{$snippetGuaranteeNoticeAlt|escape}">
            <img class="legal-info--image" src="{media path=$guaranteeNoticeImage}" alt="{$guaranteeNoticeAlt|escape}" />
        </section>
    {/if}
{/block}
