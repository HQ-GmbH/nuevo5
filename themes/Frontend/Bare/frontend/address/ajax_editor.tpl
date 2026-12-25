{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="frontend_address_editor_modal"}
    <div data-register="true" class="panel">
        {block name="frontend_address_editor_modal_title"}
            <div class="panel--title is--underline" role="heading" aria-level="2">
                {if $formData.id}
                    {s name="AddressesTitleEdit" namespace="frontend/address/index"}{/s}
                {else}
                    {s name="AddressesTitleCreate" namespace="frontend/address/index"}{/s}
                {/if}
            </div>
        {/block}
        {block name="frontend_address_editor_modal_body"}
            <div class="panel--body address-editor--body">
                {block name="frontend_address_editor_modal_form"}
                    <form name="frmAddresses" method="post" action="{url controller=address action=ajaxSave}">
                        {include file="frontend/address/ajax_form.tpl"}

                        {block name="frontend_address_editor_modal_extra_data"}
                            {foreach $extraData as $key => $val}
                                <input type="hidden" name="extraData[{$key|escape}]" value="{$val|escape}" />
                            {/foreach}
                        {/block}
                    </form>
                {/block}
            </div>
        {/block}
    </div>
{/block}
