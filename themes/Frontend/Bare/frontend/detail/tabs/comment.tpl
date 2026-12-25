{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{namespace name="frontend/detail/comment"}

{* Offcanvas buttons *}
{block name='frontend_detail_rating_buttons_offcanvas'}
    <div class="buttons--off-canvas">
        {block name='frontend_detail_rating_buttons_offcanvas_inner'}
            {s name="OffcanvasCloseMenu" namespace="frontend/detail/description" assign="snippetOffcanvasCloseMenu"}{/s}
            <a href="#" title="{$snippetOffcanvasCloseMenu|escape}" class="close--off-canvas">
                <i class="icon--arrow-left"></i>
                {s name="OffcanvasCloseMenu" namespace="frontend/detail/description"}{/s}
            </a>
        {/block}
    </div>
{/block}

<div class="content--product-reviews" id="detail--product-reviews">

    {* Response save comment *}
    {if $sAction == "ratingAction"}
        {block name='frontend_detail_comment_error_messages'}
            {if $sErrorFlag}
                {* nuevo5 (R8b): who may write reviews *}
                {if $sErrorFlag['nuevo5ReviewLogin'] || $sErrorFlag['nuevo5ReviewPurchase']}
                    {$file = 'frontend/_includes/messages.tpl'}
                    {$type = 'error'}
                    {if $sErrorFlag['nuevo5ReviewLogin']}
                        {s name="ErrorLogin" namespace="frontend/detail/verified_review" assign="reviewError"}{/s}
                    {else}
                        {s name="ErrorPurchase" namespace="frontend/detail/verified_review" assign="reviewError"}{/s}
                    {/if}
                    {s name="LoginLink" namespace="frontend/detail/verified_review" assign="reviewLoginLink"}{/s}
                    {capture assign="content"}{$reviewError|escape}{if $sErrorFlag['nuevo5ReviewLogin']} <a href="{url controller=detail action=reviewLogin sArticle=$sArticle.articleID}">{$reviewLoginLink|escape}</a>{/if}{/capture}
                {elseif $sErrorFlag['sCaptcha']}
                    {$file = 'frontend/_includes/messages.tpl'}
                    {$type = 'error'}
                    {s name="DetailCommentInfoFillOutCaptcha" assign="content"}{/s}
                {else}
                    {$file = 'frontend/_includes/messages.tpl'}
                    {$type = 'error'}
                    {s name="DetailCommentInfoFillOutFields" assign="content"}{/s}
                {/if}
            {else}
                {if {config name="OptinVote"} && !{$smarty.get.sConfirmation} && !{$userLoggedIn}}
                    {$file = 'frontend/_includes/messages.tpl'}
                    {$type = 'success'}
                    {s name="DetailCommentInfoSuccessOptin" assign="content"}{/s}
                {else}
                    {$file = 'frontend/_includes/messages.tpl'}
                    {$type = 'success'}
                    {s name="DetailCommentInfoSuccess" assign="content"}{/s}
                {/if}
            {/if}

            {include file=$file type=$type content=$content}
        {/block}
    {/if}

    {* Review title *}
    {block name="frontend_detail_tabs_rating_title"}
        <div class="content--title" role="heading" aria-level="2">
            {s name="DetailCommentHeader"}{/s} "{$sArticle.articleName|escape}"
        </div>
    {/block}

    {* Display review *}
    {* Notice on the authenticity of reviews (section 5b (3) UWG) *}
    {block name="frontend_detail_comment_authenticity"}
        {include file="frontend/detail/comment/authenticity.tpl"}
    {/block}

    {if $sArticle.sVoteComments}
        {foreach $sArticle.sVoteComments as $vote}

            {* Review entry *}
            {block name="frontend_detail_comment_block"}
                {include file="frontend/detail/comment/entry.tpl" isLast=$vote@last}
            {/block}

            {* Review answer *}
            {block name="frontend_detail_answer_block"}
                {if $vote.answer}
                    {include file="frontend/detail/comment/answer.tpl" isLast=$vote@last}
                {/if}
            {/block}
        {/foreach}
    {/if}

    {* Publish product review *}
    {block name='frontend_detail_comment_post'}
        <div class="review--form-container">
            {include file="frontend/detail/comment/form.tpl"}
        </div>
    {/block}
</div>
