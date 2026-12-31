{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="frontend_data_protection_information"}
    <p class="privacy-information block-group">
        {if {config name="ACTDPRCHECK"} && !$hideCheckbox}
            {block name="frontend_data_protection_information_checkbox"}
                {s name="PrivacyText" namespace="frontend/index/privacy" assign="snippetPrivacyText"}{/s}
                <input name="privacy-checkbox" type="checkbox" id="{$checkboxId|default:'privacy-checkbox'}" required="required" aria-label="{$snippetPrivacyText|strip_tags|escape:'html':'UTF-8':false}" aria-required="true" value="1" class="is--required"{if $smarty.post['privacy-checkbox']} checked{/if} />
                <label for="{$checkboxId|default:'privacy-checkbox'}">
                    {s name="PrivacyText" namespace="frontend/index/privacy"}{/s}
                </label>
            {/block}
        {elseif {config name="ACTDPRTEXT"}}
            {block name="frontend_data_protection_information_text"}
                {s name="PrivacyText" namespace="frontend/index/privacy"}{/s}
            {/block}
        {/if}
    </p>
{/block}
