{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
<ul class="breadcrumb--list" itemscope itemtype="https://schema.org/BreadcrumbList">

    {* Prefix for the breadcrumb e.g. the configured shop name *}
    {block name="frontend_index_breadcrumb_prefix"}{/block}

    {block name="frontend_index_breadcrumb_content"}
        {foreach $sBreadcrumb as $breadcrumb}
            {block name="frontend_index_breadcrumb_entry"}
                <li class="breadcrumb--entry{if $breadcrumb@last} is--active{/if}" itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                    {if $breadcrumb.name}
                        {block name="frontend_index_breadcrumb_entry_inner"}
                            {if $breadcrumb.link}
                                <a class="breadcrumb--link"{if $breadcrumb@last} aria-current="page"{/if} href="{$breadcrumb.link}" title="{$breadcrumb.name|escape:'html':'UTF-8':false}" itemprop="item">
                                    <link itemprop="url" href="{$breadcrumb.link}" />
                                    <span class="breadcrumb--title" itemprop="name">{$breadcrumb.name|escape:'html':'UTF-8':false}</span>
                                </a>
                            {else}
                                <span class="breadcrumb--link" itemprop="item">
                                    <span class="breadcrumb--title" itemprop="name">{$breadcrumb.name|escape:'html':'UTF-8':false}</span>
                                </span>
                            {/if}
                            <meta itemprop="position" content="{$breadcrumb@iteration}" />
                        {/block}
                    {/if}
                </li>
                {if !$breadcrumb@last}
                    <li class="breadcrumb--separator" aria-hidden="true">
                        <i class="icon--arrow-right"></i>
                    </li>
                {/if}
            {/block}
        {/foreach}
    {/block}

    {block name="frontend_index_breadcrumb_suffix"}{/block}
</ul>
