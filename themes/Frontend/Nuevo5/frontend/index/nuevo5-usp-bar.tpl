{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{* Conversion header: up to three benefits as a list, without automatic rotation.
   Text: text block UspText1-3 (e.g. for language shops), otherwise the theme configuration n5Usp1Text-n5Usp3Text. *}
{block name="frontend_index_nuevo5_usp_bar"}
    {if !empty($theme.n5UspActive)}
        {$n5UspText1 = "{s name='UspText1' namespace='themes/nuevo5/frontend/index/nuevo5_usp'}{/s}"}
        {$n5UspText2 = "{s name='UspText2' namespace='themes/nuevo5/frontend/index/nuevo5_usp'}{/s}"}
        {$n5UspText3 = "{s name='UspText3' namespace='themes/nuevo5/frontend/index/nuevo5_usp'}{/s}"}
        {if !$n5UspText1 && !empty($theme.n5Usp1Text)}{$n5UspText1 = $theme.n5Usp1Text}{/if}
        {if !$n5UspText2 && !empty($theme.n5Usp2Text)}{$n5UspText2 = $theme.n5Usp2Text}{/if}
        {if !$n5UspText3 && !empty($theme.n5Usp3Text)}{$n5UspText3 = $theme.n5Usp3Text}{/if}
        {$n5UspItems = [
            ['text' => $n5UspText1, 'link' => $theme.n5Usp1Link|default:'', 'icon' => $theme.n5Usp1Icon|default:'icon--check'],
            ['text' => $n5UspText2, 'link' => $theme.n5Usp2Link|default:'', 'icon' => $theme.n5Usp2Icon|default:'icon--check'],
            ['text' => $n5UspText3, 'link' => $theme.n5Usp3Link|default:'', 'icon' => $theme.n5Usp3Icon|default:'icon--check']
        ]}

        {if $n5UspText1 || $n5UspText2 || $n5UspText3}
            <div class="n5-usp-bar">
                <div class="container">
                    {block name="frontend_index_nuevo5_usp_bar_list"}
                        <ul class="n5-usp-bar--list" aria-label="{s name='UspListLabel' namespace='themes/nuevo5/frontend/index/nuevo5_usp'}{/s}">
                            {foreach $n5UspItems as $n5UspItem}
                                {if $n5UspItem.text}
                                    {* Links only with http(s) or a path; other schemes (e.g. javascript:) are dropped *}
                                    {$n5UspLink = $n5UspItem.link|regex_replace:'#^(?!https?://|/(?!/)).*$#is':''}
                                    {$n5UspIcon = $n5UspItem.icon|regex_replace:'#[^a-z0-9-]#':''}
                                    <li class="n5-usp-bar--entry">
                                        {block name="frontend_index_nuevo5_usp_bar_entry"}
                                            {if $n5UspLink}
                                                <a class="n5-usp-bar--link" href="{$n5UspLink|escape:'html'}">
                                                    <i class="{$n5UspIcon}" aria-hidden="true"></i>
                                                    <span class="n5-usp-bar--text">{$n5UspItem.text|escape:'html'}</span>
                                                </a>
                                            {else}
                                                <span class="n5-usp-bar--item">
                                                    <i class="{$n5UspIcon}" aria-hidden="true"></i>
                                                    <span class="n5-usp-bar--text">{$n5UspItem.text|escape:'html'}</span>
                                                </span>
                                            {/if}
                                        {/block}
                                    </li>
                                {/if}
                            {/foreach}
                        </ul>
                    {/block}
                </div>
            </div>
        {/if}
    {/if}
{/block}
