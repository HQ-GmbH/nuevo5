{* nuevo5 – Copyright (c) 2026 HQ GmbH and contributors. SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{namespace name="frontend/detail/legal_info"}

{*
 * Notice on whether and how the authenticity of reviews is ensured (section 5b (3) UWG).
 * Modes: none (no notice), not_checked (default text), verified (default text for the marking "verified purchase",
 * R8b), custom (text from the shop settings).
 *}
{block name="frontend_detail_comment_authenticity_inner"}
    {$authenticityMode = {config name="nuevo5ReviewAuthenticityMode"}}
    {if $authenticityMode == 'not_checked'}
        {s name="ReviewAuthenticityNotChecked" assign="authenticityText"}{/s}
    {elseif $authenticityMode == 'verified'}
        {s name="AuthenticityVerified" namespace="frontend/detail/verified_review" assign="authenticityText"}{/s}
    {elseif $authenticityMode == 'custom'}
        {$authenticityText = {config name="nuevo5ReviewAuthenticityText"}}
    {/if}
    {if $authenticityText}
        <p class="review--authenticity" id="review--authenticity">{$authenticityText|escape|nl2br}</p>
    {/if}
{/block}
