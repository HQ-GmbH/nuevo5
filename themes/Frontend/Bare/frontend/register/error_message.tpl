{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-19; see CHANGELOG.md and the Git history for details. *}
{* nuevo5 (R5, WCAG 3.3.1): summary of the errors above the form. The page focuses the first summary after
   loading (jquery.accessibility.js), the messages at the fields name the error of each field. *}
{block name='frontend_register_error_messages'}
    {if $error_messages}
        <div class="error-summary" data-error-summary="true" tabindex="-1">
            {if $error_messages|count < 2}
                {include file="frontend/_includes/messages.tpl" type="error" content=$error_messages|array_shift}
            {else}
                {include file="frontend/_includes/messages.tpl" type="error" list=$error_messages}
            {/if}
        </div>
    {/if}
{/block}
