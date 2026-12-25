{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-13; see CHANGELOG.md and the Git history for details. *}
<div class="panel register--personal">
    {block name='frontend_register_personal_fieldset_panel'}
        {block name='frontend_register_personal_fieldset_title'}
            <h2 class="panel--title is--underline">
                {if isset($fieldset_title) && !empty($fieldset_title)}
                    {$fieldset_title}
                {else}
                    {s name='RegisterPersonalMarketingHeadline'}{/s}
                {/if}
            </h2>
        {/block}

        {block name='frontend_register_personal_fieldset_body'}
            <div class="panel--body is--wide">
                {* Customer type *}
                {block name='frontend_register_personal_fieldset_customer_type'}
                    {if $form_data.sValidation}
                        <input type="hidden" name="register[personal][sValidation]" value="{$form_data.sValidation|escape}" />
                    {else}
                        <div class="register--customertype">
                            {if {config name="showCompanySelectField"} == 0}
                                <label for="register_personal_customer_type" class="field--label">{s name='RegisterPersonalLabelType'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <div class="select-field">
                                    <select{if isset($error_flags.customer_type)} aria-invalid="true" aria-describedby="register_personal_customer_type--error"{/if} id="register_personal_customer_type"
                                            name="register[personal][customer_type]"
                                            required="required"
                                            aria-required="true"
                                            class="is--required{if isset($error_flags.customer_type)} has--error{/if}">

                                        <option value="" disabled="disabled" {if $form_data.customer_type eq ""} selected="selected"{/if}>
                                            {s name='RegisterPersonalLabelType'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}
                                        </option>

                                        <option value="private" {if $form_data.customer_type eq "private" or (!$form_data.company and $sUserLoggedIn)} selected="selected"{/if}>
                                            {s name='RegisterPersonalLabelPrivate'}{/s}
                                        </option>

                                        <option value="business"{if $form_data.customer_type eq "business" or $form_data.company or $form_data.sValidation} selected="selected"{/if}>
                                            {s name='RegisterPersonalLabelBusiness'}{/s}
                                        </option>
                                    </select>
                                </div>
                                {if isset($error_flags.customer_type)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_personal_customer_type" message=$error_flags.customer_type}{/if}
                            {elseif {config name="showCompanySelectField"} == 2}
                                {* Register as a business customer*}
                                <div class="select-field is--hidden">
                                    <select aria-label="{s name='RegisterPersonalLabelType'}{/s}" id="register_personal_customer_type" name="register[personal][customer_type]">
                                        <option value="business" selected="selected">{s name='RegisterPersonalLabelBusiness'}{/s}</option>
                                    </select>
                                </div>
                            {else}
                                {* Register as a private customer*}
                                <div class="select-field is--hidden">
                                    <select aria-label="{s name='RegisterPersonalLabelType'}{/s}" id="register_personal_customer_type" name="register[personal][customer_type]">
                                        <option value="private" selected="selected">{s name='RegisterPersonalLabelPrivate'}{/s}</option>
                                    </select>
                                </div>
                            {/if}
                        </div>
                    {/if}
                {/block}

                {* Salutation *}
                {block name='frontend_register_personal_fieldset_salutation'}
                    {if {config name="shopSalutationRequired"}}
                        {getSalutations variable="salutations"}

                        <label for="salutation" class="field--label">{s name='RegisterPlaceholderSalutation'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <div class="register--salutation field--select select-field">
                            <select{if isset($error_flags.salutation)} aria-invalid="true" aria-describedby="salutation--error"{/if} name="register[personal][salutation]"
                                    id="salutation"
                                    required="required"
                                    aria-required="true"
                                    class="is--required{if isset($error_flags.salutation)} has--error{/if}">

                                <option value=""
                                        disabled="disabled"
                                        {if $form_data.salutation eq ""} selected="selected"{/if}>
                                    {s name='RegisterPlaceholderSalutation'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}
                                </option>

                                {foreach $salutations as $key => $label}
                                    <option value="{$key}"{if $form_data.salutation eq $key} selected="selected"{/if}>{$label}</option>
                                {/foreach}
                            </select>
                        </div>
                        {if isset($error_flags.salutation)}{include file="frontend/_includes/form_field_error.tpl" fieldId="salutation" message=$error_flags.salutation}{/if}
                    {/if}
                {/block}

                {* Title *}
                {block name='frontend_register_personal_fieldset_input_title'}
                    {if {config name="displayprofiletitle"}}
                        <div class="register--title">
                            <label for="title" class="field--label">{s name='RegisterPlaceholderTitle'}{/s}</label>
                            <input{if isset($error_flags.title)} aria-invalid="true" aria-describedby="title--error"{/if} autocomplete="section-personal honorific-prefix"
                                   name="register[personal][title]"
                                   type="text"
                                   id="title"
                                   value="{$form_data.title|escape}"
                                   class="register--field{if isset($error_flags.title)} has--error{/if}" />
                            {if isset($error_flags.title)}{include file="frontend/_includes/form_field_error.tpl" fieldId="title" message=$error_flags.title}{/if}
                        </div>
                    {/if}
                {/block}

                {* Firstname *}
                {block name='frontend_register_personal_fieldset_input_firstname'}
                    <div class="register--firstname">
                        <label for="firstname" class="field--label">{s name='RegisterPlaceholderFirstname'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if isset($error_flags.firstname)} aria-invalid="true" aria-describedby="firstname--error"{/if} autocomplete="section-personal given-name"
                               name="register[personal][firstname]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="firstname"
                               value="{$form_data.firstname|escape}"
                               class="register--field is--required{if isset($error_flags.firstname)} has--error{/if}" />
                        {if isset($error_flags.firstname)}{include file="frontend/_includes/form_field_error.tpl" fieldId="firstname" message=$error_flags.firstname}{/if}
                    </div>
                {/block}

                {* Lastname *}
                {block name='frontend_register_personal_fieldset_input_lastname'}
                    <div class="register--lastname">
                        <label for="lastname" class="field--label">{s name='RegisterPlaceholderLastname'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if isset($error_flags.lastname)} aria-invalid="true" aria-describedby="lastname--error"{/if} autocomplete="section-personal family-name"
                               name="register[personal][lastname]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="lastname" value="{$form_data.lastname|escape}"
                               class="register--field is--required{if isset($error_flags.lastname)} has--error{/if}" />
                        {if isset($error_flags.lastname)}{include file="frontend/_includes/form_field_error.tpl" fieldId="lastname" message=$error_flags.lastname}{/if}
                    </div>
                {/block}

                {* Skip login *}
                {if !$update}
                    {block name='frontend_register_personal_fieldset_skip_login'}
                        <input type="hidden"
                               value="0"
                               name="register[personal][accountmode]"
                               class="register--checkbox chkbox"/>
                        {if ($showNoAccount || $form_data.accountmode) && !$sEsd && !$form_data.sValidation && ({config name="NoAccountDisable"} == 1 || {config name="NoAccountDisable"} == 2)}
                            {$accountModeChecked = {config name="NoAccountDisable"} == 1}
                            {if isset($form_data.accountmode)}
                                {$accountModeChecked = $form_data.accountmode}
                            {/if}
                            <div class="register--check">
                                <input type="checkbox"
                                       value="1"
                                       id="register_personal_skipLogin"
                                       name="register[personal][accountmode]"
                                       class="register--checkbox chkbox" {if $accountModeChecked}checked="checked" {/if}/>

                                <label for="register_personal_skipLogin" class="chklabel is--bold">{s name='RegisterLabelNoAccount'}{/s}</label>
                            </div>
                        {/if}
                    {/block}

                    {* E-Mail *}
                    {block name='frontend_register_personal_fieldset_input_mail'}
                        <div class="register--email">
                            <label for="register_personal_email" class="field--label">{s name='RegisterPlaceholderMail'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                            <input{if isset($error_flags.email)} aria-invalid="true" aria-describedby="register_personal_email--error"{/if} autocomplete="section-personal email"
                                   name="register[personal][email]"
                                   type="email"
                                   required="required"
                                   aria-required="true"
                                   id="register_personal_email"
                                   value="{$form_data.email|escape}"
                                   class="register--field email is--required{if isset($error_flags.email)} has--error{/if}" />
                            {if isset($error_flags.email)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_personal_email" message=$error_flags.email}{/if}
                        </div>

                        {if {config name="doubleEmailValidation"}}
                            <div class="register--emailconfirm">
                                <label for="register_personal_emailConfirmation" class="field--label">{s name='RegisterPlaceholderMailConfirmation'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.emailConfirmation)} aria-invalid="true" aria-describedby="register_personal_emailConfirmation--error"{/if} autocomplete="section-personal email"
                                       name="register[personal][emailConfirmation]"
                                       type="email"
                                       required="required"
                                       aria-required="true"
                                       id="register_personal_emailConfirmation"
                                       value="{$form_data.emailConfirmation|escape}"
                                       class="register--field emailConfirmation is--required{if isset($error_flags.emailConfirmation)} has--error{/if}" />
                                {if isset($error_flags.emailConfirmation)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_personal_emailConfirmation" message=$error_flags.emailConfirmation}{/if}
                            </div>
                        {/if}
                    {/block}
                {/if}

                {if !$update}
                    <div class="register--account-information">
                        {* Password *}
                        {block name='frontend_register_personal_fieldset_input_password'}
                            <div class="register--password">
                                <label for="register_personal_password" class="field--label">{s name='RegisterPlaceholderPassword'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.password)} aria-invalid="true" aria-describedby="register_personal_password--error"{/if} name="register[personal][password]"
                                       type="password"
                                       autocomplete="new-password"
                                       required="required"
                                       aria-required="true"
                                       id="register_personal_password"
                                       class="register--field password is--required{if isset($error_flags.password)} has--error{/if}" />
                                {if isset($error_flags.password)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_personal_password" message=$error_flags.password}{/if}
                            </div>
                        {/block}

                        {* Password confirmation *}
                        {block name='frontend_register_personal_fieldset_input_password_confirm'}
                            {if {config name="doublePasswordValidation"}}
                                <div class="register--passwordconfirm">
                                    <label for="register_personal_passwordConfirmation" class="field--label">{s name='RegisterPlaceholderPasswordRepeat'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                    <input{if isset($error_flags.passwordConfirmation)} aria-invalid="true" aria-describedby="register_personal_passwordConfirmation--error"{/if} name="register[personal][passwordConfirmation]"
                                           type="password"
                                           autocomplete="new-password"
                                           aria-required="true"
                                           id="register_personal_passwordConfirmation"
                                           class="register--field passwordConfirmation is--required{if isset($error_flags.passwordConfirmation)} has--error{/if}" />
                                    {if isset($error_flags.passwordConfirmation)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_personal_passwordConfirmation" message=$error_flags.passwordConfirmation}{/if}
                                </div>
                            {/if}
                        {/block}

                        {* Password description *}
                        {block name='frontend_register_personal_fieldset_password_description'}
                            <div class="register--password-description">
                                {s name='RegisterInfoPassword'}{/s} {config name="MinPassword"} {s name='RegisterInfoPasswordCharacters'}{/s}<br />{s name='RegisterInfoPassword2'}{/s}
                            </div>
                        {/block}
                    </div>
                {/if}

                {* Phone *}
                {block name='frontend_register_personal_fieldset_input_phone'}
                    {if {config name="showPhoneNumberField"}}
                        <div class="register--phone">
                            <label for="phone" class="field--label">{s name='RegisterPlaceholderPhone'}{/s}{if {config name="requirePhoneField"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if isset($error_flags.phone) && {config name="requirePhoneField"}} aria-invalid="true" aria-describedby="phone--error"{/if} autocomplete="section-personal tel"
                                   name="register[personal][phone]"
                                   type="tel"{if {config name="requirePhoneField"}} required="required" aria-required="true"{/if}
                                   id="phone"
                                   value="{$form_data.phone|escape}"
                                   class="register--field{if {config name="requirePhoneField"}} is--required{/if}{if isset($error_flags.phone) && {config name="requirePhoneField"}} has--error{/if}" />
                            {if isset($error_flags.phone) && {config name="requirePhoneField"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="phone" message=$error_flags.phone}{/if}
                        </div>
                    {/if}
                {/block}

                {* Birthday *}
                {if {config name="showBirthdayField"} && !$update}
                    {block name='frontend_register_personal_fieldset_birthday'}
                        <div class="register--birthdate" role="group" aria-labelledby="register_personal_birthdate--label">
                            <label for="register_personal_birthdate" id="register_personal_birthdate--label" class="birthday--label">{s name='RegisterPlaceholderBirthday'}{/s}{if {config name="requireBirthdayField"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            {if {config name="birthdaySingleField"}}
                                <input type="text" id="register_personal_birthdate" name="register[personal][birthday]" autocomplete="section-personal bday"
                                    {if {config name="requireBirthdayField"} && $form_data.birthday} disabled="disabled"{/if}
                                       data-datepicker="true"
                                       class="datepicker text profile--field {if {config name="requireBirthdayField"}}is--required{/if}{if isset($error_flags.birthday) && {config name="requireBirthdayField"}} has--error{/if}"
                                       data-defaultDate="{if !is_array($form_data.birthday)}{$form_data.birthday|escape}{/if}"
                                       data-minDate="{($smarty.now|date_format:'Y')-120}-1-1"
                                       data-maxDate="today"
                                       placeholder="{s name='RegisterBirthdayDatepickerFormat' namespace="frontend/register/personal_fieldset"}{/s}">
                            {else}
                                <div class="register--birthday field--select select-field">
                                    <select autocomplete="section-personal bday-day" aria-label="{s name='RegisterBirthdaySelectDay' namespace="frontend/register/personal_fieldset"}{/s}" id="register_personal_birthdate" name="register[personal][birthday][day]"{if {config name="requireBirthdayField"}} required="required" aria-required="true"{/if} class="{if {config name="requireBirthdayField"}}is--required{/if}{if isset($error_flags.birthday) && {config name="requireBirthdayField"}} has--error{/if}">
                                        <option{if {config name="requireBirthdayField"} && $form_data.birthday.day} disabled="disabled"{/if} value="">{s name='RegisterBirthdaySelectDay' namespace="frontend/register/personal_fieldset"}{/s}</option>

                                        {for $day = 1 to 31}
                                            <option value="{$day}" {if $day == $form_data.birthday.day}selected{/if}>{$day}</option>
                                        {/for}
                                    </select>
                                </div>

                                <div class="register--birthmonth field--select select-field">
                                    <select autocomplete="section-personal bday-month" aria-label="{s name='RegisterBirthdaySelectMonth' namespace="frontend/register/personal_fieldset"}{/s}" name="register[personal][birthday][month]"{if {config name="requireBirthdayField"}} required="required" aria-required="true"{/if} class="{if {config name="requireBirthdayField"}}is--required{/if}{if isset($error_flags.birthmonth) && {config name="requireBirthdayField"}} has--error{/if}">
                                        <option{if {config name="requireBirthdayField"} && $form_data.birthday.month} disabled="disabled"{/if} value="">{s name='RegisterBirthdaySelectMonth' namespace="frontend/register/personal_fieldset"}{/s}</option>

                                        {for $month = 1 to 12}
                                            <option value="{$month}" {if $month == $form_data.birthday.month}selected{/if}>{$month}</option>
                                        {/for}
                                    </select>
                                </div>

                                <div class="register--birthyear field--select select-field">
                                    <select autocomplete="section-personal bday-year" aria-label="{s name='RegisterBirthdaySelectYear' namespace="frontend/register/personal_fieldset"}{/s}" name="register[personal][birthday][year]"{if {config name="requireBirthdayField"}} required="required" aria-required="true"{/if} class="{if {config name="requireBirthdayField"}}is--required{/if}{if isset($error_flags.birthyear) && {config name="requireBirthdayField"}} has--error{/if}">
                                        <option{if {config name="requireBirthdayField"} && $form_data.birthday.year} disabled="disabled"{/if} value="">{s name='RegisterBirthdaySelectYear' namespace="frontend/register/personal_fieldset"}{/s}</option>

                                        {for $year = $smarty.now|date_format:'Y' to ($smarty.now|date_format:'Y')-120 step=-1}
                                            <option value="{$year}" {if $year == $form_data.birthday.year}selected{/if}>{$year}</option>
                                        {/for}
                                    </select>
                                </div>
                            {/if}
                        </div>
                    {/block}
                {/if}
            </div>
        {/block}
    {/block}
</div>
