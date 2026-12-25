{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{* Maincategories left *}
{function name=categories level=0}
    <ul class="sidebar--navigation categories--navigation navigation--list{if !$level} is--drop-down{/if} is--level{$level}{if $level > 1} navigation--level-high{/if} is--rounded">
        {block name="frontend_index_categories_left_before"}{/block}
        {foreach $categories as $category}
            {block name="frontend_index_categories_left_entry"}
                {if {config name="hide_categories_in_offcanvas"} && $category.hideTop }
                    {* Hide this category from the off-canvas menu *}
                {else}
                    <li class="navigation--entry{if $category.flag} is--active{/if}{if $category.subcategories} has--sub-categories{/if}{if $category.childrenCount} has--sub-children{/if}">
                        <a class="navigation--link{if $category.flag} is--active{/if}{if $category.subcategories} has--sub-categories{/if}{if $category.childrenCount} link--go-forward{/if}"{if $category.flag} aria-current="true"{/if}
                           href="{$category.link}"
                           data-categoryId="{$category.id}"
                           data-fetchUrl="{url module=widgets controller=listing action=getCategory categoryId={$category.id}}"
                           title="{$category.description|escape}"
                           {if $category.external && $category.externalTarget}target="{$category.externalTarget}"{/if}>
                            {$category.description}

                            {if $category.childrenCount}
                                <span class="is--icon-right">
                                    <i class="icon--arrow-right"></i>
                                </span>
                            {/if}
                        </a>
                        {block name="frontend_index_categories_left_entry_subcategories"}
                            {if $category.subcategories}
                                {call name=categories categories=$category.subcategories level=$level+1}
                            {/if}
                        {/block}
                    </li>
                {/if}
            {/block}
        {/foreach}
        {block name="frontend_index_categories_left_after"}{/block}
    </ul>
{/function}

{if $sCategories}
    {call name=categories categories=$sCategories}
{elseif $sMainCategories}
    {call name=categories categories=$sMainCategories}
{/if}
