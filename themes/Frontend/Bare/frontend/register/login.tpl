{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-19; see CHANGELOG.md and the Git history for details. *}
{namespace name="frontend/account/login"}
<div class="register--login content block">

    {* Error messages *}
    {block name='frontend_register_login_error_messages'}
        {if $sErrorMessages}
            <div class="account--error">
                {include file="frontend/register/error_message.tpl" error_messages=$sErrorMessages}
            </div>
        {/if}
    {/block}

    {* New customer *}
    {block name='frontend_register_login_newcustomer'}
        <div class="register--new-customer">
            <a href="#registration"
               class="new-customer-btn btn is--icon-right"
               id="new-customer-action"
               data-collapseTarget="#registration">
                {s name="LoginLinkRegister2"}{/s}
            </a>
        </div>
    {/block}

    {* Existing customer *}
    {block name='frontend_register_login_customer'}
        <div class="register--existing-customer panel has--border is--rounded">

            {block name='frontend_register_login_customer_title'}
                <h2 class="panel--title is--underline">{s name="LoginHeaderExistingCustomer"}{/s}</h2>
            {/block}

            <div class="panel--body is--wide">
                {block name='frontend_register_login_form'}
                    {if $register.personal.sValidation}
                        {$url = {url controller=account action=login sTarget=$sTarget sTargetAction=$sTargetAction sValidation=$register.personal.sValidation} }
                    {else}
                        {$url = {url controller=account action=login sTarget=$sTarget sTargetAction=$sTargetAction} }
                    {/if}

                    <form name="sLogin" method="post" action="{$url}" id="login--form">
                        {block name='frontend_register_login_form_additional_inputs'}
                            {if $sTarget}<input name="sTarget" type="hidden" value="{$sTarget|escape}" />{/if}
                            {if $showNoAccount}<input name="showNoAccount" type="hidden" value="true"/>{/if}
                        {/block}

                        {block name='frontend_register_login_description'}
                            <div class="register--login-description">{s name="LoginHeaderFields"}{/s}</div>
                        {/block}

                        {block name='frontend_register_login_input_email'}
                            <div class="register--login-email">
                                <label for="email" class="field--label">{s name="LoginPlaceholderMail"}{/s}</label>
                                <input{if $sErrorFlag.email} aria-invalid="true" aria-describedby="email--error"{/if} name="email"
                                       type="email"
                                       autocomplete="email"
                                       value="{$sFormData.email|escape}"
                                       id="email"
                                       class="register--login-field{if $sErrorFlag.email} has--error{/if}"
                                />
                                {if $sErrorFlag.email}{include file="frontend/_includes/form_field_error.tpl" fieldId="email" message=$sErrorFlag.email}{/if}
                            </div>
                        {/block}

                        {block name='frontend_register_login_input_password'}
                            <div class="register--login-password">
                                <label for="passwort" class="field--label">{s name="LoginPlaceholderPassword"}{/s}</label>
                                <input{if $sErrorFlag.password} aria-invalid="true" aria-describedby="passwort--error"{/if} name="password"
                                       type="password"
                                       autocomplete="current-password"
                                       id="passwort"
                                       class="register--login-field{if $sErrorFlag.password} has--error{/if}"
                                />
                                {if $sErrorFlag.password}{include file="frontend/_includes/form_field_error.tpl" fieldId="passwort" message=$sErrorFlag.password}{/if}
                            </div>
                        {/block}

                        {block name='frontend_register_login_input_lostpassword'}
                            <div class="register--login-lostpassword">
                                {s name="LoginLinkLostPassword" assign="snippetLoginLinkLostPassword"}{/s}
                                <a href="{url controller=account action=password}"
                                   title="{$snippetLoginLinkLostPassword|escape}"
                                >
                                    {s name="LoginLinkLostPassword"}{/s}
                                </a>
                            </div>
                        {/block}

                        {block name='frontend_register_login_input_form_submit'}
                            <div class="register--login-action">
                                <button type="submit"
                                        class="register--login-btn btn is--primary is--large is--icon-right"
                                        name="Submit"
                                        data-preloader-button="true"
                                >
                                    {s name="LoginLinkLogon"}{/s} <i class="icon--arrow-right"></i>
                                </button>
                            </div>
                        {/block}
                    </form>
                {/block}
            </div>

        </div>
    {/block}
</div>
