{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="frontend_listing_list_inline_ajax"}
    {* Actual listing *}
    {foreach $sArticles as $sArticle}
        {include file="frontend/listing/box_article.tpl" imageLoading="lazy"}
    {/foreach}
{/block}