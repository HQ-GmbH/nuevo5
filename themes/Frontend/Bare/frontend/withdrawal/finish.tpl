{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{* Withdrawal function, after the confirmation: content of the declaration with date and time of receipt
   (§ 356a (4) BGB; the acknowledgement on a durable medium is the email). *}
{extends file='frontend/index/index.tpl'}
{namespace name="frontend/withdrawal/index"}

{block name='frontend_index_header_title'}{s name="WithdrawalFinishTitle"}Widerruf eingegangen{/s} | {$smarty.block.parent}{/block}
{block name='frontend_index_header_meta_robots'}noindex,follow{/block}

{block name='frontend_index_content_left'}{/block}

{block name='frontend_index_content'}
    <div class="content withdrawal--content">
        {block name='frontend_withdrawal_finish_headline'}
            <h1 class="withdrawal--title">{s name="WithdrawalFinishTitle"}Widerruf eingegangen{/s}</h1>
        {/block}

        {block name='frontend_withdrawal_finish_message'}
            <div role="status">
                {if $withdrawalReceiptSent}
                    {s name="WithdrawalFinishMail" assign="withdrawalFinishText"}Wir haben Ihre Widerrufserklärung erhalten. Eine Eingangsbestätigung haben wir Ihnen per E-Mail gesendet.{/s}
                    {include file="frontend/_includes/messages.tpl" type="success" content=$withdrawalFinishText}
                {else}
                    {s name="WithdrawalFinishNoMail" assign="withdrawalFinishText"}Wir haben Ihre Widerrufserklärung erhalten. Die Eingangsbestätigung per E-Mail konnte gerade nicht versendet werden; wir senden sie Ihnen nach. Bitte speichern oder drucken Sie diese Seite.{/s}
                    {include file="frontend/_includes/messages.tpl" type="warning" content=$withdrawalFinishText}
                {/if}
            </div>
        {/block}

        {block name='frontend_withdrawal_finish_summary'}
            <div class="withdrawal--summary panel has--border is--rounded">
                <div class="panel--body is--wide">
                    <dl class="withdrawal--facts">
                        <dt>{s name="WithdrawalLabelReceived"}Eingegangen am{/s}</dt>
                        <dd>{$withdrawal.receivedDate|escape}, {$withdrawal.receivedTime|escape} {s name="WithdrawalClock"}Uhr{/s}</dd>
                        <dt>{s name="WithdrawalLabelName"}Ihr Name{/s}</dt>
                        <dd>{$withdrawal.name|escape}</dd>
                        <dt>{s name="WithdrawalLabelOrder"}Bestellnummer{/s}</dt>
                        <dd>{$withdrawal.orderNumber|escape}</dd>
                        <dt>{s name="WithdrawalLabelExtent"}Umfang{/s}</dt>
                        <dd>
                            {if $withdrawal.positions}
                                <ul>
                                    {foreach $withdrawal.positions as $withdrawalPosition}
                                        <li>{$withdrawalPosition.quantity|escape} x {$withdrawalPosition.name|escape} ({$withdrawalPosition.number|escape})</li>
                                    {/foreach}
                                </ul>
                            {/if}
                            {if $withdrawal.scope}
                                <span class="withdrawal--scope">{$withdrawal.scope|escape|nl2br}</span>
                            {elseif !$withdrawal.positions}
                                {s name="WithdrawalWholeOrder"}gesamte Bestellung{/s}
                            {/if}
                        </dd>
                        <dt>{s name="WithdrawalLabelEmail"}E-Mail-Adresse für die Eingangsbestätigung{/s}</dt>
                        <dd>{$withdrawal.email|escape}</dd>
                    </dl>
                    <p class="withdrawal--note">{s name="WithdrawalFinishNote"}Wir bestätigen damit nur den Eingang Ihrer Erklärung. Wir prüfen den Widerruf und melden uns bei Ihnen.{/s}</p>
                </div>
            </div>
        {/block}
    </div>
{/block}
