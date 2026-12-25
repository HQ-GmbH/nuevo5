{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{namespace name="frontend/detail/comment"}

{* Review title *}
{block name='frontend_detail_comment_post_title'}
    <div id="product--publish-comment" class="content--title" role="heading" aria-level="2">
        {s name="DetailCommentHeaderWriteReview"}{/s}
    </div>
{/block}

{* Display notice if the shop owner needs to unlock a comment before it will be listed *}
{block name='frontend_detail_comment_post_notice'}
    {if {config name="VoteUnlock"}}
        {s name="DetailCommentTextReview" assign="snippetDetailCommentTextReview"}{/s}
        {include file="frontend/_includes/messages.tpl" type="warning" content=$snippetDetailCommentTextReview}
    {/if}
{/block}

{* nuevo5 (R8b): who may write reviews; shown to everybody, because the product page is cached for guests and
   customers alike. The check itself happens in the rating action. *}
{block name='frontend_detail_comment_post_restriction'}
    {$voteRestriction = {config name="nuevo5VoteRestriction"}}
    {if $voteRestriction == 'customers' || $voteRestriction == 'buyers'}
        {if $voteRestriction == 'buyers'}
            {s name="RestrictionBuyers" namespace="frontend/detail/verified_review" assign="snippetRestriction"}{/s}
        {else}
            {s name="RestrictionCustomers" namespace="frontend/detail/verified_review" assign="snippetRestriction"}{/s}
        {/if}
        {s name="LoginLink" namespace="frontend/detail/verified_review" assign="snippetLoginLink"}{/s}
        {capture assign="restrictionContent"}{$snippetRestriction|escape} <a href="{url controller=detail action=reviewLogin sArticle=$sArticle.articleID}">{$snippetLoginLink|escape}</a>{/capture}
        {include file="frontend/_includes/messages.tpl" type="info" content=$restrictionContent}
    {/if}
{/block}

{* Publish review form *}
{block name='frontend_detail_comment_post_form'}
    <form method="post" action="{url action='rating' sArticle=$sArticle.articleID sCategory=$sArticle.categoryID}#detail--product-reviews" class="content--form review--form">

        {* Review author name *}
        {block name='frontend_detail_comment_input_name'}
            <label for="comment_sVoteName" class="field--label">{s name="DetailCommentLabelName"}{/s}</label>
            <input id="comment_sVoteName"{if $sErrorFlag.sVoteName} aria-invalid="true" aria-describedby="comment_sVoteName--error"{/if} name="sVoteName" type="text" value="{$sFormData.sVoteName|escape}" class="review--field{if $sErrorFlag.sVoteName} has--error{/if}" />
            {if $sErrorFlag.sVoteName}{include file="frontend/_includes/form_field_error.tpl" fieldId="comment_sVoteName" message=$sErrorFlag.sVoteName}{/if}
        {/block}

        {* Reviewer email address *}
        {block name='frontend_detail_comment_input_mail'}
            {if {config name="OptinVote"} == true}
                <label for="comment_sVoteMail" class="field--label">{s name="DetailCommentLabelMail"}{/s}*</label>
                <input id="comment_sVoteMail"{if $sErrorFlag.sVoteMail} aria-invalid="true" aria-describedby="comment_sVoteMail--error"{/if} name="sVoteMail" type="email" value="{$sFormData.sVoteMail|escape}" class="review--field{if $sErrorFlag.sVoteMail} has--error{/if}" required="required" aria-required="true" />
                {if $sErrorFlag.sVoteMail}{include file="frontend/_includes/form_field_error.tpl" fieldId="comment_sVoteMail" message=$sErrorFlag.sVoteMail}{/if}
            {/if}
        {/block}

        {* Review summary *}
        {block name='frontend_detail_comment_input_summary'}
            <label for="sVoteSummary" class="field--label">{s name="DetailCommentLabelSummary"}{/s}*</label>
            <input{if $sErrorFlag.sVoteSummary} aria-invalid="true" aria-describedby="sVoteSummary--error"{/if} name="sVoteSummary" type="text" value="{$sFormData.sVoteSummary|escape}" id="sVoteSummary" class="review--field{if $sErrorFlag.sVoteSummary} has--error{/if}" required="required" aria-required="true" />
            {if $sErrorFlag.sVoteSummary}{include file="frontend/_includes/form_field_error.tpl" fieldId="sVoteSummary" message=$sErrorFlag.sVoteSummary}{/if}
        {/block}

        {* Review Rating *}
        {block name='frontend_detail_comment_input_rating'}
            <label for="comment_sVoteStars" class="field--label">{s name="A11yRatingLabel" namespace="frontend/index/accessibility"}{/s}</label>
            <div class="field--select review--field select-field">
                <select id="comment_sVoteStars" name="sVoteStars">
                    <option value="10">{s name="Rate10"}{/s}</option>
                    <option value="9">{s name="Rate9"}{/s}</option>
                    <option value="8">{s name="Rate8"}{/s}</option>
                    <option value="7">{s name="Rate7"}{/s}</option>
                    <option value="6">{s name="Rate6"}{/s}</option>
                    <option value="5">{s name="Rate5"}{/s}</option>
                    <option value="4">{s name="Rate4"}{/s}</option>
                    <option value="3">{s name="Rate3"}{/s}</option>
                    <option value="2">{s name="Rate2"}{/s}</option>
                    <option value="1">{s name="Rate1"}{/s}</option>
                </select>
            </div>
        {/block}

        {* Review text *}
        {block name='frontend_detail_comment_input_text'}
            <label for="comment_sVoteComment" class="field--label">{s name="DetailCommentPlaceholderText"}{/s}</label>
            <textarea id="comment_sVoteComment"{if $sErrorFlag.sVoteComment} aria-invalid="true" aria-describedby="comment_sVoteComment--error"{/if} name="sVoteComment" cols="3" rows="2" class="review--field{if $sErrorFlag.sVoteComment} has--error{/if}">{$sFormData.sVoteComment|escape}</textarea>
            {if $sErrorFlag.sVoteComment}{include file="frontend/_includes/form_field_error.tpl" fieldId="comment_sVoteComment" message=$sErrorFlag.sVoteComment}{/if}
        {/block}

        {* Captcha *}
        {block name='frontend_detail_comment_input_captcha'}
            {if {config name="captchaMethod"} === 'legacy'}
                <div class="review--captcha">

                    {* Deferred loading of the captcha image *}
                    {block name='frontend_detail_comment_input_captcha_placeholder'}
                        <div class="captcha--placeholder" {if $sErrorFlag.sCaptcha} data-hasError="true"{/if} data-src="{url module=widgets controller=Captcha action=refreshCaptcha}"></div>
                    {/block}

                    {block name='frontend_detail_comment_input_captcha_label'}
                        <strong class="captcha--notice">{s name="DetailCommentLabelCaptcha"}{/s}</strong>
                    {/block}

                    {block name='frontend_detail_comment_input_captcha_code'}
                        <div class="captcha--code">
                            <input type="text" name="sCaptcha" aria-label="{s name="DetailCommentLabelCaptcha"}{/s}" class="review--field{if $sErrorFlag.sCaptcha} has--error{/if}" required="required" aria-required="true" />
                        </div>
                    {/block}
                </div>
            {else}
                {$captchaName = {config name="captchaMethod"}}
                {$captchaHasError = isset($sErrorFlag) && $sErrorFlag|count > 0}
                {include file="widgets/captcha/custom_captcha.tpl" captchaName=$captchaName captchaHasError=$captchaHasError}
            {/if}
        {/block}

        {* Notice that all fields which contains a star symbole needs to be filled out *}
        {block name='frontend_detail_comment_input_notice'}
            <p class="review--notice">
                {s name="DetailCommentInfoFields"}{/s}
            </p>
        {/block}

        {* Data protection information *}
        {block name='frontend_detail_comment_input_privacy'}
            {if {config name="ACTDPRTEXT"} || {config name="ACTDPRCHECK"}}
                {include file="frontend/_includes/privacy.tpl"}
            {/if}
        {/block}

        {* Review actions *}
        {block name='frontend_detail_comment_input_actions'}
            <div class="review--actions">

                {* Publish review button *}
                {block name='frontend_detail_comment_input_actions_submit'}
                    <button type="submit" class="btn is--primary" name="Submit">
                        {s name="DetailCommentActionSave"}{/s}
                    </button>
                {/block}
            </div>
        {/block}
    </form>
{/block}
