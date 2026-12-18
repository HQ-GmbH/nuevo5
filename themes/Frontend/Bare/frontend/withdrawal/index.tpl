{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{* Withdrawal function, step 1 (§ 356a (1) and (2) BGB): name, contract (order number, optionally the part withdrawn)
   and email address for the acknowledgement of receipt. No reason, no login. *}
{extends file='frontend/index/index.tpl'}
{namespace name="frontend/withdrawal/index"}

{block name='frontend_index_header_title'}{s name="WithdrawalTitle"}Vertrag widerrufen{/s} | {$smarty.block.parent}{/block}
{block name='frontend_index_header_meta_robots'}noindex,follow{/block}

{block name='frontend_index_content_left'}{/block}

{block name='frontend_index_content'}
    <div class="content withdrawal--content">
        {block name='frontend_withdrawal_index_headline'}
            <h1 class="withdrawal--title">{s name="WithdrawalTitle"}Vertrag widerrufen{/s}</h1>
            <p class="withdrawal--intro">{s name="WithdrawalIntro"}Hier können Sie einen online geschlossenen Vertrag ganz oder teilweise widerrufen. Nach dem Absenden der Angaben prüfen Sie diese im nächsten Schritt und bestätigen den Widerruf. Wir senden Ihnen dann eine Eingangsbestätigung per E-Mail.{/s}</p>
        {/block}

        {block name='frontend_withdrawal_index_errors'}
            {if $withdrawalErrors}
                <div class="withdrawal--errors" role="alert" tabindex="-1" id="withdrawal-errors">
                    {if $withdrawalErrors.form == 'token'}
                        {s name="WithdrawalErrorToken" assign="withdrawalErrorText"}Ihre Sitzung ist abgelaufen. Bitte prüfen Sie Ihre Angaben und senden Sie das Formular erneut.{/s}
                    {elseif $withdrawalErrors.form == 'throttled'}
                        {s name="WithdrawalErrorThrottled" assign="withdrawalErrorText"}Für diese E-Mail-Adresse sind in kurzer Zeit viele Widerrufe eingegangen. Bitte versuchen Sie es in einer Stunde erneut oder widerrufen Sie auf einem anderen Weg, zum Beispiel per E-Mail.{/s}
                    {else}
                        {s name="WithdrawalErrorFields" assign="withdrawalErrorText"}Bitte prüfen Sie die markierten Felder.{/s}
                    {/if}
                    {include file="frontend/_includes/messages.tpl" type="error" content=$withdrawalErrorText}
                </div>
            {/if}
        {/block}

        {block name='frontend_withdrawal_index_form'}
            <form method="post" action="{url controller=withdrawal action=confirm}" class="withdrawal--form panel has--border is--rounded" novalidate="novalidate">
                <input type="hidden" name="token" value="{$withdrawalToken|escape}"/>
                <div class="panel--body is--wide">
                    <p class="withdrawal--required-hint">{s name="WithdrawalRequiredHint"}Pflichtfelder sind mit * gekennzeichnet.{/s}</p>

                    {block name='frontend_withdrawal_index_field_name'}
                        <div class="withdrawal--field">
                            <label for="withdrawal-name">{s name="WithdrawalLabelName"}Ihr Name{/s} *</label>
                            <input type="text" id="withdrawal-name" name="name" value="{$withdrawal.name|escape}" maxlength="255"
                                   autocomplete="name" required="required" aria-required="true"
                                   {if $withdrawalErrors.name}aria-invalid="true" aria-describedby="withdrawal-name-error"{/if}
                                   class="withdrawal--input{if $withdrawalErrors.name} has--error{/if}"/>
                            {if $withdrawalErrors.name}
                                <p class="withdrawal--field-error" id="withdrawal-name-error">{s name="WithdrawalErrorName"}Bitte geben Sie Ihren Namen an.{/s}</p>
                            {/if}
                        </div>
                    {/block}

                    {block name='frontend_withdrawal_index_field_order'}
                        <div class="withdrawal--field">
                            <label for="withdrawal-order">{s name="WithdrawalLabelOrder"}Bestellnummer{/s} *</label>
                            {if $withdrawalOrders}
                                <select id="withdrawal-order" name="orderNumber" required="required" aria-required="true"
                                        {if $withdrawalErrors.orderNumber}aria-invalid="true" aria-describedby="withdrawal-order-error"{/if}
                                        class="withdrawal--select{if $withdrawalErrors.orderNumber} has--error{/if}">
                                    <option value="">{s name="WithdrawalChooseOrder"}Bitte wählen{/s}</option>
                                    {foreach $withdrawalOrders as $withdrawalOrder}
                                        <option value="{$withdrawalOrder.number|escape}"{if $withdrawalOrder.number == $withdrawal.orderNumber} selected="selected"{/if}>
                                            {$withdrawalOrder.number|escape} ({$withdrawalOrder.orderTime|date})
                                        </option>
                                    {/foreach}
                                </select>
                            {else}
                                <input type="text" id="withdrawal-order" name="orderNumber" value="{$withdrawal.orderNumber|escape}" maxlength="50"
                                       required="required" aria-required="true" aria-describedby="withdrawal-order-hint{if $withdrawalErrors.orderNumber} withdrawal-order-error{/if}"
                                       {if $withdrawalErrors.orderNumber}aria-invalid="true"{/if}
                                       class="withdrawal--input{if $withdrawalErrors.orderNumber} has--error{/if}"/>
                                <p class="withdrawal--hint" id="withdrawal-order-hint">{s name="WithdrawalHintOrder"}Sie finden die Bestellnummer in der Bestellbestätigung.{/s}</p>
                            {/if}
                            {if $withdrawalErrors.orderNumber}
                                <p class="withdrawal--field-error" id="withdrawal-order-error">{s name="WithdrawalErrorOrder"}Bitte geben Sie die Bestellnummer an.{/s}</p>
                            {/if}
                        </div>
                    {/block}

                    {block name='frontend_withdrawal_index_field_positions'}
                        {if $withdrawalOrderPositions}
                            <fieldset class="withdrawal--field withdrawal--positions"{if $withdrawalErrors.positions} aria-describedby="withdrawal-positions-error"{/if}>
                                <legend>{s name="WithdrawalLabelPositions"}Nur einzelne Artikel widerrufen (optional){/s}</legend>
                                <p class="withdrawal--hint">{s name="WithdrawalHintPositions"}Wählen Sie keinen Artikel aus, gilt der Widerruf für die gesamte Bestellung.{/s}</p>
                                {foreach $withdrawalOrderPositions as $withdrawalPosition}
                                    <div class="withdrawal--checkbox">
                                        <input type="checkbox" id="withdrawal-position-{$withdrawalPosition.id}" name="positions[]" value="{$withdrawalPosition.id}"
                                               {if in_array($withdrawalPosition.id, $withdrawal.positions)}checked="checked"{/if}/>
                                        <label for="withdrawal-position-{$withdrawalPosition.id}">{$withdrawalPosition.quantity} x {$withdrawalPosition.name|escape} ({$withdrawalPosition.number|escape})</label>
                                    </div>
                                {/foreach}
                                {if $withdrawalErrors.positions}
                                    <p class="withdrawal--field-error" id="withdrawal-positions-error">{s name="WithdrawalErrorPositions"}Bitte wählen Sie nur Artikel dieser Bestellung aus.{/s}</p>
                                {/if}
                            </fieldset>
                        {elseif $withdrawalLoggedIn && $withdrawalOrders}
                            <p class="withdrawal--hint">
                                <button type="submit" formaction="{url controller=withdrawal action=index}" class="btn is--secondary is--small">{s name="WithdrawalShowPositions"}Artikel der gewählten Bestellung anzeigen{/s}</button>
                            </p>
                        {/if}
                    {/block}

                    {block name='frontend_withdrawal_index_field_scope'}
                        <div class="withdrawal--field">
                            <label for="withdrawal-scope">{s name="WithdrawalLabelScope"}Nur einen Teil des Vertrags widerrufen? Dann beschreiben Sie hier, welchen (optional){/s}</label>
                            <textarea id="withdrawal-scope" name="scope" rows="3" maxlength="{$withdrawalMaxScope}"
                                      {if $withdrawalErrors.scope}aria-invalid="true" aria-describedby="withdrawal-scope-error"{/if}
                                      class="withdrawal--textarea{if $withdrawalErrors.scope} has--error{/if}">{$withdrawal.scope|escape}</textarea>
                            {if $withdrawalErrors.scope}
                                <p class="withdrawal--field-error" id="withdrawal-scope-error">{s name="WithdrawalErrorScope"}Der Text ist zu lang.{/s}</p>
                            {/if}
                        </div>
                    {/block}

                    {block name='frontend_withdrawal_index_field_email'}
                        <div class="withdrawal--field">
                            <label for="withdrawal-email">{s name="WithdrawalLabelEmail"}E-Mail-Adresse für die Eingangsbestätigung{/s} *</label>
                            <input type="email" id="withdrawal-email" name="email" value="{$withdrawal.email|escape}" maxlength="254"
                                   autocomplete="email" required="required" aria-required="true"
                                   {if $withdrawalErrors.email}aria-invalid="true" aria-describedby="withdrawal-email-error"{/if}
                                   class="withdrawal--input{if $withdrawalErrors.email} has--error{/if}"/>
                            {if $withdrawalErrors.email}
                                <p class="withdrawal--field-error" id="withdrawal-email-error">{s name="WithdrawalErrorEmail"}Bitte geben Sie eine gültige E-Mail-Adresse an.{/s}</p>
                            {/if}
                        </div>
                    {/block}

                    {block name='frontend_withdrawal_index_privacy'}
                        <p class="withdrawal--privacy">{s name="WithdrawalPrivacy"}Wir verwenden Ihre Angaben, um Ihren Widerruf zu bearbeiten und Ihnen den Eingang zu bestätigen.{/s}</p>
                    {/block}

                    {block name='frontend_withdrawal_index_submit'}
                        <button type="submit" class="btn is--primary is--large withdrawal--submit">{s name="WithdrawalNext"}Weiter zur Bestätigung{/s}</button>
                    {/block}
                </div>
            </form>
        {/block}
    </div>
{/block}
