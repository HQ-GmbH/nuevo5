{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-19; see CHANGELOG.md and the Git history for details. *}
{namespace name="frontend/forms/elements"}

{block name='frontend_forms_form_elements'}
    <form id="support" name="support" class="{$sSupport.class|escape:'html':'UTF-8':false}" method="post" action="{url action='index' id=$id}" enctype="multipart/form-data">
        <input type="hidden" name="forceMail" value="{$forceMail|escape}">

        {* Form Content *}
        {block name='frontend_forms_form_elements_form_content'}
            <div class="forms--inner-form panel--body">
                {foreach $sSupport.sElements as $sKey => $sElement}
                    {if $sSupport.sFields[$sKey]||$sElement.note}
                        {* nuevo5 (R5, WCAG 3.3.2): visible label for every field, not only a placeholder *}
                        {block name='frontend_forms_form_elements_form_label'}
                            {if $sSupport.sFields[$sKey] && $sSupport.sElements[$sKey].typ neq 'checkbox' && $sSupport.sElements[$sKey].typ neq 'hidden'}
                                {$sSupport.sLabels.$sKey|replace:'<label ':'<label class="field--label" '|replace:':</label>':'</label>'}
                            {/if}
                        {/block}

                        {block name='frontend_forms_form_elements_form_builder'}
                            <div {if $sSupport.sElements[$sKey].typ eq 'textarea'}class="textarea"{elseif $sSupport.sElements[$sKey].typ eq 'checkbox'}class="forms--checkbox"{elseif $sSupport.sElements[$sKey].typ eq 'select'}class="field--select select-field"{/if}>

                                {s name="RequiredField" namespace="frontend/register/index" assign="snippetRequiredField"}{/s}

                                {$sSupport.sFields[$sKey]|replace:'%*%':$snippetRequiredField}

                                {if $sSupport.sElements[$sKey].typ eq 'checkbox'}
                                    {$sSupport.sLabels.$sKey|replace:':':''}
                                {/if}

                            </div>
                        {/block}

                        {* nuevo5 (R5, WCAG 3.3.1): error text at the field *}
                        {block name='frontend_forms_form_elements_form_field_error'}
                            {if $sSupport.sFieldErrors[$sKey]}
                                <span class="field--error" id="support--error-{$sKey|escape:'htmlall'}">
                                    <i class="icon--cross" aria-hidden="true"></i>
                                    <span class="field--error-prefix">{s name="FormFieldErrorPrefix" namespace="frontend/_includes/form_field_error"}{/s}</span>
                                    {$sSupport.sFieldErrors[$sKey]|escape:'html':'UTF-8':false}
                                </span>
                            {/if}
                        {/block}

                        {block name='frontend_forms_form_elements_form_description'}
                            {if $sElement.note}
                                <p class="forms--description">
                                    {$sElement.note}
                                </p>
                            {/if}
                        {/block}
                    {/if}
                {/foreach}

                {* Captcha *}
                {block name='frontend_forms_form_elements_form_captcha'}
                    <div class="forms--captcha">
                        {if {config name="captchaMethod"} === 'legacy'}
                            <div class="captcha--placeholder"{if $sSupport.sErrors.e.sCaptcha} data-hasError="true"{/if} data-src="{url module=widgets controller=Captcha action=refreshCaptcha}"></div>
                            <strong class="captcha--notice"><label for="support--sCaptcha">{s name='SupportLabelCaptcha'}{/s}</label></strong>
                            <div class="captcha--code">
                                <input id="support--sCaptcha" type="text" required="required" aria-required="true" name="sCaptcha"{if $sSupport.sErrors.e.sCaptcha} class="has--error"{/if} />
                            </div>
                        {else}
                            {$captchaName = {config name="captchaMethod"}}
                            {$captchaHasError = $sSupport.sErrors.e || $sSupport.sErrors.v}
                            {include file="widgets/captcha/custom_captcha.tpl" captchaName=$captchaName captchaHasError=$captchaHasError}
                        {/if}
                    </div>
                {/block}

                {* Required fields hint *}
                {block name='frontend_forms_form_elements_form_required'}
                    <div class="forms--required">{s name='SupportLabelInfoFields'}{/s}</div>
                {/block}

                {* Data protection information *}
                {block name='frontend_forms_form_elements_form_privacy'}
                    {if {config name="ACTDPRTEXT"} || {config name="ACTDPRCHECK"}}
                        {include file="frontend/_includes/privacy.tpl"}
                    {/if}
                {/block}

                {* Forms actions *}
                {block name='frontend_forms_form_elements_form_submit'}
                    <div class="buttons">
                        <button class="btn is--primary is--icon-right" type="submit" name="Submit" value="submit">{s name='SupportActionSubmit'}{/s}<i class="icon--arrow-right"></i></button>
                    </div>
                {/block}
            </div>
        {/block}
    </form>
{/block}
