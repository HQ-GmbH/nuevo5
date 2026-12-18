{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{* Button of the withdrawal function (§ 356a (1) BGB): labelled "Vertrag widerrufen", on every page (footer),
   set off from the other footer links. Switched off with the setting nuevo5WithdrawalFunction. *}
{namespace name="frontend/withdrawal/index"}
{block name="frontend_withdrawal_button"}
    {if {config name=nuevo5WithdrawalFunction default=true}}
        <div class="footer--withdrawal">
            <a href="{url controller=withdrawal action=index}" class="btn is--primary withdrawal--button">{s name="WithdrawalButton"}Vertrag widerrufen{/s}</a>
        </div>
    {/if}
{/block}
