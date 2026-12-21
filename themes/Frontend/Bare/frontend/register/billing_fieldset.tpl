{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
<div class="panel register--company is--hidden">
    {block name='frontend_register_billing_fieldset_company_panel'}
        {block name='frontend_register_billing_fieldset_company_title'}
            <h2 class="panel--title is--underline">
                {s name='RegisterHeaderCompany'}{/s}
            </h2>
        {/block}

        {block name='frontend_register_billing_fieldset_company_body'}
            <div class="panel--body is--wide">

                {* Company *}
                {block name='frontend_register_billing_fieldset_input_company'}
                    <div class="register--companyname">
                        <label for="register_billing_company" class="field--label">{s name='RegisterPlaceholderCompany'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if isset($error_flags.company)} aria-invalid="true" aria-describedby="register_billing_company--error"{/if} autocomplete="section-billing billing organization"
                               name="register[billing][company]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="register_billing_company"
                               value="{$form_data.company|escape}"
                               class="register--field is--required{if isset($error_flags.company)} has--error{/if}" />
                        {if isset($error_flags.company)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_billing_company" message=$error_flags.company}{/if}
                    </div>
                {/block}

                {* Department *}
                {block name='frontend_register_billing_fieldset_input_department'}
                    <div class="register--department">
                        <label for="register_billing_department" class="field--label">{s name='RegisterLabelDepartment'}{/s}</label>
                        <input{if isset($error_flags.department)} aria-invalid="true" aria-describedby="register_billing_department--error"{/if} autocomplete="section-billing billing organization-title"
                               name="register[billing][department]"
                               type="text"
                               id="register_billing_department"
                               value="{$form_data.department|escape}"
                               class="register--field{if isset($error_flags.department)} has--error{/if}" />
                        {if isset($error_flags.department)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_billing_department" message=$error_flags.department}{/if}
                    </div>
                {/block}

                {* VAT Id *}
                {block name='frontend_register_billing_fieldset_input_vatId'}
                    <div class="register--vatId">
                        <label for="register_billing_vatid" class="field--label">{s name='RegisterLabelTaxId'}{/s}{if {config name="vatcheckrequired"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                        <input{if isset($error_flags.vatId)} aria-invalid="true" aria-describedby="register_billing_vatid--error"{/if} name="register[billing][vatId]"
                               type="text" {if {config name="vatCheckRequired"}} required="required" aria-required="true"{/if}
                               id="register_billing_vatid"
                               value="{$form_data.vatId|escape}"
                                {if {config name="vatcheckrequired"}} required="required" aria-required="true"{/if}
                               class="register--field{if isset($error_flags.vatId)} has--error{/if}{if {config name="vatcheckrequired"}} is--required{/if}"/>
                        {if isset($error_flags.vatId)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_billing_vatid" message=$error_flags.vatId}{/if}
                    </div>
                {/block}

            </div>
        {/block}
    {/block}
</div>

<div class="panel register--address">
    {block name='frontend_register_billing_fieldset_panel'}
        {block name='frontend_register_billing_fieldset_title'}
            <h2 class="panel--title is--underline">
                {s name='RegisterBillingHeadline'}{/s}
            </h2>
        {/block}

        {block name='frontend_register_billing_fieldset_body'}
            <div class="panel--body is--wide">
                {* Street *}
                {block name='frontend_register_billing_fieldset_input_street'}
                    <div class="register--street">
                        <label for="street" class="field--label">{s name='RegisterBillingPlaceholderStreet'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if isset($error_flags.street)} aria-invalid="true" aria-describedby="street--error"{/if} autocomplete="section-billing billing street-address"
                               name="register[billing][street]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="street"
                               value="{$form_data.street|escape}"
                               class="register--field register--field-street is--required{if isset($error_flags.street)} has--error{/if}" />
                        {if isset($error_flags.street)}{include file="frontend/_includes/form_field_error.tpl" fieldId="street" message=$error_flags.street}{/if}
                    </div>
                {/block}

                {* Additional Address Line 1 *}
                {block name='frontend_register_billing_fieldset_input_addition_address_line1'}
                    {if {config name="showAdditionAddressLine1"}}
                        <div class="register--additional-line1">
                            <label for="additionalAddressLine1" class="field--label">{s name='RegisterLabelAdditionalAddressLine1'}{/s}{if {config name="requireAdditionAddressLine1"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if isset($error_flags.additionalAddressLine1) && {config name="requireAdditionAddressLine1"}} aria-invalid="true" aria-describedby="additionalAddressLine1--error"{/if} autocomplete="section-billing billing address-line2"
                                   name="register[billing][additionalAddressLine1]"
                                   type="text"{if {config name="requireAdditionAddressLine1"}} required="required" aria-required="true"{/if}
                                   id="additionalAddressLine1"
                                   value="{$form_data.additionalAddressLine1|escape}"
                                   class="register--field{if {config name="requireAdditionAddressLine1"}} is--required{/if}{if isset($error_flags.additionalAddressLine1) && {config name="requireAdditionAddressLine1"}} has--error{/if}" />
                            {if isset($error_flags.additionalAddressLine1) && {config name="requireAdditionAddressLine1"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="additionalAddressLine1" message=$error_flags.additionalAddressLine1}{/if}
                        </div>
                    {/if}
                {/block}

                {* Additional Address Line 2 *}
                {block name='frontend_register_billing_fieldset_input_addition_address_line2'}
                    {if {config name="showAdditionAddressLine2"}}
                        <div class="register--additional-field2">
                            <label for="additionalAddressLine2" class="field--label">{s name='RegisterLabelAdditionalAddressLine2'}{/s}{if {config name="requireAdditionAddressLine2"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if isset($error_flags.additionalAddressLine2) && {config name="requireAdditionAddressLine2"}} aria-invalid="true" aria-describedby="additionalAddressLine2--error"{/if} autocomplete="section-billing billing address-line3"
                                   name="register[billing][additionalAddressLine2]"
                                   type="text"{if {config name="requireAdditionAddressLine2"}} required="required" aria-required="true"{/if}
                                   id="additionalAddressLine2"
                                   value="{$form_data.additionalAddressLine2|escape}"
                                   class="register--field{if {config name="requireAdditionAddressLine2"}} is--required{/if}{if isset($error_flags.additionalAddressLine2) && {config name="requireAdditionAddressLine2"}} has--error{/if}" />
                            {if isset($error_flags.additionalAddressLine2) && {config name="requireAdditionAddressLine2"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="additionalAddressLine2" message=$error_flags.additionalAddressLine2}{/if}
                        </div>
                    {/if}
                {/block}

                {* Zip + City *}
                {block name='frontend_register_billing_fieldset_input_zip_and_city'}
                    <div class="register--zip-city">
                        {if {config name="showZipBeforeCity"}}
                            <div class="field--group is--zipcode">
                                <label for="zipcode" class="field--label">{s name='RegisterBillingPlaceholderZipcode'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.zipcode)} aria-invalid="true" aria-describedby="zipcode--error"{/if} autocomplete="section-billing billing postal-code"
                                       name="register[billing][zipcode]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="zipcode"
                                       value="{$form_data.zipcode|escape}"
                                       class="register--field register--spacer register--field-zipcode is--required{if isset($error_flags.zipcode)} has--error{/if}" />
                                {if isset($error_flags.zipcode)}{include file="frontend/_includes/form_field_error.tpl" fieldId="zipcode" message=$error_flags.zipcode}{/if}
                            </div>

                            <div class="field--group is--city">
                                <label for="city" class="field--label">{s name='RegisterBillingPlaceholderCity'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.city)} aria-invalid="true" aria-describedby="city--error"{/if} autocomplete="section-billing billing address-level2"
                                       name="register[billing][city]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="city"
                                       value="{$form_data.city|escape}"
                                       size="25"
                                       class="register--field register--field-city is--required{if isset($error_flags.city)} has--error{/if}" />
                                {if isset($error_flags.city)}{include file="frontend/_includes/form_field_error.tpl" fieldId="city" message=$error_flags.city}{/if}
                            </div>
                        {else}
                            <div class="field--group is--city">
                                <label for="city" class="field--label">{s name='RegisterBillingPlaceholderCity'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.city)} aria-invalid="true" aria-describedby="city--error"{/if} autocomplete="section-billing billing address-level2"
                                       name="register[billing][city]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="city"
                                       value="{$form_data.city|escape}"
                                       size="25"
                                       class="register--field register--spacer register--field-city is--required{if isset($error_flags.city)} has--error{/if}" />
                                {if isset($error_flags.city)}{include file="frontend/_includes/form_field_error.tpl" fieldId="city" message=$error_flags.city}{/if}
                            </div>

                            <div class="field--group is--zipcode">
                                <label for="zipcode" class="field--label">{s name='RegisterBillingPlaceholderZipcode'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.zipcode)} aria-invalid="true" aria-describedby="zipcode--error"{/if} autocomplete="section-billing billing postal-code"
                                       name="register[billing][zipcode]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="zipcode"
                                       value="{$form_data.zipcode|escape}"
                                       class="register--field register--field-zipcode is--required{if isset($error_flags.zipcode)} has--error{/if}" />
                                {if isset($error_flags.zipcode)}{include file="frontend/_includes/form_field_error.tpl" fieldId="zipcode" message=$error_flags.zipcode}{/if}
                            </div>
                        {/if}
                    </div>
                {/block}

                {* Country *}
                {block name='frontend_register_billing_fieldset_input_country'}
                    <label for="country" class="field--label">{s name='RegisterBillingPlaceholderCountry'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                    <div class="register--country field--select select-field">
                        <select autocomplete="section-billing billing country-name"{if isset($error_flags.country)} aria-invalid="true" aria-describedby="country--error"{/if} name="register[billing][country]"
                                data-address-type="billing"
                                id="country"
                                required="required"
                                aria-required="true"
                                data-shipping-alert-target="#billingCountryBlockedAlert"
                                data-shipping-alert-message="{s name="RegisterBillingBlockedBillingCountry"}{/s}"
                                class="select--country is--required{if isset($error_flags.country)} has--error{/if}">

                            <option disabled="disabled"
                                    value=""
                                    selected="selected">
                                {s name='RegisterBillingPlaceholderCountry'}{/s}
                                {s name="RequiredField" namespace="frontend/register/index"}{/s}
                            </option>

                            {foreach $country_list as $country}
                                <option value="{$country.id}" {if $country.id eq $form_data.country}selected="selected"{/if} {if $country.states}stateSelector="country_{$country.id}_states"{/if} data-blocked-as-shipping="{if !$country.allowShipping}1{else}0{/if}">
                                    {$country.countryname}
                                </option>
                            {/foreach}
                        </select>
                    </div>
                    {if isset($error_flags.country)}{include file="frontend/_includes/form_field_error.tpl" fieldId="country" message=$error_flags.country}{/if}
                {/block}

                {block name='frontend_register_billing_fieldset_input_country_shipping_info'}
                    <div class="alert is--warning is--rounded is--hidden" id="billingCountryBlockedAlert">
                        <div class="alert--icon">
                            <i class="icon--element icon--info"></i>
                        </div>
                        <div class="alert--content">
                        </div>
                    </div>
                {/block}

                {* Country state *}
                {block name='frontend_register_billing_fieldset_input_country_states'}
                    <div class="country-area-state-selection">
                        {foreach $country_list as $country}
                            {if $country.states}
                                <div data-country-id="{$country.id}" data-address-type="billing" class="register--state-selection{if $country.id != $form_data.country} is--hidden{/if}">
                                    <label for="register_billing_state_{$country.id}" class="field--label">{s name='RegisterBillingLabelState'}{/s}{if $country.force_state_in_registration}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                                    <div class="field--select select-field">
                                        <select id="register_billing_state_{$country.id}" autocomplete="section-billing billing address-level1"{if isset($error_flags.state)} aria-invalid="true" aria-describedby="register_billing_state_{$country.id}--error"{/if} {if $country.id != $form_data.country}disabled="disabled"{/if} name="register[billing][country_state_{$country.id}]"{if $country.force_state_in_registration} required="required" aria-required="true"{/if} class="select--state {if $country.force_state_in_registration}is--required{/if}{if isset($error_flags.state)} has--error{/if}">
                                            <option value="" selected="selected"{if $country.force_state_in_registration} disabled="disabled"{/if}>{s name='RegisterBillingLabelState'}{/s}{if $country.force_state_in_registration}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</option>
                                            {assign var="stateID" value="country_state_`$country.id`"}
                                            {foreach $country.states as $state}
                                                <option value="{$state.id}" {if $state.id eq $form_data['state']}selected="selected"{/if}>
                                                    {$state.name}
                                                </option>
                                            {/foreach}
                                        </select>
                                    </div>
                                    {if isset($error_flags.state)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_billing_state_{$country.id}" message=$error_flags.state}{/if}
                                </div>
                            {/if}
                        {/foreach}
                    </div>
                {/block}

                {* Alternative *}
                {block name='frontend_register_billing_fieldset_different_shipping'}
                    {if !$update}
                        <div class="register--alt-shipping">
                            <input name="register[billing][shippingAddress]" type="checkbox" id="register_billing_shippingAddress" value="1" {if $form_data.shippingAddress}checked="checked"{/if} />
                            <label for="register_billing_shippingAddress">{s name='RegisterBillingLabelShipping'}{/s}</label>
                        </div>
                    {/if}
                {/block}
            </div>
        {/block}
    {/block}
</div>
