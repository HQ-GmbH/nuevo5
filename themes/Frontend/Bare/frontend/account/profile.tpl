{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-13; see CHANGELOG.md and the Git history for details. *}
{extends file='frontend/account/index.tpl'}

{* Breadcrumb *}
{block name='frontend_index_start'}
    {$smarty.block.parent}
    {s name="ProfileHeadline" assign="snippetProfileHeadline"}{/s}
    {$sBreadcrumb[] = ['name' => $snippetProfileHeadline, 'link' => {url}]}
{/block}

{* Main content *}
{block name="frontend_index_content"}
    <div class="account--profile">

        {block name="frontend_account_profile_profile_form"}
            <form name="profileForm" action="{url controller=account action=saveProfile}" method="post">

                {block name="frontend_account_profile_profile_panel"}
                    <div class="panel has--border is--rounded">

                        {block name="frontend_account_profile_profile_title"}
                            <div class="panel--title is--underline" role="heading" aria-level="2">{s name="ProfileHeadline"}{/s}</div>
                        {/block}

                        {block name="frontend_account_profile_profile_body"}
                            <div class="panel--body is--wide">

                                {block name="frontend_account_profile_profile_success"}
                                    {if $section == 'profile' && $success}
                                        {s name="ProfileSaveSuccessMessage" assign="snippetProfileSaveSuccessMessage"}{/s}
                                        {include file="frontend/_includes/messages.tpl" type="success" content=$snippetProfileSaveSuccessMessage}
                                    {/if}
                                {/block}

                                {* Error messages *}
                                {block name="frontend_account_profile_profile_errors"}
                                    {if $section == 'profile' && $errorMessages}
                                        {s name="ErrorFillIn" namespace="frontend/account/internalMessages" assign="snippetErrorFillIn"}{/s}
                                        {include file="frontend/register/error_message.tpl" error_messages=[$snippetErrorFillIn]}
                                    {/if}
                                {/block}

                                {* Salutation *}
                                {block name='frontend_account_profile_profile_input_salutation'}
                                    {if {config name="shopSalutationRequired"}}
                                        {getSalutations variable="salutations"}

                                        <label for="profile_profile_salutation" class="field--label">{s name='RegisterPlaceholderSalutation' namespace="frontend/register/personal_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                        <div class="profile--salutation field--select select-field">
                                            <select id="profile_profile_salutation"{if $errorFlags.salutation} aria-invalid="true" aria-describedby="profile_profile_salutation--error"{/if} name="profile[salutation]"
                                                    required="required"
                                                    aria-required="true"
                                                    class="is--required{if $errorFlags.salutation} has--error{/if}">

                                                <option value="" disabled="disabled"{if $form_data.profile.salutation eq ""} selected="selected"{/if}>{s name='RegisterPlaceholderSalutation' namespace="frontend/register/personal_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</option>

                                                {foreach $salutations as $key => $label}
                                                    <option value="{$key}"{if $form_data.profile.salutation eq $key} selected="selected"{/if}>{$label}</option>
                                                {/foreach}
                                            </select>
                                        </div>
                                        {if $errorFlags.salutation}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_profile_salutation" message=$errorFieldMessages.salutation}{/if}
                                    {/if}
                                {/block}

                                {* Title *}
                                {block name='frontend_account_profile_profile_input_title'}
                                    {if {config name="displayprofiletitle"}}
                                        <div class="profile--title">
                                            <label for="profile_profile_title" class="field--label">{s name='RegisterPlaceholderTitle' namespace="frontend/register/personal_fieldset"}{/s}</label>
                                            <input id="profile_profile_title"{if $errorFlags.title} aria-invalid="true" aria-describedby="profile_profile_title--error"{/if} autocomplete="section-personal honorific-prefix"
                                                   name="profile[title]"
                                                   type="text"
                                                   value="{$form_data.profile.title|escape}"
                                                   class="profile--field{if $errorFlags.title} has--error{/if}" />
                                            {if $errorFlags.title}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_profile_title" message=$errorFieldMessages.title}{/if}
                                        </div>
                                    {/if}
                                {/block}

                                {* Firstname *}
                                {block name='frontend_account_profile_profile_input_firstname'}
                                    <div class="profile--firstname">
                                        <label for="profile_profile_firstname" class="field--label">{s name='RegisterPlaceholderFirstname' namespace="frontend/register/personal_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                        <input id="profile_profile_firstname"{if $errorFlags.firstname} aria-invalid="true" aria-describedby="profile_profile_firstname--error"{/if} autocomplete="section-personal given-name"
                                               name="profile[firstname]"
                                               type="text"
                                               required="required"
                                               aria-required="true"
                                               value="{$form_data.profile.firstname|escape}" class="profile--field is--required{if $errorFlags.firstname} has--error{/if}"
                                        />
                                        {if $errorFlags.firstname}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_profile_firstname" message=$errorFieldMessages.firstname}{/if}
                                    </div>
                                {/block}

                                {* Lastname *}
                                {block name="frontend_account_profile_profile_input_lastname"}
                                    <div class="profile--lastname">
                                        <label for="profile_profile_lastname" class="field--label">{s name='RegisterPlaceholderLastname' namespace="frontend/register/personal_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                        <input id="profile_profile_lastname"{if $errorFlags.lastname} aria-invalid="true" aria-describedby="profile_profile_lastname--error"{/if} autocomplete="section-personal family-name"
                                               name="profile[lastname]"
                                               type="text"
                                               required="required"
                                               aria-required="true"
                                               value="{$form_data.profile.lastname|escape}"
                                               class="profile--field is--required{if $errorFlags.lastname} has--error{/if}"
                                        />
                                        {if $errorFlags.lastname}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_profile_lastname" message=$errorFieldMessages.lastname}{/if}
                                    </div>
                                {/block}

                                {* Birthday *}
                                {block name="frontend_account_profile_profile_input_birthday"}
                                    {if {config name="showBirthdayField"}}
                                        <div class="profile--birthdate" role="group" aria-labelledby="profile_birthdate_label">
                                            {block name="frontend_account_profile_profile_input_birthday_label"}
                                                <strong class="birthday--label" id="profile_birthdate_label">{s name='RegisterPlaceholderBirthday' namespace="frontend/register/personal_fieldset"}{/s}{if {config name="requireBirthdayField"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</strong>
                                            {/block}

                                            {if {config name="birthdaySingleField"}}
                                                {block name="frontend_account_profile_profile_input_birthday_datepicker"}
                                                    <input type="text" name="profile[birthday]" autocomplete="section-personal bday" aria-labelledby="profile_birthdate_label"
                                                        {if {config name="requireBirthdayField"} && $form_data.birthday} disabled="disabled"{/if}
                                                        data-datepicker="true"
                                                        class="datepicker text {if {config name="requireBirthdayField"}}is--required{/if}{if isset($error_flags.birthday) && {config name="requireBirthdayField"}} has--error{/if}"
                                                        data-minDate="{($smarty.now|date_format:'Y')-120}-1-1"
                                                        data-maxDate="today"
                                                        data-defaultDate="{$form_data.profile.birthday.year|escape}-{$form_data.profile.birthday.month|escape}-{$form_data.profile.birthday.day|escape}"
                                                        placeholder="{s name='RegisterBirthdayDatepickerFormat' namespace="frontend/register/personal_fieldset"}{/s}">
                                                {/block}
                                            {else}
                                                {block name="frontend_account_profile_profile_input_birthday_day"}
                                                    <div class="profile--birthday field--select select-field">
                                                        <select autocomplete="section-personal bday-day" aria-label="{s name='RegisterBirthdaySelectDay' namespace="frontend/register/personal_fieldset"}{/s}" name="profile[birthday][day]"
                                                                {if {config name="requireBirthdayField"}} required="required" aria-required="true"{/if}
                                                                class="{if {config name="requireBirthdayField"}}is--required{/if}{if $errorFlags.birthday && {config name="requireBirthdayField"}} has--error{/if}">

                                                            <option{if {config name="requireBirthdayField"} && $form_data.profile.birthday.day} disabled="disabled"{/if} value="">{s name='RegisterBirthdaySelectDay' namespace="frontend/register/personal_fieldset"}{/s}</option>

                                                            {for $day = 1 to 31}
                                                                <option value="{$day}" {if $day == $form_data.profile.birthday.day}selected{/if}>{$day}</option>
                                                            {/for}
                                                        </select>
                                                    </div>
                                                {/block}

                                                {block name="frontend_account_profile_profile_input_birthday_month"}
                                                    <div class="profile--birthmonth field--select select-field">
                                                        <select autocomplete="section-personal bday-month" aria-label="{s name='RegisterBirthdaySelectMonth' namespace="frontend/register/personal_fieldset"}{/s}" name="profile[birthday][month]"
                                                                {if {config name="requireBirthdayField"}} required="required" aria-required="true"{/if}
                                                                class="{if {config name="requireBirthdayField"}}is--required{/if}{if $errorFlags.birthday && {config name="requireBirthdayField"}} has--error{/if}">

                                                            <option{if {config name="requireBirthdayField"} && $form_data.profile.birthday.month} disabled="disabled"{/if} value="">{s name='RegisterBirthdaySelectMonth' namespace="frontend/register/personal_fieldset"}{/s}</option>

                                                            {for $month = 1 to 12}
                                                                <option value="{$month}" {if $month == $form_data.profile.birthday.month}selected{/if}>{$month}</option>
                                                            {/for}
                                                        </select>
                                                    </div>
                                                {/block}

                                                {block name="frontend_account_profile_profile_input_birthday_year"}
                                                    <div class="profile--birthyear field--select select-field">
                                                        <select autocomplete="section-personal bday-year" aria-label="{s name='RegisterBirthdaySelectYear' namespace="frontend/register/personal_fieldset"}{/s}" name="profile[birthday][year]"
                                                                {if {config name="requireBirthdayField"}} required="required" aria-required="true"{/if}
                                                                class="{if {config name="requireBirthdayField"}}is--required{/if}{if $errorFlags.birthday && {config name="requireBirthdayField"}} has--error{/if}">

                                                            <option{if {config name="requireBirthdayField"} && $form_data.profile.birthday.year} disabled="disabled"{/if} value="">{s name='RegisterBirthdaySelectYear' namespace="frontend/register/personal_fieldset"}{/s}</option>

                                                            {for $year = $smarty.now|date_format:'Y' to ($smarty.now|date_format:'Y')-120 step=-1}
                                                                <option value="{$year}" {if $year == $form_data.profile.birthday.year}selected{/if}>{$year}</option>
                                                            {/for}
                                                        </select>
                                                    </div>
                                                {/block}
                                            {/if}
                                        </div>
                                    {/if}
                                {/block}

                                {block name="frontend_account_profile_profile_required_info"}
                                    <div class="required-info required_fields">
                                        {s name='RegisterPersonalRequiredText' namespace='frontend/register/personal_fieldset'}{/s}
                                    </div>
                                {/block}

                            </div>
                        {/block}

                        {block name="frontend_account_profile_profile_actions"}
                            <div class="panel--actions is--wide">
                                {block name="frontend_account_profile_profile_actions_submit"}
                                    <button class="btn is--block is--primary" type="submit" data-preloader-button="true">
                                        {s name="ProfileSaveButton"}{/s}
                                    </button>
                                {/block}
                            </div>
                        {/block}
                    </div>
                {/block}
            </form>
        {/block}

        {block name="frontend_account_profile_email_password_container"}
        <div class="profile--email-password-container" data-panel-auto-resizer="true">
            {block name="frontend_account_profile_email_container"}
            <div class="profile-email--container">
                {block name="frontend_account_profile_email_form"}
                    <form name="emailForm" action="{url controller=account action=saveEmail}" method="post">

                        {block name="frontend_account_profile_email_panel"}
                            <div class="panel has--border is--rounded">

                                {block name="frontend_account_profile_email_title"}
                                    <div class="panel--title is--underline" role="heading" aria-level="2">{s name="EmailHeadline"}{/s}</div>
                                {/block}

                                {block name="frontend_account_profile_email_body"}
                                    <div class="panel--body is--wide">

                                        {block name="frontend_account_profile_email_success"}
                                            {if $section == 'email' && $success}
                                                {s name="EmailSaveSuccessMessage" assign="snippetEmailSaveSuccessMessage"}{/s}
                                                {include file="frontend/_includes/messages.tpl" type="success" content=$snippetEmailSaveSuccessMessage}
                                            {/if}
                                        {/block}

                                        {* Error messages *}
                                        {block name="frontend_account_profile_email_errors"}
                                            {if $section == 'email'}
                                                {include file="frontend/register/error_message.tpl" error_messages=$errorMessages}
                                            {/if}
                                        {/block}

                                        {block name="frontend_account_profile_email_current"}
                                            <div>
                                                <strong>{s name="EmailCurrentEmailLabel"}{/s}</strong>
                                                <div class="profile--field">
                                                    {$sUserData.additional.user.email|escape:'html':'UTF-8':false}
                                                </div>
                                            </div>
                                        {/block}

                                        {* Email *}
                                        {block name='frontend_account_profile_email_input_email'}
                                            <div class="profile--email">
                                                <label for="profile_email_email" class="field--label">{s name="AccountLabelNewMail" namespace="frontend/account/index"}{/s}{s name="Star" namespace="frontend/listing/box_article"}{/s}</label>
                                                <input id="profile_email_email"{if $errorFlags.email} aria-invalid="true" aria-describedby="profile_email_email--error"{/if} autocomplete="section-personal email"
                                                       required="required"
                                                       aria-required="true"
                                                       name="email[email]"
                                                       type="email"
                                                       value="{$form_data.email.email|escape:'html':'UTF-8':false}"
                                                       class="profile--field is--required {if $errorFlags.email}has--error{/if}" />
                                                {if $errorFlags.email}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_email_email" message=$errorFieldMessages.email}{/if}
                                            </div>
                                        {/block}

                                        {* Email confirmation *}
                                        {block name='frontend_account_profile_email_input_email_confirmation'}
                                            <div class="profile--email-confirmation">
                                                <label for="profile_email_emailConfirmation" class="field--label">{s name="AccountLabelMail" namespace="frontend/account/index"}{/s}{s name="Star" namespace="frontend/listing/box_article"}{/s}</label>
                                                <input id="profile_email_emailConfirmation" autocomplete="section-personal email"{if $errorFlags.emailConfirmation} aria-invalid="true" aria-describedby="profile_email_emailConfirmation--error"{/if} name="email[emailConfirmation]"
                                                       type="email"
                                                       required="required"
                                                       aria-required="true"
                                                       value="{$form_data.email.emailConfirmation|escape:'html':'UTF-8':false}"
                                                       class="profile--field is--required {if $errorFlags.emailConfirmation}has--error{/if}"
                                                />
                                                {if $errorFlags.emailConfirmation}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_email_emailConfirmation" message=$errorFieldMessages.emailConfirmation}{/if}
                                            </div>
                                        {/block}

                                        {block name='frontend_account_profile_email_input_current_password'}
                                            {if {config name="accountPasswordCheck"}}
                                                <div class="profile--current-password">
                                                    <label for="profile_email_currentPassword" class="field--label">{s name="AccountLabelCurrentPassword2" namespace="frontend/account/index"}{/s}{s name="Star" namespace="frontend/listing/box_article"}{/s}</label>
                                                    <input id="profile_email_currentPassword"{if $section == 'email' && $errorFlags.currentPassword} aria-invalid="true" aria-describedby="profile_email_currentPassword--error"{/if} name="email[currentPassword]"
                                                           type="password"
                                                           autocomplete="current-password"
                                                           required="required"
                                                           aria-required="true"
                                                           class="profile--field is--required {if $section == 'email' && $errorFlags.currentPassword}has--error{/if}"
                                                    />
                                                    {if $section == 'email' && $errorFlags.currentPassword}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_email_currentPassword" message=$errorFieldMessages.currentPassword}{/if}
                                                </div>
                                            {/if}
                                        {/block}

                                        {block name="frontend_account_profile_email_required_info"}
                                            <div class="required-info required_fields">
                                                {s name='RegisterPersonalRequiredText' namespace='frontend/register/personal_fieldset'}{/s}
                                            </div>
                                        {/block}
                                    </div>
                                {/block}

                                {block name="frontend_account_profile_email_actions"}
                                    <div class="panel--actions is--wide">
                                        {block name="frontend_account_profile_email_actions_submit"}
                                            <button class="btn is--block is--primary" type="submit" data-preloader-button="true">
                                                {s name="EmailSaveButton"}{/s}
                                            </button>
                                        {/block}
                                    </div>
                                {/block}
                            </div>
                        {/block}
                    </form>
                {/block}
            </div>
            {/block}

            {block name="frontend_account_profile_password_container"}
            <div class="profile-password--container">
                {block name="frontend_account_profile_password_form"}
                    <form name="passwordForm" action="{url controller=account action=savePassword}" method="post">

                        {block name="frontend_account_profile_password_panel"}
                            <div class="panel has--border is--rounded">

                                {block name="frontend_account_profile_password_title"}
                                    <div class="panel--title is--underline" role="heading" aria-level="2">{s name="PasswordHeadline"}{/s}</div>
                                {/block}

                                {block name="frontend_account_profile_password_body"}
                                    <div class="panel--body is--wide">

                                        {block name="frontend_account_profile_password_success"}
                                            {if $section == 'password' && $success}
                                                {s name="PasswordSaveSuccessMessage" assign="snippetPasswordSaveSuccessMessage"}{/s}
                                                {include file="frontend/_includes/messages.tpl" type="success" content=$snippetPasswordSaveSuccessMessage}
                                            {/if}
                                        {/block}

                                        {* Error messages *}
                                        {block name="frontend_account_profile_password_errors"}
                                            {if $section == 'password'}
                                                {include file="frontend/register/error_message.tpl" error_messages=$errorMessages}
                                            {/if}
                                        {/block}

                                        {* Password *}
                                        {block name='frontend_account_profile_password_input_password'}
                                            <div class="profile--password">
                                                <label for="profile_password_password" class="field--label">{s name="AccountLabelNewPassword2" namespace="frontend/account/index"}{/s}{s name="Star" namespace="frontend/listing/box_article"}{/s}</label>
                                                <input id="profile_password_password"{if $errorFlags.password} aria-invalid="true" aria-describedby="profile_password_password--error"{/if} name="password[password]"
                                                       type="password"
                                                       autocomplete="new-password"
                                                       required="required"
                                                       aria-required="true"
                                                       class="profile--field is--required {if $errorFlags.password}has--error{/if}"
                                                />
                                                {if $errorFlags.password}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_password_password" message=$errorFieldMessages.password}{/if}
                                            </div>
                                        {/block}

                                        {* Password confirmation *}
                                        {block name='frontend_account_profile_password_input_password_confirmation'}
                                            <div class="profile--password-confirmation">
                                                <label for="profile_password_passwordConfirmation" class="field--label">{s name="AccountLabelRepeatPassword2" namespace="frontend/account/index"}{/s}{s name="Star" namespace="frontend/listing/box_article"}{/s}</label>
                                                <input id="profile_password_passwordConfirmation"{if $errorFlags.passwordConfirmation} aria-invalid="true" aria-describedby="profile_password_passwordConfirmation--error"{/if} name="password[passwordConfirmation]"
                                                       type="password"
                                                       autocomplete="new-password"
                                                       required="required"
                                                       aria-required="true"
                                                       class="profile--field is--required {if $errorFlags.passwordConfirmation}has--error{/if}"
                                                />
                                                {if $errorFlags.passwordConfirmation}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_password_passwordConfirmation" message=$errorFieldMessages.passwordConfirmation}{/if}
                                            </div>
                                        {/block}

                                        {block name='frontend_account_profile_password_input_current_password'}
                                            {if {config name="accountPasswordCheck"}}
                                                <div class="profile--current-password">
                                                    <label for="profile_password_currentPassword" class="field--label">{s name="AccountLabelCurrentPassword2" namespace="frontend/account/index"}{/s}{s name="Star" namespace="frontend/listing/box_article"}{/s}</label>
                                                    <input id="profile_password_currentPassword"{if $section == 'password' && $errorFlags.currentPassword} aria-invalid="true" aria-describedby="profile_password_currentPassword--error"{/if} name="password[currentPassword]"
                                                           type="password"
                                                           autocomplete="current-password"
                                                           required="required"
                                                           aria-required="true"
                                                           class="profile--field is--required {if $section == 'password' && $errorFlags.currentPassword}has--error{/if}"
                                                    />
                                                    {if $section == 'password' && $errorFlags.currentPassword}{include file="frontend/_includes/form_field_error.tpl" fieldId="profile_password_currentPassword" message=$errorFieldMessages.currentPassword}{/if}
                                                </div>
                                            {/if}
                                        {/block}

                                        {block name="frontend_account_profile_password_required_info"}
                                            <div class="required-info required_fields">
                                                {s name='RegisterPersonalRequiredText' namespace='frontend/register/personal_fieldset'}{/s}
                                            </div>
                                        {/block}
                                    </div>
                                {/block}

                                {block name="frontend_account_profile_password_actions"}
                                    <div class="panel--actions is--wide">
                                        {block name="frontend_account_profile_password_actions_submit"}
                                            <button class="btn is--block is--primary" type="submit" data-preloader-button="true">
                                                {s name="PasswordSaveButton"}{/s}
                                            </button>
                                        {/block}
                                    </div>
                                {/block}
                            </div>
                        {/block}
                    </form>
                {/block}
            </div>
          {/block}
        </div>
      {/block}
    </div>
{/block}
