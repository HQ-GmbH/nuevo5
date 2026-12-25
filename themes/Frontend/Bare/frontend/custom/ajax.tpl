{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name='frontend_custom_ajax_buttons_offcanvas'}
    <div class="buttons--off-canvas">
        {block name='frontend_custom_ajax_buttons_offcanvas_inner'}
            {s name="CustomAjaxActionClose" assign="snippetCustomAjaxActionClose"}{/s}
            <a href="#" title="{$snippetCustomAjaxActionClose|escape}" class="close--off-canvas">
                <i class="icon--arrow-left"></i>
                {s name="CustomAjaxActionClose"}{/s}
            </a>
        {/block}
    </div>
{/block}
{block name='frontend_custom_ajax_modal_box'}
    <div class="ajax-modal--custom">
        {block name='frontend_custom_ajax_modal_box_inner'}
            {block name='frontend_custom_ajax_action_buttons'}
                <div class="panel--title is--underline" role="heading" aria-level="2">{$sCustomPage.description}</div>
            {/block}
            {* Article content *}
            {block name='frontend_custom_ajax_article_content'}
                <div class="panel--body is--wide">
                    {$sContent}
                </div>
            {/block}
        {/block}
    </div>
{/block}