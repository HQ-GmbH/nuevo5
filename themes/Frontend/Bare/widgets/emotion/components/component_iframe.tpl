{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{block name="widget_emotion_component_iframe"}
    <div class="emotion--iframe">
        {if $Data && $Data.iframe_url}
            <iframe class="external--content content--iframe"
                    width="100%"
                    height="100%"
                    src="{$Data.iframe_url|escape}"
                    title="{s name="A11yIframeTitle" namespace="frontend/index/accessibility"}{/s}"
                    frameborder="0">
            </iframe>
        {/if}
    </div>
{/block}
