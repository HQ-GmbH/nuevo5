{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{block name="widget_emotion_component_banner"}
    {$dataFileInfoWidth = $Data.fileInfo.width}
    {if $dataFileInfoWidth === null}
        {$dataFileInfoWidth = 1}
    {/if}
    {$dataFileInfoHeight = $Data.fileInfo.height}
    {if $dataFileInfoHeight === null}
        {$dataFileInfoHeight = 1}
    {/if}

    <div class="emotion--banner"
         data-coverImage="true"
         data-width="{$dataFileInfoWidth}"
         data-height="{$dataFileInfoHeight}"
         {if $Data.bannerMapping}data-bannerMapping="true"{/if}>

        {block name="widget_emotion_component_banner_inner"}
            <div class="banner--content {$Data.bannerPosition}">

                {block name="widget_emotion_component_banner_image"}

                    {if $Data.thumbnails}
                        {$baseSource = $Data.thumbnails[0].source}
                        {$retinaBaseSource = $Data.thumbnails[0].retinaSource}

                        {foreach $element.viewports as $viewport}
                            {$cols = ($viewport.endCol - $viewport.startCol) + 1}
                            {$elementSize = $cols * $cellWidth}
                            {$size = "{$elementSize}vw"}

                            {if $breakpoints[$viewport.alias]}

                                {if $viewport.alias === 'xl' && !$emotionFullscreen}
                                    {$size = "calc({$elementSize / 100} * {$baseWidth}px)"}
                                {/if}

                                {$size = "(min-width: {$breakpoints[$viewport.alias]}) {$size}"}
                            {/if}

                            {$itemSize = "{$size}{if $itemSize}, {$itemSize}{/if}"}
                        {/foreach}

                        {foreach $Data.thumbnails as $image}
                            {$srcSet = "{if $srcSet}{$srcSet}, {/if}{$image.source} {$image.maxWidth}w"}

                            {if $image.retinaSource}
                                {$retinaSrcSet = "{if $retinaSrcSet}{$retinaSrcSet}, {/if}{$image.retinaSource} {$image.maxWidth}w"}
                            {/if}
                        {/foreach}
                    {elseif $Data.source}
                        {$baseSource = $Data.source}
                    {elseif $Data.file}
                        {$baseSource = $Data.file}
                    {/if}

                    {if $Data.title}
                        {$altText = $Data.title}
                    {else}
                        {* nuevo5 (R5, WCAG 1.1.1): no path of the file as text; the backend asks for a title *}
                        {$altText = ''}
                    {/if}

                    <picture class="banner--image">
                        <source sizes="{$itemSize}" srcset="{$retinaSrcSet}" media="(min-resolution: 192dpi), (-webkit-min-device-pixel-ratio: 2)">
                        <source sizes="{$itemSize}" srcset="{$srcSet}">

                        {* Fallback *}
                        <img src="{$baseSource}" {if $retinaBaseSource}srcset="{$retinaBaseSource} 2x"{/if} class="banner--image-src"{if $dataFileInfoWidth > 1 && $dataFileInfoHeight > 1} width="{$dataFileInfoWidth}" height="{$dataFileInfoHeight}"{/if} alt="{$altText|escape}"{if !empty($imageLoading)} loading="{$imageLoading}"{/if}{if !empty($imagePriority)} fetchpriority="{$imagePriority}"{/if} />
                    </picture>
                {/block}

                {* Banner mapping, based on the same technic as an image map *}
                {block name="widget_emotion_component_banner_mapping"}
                    {* Name of a link without any title, for screen readers *}
                    {s name="BannerLinkName" namespace="widgets/emotion/components/component_banner" assign="bannerLinkName"}{/s}
                    {if $Data.bannerMapping}
                        <div class="banner--mapping {$Data.bannerPosition}">
                            {foreach $Data.bannerMapping as $mapping}
                                {* nuevo5: href="" would load the page again; an area without a link is no link *}
                                {if $mapping.link|default:'' === ''}{continue}{/if}
                                <a href="{$mapping.link|escape:'html':null:false}"
                                   class="banner--mapping-link"
                                   aria-label="{$mapping.title|default:$Data.title|default:$mapping.productName|default:$bannerLinkName|escape}"
                                   style="width:{({$mapping.width} / ({$dataFileInfoWidth} / 100))|round:3}%;
                                          height:{({$mapping.height} / ({$dataFileInfoHeight} / 100))|round:3}%;
                                          left:{({$mapping.x} / ({$dataFileInfoWidth} / 100))|round:3}%;
                                          top:{({$mapping.y} / ({$dataFileInfoHeight} / 100))|round:3}%"
                                   {if $mapping.as_tooltip && $mapping.title} title="{$mapping.title|escape}"{/if}
                                   {if $mapping.linkLocation eq "external"} target="_blank"{/if}>&nbsp;</a>
                            {/foreach}
                        </div>
                    {elseif $Data.link}
                        <a href="{$Data.link|escape}" class="banner--link"
                           {if $Data.banner_link_target} target="{$Data.banner_link_target}"{/if}
                           {if $Data.title} title="{$Data.title|escape}"{else} aria-label="{$bannerLinkName|escape}"{/if}>
                        </a>
                    {/if}
                {/block}
            </div>
        {/block}
    </div>
{/block}
