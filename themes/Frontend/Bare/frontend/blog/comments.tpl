{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
<div id="blog--comments-start" class="blog--comments-wrapper block">
    <div class="blog--comments panel has--border is--rounded">

    {* Detail Comment Form *}
    {block name='frontend_blog_comments_form_action'}
        {if $userLoggedIn && !$sErrorFlag}
            {* The form reads the data of the customer from the session *}
            {action module=widgets controller=blog action=form customerData=1 sArticleId=$sArticle.id}
        {else}
            {action module=widgets controller=blog action=form formData=$sFormData errorFlags=$sErrorFlag sArticleId=$sArticle.id}
        {/if}
    {/block}

    {* List comments *}
    {block name='frontend_blog_comments_entry'}
        {include file='frontend/blog/comment/entry.tpl'}
    {/block}
    </div>
</div>
