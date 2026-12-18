{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-12; see CHANGELOG.md and the Git history for details. *}
{* Footer menu *}
{block name='frontend_index_footer_menu'}
    <div class="footer--columns block-group">
        {include file='frontend/index/footer-navigation.tpl'}
    </div>
{/block}

{* Copyright in the footer *}
{block name='frontend_index_footer_copyright'}
    <div class="footer--bottom">

        {* Withdrawal function (§ 356a BGB) *}
        {block name='frontend_index_footer_withdrawal'}
            {include file="frontend/withdrawal/button.tpl"}
        {/block}

        {* Vat info *}
        {block name='frontend_index_footer_vatinfo'}
            <div class="footer--vat-info">
                <p class="vat-info--text">
                    {if $sOutputNet}
                        {s name='FooterInfoExcludeVat' namespace="frontend/index/footer"}{/s}
                    {else}
                        {s name='FooterInfoIncludeVat' namespace="frontend/index/footer"}{/s}
                    {/if}
                </p>
            </div>
        {/block}

        {block name='frontend_index_footer_minimal'}
            {include file="frontend/index/footer_minimal.tpl" hideCopyrightNotice=true}
        {/block}

        {* Shopware footer *}
        {block name="frontend_index_shopware_footer"}

            {* Copyright *}
            {block name="frontend_index_shopware_footer_copyright"}
                <div class="footer--copyright">
                    {s name="IndexCopyright"}{/s}
                </div>
            {/block}

            {* Logo: the figurative mark of shopware AG is no longer shown. The block and the container stay for themes and plugins. *}
            {block name="frontend_index_shopware_footer_logo"}
                <div class="footer--logo"></div>
            {/block}
        {/block}
    </div>
{/block}
