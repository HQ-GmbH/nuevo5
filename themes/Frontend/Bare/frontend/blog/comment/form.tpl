{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{namespace name="frontend/blog/comments"}

{block name='frontend_blog_comments_form'}
    <div class="blog--comments-form">

        {block name='frontend_blog_comments_form_headline'}
            <div class="comments--actions">
                <a class="btn is--primary is--icon-right btn--create-entry"
                   title="{s name="BlogHeaderWriteComment"}{/s}"
                   rel="nofollow"
                   data-collapse-panel="true"
                   data-collapseTarget=".comment--collapse-target">
                    {s name="BlogHeaderWriteComment"}{/s}
                    <i class="icon--arrow-right"></i>
                </a>
            </div>
        {/block}

        {block name='frontend_blog_comments_form_errors'}
            <div class="blog--comments-form-errors">
            {if $sAction == "rating"}
                {if isset($sErrorFlag)}
                    {$type = "error"}
                    {if $sErrorFlag['sCaptcha']}
                        {s name="BlogInfoFailureCaptcha" assign="snippet"}{/s}
                    {elseif $sErrorFlag['invalidHash']}
                        {s name="BlogInfoFailureDoubleOptIn" assign="snippet"}{/s}
                    {else}
                        {s name="BlogInfoFailureFields" assign="snippet"}{/s}
                    {/if}
                {else}
                    {$type = "success"}
                    {if {config name="OptInVote"} && !{$smarty.get.sConfirmation} && !{$userLoggedIn}}
                        {s name="BlogInfoSuccessOptin" assign="snippet"}{/s}
                    {else}
                        {s name="BlogInfoSuccess" assign="snippet"}{/s}
                    {/if}
                {/if}
                {include file="frontend/_includes/messages.tpl" type=$type content=$snippet}
            {/if}
            </div>
        {/block}

        <form method="post" class="comment--collapse-target{if $sErrorFlag} collapse--soft-show{/if}" action="{url controller=blog action=rating blogArticle=$sArticleId}#blog--comments-start">

            <div class="form--comment-add">

                {* Name *}
                {block name='frontend_blog_comments_input_name'}
                    <div class="blog--comments-name">
                        {s name="BlogLabelName" assign="snippetBlogLabelName"}{/s}
                        {s name="RequiredField" namespace="frontend/register/index" assign="snippetRequiredField"}{/s}
                        <label for="blog-comment--name" class="field--label">{$snippetBlogLabelName}{$snippetRequiredField}</label>
                        <input id="blog-comment--name"{if $sErrorFlag.name} aria-invalid="true" aria-describedby="blog-comment--name--error"{/if} name="name" type="text" autocomplete="name"
                               required="required" aria-required="true"
                               value="{$sFormData.name|escape}"
                               class="input--field{if $sErrorFlag.name} has--error{/if}" />
                        {if $sErrorFlag.name}{include file="frontend/_includes/form_field_error.tpl" fieldId="blog-comment--name" message=$sErrorFlag.name}{/if}
                    </div>
                {/block}

                {* E-Mail *}
                {block name='frontend_blog_comments_input_mail'}
                    <div class="blog--comments-email">
                        {s name="BlogLabelMail" assign="snippetBlogLabelMail"}{/s}
                        {s name="RequiredField" namespace="frontend/register/index" assign="snippetRequiredField"}{/s}
                        <label for="blog-comment--eMail" class="field--label">{$snippetBlogLabelMail}{if {config name="OptInVote"}}{$snippetRequiredField}{/if}</label>
                        <input id="blog-comment--eMail"{if $sErrorFlag.eMail} aria-invalid="true" aria-describedby="blog-comment--eMail--error"{/if} name="eMail" type="email" autocomplete="email"
                            {if {config name="OptInVote"}}required="required" aria-required="true"{/if}
                            value="{$sFormData.eMail|escape}"
                            class="input--field{if $sErrorFlag.eMail} has--error{/if}" />
                        {if $sErrorFlag.eMail}{include file="frontend/_includes/form_field_error.tpl" fieldId="blog-comment--eMail" message=$sErrorFlag.eMail}{/if}
                    </div>
                {/block}

                {* Summary *}
                {block name='frontend_blog_comments_input_summary'}
                    <div class="blog--comments-summary">
                        {s name="BlogLabelSummary" assign="snippetBlogLabelSummary"}{/s}
                        <label for="blog-comment--headline" class="field--label">{$snippetBlogLabelSummary}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <input id="blog-comment--headline"{if $sErrorFlag.headline} aria-invalid="true" aria-describedby="blog-comment--headline--error"{/if} name="headline"
                               type="text"
                               required="required" aria-required="true"
                               value="{$sFormData.headline|escape}"
                               class="input--field{if $sErrorFlag.headline} has--error{/if}" />
                        {if $sErrorFlag.headline}{include file="frontend/_includes/form_field_error.tpl" fieldId="blog-comment--headline" message=$sErrorFlag.headline}{/if}
                    </div>
                {/block}

                {* Voting *}
                {block name='frontend_blog_comments_input_voting'}
                    <div class="blog--comments-voting">
                        <label for="blog-comment--points" class="field--label">{s name="BlogLabelRating"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <div class="select-field">
                            <select id="blog-comment--points"{if $sErrorFlag.points} aria-invalid="true" aria-describedby="blog-comment--points--error"{/if} required="required" aria-required="true" name="points" class="text{if $sErrorFlag.points} has--error{/if}">
                                <option value="">{s name="BlogLabelRating"}{/s}{s name="RequiredField" namespace="frontend/register/index"}{/s}</option>
                                <option value="10"{if $sFormData.points == 10} selected="selected"{/if}>{s name="rate10"}{/s}</option>
                                <option value="9"{if $sFormData.points == 9} selected="selected"{/if}>{s name="rate9"}{/s}</option>
                                <option value="8"{if $sFormData.points == 8} selected="selected"{/if}>{s name="rate8"}{/s}</option>
                                <option value="7"{if $sFormData.points == 7} selected="selected"{/if}>{s name="rate7"}{/s}</option>
                                <option value="6"{if $sFormData.points == 6} selected="selected"{/if}>{s name="rate6"}{/s}</option>
                                <option value="5"{if $sFormData.points == 5} selected="selected"{/if}>{s name="rate5"}{/s}</option>
                                <option value="4"{if $sFormData.points == 4} selected="selected"{/if}>{s name="rate4"}{/s}</option>
                                <option value="3"{if $sFormData.points == 3} selected="selected"{/if}>{s name="rate3"}{/s}</option>
                                <option value="2"{if $sFormData.points == 2} selected="selected"{/if}>{s name="rate2"}{/s}</option>
                                <option value="1"{if $sFormData.points == 1} selected="selected"{/if}>{s name="rate1"}{/s}</option>
                            </select>
                        </div>
                        {if $sErrorFlag.points}{include file="frontend/_includes/form_field_error.tpl" fieldId="blog-comment--points" message=$sErrorFlag.points}{/if}
                    </div>
                {/block}

                {* Opinion *}
                {block name='frontend_blog_comments_input_comment'}
                    <div class="blog--comments-opinion">
                        {s name="BlogLabelComment" assign="snippetBlogLabelComment"}{/s}
                        <label for="blog-comment--comment" class="field--label">{$snippetBlogLabelComment|replace:':':''}{s name="RequiredField" namespace="frontend/register/index"}{/s}</label>
                        <textarea id="blog-comment--comment"{if $sErrorFlag.comment} aria-invalid="true" aria-describedby="blog-comment--comment--error"{/if} name="comment" required="required" aria-required="true" class="input--field{if $sErrorFlag.comment} has--error{/if}" rows="5" cols="5">{$sFormData.comment|escape}</textarea>
                        {if $sErrorFlag.comment}{include file="frontend/_includes/form_field_error.tpl" fieldId="blog-comment--comment" message=$sErrorFlag.comment}{/if}
                    </div>
                {/block}

                {* Captcha *}
                {block name='frontend_blog_comments_input_captcha'}
                    {if {config name="captchaMethod"} === 'legacy'}
                        <div class="blog--comments-captcha">

                            {block name='frontend_blog_comments_input_captcha_placeholder'}
                                <div class="captcha--placeholder" data-autoLoad="true"{if $sErrorFlag.sCaptcha} data-hasError="true"{/if} data-src="{url module=widgets controller=Captcha action=refreshCaptcha}"></div>
                            {/block}

                            {block name='frontend_blog_comments_input_captcha_notice'}
                                <strong class="captcha--notice"><label for="blog-comment--sCaptcha">{s name="BlogLabelCaptcha"}{/s}</label></strong>
                            {/block}

                            {block name='frontend_blog_comments_input'}
                                <div class="captcha--code">
                                    <input id="blog-comment--sCaptcha" type="text" name="sCaptcha" class="input--field{if $sErrorFlag.sCaptcha} has--error{/if}" required="required" aria-required="true" />
                                </div>
                            {/block}
                        </div>
                    {else}
                        {$captchaName = {config name="captchaMethod"}}
                        {$captchaHasError = isset($sErrorFlag) && $sErrorFlag|count > 0}
                        {include file="widgets/captcha/custom_captcha.tpl" captchaName=$captchaName captchaHasError=$captchaHasError}
                    {/if}
                {/block}

                {block name='frontend_blog_comments_input_notice'}
                    <p class="required--notice">{s name="BlogInfoFields"}{/s}</p>
                {/block}

                {* Data protection information *}
                {block name='frontend_blog_comments_input_privacy'}
                    {if {config name="ACTDPRTEXT"} || {config name="ACTDPRCHECK"}}
                        {include file="frontend/_includes/privacy.tpl"}
                    {/if}
                {/block}

                {* Submit button *}
                {block name='frontend_blog_comments_input_submit'}
                    <input class="btn is--primary" type="submit" name="Submit" value="{s name='BlogLinkSaveComment'}{/s}" />
                {/block}

            </div>

        </form>
    </div>
{/block}
