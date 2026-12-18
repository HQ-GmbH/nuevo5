{* nuevo5 – Copyright (c) 2026 HQ GmbH and contributors. SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{namespace name="frontend/detail/legal_info"}

{*
 * Harmonised label for durability guarantees (Implementing Regulation (EU) 2025/1960).
 * Parameter: $guaranteeLabel (image path), $guaranteeYears (optional, for the text alternative).
 *}
{block name="frontend_includes_guarantee_label"}
    {if {config name="nuevo5GuaranteeLabelActive"} && $guaranteeLabel}
        {s name="GuaranteeLabelAlt" assign="snippetGuaranteeLabelAlt"}{/s}
        <div class="guarantee--label">
            <img src="{media path=$guaranteeLabel}" alt="{$snippetGuaranteeLabelAlt|replace:'%years%':$guaranteeYears|escape}" />
        </div>
    {/if}
{/block}
