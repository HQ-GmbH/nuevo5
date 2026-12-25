{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{if $sComparisons}
    {* nuevo5 (R5): button as trigger, reachable and operable with the keyboard (WCAG 2.1.1, 4.1.2) *}
    <button type="button" class="entry--compare-toggle" aria-expanded="false">
        {block name='frontend_top_navigation_menu_entry'}
            <i class="icon--compare" aria-hidden="true"></i>
            {s name="CompareInfoCount"}{/s}
            <span class="compare--quantity">({$sComparisons|count})</span>
        {/block}
    </button>
    {block name='frontend_compare_product_list_dropdown'}
        <ul class="compare--list is--rounded" data-product-compare-menu="true">
            {foreach $sComparisons as $compare}
                {block name='frontend_compare_product_dropdown_entry'}
                    <li class="compare--entry">
                        {block name='frontend_compare_product_dropdown_article_name'}
                            <a href="{url controller=detail sArticle=$compare.articleId}" title="{$compare.articlename|escape}" class="compare--link">{$compare.articlename|escape:'html':'UTF-8':false}</a>
                        {/block}

                        {block name='frontend_compare_product_dropdown_article_link'}
                            <form action="{url controller='compare' action='delete_article' articleID=$compare.articleID}" method="post">
                                <button type="submit" class="btn btn--item-delete" aria-label="{s name="A11yCompareRemoveItem" namespace="frontend/index/accessibility"}{/s} {$compare.articlename|strip_tags|escape}">
                                    <i class="icon--cross compare--icon-remove" aria-hidden="true"></i>
                                </button>
                            </form>
                        {/block}
                    </li>
                {/block}
            {/foreach}
            {block name='frontend_compare_product_dropdown_action_start'}
                <li>
                    <a href="{url controller='compare' action='overlay'}" data-modal-title="{s name="CompareInfoCount"}{/s}" rel="nofollow" class="btn--compare btn--compare-start btn is--primary is--full is--small is--icon-right">
                        {s name="CompareActionStart"}{/s}
                        <i class="icon--arrow-right"></i>
                    </a>
                </li>
            {/block}
            {block name='frontend_compare_product_dropdown_action_delete'}
                <li>
                    <form action="{url controller='compare' action='delete_all'}" method="post">
                        <button type="submit" class="btn--compare-delete btn--compare btn is--secondary is--small is--full">
                            {s name="CompareActionDelete"}{/s}
                        </button>
                    </form>
                </li>
            {/block}
        </ul>
    {/block}
{/if}
