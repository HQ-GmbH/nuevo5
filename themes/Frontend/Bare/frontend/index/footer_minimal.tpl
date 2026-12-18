{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{block name="frontend_index_minimal_footer"}
    <div class="container footer-minimal">

        {* Service menu *}
        {block name="frontend_index_minimal_footer_menu"}
            <div class="footer--service-menu">
                {include file="widgets/index/menu.tpl" sGroup=left}
            </div>
        {/block}

        {* Vat info *}
        {if !$hideCopyrightNotice}
            {* Withdrawal function (§ 356a BGB); in the full footer it is part of footer.tpl *}
            {block name='frontend_index_minimal_footer_withdrawal'}
                {include file="frontend/withdrawal/button.tpl"}
            {/block}

            {block name='frontend_index_minimal_footer_vat_info'}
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

            {* Copyright *}
            {block name="frontend_index_minimal_footer_copyright"}
                <div class="footer--copyright">
                    {s name="IndexCopyright" namespace="frontend/index/footer"}{/s}
                </div>
            {/block}
        {/if}
    </div>
{/block}
