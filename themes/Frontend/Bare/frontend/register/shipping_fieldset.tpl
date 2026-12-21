{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
<div class="panel register--shipping is--hidden">
    {block name='frontend_register_shipping_fieldset_panel'}
        {block name='frontend_register_shipping_fieldset_title'}
            <h2 class="panel--title is--underline">
                {s name='RegisterShippingHeadline'}{/s}
            </h2>
        {/block}

        {block name='frontend_register_shipping_fieldset_body'}
            <div class="panel--body is--wide">

                {if {config name="shopSalutationRequired"}}
                    {* Salutation *}
                    {getSalutations variable="salutations"}

                    {block name='frontend_register_shipping_fieldset_input_salutation'}
                        <label for="salutation2" class="field--label">{s name='RegisterShippingPlaceholderSalutation'}{/s}</label>
                        <div class="register--salutation field--select select-field">
                            <select{if isset($error_flags.salutation)} aria-invalid="true" aria-describedby="salutation2--error"{/if} name="register[shipping][salutation]" id="salutation2" class="normal is--required{if isset($error_flags.salutation)} has--error{/if}">
                                <option value="" disabled="disabled"{if $form_data.salutation eq ""} selected="selected"{/if}>{s name='RegisterShippingPlaceholderSalutation'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</option>
                                {foreach $salutations as $key => $label}
                                    <option value="{$key}"{if $form_data.salutation eq $key} selected="selected"{/if}>{$label}</option>
                                {/foreach}
                            </select>
                        </div>
                        {if isset($error_flags.salutation)}{include file="frontend/_includes/form_field_error.tpl" fieldId="salutation2" message=$error_flags.salutation}{/if}
                    {/block}
                {/if}

                {* Company *}
                {block name="frontend_register_shipping_fieldset_input_company"}
                    <div class="register--companyname">
                        <label for="company2" class="field--label">{s name='RegisterShippingPlaceholderCompany'}{/s}</label>
                        <input{if isset($error_flags.company)} aria-invalid="true" aria-describedby="company2--error"{/if} autocomplete="section-shipping shipping organization"
                               name="register[shipping][company]"
                               type="text"
                               id="company2" value="{$form_data.company|escape}"
                               class="register--field{if isset($error_flags.company)} has--error{/if}" />
                        {if isset($error_flags.company)}{include file="frontend/_includes/form_field_error.tpl" fieldId="company2" message=$error_flags.company}{/if}
                    </div>
                {/block}

                {* Department *}
                {block name='frontend_register_shipping_fieldset_input_department'}
                    <div class="register--department">
                        <label for="department2" class="field--label">{s name='RegisterShippingPlaceholderDepartment'}{/s}</label>
                        <input{if isset($error_flags.department)} aria-invalid="true" aria-describedby="department2--error"{/if} autocomplete="section-shipping shipping organization-title"
                               name="register[shipping][department]"
                               type="text"
                               id="department2" value="{$form_data.department|escape}"
                               class="register--field {if isset($error_flags.department)} has--error{/if}" />
                        {if isset($error_flags.department)}{include file="frontend/_includes/form_field_error.tpl" fieldId="department2" message=$error_flags.department}{/if}
                    </div>
                {/block}

                {* Firstname *}
                {block name='frontend_register_shipping_fieldset_input_firstname'}
                    <div class="register--firstname">
                        <label for="firstname2" class="field--label">{s name='RegisterShippingPlaceholderFirstname'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if isset($error_flags.firstname)} aria-invalid="true" aria-describedby="firstname2--error"{/if} autocomplete="section-shipping shipping given-name"
                               name="register[shipping][firstname]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="firstname2"
                               value="{$form_data.firstname|escape}"
                               class="register--field is--required{if isset($error_flags.firstname)} has--error{/if}" />
                        {if isset($error_flags.firstname)}{include file="frontend/_includes/form_field_error.tpl" fieldId="firstname2" message=$error_flags.firstname}{/if}
                    </div>
                {/block}

                {* Lastname *}
                {block name='frontend_register_shipping_fieldset_input_lastname'}
                    <div class="register--lastname">
                        <label for="lastname2" class="field--label">{s name='RegisterShippingPlaceholderLastname'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if isset($error_flags.lastname)} aria-invalid="true" aria-describedby="lastname2--error"{/if} autocomplete="section-shipping shipping family-name"
                               name="register[shipping][lastname]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="lastname2"
                               value="{$form_data.lastname|escape}"
                               class="register--field is--required{if isset($error_flags.lastname)} has--error{/if}" />
                        {if isset($error_flags.lastname)}{include file="frontend/_includes/form_field_error.tpl" fieldId="lastname2" message=$error_flags.lastname}{/if}
                    </div>
                {/block}

                {* Street *}
                {block name='frontend_register_shipping_fieldset_input_street'}
                    <div class="register--street">
                        <label for="street2" class="field--label">{s name='RegisterShippingPlaceholderStreet'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input{if isset($error_flags.street)} aria-invalid="true" aria-describedby="street2--error"{/if} autocomplete="section-shipping shipping street-address"
                               name="register[shipping][street]"
                               type="text"
                               required="required"
                               aria-required="true"
                               id="street2"
                               value="{$form_data.street|escape}"
                               class="register--field register--field-street is--required{if isset($error_flags.street)} has--error{/if}" />
                        {if isset($error_flags.street)}{include file="frontend/_includes/form_field_error.tpl" fieldId="street2" message=$error_flags.street}{/if}
                    </div>
                {/block}

                {* Additional Address Line 1 *}
                {block name='frontend_register_shipping_fieldset_input_addition_address_line1'}
                    {if {config name="showAdditionAddressLine1"}}
                        <div class="register--additional-line1">
                            <label for="additionalAddressLine21" class="field--label">{s name='RegisterLabelAdditionalAddressLine1'}{/s}{if {config name="requireAdditionAddressLine1"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if isset($error_flags.additionalAddressLine1) && {config name="requireAdditionAddressLine1"}} aria-invalid="true" aria-describedby="additionalAddressLine21--error"{/if} autocomplete="section-shipping shipping address-line2"
                                   name="register[shipping][additionalAddressLine1]"
                                   type="text"{if {config name="requireAdditionAddressLine1"}} required="required" aria-required="true"{/if}
                                   id="additionalAddressLine21"
                                   value="{$form_data.additionalAddressLine1|escape}"
                                   class="register--field{if {config name="requireAdditionAddressLine1"}} is--required{/if}{if isset($error_flags.additionalAddressLine1) && {config name="requireAdditionAddressLine1"}} has--error{/if}" />
                            {if isset($error_flags.additionalAddressLine1) && {config name="requireAdditionAddressLine1"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="additionalAddressLine21" message=$error_flags.additionalAddressLine1}{/if}
                        </div>
                    {/if}
                {/block}

                {* Additional Address Line 2 *}
                {block name='frontend_register_shipping_fieldset_input_addition_address_line2'}
                    {if {config name="showAdditionAddressLine2"}}
                        <div class="register--additional-line2">
                            <label for="additionalAddressLine22" class="field--label">{s name='RegisterLabelAdditionalAddressLine2'}{/s}{if {config name="requireAdditionAddressLine2"}}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                            <input{if isset($error_flags.additionalAddressLine2) && {config name="requireAdditionAddressLine2"}} aria-invalid="true" aria-describedby="additionalAddressLine22--error"{/if} autocomplete="section-shipping shipping address-line3"
                                   name="register[shipping][additionalAddressLine2]"
                                   type="text"{if {config name="requireAdditionAddressLine2"}} required="required" aria-required="true"{/if}
                                   id="additionalAddressLine22"
                                   value="{$form_data.additionalAddressLine2|escape}"
                                   class="register--field{if {config name="requireAdditionAddressLine2"}} is--required{/if}{if isset($error_flags.additionalAddressLine2) && {config name="requireAdditionAddressLine2"}} has--error{/if}" />
                            {if isset($error_flags.additionalAddressLine2) && {config name="requireAdditionAddressLine2"}}{include file="frontend/_includes/form_field_error.tpl" fieldId="additionalAddressLine22" message=$error_flags.additionalAddressLine2}{/if}
                        </div>
                    {/if}
                {/block}

                {* Zip + City *}
                {block name='frontend_register_shipping_fieldset_input_zip_and_city'}
                    <div class="register--zip-city">
                        {if {config name="showZipBeforeCity"}}
                            <div class="field--group is--zipcode">
                                <label for="zipcode2" class="field--label">{s name='RegisterShippingPlaceholderZipcode'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.zipcode)} aria-invalid="true" aria-describedby="zipcode2--error"{/if} autocomplete="section-shipping shipping postal-code"
                                       name="register[shipping][zipcode]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="zipcode2"
                                       value="{$form_data.zipcode|escape}"
                                       class="register--field register--spacer register--field-zipcode is--required{if isset($error_flags.zipcode)} has--error{/if}" />
                                {if isset($error_flags.zipcode)}{include file="frontend/_includes/form_field_error.tpl" fieldId="zipcode2" message=$error_flags.zipcode}{/if}
                            </div>

                            <div class="field--group is--city">
                                <label for="city2" class="field--label">{s name='RegisterShippingPlaceholderCity'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.city)} aria-invalid="true" aria-describedby="city2--error"{/if} autocomplete="section-shipping shipping address-level2"
                                       name="register[shipping][city]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="city2"
                                       value="{$form_data.city|escape}"
                                       size="25"
                                       class="register--field register--field-city is--required{if isset($error_flags.city)} has--error{/if}" />
                                {if isset($error_flags.city)}{include file="frontend/_includes/form_field_error.tpl" fieldId="city2" message=$error_flags.city}{/if}
                            </div>
                        {else}
                            <div class="field--group is--city">
                                <label for="city2" class="field--label">{s name='RegisterShippingPlaceholderCity'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.city)} aria-invalid="true" aria-describedby="city2--error"{/if} autocomplete="section-shipping shipping address-level2"
                                       name="register[shipping][city]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="city2"
                                       value="{$form_data.city|escape}"
                                       size="25"
                                       class="register--field register--spacer register--field-city is--required{if isset($error_flags.city)} has--error{/if}" />
                                {if isset($error_flags.city)}{include file="frontend/_includes/form_field_error.tpl" fieldId="city2" message=$error_flags.city}{/if}
                            </div>

                            <div class="field--group is--zipcode">
                                <label for="zipcode2" class="field--label">{s name='RegisterShippingPlaceholderZipcode'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                                <input{if isset($error_flags.zipcode)} aria-invalid="true" aria-describedby="zipcode2--error"{/if} autocomplete="section-shipping shipping postal-code"
                                       name="register[shipping][zipcode]"
                                       type="text"
                                       required="required"
                                       aria-required="true"
                                       id="zipcode2"
                                       value="{$form_data.zipcode|escape}"
                                       class="register--field register--field-zipcode is--required{if isset($error_flags.zipcode)} has--error{/if}" />
                                {if isset($error_flags.zipcode)}{include file="frontend/_includes/form_field_error.tpl" fieldId="zipcode2" message=$error_flags.zipcode}{/if}
                            </div>
                        {/if}
                    </div>
                {/block}

                {* Country and state fields *}
                {block name='frontend_register_shipping_fieldset_input_country'}
                    <label for="country_shipping" class="field--label">{s name='RegisterShippingPlaceholderCountry'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                    <div class="register--shipping-country field--select select-field">
                        <select autocomplete="section-shipping shipping country-name"{if isset($error_flags.country)} aria-invalid="true" aria-describedby="country_shipping--error"{/if} name="register[shipping][country]"
                                data-address-type="shipping"
                                id="country_shipping"
                                required="required"
                                aria-required="true"
                                class="select--country is--required{if isset($error_flags.country)} has--error{/if}">

                            <option value=""
                                    disabled="disabled"
                                    selected="selected">
                                {s name='RegisterShippingPlaceholderCountry'}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}
                            </option>
                            {foreach from=$country_list item=country}
                                {if $country.allowShipping}
                                    <option value="{$country.id}"{if $country.id eq $form_data.country} selected="selected"{/if}>
                                        {$country.countryname}
                                    </option>
                                {/if}
                            {/foreach}

                        </select>
                    </div>
                    {if isset($error_flags.country)}{include file="frontend/_includes/form_field_error.tpl" fieldId="country_shipping" message=$error_flags.country}{/if}
                {/block}

                {* Country state *}
                {block name='frontend_register_shipping_fieldset_input_country_states'}
                    <div class="country-area-state-selection">
                        {foreach $country_list as $country}
                            {if $country.states}
                                <div data-country-id="{$country.id}" data-address-type="shipping" class="register--state-selection{if $country.id != $form_data.country} is--hidden{/if}">
                                    <label for="register_shipping_state_{$country.id}" class="field--label">{s name='RegisterShippingLabelState'}{/s}{if $country.force_state_in_registration}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</label>
                                    <div class="field--select select-field">
                                        <select autocomplete="section-shipping shipping address-level1" id="register_shipping_state_{$country.id}"{if isset($error_flags.stateID)} aria-invalid="true" aria-describedby="register_shipping_state_{$country.id}--error"{/if} name="register[shipping][country_shipping_state_{$country.id}]"{if $country.force_state_in_registration} required="required" aria-required="true"{/if}{if $country.id != $form_data.country} disabled="disabled"{/if} class="select--state {if $country.force_state_in_registration}is--required{/if}{if isset($error_flags.stateID)} has--error{/if}">
                                            <option value="" selected="selected"{if $country.force_state_in_registration} disabled="disabled"{/if}>{s name='RegisterShippingLabelState'}{/s}{if $country.force_state_in_registration}{s name="RequiredField" namespace="frontend/register/index"}{/s}{/if}</option>
                                            {assign var="stateID" value="country_shipping_state_`$country.id`"}
                                            {foreach $country.states as $state}
                                                <option value="{$state.id}" {if $state.id eq $form_data[$stateID]}selected="selected"{/if}>{$state.name}</option>
                                            {/foreach}
                                        </select>
                                    </div>
                                    {if isset($error_flags.stateID)}{include file="frontend/_includes/form_field_error.tpl" fieldId="register_shipping_state_{$country.id}" message=$error_flags.stateID}{/if}
                                </div>
                            {/if}
                        {/foreach}
                    </div>
                {/block}
            </div>
        {/block}
    {/block}
</div>
