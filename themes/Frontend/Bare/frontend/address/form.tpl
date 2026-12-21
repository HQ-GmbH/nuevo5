{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{namespace name="frontend/address/index"}

{* Error messages *}
{block name="frontend_address_error_messages"}
    {include file="frontend/register/error_message.tpl" error_messages=$error_messages}
    {if $countryNotAvailableForShipping}
        {s name="CountryNotAvailableForShipping" namespace="frontend/address/index" assign="snippetCountryNotAvailableForShipping"}{/s}
        {include file="frontend/_includes/messages.tpl" type="error" content=$snippetCountryNotAvailableForShipping}
    {/if}
{/block}

{block name="frontend_address_form_input_prefix"}
    {$inputPrefix = "address"}
{/block}

{* Personal form *}
{block name="frontend_address_form_form_inner"}
    <div class="panel address-form--panel" data-prefix="{$inputPrefix}">
        <div class="panel--body is--wide">

            {block name="frontend_address_form_fieldset_customer_type"}
                <div class="address--customertype">
                    {block name="frontend_address_form_fieldset_customer_type_select"}
                        <label for="address_additional_customer_type" class="field--label">{s name='RegisterPersonalLabelType' namespace='frontend/register/personal_fieldset'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <div class="select-field">
                            <select id="address_additional_customer_type"{if $error_flags.customer_type} aria-invalid="true" aria-describedby="address_additional_customer_type--error"{/if} name="{$inputPrefix}[additional][customer_type]"
                                    required="required"
                                    aria-required="true"
                                    class="is--required{if $error_flags.customer_type} has--error{/if}">
                                <option value="private"{if !$formData.additional.customer_type OR $formData.additional.customer_type eq "private"} selected="selected"{/if}>{s name='RegisterPersonalLabelPrivate' namespace='frontend/register/personal_fieldset'}{/s}</option>
                                <option value="business"{if $formData.company || $formData.additional.customer_type eq "business"} selected="selected"{/if}>{s name='RegisterPersonalLabelBusiness' namespace='frontend/register/personal_fieldset'}{/s}</option>
                                {block name="frontend_address_form_fieldset_customer_type_options"}{/block}
                            </select>
                        </div>
                        {if $error_flags.customer_type}{include file="frontend/_includes/form_field_error.tpl" fieldId="address_additional_customer_type" message=$error_field_messages.customer_type}{/if}
                    {/block}
                </div>
            {/block}

            {block name="frontend_address_form_fieldset_company"}
                <div class="address--company">
                    {* Company *}
                    {block name='frontend_address_form_input_company'}
                        <div class="address--companyname">
                            <label for="register_billing_company" class="field--label">{s name='RegisterPlaceholderCompany' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                            <input{if $error_flags.company} aria-invalid="true" aria-describedby="register_billing_company--error"{/if} autocomplete="section-billing billing organization"
                                   name="{$inputPrefix}[company]"
                                   type="text"
                                   required="required"
                                   aria-required="true"
                                   id="register_billing_company"
                                   value="{$formData.company|escape}"
                                   class="address--field {if $error_flags.company} has--error{/if} is--required"/>
                            {if $error_flags.company}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_billing_company" message=$error_field_messages.company}{/if}
                        </div>
                    {/block}

                    {* Department *}
                    {block name='frontend_address_form_input_department'}
                        <div class="address--department">
                            <label for="register_billing_department" class="field--label">{s name='RegisterLabelDepartment' namespace="frontend/register/billing_fieldset"}{/s}</label>
                            <input{if $error_flags.department} aria-invalid="true" aria-describedby="register_billing_department--error"{/if} autocomplete="section-billing billing organization-title"
                                   name="{$inputPrefix}[department]"
                                   type="text"
                                   id="register_billing_department"
                                   value="{$formData.department|escape}"
                                   class="address--field{if $error_flags.department} has--error{/if}"/>
                            {if $error_flags.department}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_billing_department" message=$error_field_messages.department}{/if}
                        </div>
                    {/block}

                    {* UST Id *}
                    {block name='frontend_address_form_input_vatid'}
                        <div class="address--vatid">
                            <label for="register_billing_vatid" class="field--label">{s name='RegisterLabelTaxId' namespace="frontend/register/billing_fieldset"}{/s}{if {config name="vatcheckrequired"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if $error_flags.vatId} aria-invalid="true" aria-describedby="register_billing_vatid--error"{/if} name="{$inputPrefix}[vatId]"
                                   type="text"
                                   id="register_billing_vatid"
                                   value="{$formData.vatId|escape}"
                                   {if {config name="vatcheckrequired"}} required="required" aria-required="true"{/if}
                                   class="address--field{if $error_flags.vatId} has--error{/if}{if {config name="vatcheckrequired"}} is--required{/if}"/>
                            {if $error_flags.vatId}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_billing_vatid" message=$error_field_messages.vatId}{/if}
                        </div>
                    {/block}
                </div>
            {/block}

            {block name="frontend_address_form_fieldset_address"}
                {* Salutation *}
                {block name='frontend_address_form_input_salutation'}
                    {if {config name="shopSalutationRequired"}}
                        <label for="salutation" class="field--label">{s name='RegisterPlaceholderSalutation' namespace="frontend/register/personal_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <div class="address--salutation field--select select-field">

                            {getSalutations variable="salutations"}

                            <select{if $error_flags.salutation} aria-invalid="true" aria-describedby="salutation--error"{/if} name="{$inputPrefix}[salutation]"
                                    id="salutation"
                                    required="required"
                                    aria-required="true"
                                    class="is--required{if $error_flags.salutation} has--error{/if}">
                                <option value="" disabled="disabled"{if $formData.salutation eq ""} selected="selected"{/if}>{s name='RegisterPlaceholderSalutation' namespace="frontend/register/personal_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</option>

                                {foreach $salutations as $key => $label}
                                    <option value="{$key}"{if $formData.salutation eq $key} selected="selected"{/if}>{$label}</option>
                                {/foreach}
                            </select>
                        </div>
                        {if $error_flags.salutation}{include file="frontend/_includes/form_field_error.tpl" fieldId="salutation" message=$error_field_messages.salutation}{/if}
                    {/if}
                {/block}

                {* Title *}
                {block name='frontend_register_personal_fieldset_input_title'}
                    {if {config name="displayprofiletitle"}}
                        <div class="register--title">
                            <label for="title" class="field--label">{s name='RegisterPlaceholderTitle' namespace="frontend/register/personal_fieldset"}{/s}</label>
                            <input{if $error_flags.title} aria-invalid="true" aria-describedby="title--error"{/if} autocomplete="section-personal honorific-prefix"
                                   name="{$inputPrefix}[title]"
                                   type="text"
                                   id="title"
                                   value="{$formData.title|escape}"
                                   class="address--field{if $error_flags.title} has--error{/if}" />
                            {if $error_flags.title}{include file="frontend/_includes/form_field_error.tpl" fieldId="title" message=$error_field_messages.title}{/if}
                        </div>
                    {/if}
                {/block}

                {* Firstname *}
                {block name='frontend_address_form_input_firstname'}
                    <div class="address--firstname">
                        <label for="firstname2" class="field--label">{s name='RegisterShippingPlaceholderFirstname' namespace="frontend/register/shipping_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if $error_flags.firstname} aria-invalid="true" aria-describedby="firstname2--error"{/if} autocomplete="section-billing billing given-name"
                               name="{$inputPrefix}[firstname]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="firstname2"
                               value="{$formData.firstname|escape}"
                               class="address--field is--required{if $error_flags.firstname} has--error{/if}"/>
                        {if $error_flags.firstname}{include file="frontend/_includes/form_field_error.tpl" fieldId="firstname2" message=$error_field_messages.firstname}{/if}
                    </div>
                {/block}

                {* Lastname *}
                {block name='frontend_address_form_input_lastname'}
                    <div class="address--lastname">
                        <label for="lastname2" class="field--label">{s name='RegisterShippingPlaceholderLastname' namespace="frontend/register/shipping_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if $error_flags.lastname} aria-invalid="true" aria-describedby="lastname2--error"{/if} autocomplete="section-billing billing family-name"
                               name="{$inputPrefix}[lastname]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="lastname2"
                               value="{$formData.lastname|escape}"
                               class="address--field is--required{if $error_flags.lastname} has--error{/if}"/>
                        {if $error_flags.lastname}{include file="frontend/_includes/form_field_error.tpl" fieldId="lastname2" message=$error_field_messages.lastname}{/if}
                    </div>
                {/block}

                {* Street *}
                {block name='frontend_address_form_input_street'}
                    <div class="address--street">
                        <label for="street" class="field--label">{s name='RegisterBillingPlaceholderStreet' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if $error_flags.street} aria-invalid="true" aria-describedby="street--error"{/if} autocomplete="section-billing billing street-address"
                               name="{$inputPrefix}[street]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="street"
                               value="{$formData.street|escape}"
                               class="address--field address--field-street is--required{if $error_flags.street} has--error{/if}"/>
                        {if $error_flags.street}{include file="frontend/_includes/form_field_error.tpl" fieldId="street" message=$error_field_messages.street}{/if}
                    </div>
                {/block}

                {* Additional Address Line 1 *}
                {block name='frontend_address_form_input_addition_address_line1'}
                    {if {config name="showAdditionAddressLine1"}}
                        <div class="address--additional-line1">
                            <label for="additionalAddressLine1" class="field--label">{s name='RegisterLabelAdditionalAddressLine1'  namespace="frontend/register/shipping_fieldset"}{/s}{if {config name="requireAdditionAddressLine1"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if $error_flags.additionalAddressLine1 && {config name="requireAdditionAddressLine1"}} aria-invalid="true" aria-describedby="additionalAddressLine1--error"{/if} autocomplete="section-billing billing address-line2"
                                   name="{$inputPrefix}[additionalAddressLine1]"
                                   type="text"
                                   {if {config name="requireAdditionAddressLine1"}} required="required" aria-required="true"{/if}
                                   id="additionalAddressLine1"
                                   value="{$formData.additionalAddressLine1|escape}"
                                   class="address--field{if {config name="requireAdditionAddressLine1"}} is--required{/if}{if $error_flags.additionalAddressLine1 && {config name="requireAdditionAddressLine1"}} has--error{/if}"/>
                            {if $error_flags.additionalAddressLine1 && {config name="requireAdditionAddressLine1"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="additionalAddressLine1" message=$error_field_messages.additionalAddressLine1}{/if}
                        </div>
                    {/if}
                {/block}

                {* Additional Address Line 2 *}
                {block name='frontend_address_form_input_addition_address_line2'}
                    {if {config name="showAdditionAddressLine2"}}
                        <div class="address--additional-field2">
                            <label for="additionalAddressLine2" class="field--label">{s name='RegisterLabelAdditionalAddressLine2'  namespace="frontend/register/shipping_fieldset"}{/s}{if {config name="requireAdditionAddressLine2"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if $error_flags.additionalAddressLine2 && {config name="requireAdditionAddressLine2"}} aria-invalid="true" aria-describedby="additionalAddressLine2--error"{/if} autocomplete="section-billing billing address-line3"
                                   name="{$inputPrefix}[additionalAddressLine2]"
                                   type="text"
                                   {if {config name="requireAdditionAddressLine2"}} required="required" aria-required="true"{/if}
                                   id="additionalAddressLine2"
                                   value="{$formData.additionalAddressLine2|escape}"
                                   class="address--field{if {config name="requireAdditionAddressLine2"}} is--required{/if}{if $error_flags.additionalAddressLine2 && {config name="requireAdditionAddressLine2"}} has--error{/if}"/>
                            {if $error_flags.additionalAddressLine2 && {config name="requireAdditionAddressLine2"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="additionalAddressLine2" message=$error_field_messages.additionalAddressLine2}{/if}
                        </div>
                    {/if}
                {/block}

                {* Zip + City *}
                {block name='frontend_address_form_input_zip_and_city'}
                    <div class="address--zip-city">
                        {if {config name="showZipBeforeCity"}}
                            <div class="field--group is--zipcode">
                                <label for="zipcode" class="field--label">{s name='RegisterBillingPlaceholderZipcode' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if $error_flags.zipcode} aria-invalid="true" aria-describedby="zipcode--error"{/if} autocomplete="section-billing billing postal-code"
                                       name="{$inputPrefix}[zipcode]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="zipcode"
                                       value="{$formData.zipcode|escape}"
                                       class="address--field address--spacer address--field-zipcode is--required{if $error_flags.zipcode} has--error{/if}"/>
                                {if $error_flags.zipcode}{include file="frontend/_includes/form_field_error.tpl" fieldId="zipcode" message=$error_field_messages.zipcode}{/if}
                            </div>
                            <div class="field--group is--city">
                                <label for="city" class="field--label">{s name='RegisterBillingPlaceholderCity' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if $error_flags.city} aria-invalid="true" aria-describedby="city--error"{/if} autocomplete="section-billing billing address-level2"
                                       name="{$inputPrefix}[city]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="city"
                                       value="{$formData.city|escape}"
                                       size="25"
                                       class="address--field address--field-city is--required{if $error_flags.city} has--error{/if}"/>
                                {if $error_flags.city}{include file="frontend/_includes/form_field_error.tpl" fieldId="city" message=$error_field_messages.city}{/if}
                            </div>
                        {else}
                            <div class="field--group is--city">
                                <label for="city" class="field--label">{s name='RegisterBillingPlaceholderCity' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if $error_flags.city} aria-invalid="true" aria-describedby="city--error"{/if} autocomplete="section-billing billing address-level2"
                                       name="{$inputPrefix}[city]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="city"
                                       value="{$formData.city|escape}"
                                       size="25"
                                       class="address--field address--spacer address--field-city is--required{if $error_flags.city} has--error{/if}"/>
                                {if $error_flags.city}{include file="frontend/_includes/form_field_error.tpl" fieldId="city" message=$error_field_messages.city}{/if}
                            </div>
                            <div class="field--group is--zipcode">
                                <label for="zipcode" class="field--label">{s name='RegisterBillingPlaceholderZipcode' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if $error_flags.zipcode} aria-invalid="true" aria-describedby="zipcode--error"{/if} autocomplete="section-billing billing postal-code"
                                       name="{$inputPrefix}[zipcode]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="zipcode"
                                       value="{$formData.zipcode|escape}"
                                       class="address--field address--field-zipcode is--required{if $error_flags.zipcode} has--error{/if}"/>
                                {if $error_flags.zipcode}{include file="frontend/_includes/form_field_error.tpl" fieldId="zipcode" message=$error_field_messages.zipcode}{/if}
                            </div>
                        {/if}
                    </div>
                {/block}

                {* Country *}
                {block name='frontend_address_form_input_country'}
                    <label for="country" class="field--label">{s name='RegisterBillingPlaceholderCountry' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                    <div class="address--country field--select select-field">
                        <select autocomplete="section-billing billing country-name"{if $error_flags.country} aria-invalid="true" aria-describedby="country--error"{/if} name="{$inputPrefix}[country]"
                                data-address-type="address"
                                id="country"
                                required="required"
                                aria-required="true"
                                class="select--country is--required{if $error_flags.country} has--error{/if}">
                            <option disabled="disabled" value="" selected="selected">{s name='RegisterBillingPlaceholderCountry' namespace="frontend/register/billing_fieldset"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</option>
                            {foreach $countryList as $country}
                                {block name="frontend_address_form_input_country_option"}
                                    {if $isShipping && $country.allow_shipping || !$isShipping}
                                        <option value="{$country.id}" {if $country.id eq $formData.country.id}selected="selected"{/if} {if $country.states}stateSelector="country_{$country.id}_states"{/if}>
                                            {$country.countryname}
                                        </option>
                                    {/if}
                                {/block}
                            {/foreach}
                        </select>
                    </div>
                    {if $error_flags.country}{include file="frontend/_includes/form_field_error.tpl" fieldId="country" message=$error_field_messages.country}{/if}
                {/block}

                {* Country state *}
                {block name='frontend_address_form_input_country_states'}
                    <div class="country-area-state-selection">
                        {foreach $countryList as $country}
                            {block name="frontend_address_form_input_country_states_item"}
                                {if $country.states}
                                    <div data-country-id="{$country.id}"
                                         data-address-type="address"
                                         class="address--state-selection{if $country.id != $formData.country.id} is--hidden{/if}">
                                        <label for="{$inputPrefix}_state_{$country.id}" class="field--label">{s name='RegisterBillingLabelState' namespace="frontend/register/billing_fieldset"}{/s}{if $country.force_state_in_registration}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                                        <div class="field--select select-field">
                                            <select id="{$inputPrefix}_state_{$country.id}" autocomplete="section-billing billing address-level1"{if $error_flags.state} aria-invalid="true" aria-describedby="{$inputPrefix}_state_{$country.id}--error"{/if} {if $country.id != $formData.country.id}disabled="disabled"{/if}
                                                    name="{$inputPrefix}[state]"{if $country.force_state_in_registration}
                                                    required="required"
                                                    aria-required="true"{/if}
                                                    class="select--state {if $country.force_state_in_registration}is--required{/if}{if $error_flags.state} has--error{/if}">
                                                <option value="" selected="selected"{if $country.force_state_in_registration} disabled="disabled"{/if}>{s name='RegisterBillingLabelState' namespace="frontend/register/billing_fieldset"}{/s}{if $country.force_state_in_registration}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</option>
                                                {foreach $country.states as $state}
                                                    {block name="frontend_address_form_input_country_states_item_option"}
                                                        <option value="{$state.id}" {if $state.id eq $formData.state.id}selected="selected"{/if}>
                                                            {$state.name}
                                                        </option>
                                                    {/block}
                                                {/foreach}
                                            </select>
                                        </div>
                                        {if $error_flags.state}{include file="frontend/_includes/form_field_error.tpl" fieldId="{$inputPrefix}_state_{$country.id}" message=$error_field_messages.state}{/if}
                                    </div>
                                {/if}
                            {/block}
                        {/foreach}
                    </div>
                {/block}


                {* Phone *}
                {block name='frontend_address_form_input_phone'}
                    {if {config name="showPhoneNumberField"}}
                        <div class="address--phone">
                            <label for="phone" class="field--label">{s name='RegisterPlaceholderPhone' namespace="frontend/register/personal_fieldset"}{/s}{if {config name="requirePhoneField"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if $error_flags.phone && {config name="requirePhoneField"}} aria-invalid="true" aria-describedby="phone--error"{/if} autocomplete="section-personal tel" name="{$inputPrefix}[phone]"
                                   type="tel"
                                   {if {config name="requirePhoneField"}} required="required" aria-required="true"{/if}
                                   id="phone"
                                   value="{$formData.phone|escape}"
                                   class="address--field{if {config name="requirePhoneField"}} is--required{/if}{if $error_flags.phone && {config name="requirePhoneField"}} has--error{/if}"/>
                            {if $error_flags.phone && {config name="requirePhoneField"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="phone" message=$error_field_messages.phone}{/if}
                        </div>
                    {/if}
                {/block}

                {block name='frontend_address_form_input_set_default_shipping'}
                    {if !$formData.id || $sUserData.additional.user.default_shipping_address_id != $formData.id}
                        <div class="address--default-shipping">
                            <input type="checkbox"
                                   id="set_default_shipping"
                                   name="{$inputPrefix}[additional][setDefaultShippingAddress]"
                                   value="1" />
                            <label for="set_default_shipping">{s name="AddressesSetAsDefaultShippingAction"}{/s}</label>
                        </div>
                    {/if}
                {/block}

                {block name='frontend_address_form_input_set_default_billing'}
                    {if !$formData.id || $sUserData.additional.user.default_billing_address_id != $formData.id}
                        <div class="address--default-billing">
                            <input type="checkbox"
                                   id="set_default_billing"
                                   name="{$inputPrefix}[additional][setDefaultBillingAddress]"
                                   value="1" />
                            <label for="set_default_billing">{s name="AddressesSetAsDefaultBillingAction"}{/s}</label>
                        </div>
                    {/if}
                {/block}
            {/block}
        </div>
    </div>
{/block}

{block name='frontend_address_required'}
    {* Required fields hint *}
    <div class="address--required-info required_fields">
        {s name='RegisterPersonalRequiredText' namespace='frontend/register/personal_fieldset'}{/s}
    </div>
{/block}

{* Billing actions *}
{block name="frontend_address_action_buttons"}
    <div class="panel--actions address--form-actions is--wide">

        {block name="frontend_address_action_button_send"}
            <input type="submit" value="{s name="AddressesActionButtonSend"}Save address{/s}" class="btn is--primary address--form-submit"/>
        {/block}
    </div>
{/block}
