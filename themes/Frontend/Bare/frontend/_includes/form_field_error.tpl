{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{* Error message directly at a form field (Roadmap R5, WCAG 3.3.1 and 1.4.1): the field references it with
   aria-describedby="{fieldId}--error" and carries aria-invalid="true", so the error is announced with the
   field and shown as text, not only in colour.

   Parameters:
     fieldId  id of the field (required)
     message  error text; if it is empty or only a flag (true/1), the general text "FormFieldErrorDefault" is used

   {include file="frontend/_includes/form_field_error.tpl" fieldId="firstname" message=$error_flags.firstname} *}
{namespace name="frontend/_includes/form_field_error"}
{block name="frontend_global_form_field_error"}
    <span class="field--error" id="{$fieldId|escape:'htmlall'}--error">
        {block name="frontend_global_form_field_error_icon"}<i class="icon--cross" aria-hidden="true"></i>{/block}
        {block name="frontend_global_form_field_error_prefix"}<span class="field--error-prefix">{s name="FormFieldErrorPrefix"}{/s}</span>{/block}
        {block name="frontend_global_form_field_error_message"}
            {if is_string($message) && $message|trim !== '' && $message !== '1'}
                {$message|escape:'html':'UTF-8':false}
            {else}
                {s name="FormFieldErrorDefault"}{/s}
            {/if}
        {/block}
    </span>
{/block}
