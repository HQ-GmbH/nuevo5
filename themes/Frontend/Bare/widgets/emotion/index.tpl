{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-23; see CHANGELOG.md and the Git history for details. *}
{if $sEmotions|@count > 0}
    {foreach $sEmotions as $emotion}

        {block name="widgets/emotion/index/container"}

            {* Config block for overriding configuration variables of the shopping world *}
            {block name="widgets/emotion/index/config"}
                {$cellHeight = $emotion.cellHeight}
                {$cellWidth = 100 / $emotion.cols}
                {$cellSpacing = $emotion.cellSpacing}
                {$baseWidth = 1160}

                {$emotionMode = $emotion.mode}
                {$emotionGridMode = $emotion.mode}
                {$emotionFullscreen = $emotion.fullscreen}
                {$emotionCols = $emotion.cols}

                {$breakpoints = [ 's' => '30em', 'm' => '48em', 'l' => '64em', 'xl' => '78.75em' ]}

                {if $Controller == 'listing' && $theme.displaySidebar}
                    {$baseWidth = 900}
                {/if}

                {$emotionRows = []}
                {$emotionRows['base'] = 0}
                {$hasMainImage = false}
            {/block}

            {block name="widgets/emotion/index/emotion"}
                <section class="{block name="widgets/emotion/index/classes"}emotion--container emotion--column-{$emotionCols} emotion--mode-{$emotionMode} emotion--{$emotion@index}{/block}"
                         data-emotion="true"
                         data-gridMode="{$emotionGridMode}"
                         data-fullscreen="{if $emotionFullscreen}true{else}false{/if}"
                         data-columns="{$emotionCols}"
                         data-cellSpacing="{$cellSpacing}"
                         data-cellHeight="{$cellHeight}"
                         data-baseWidth="{$baseWidth}"
                         {block name="widgets/emotion/index/attributes"}{/block}>

                    {if $emotion.elements.0}
                        {foreach $emotion.elements as $element}
                            {block name="widgets/emotion/index/element"}

                                {* Config block for overriding configuration variables of the emotion element *}
                                {block name="widgets/emotion/index/element/config"}
                                    {$template = $element.component.template}
                                    {$Data = $element.data}

                                    {$itemCls = "emotion--element"}

                                    {$itemCols = ($element.endCol - $element.startCol) + 1}
                                    {$itemRows = ($element.endRow - $element.startRow) + 1}
                                    {$itemHeight = $itemRows * ($cellHeight + $cellSpacing)}
                                    {$itemTop = ($element.startRow - 1) * ($cellHeight + $cellSpacing)}
                                    {$itemLeft = $cellWidth * ($element.startCol - 1)}
                                    {$itemStyle = "padding-left: {$cellSpacing / 16}rem; padding-bottom: {$cellSpacing / 16}rem;"}

                                    {* Pictures of elements that start far below the first view on every device load when they come near.
                                       The mode "resize" scales the whole grid down, on a phone to less than a third. *}
                                    {$imageLoading = ''}
                                    {$lazyOffset = 900}
                                    {if $emotionGridMode === 'resize'}
                                        {$lazyOffset = 3300}
                                    {/if}
                                    {if $itemTop >= $lazyOffset}
                                        {$imageLoading = 'lazy'}
                                    {/if}

                                    {$itemCls = "{$itemCls} col-{$itemCols}"}
                                    {$itemCls = "{$itemCls} row-{$itemRows}"}
                                    {$itemCls = "{$itemCls} start-col-{$element.startCol}"}
                                    {$itemCls = "{$itemCls} start-row-{$element.startRow}"}

                                    {foreach $element.viewports as $viewport}
                                        {$viewportCols = ($viewport.endCol - $viewport.startCol) + 1}
                                        {$viewportRows = ($viewport.endRow - $viewport.startRow) + 1}

                                        {$viewportColCls = "col-{$viewport.alias}-{$viewportCols}"}
                                        {$viewportColCls = "{$viewportColCls} start-col-{$viewport.alias}-{$viewport.startCol}"}

                                        {$viewportRowCls = "row-{$viewport.alias}-{$viewportRows}"}
                                        {$viewportRowCls = "{$viewportRowCls} start-row-{$viewport.alias}-{$viewport.startRow}"}

                                        {$itemCls = "{$itemCls} {$viewportColCls}"}
                                        {$itemCls = "{$itemCls} {$viewportRowCls}"}

                                        {if $viewport.visible && ($viewport.startRow - 1) * ($cellHeight + $cellSpacing) < $lazyOffset}
                                            {$imageLoading = ''}
                                        {/if}

                                        {if !$viewport.visible}
                                            {$itemCls = "{$itemCls} is--hidden-{$viewport.alias}"}
                                        {/if}

                                        {if !$emotionRows[$viewport.alias]}
                                            {$emotionRows[$viewport.alias] = 0}
                                        {/if}

                                        {if $emotionRows[$viewport.alias] < $viewport.endRow}
                                            {$emotionRows[$viewport.alias] = $viewport.endRow}
                                        {/if}
                                    {/foreach}

                                    {* The first banner at the top is usually the largest picture in view *}
                                    {$imagePriority = ''}
                                    {if !$hasMainImage && $element.startRow == 1 && ($template == 'component_banner' || $template == 'component_banner_slider')}
                                        {$imagePriority = 'high'}
                                        {$hasMainImage = true}
                                    {/if}

                                    {if $element.cssClass}
                                        {$itemCls = "{$itemCls} {$element.cssClass}"}
                                    {/if}

                                    {if $emotionRows['base'] < $element.endRow}
                                        {$emotionRows['base'] = $element.endRow}
                                    {/if}
                                {/block}

                                {strip}
                                <div class="{$itemCls}" style="{$itemStyle}">

                                    {block name="widgets/emotion/index/inner-element"}

                                        {$file = ''}

                                        {if $template == 'component_article'}
                                            {$file = 'widgets/emotion/components/component_article.tpl'}

                                        {elseif $template == 'component_article_slider'}
                                            {$file = 'widgets/emotion/components/component_article_slider.tpl'}

                                        {elseif $template == 'component_banner'}
                                            {$file = 'widgets/emotion/components/component_banner.tpl'}

                                        {elseif $template == 'component_banner_slider'}
                                            {$file = 'widgets/emotion/components/component_banner_slider.tpl'}

                                        {elseif $template == 'component_blog'}
                                            {$file = 'widgets/emotion/components/component_blog.tpl'}

                                        {elseif $template == 'component_category_teaser'}
                                            {$file = 'widgets/emotion/components/component_category_teaser.tpl'}

                                        {elseif $template == 'component_html'}
                                            {$file = 'widgets/emotion/components/component_html.tpl'}

                                        {elseif $template == 'component_iframe'}
                                            {$file = 'widgets/emotion/components/component_iframe.tpl'}

                                        {elseif $template == 'component_manufacturer_slider'}
                                            {$file = 'widgets/emotion/components/component_manufacturer_slider.tpl'}

                                        {elseif $template == 'component_youtube'}
                                            {$file = 'widgets/emotion/components/component_youtube.tpl'}

                                        {elseif "widgets/emotion/components/{$template}.tpl"|template_exists}
                                            {$file = "widgets/emotion/components/{$template}.tpl"}

                                        {/if}

                                        {if $file != ''}
                                            {include file=$file}
                                        {/if}

                                    {/block}
                                </div>
                                {/strip}
                            {/block}
                        {/foreach}

                        {block name="widgets/emotion/index/sizer"}
                            {foreach $emotionRows as $alias => $rows}
                                {if $alias === 'base'}
                                    {continue}
                                {/if}

                                {$containerHeight = $rows * ($cellHeight + $cellSpacing)}
                                <div class="emotion--sizer-{$alias} col--1" data-rows="{$rows}" style="height: {$containerHeight}px;"></div>
                            {/foreach}

                            {$containerHeight = $emotionRows['base'] * ($cellHeight + $cellSpacing)}
                            <div class="emotion--sizer col-1" data-rows="{$emotionRows['base']}" style="height: {$containerHeight}px;"></div>
                        {/block}
                    {/if}
                </section>
            {/block}{block name="widgets/emotion/index/autofill_more"}{if isset($emotion.attributes.autofill.nextPage)}

                {* Button for further articles of a shopping world with automatically filled areas (jquery.emotion-autofill.js) *}
                <div class="emotion--autofill-more"
                     data-emotion-autofill="true"
                     data-url="{if $emotion.isPreview}{url module=widgets controller=emotion action=autofill emotionId=$emotion.id page=$emotion.attributes.autofill.nextPage controllerName=$Controller secret=$emotion.previewSecret}{else}{url module=widgets controller=emotion action=autofill emotionId=$emotion.id page=$emotion.attributes.autofill.nextPage controllerName=$Controller}{/if}"
                     data-devices="{if $emotion.isPreview}0,1,2,3,4{else}{','|implode:$emotion.devices}{/if}"
                     data-textLoading="{"{s namespace="widgets/emotion/index" name="AutofillLoading"}{/s}"|escape}"
                     data-textLoaded="{"{s namespace="widgets/emotion/index" name="AutofillLoaded"}{/s}"|escape}"
                     data-textLoadedOne="{"{s namespace="widgets/emotion/index" name="AutofillLoadedOne"}{/s}"|escape}"
                     data-textEnd="{"{s namespace="widgets/emotion/index" name="AutofillEnd"}{/s}"|escape}"
                     data-textError="{"{s namespace="widgets/emotion/index" name="AutofillError"}{/s}"|escape}">
                    <button type="button" class="btn is--primary emotion--autofill-button">{s namespace="widgets/emotion/index" name="AutofillMore"}{/s}</button>
                    <p class="emotion--autofill-status" role="status"></p>
                </div>
            {/if}{/block}
        {/block}
    {/foreach}
{/if}
