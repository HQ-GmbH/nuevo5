{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{* Every category is an entry of the surrounding list, its children are a list inside this entry (WCAG 1.3.1) *}
{foreach from=$sCategoryTree item=categoryTree}
    {if $categoryTree.hideOnSitemap}
        {continue}
    {/if}
    <li{if $depth == 1 || $categoryTree.sub} class="sitemap--navigation-entry"{/if}>
        <a href="{$categoryTree.link}" title="{$categoryTree.name|escape}"
           class="sitemap--navigation-link{if $categoryTree.sub} is--active{/if}"{if $categoryTree.external && $categoryTree.externalTarget} target="{$categoryTree.externalTarget}"{/if}>{$categoryTree.name}</a>
        {if $categoryTree.sub}
            <ul class="sitemap--navigation-entry-inner list--unstyled">
                {include file="frontend/sitemap/recurse.tpl" sCategoryTree=$categoryTree.sub depth=$depth+1}
            </ul>
        {/if}
    </li>
{/foreach}
