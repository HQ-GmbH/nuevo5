{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{* Withdrawal function, step 2 (§ 356a (3) BGB): summary of the information and the confirmation button
   "Widerruf bestätigen". The values are sent again and checked again on saving. *}
{extends file='frontend/index/index.tpl'}
{namespace name="frontend/withdrawal/index"}

{block name='frontend_index_header_title'}{s name="WithdrawalConfirmTitle"}Widerruf bestätigen{/s} | {$smarty.block.parent}{/block}
{block name='frontend_index_header_meta_robots'}noindex,follow{/block}

{block name='frontend_index_content_left'}{/block}

{block name='frontend_index_content'}
    <div class="content withdrawal--content">
        {block name='frontend_withdrawal_confirm_headline'}
            <h1 class="withdrawal--title">{s name="WithdrawalConfirmTitle"}Widerruf bestätigen{/s}</h1>
            <p class="withdrawal--intro">{s name="WithdrawalConfirmIntro"}Bitte prüfen Sie Ihre Angaben. Mit der Schaltfläche „Widerruf bestätigen“ senden Sie uns Ihre Widerrufserklärung.{/s}</p>
        {/block}

        {block name='frontend_withdrawal_confirm_summary'}
            <div class="withdrawal--summary panel has--border is--rounded">
                <div class="panel--body is--wide">
                    <p class="withdrawal--statement">{s name="WithdrawalStatement"}Hiermit widerrufe ich den von mir abgeschlossenen Vertrag.{/s}</p>
                    <dl class="withdrawal--facts">
                        <dt>{s name="WithdrawalLabelName"}Ihr Name{/s}</dt>
                        <dd>{$withdrawal.name|escape}</dd>
                        <dt>{s name="WithdrawalLabelOrder"}Bestellnummer{/s}</dt>
                        <dd>{$withdrawal.orderNumber|escape}</dd>
                        <dt>{s name="WithdrawalLabelExtent"}Umfang{/s}</dt>
                        <dd>
                            {if $withdrawalPositions}
                                <ul>
                                    {foreach $withdrawalPositions as $withdrawalPosition}
                                        <li>{$withdrawalPosition.quantity} x {$withdrawalPosition.name|escape} ({$withdrawalPosition.number|escape})</li>
                                    {/foreach}
                                </ul>
                            {/if}
                            {if $withdrawal.scope}
                                <span class="withdrawal--scope">{$withdrawal.scope|escape|nl2br}</span>
                            {elseif !$withdrawalPositions}
                                {s name="WithdrawalWholeOrder"}gesamte Bestellung{/s}
                            {/if}
                        </dd>
                        <dt>{s name="WithdrawalLabelEmail"}E-Mail-Adresse für die Eingangsbestätigung{/s}</dt>
                        <dd>{$withdrawal.email|escape}</dd>
                    </dl>
                </div>
            </div>
        {/block}

        {block name='frontend_withdrawal_confirm_form'}
            <form method="post" action="{url controller=withdrawal action=save}" class="withdrawal--confirm-form">
                <input type="hidden" name="token" value="{$withdrawalToken|escape}"/>
                <input type="hidden" name="name" value="{$withdrawal.name|escape}"/>
                <input type="hidden" name="email" value="{$withdrawal.email|escape}"/>
                <input type="hidden" name="orderNumber" value="{$withdrawal.orderNumber|escape}"/>
                <input type="hidden" name="scope" value="{$withdrawal.scope|escape}"/>
                {foreach $withdrawalPositions as $withdrawalPosition}
                    <input type="hidden" name="positions[]" value="{$withdrawalPosition.id}"/>
                {/foreach}
                <div class="withdrawal--actions">
                    {block name='frontend_withdrawal_confirm_back'}
                        <button type="submit" formaction="{url controller=withdrawal action=index}" class="btn is--secondary is--large withdrawal--back">{s name="WithdrawalChange"}Angaben ändern{/s}</button>
                    {/block}
                    {block name='frontend_withdrawal_confirm_submit'}
                        <button type="submit" class="btn is--primary is--large withdrawal--confirm">{s name="WithdrawalConfirmButton"}Widerruf bestätigen{/s}</button>
                    {/block}
                </div>
            </form>
        {/block}
    </div>
{/block}
