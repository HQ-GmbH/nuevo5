{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-18; see CHANGELOG.md and the Git history for details. *}
{block name="frontend_detail_image"}

    {* Product image - Thumbnails *}
    {block name='frontend_detail_image_thumbs'}
        {include file="frontend/detail/images.tpl"}
    {/block}

    {* Product image - Gallery *}
    {block name="frontend_detail_image_box"}
        <div class="image-slider--container{if !$sArticle.image} no--image{/if}{if !$sArticle.images|count} no--thumbnails{/if}">
            <div class="image-slider--slide">

                {block name='frontend_detail_image_default_image_slider_item'}
                    <div class="image--box image-slider--item">

                        {block name='frontend_detail_image_default_image_element'}

                            {$alt = $sArticle.articleName|escape}

                            {if $sArticle.image.description}
                                {$alt = $sArticle.image.description|escape}
                            {/if}

                            <span class="image--element"
                                  {if $sArticle.image}
                                   data-img-large="{$sArticle.image.thumbnails[2].source}"
                                   data-img-small="{$sArticle.image.thumbnails[0].source}"
                                   data-img-original="{$sArticle.image.source}"
                                  {/if}
                                   data-alt="{$alt}">

                                {$imageMediaClasses = 'image--media'}

                                {if $sArticle.image.extension == 'svg'}
                                    {$imageMediaClasses = $imageMediaClasses|cat:' image--svg'}
                                {/if}

                                {block name='frontend_detail_image_default_image_media'}
                                    <span class="{$imageMediaClasses}">
                                        {if isset($sArticle.image.thumbnails)}
                                            {block name='frontend_detail_image_default_picture_element'}
                                                <img srcset="{$sArticle.image.thumbnails[1].sourceSet}"
                                                      src="{$sArticle.image.thumbnails[1].source}"
                                                      alt="{$alt}"
                                                      itemprop="image" fetchpriority="high" />
                                            {/block}
                                        {else}
                                            {block name='frontend_detail_image_fallback'}
                                                <img src="{link file='frontend/_public/src/img/no-picture.jpg'}" alt="{$alt}" itemprop="image" />
                                            {/block}
                                        {/if}
                                    </span>
                                {/block}
                            </span>
                        {/block}
                    </div>
                {/block}

                {foreach $sArticle.images as $image}
                    {block name='frontend_detail_images_image_slider_item'}
                        <div class="image--box image-slider--item">

                            {block name='frontend_detail_images_image_element'}

                                {$alt = $sArticle.articleName|escape}

                                {if $image.description}
                                    {$alt = $image.description|escape}
                                {/if}

                                {$imageMediaClasses = 'image--media'}

                                {if $image.extension == 'svg'}
                                    {$imageMediaClasses = $imageMediaClasses|cat:' image--svg'}
                                {/if}

                                <span class="image--element"
                                      data-img-large="{$image.thumbnails[2].source}"
                                      data-img-small="{$image.thumbnails[0].source}"
                                      data-img-original="{$image.source}"
                                      data-alt="{$alt}">

                                    {block name='frontend_detail_images_image_media'}
                                        <span class="{$imageMediaClasses}">
                                            {if isset($image.thumbnails)}
                                                {block name='frontend_detail_images_picture_element'}
                                                    <img srcset="{$image.thumbnails[1].sourceSet}" src="{$image.thumbnails[1].source}" alt="{$alt}" itemprop="image" loading="lazy" />
                                                {/block}
                                            {else}
                                                {block name='frontend_detail_images_fallback'}
                                                    <img src="{link file='frontend/_public/src/img/no-picture.jpg'}" alt="{$alt}" itemprop="image" />
                                                {/block}
                                            {/if}
                                        </span>
                                    {/block}
                                </span>
                            {/block}
                        </div>
                    {/block}
                {/foreach}
            </div>
        </div>
    {/block}

    {* Product image - Dot navigation *}
    {block name='frontend_detail_image_box_dots'}
        {if $sArticle.images}
            <div class="image--dots image-slider--dots panel--dot-nav">
                {* Accessible names: "Vorschau: 1", "Vorschau: 2", ... (WCAG 2.4.4, 4.1.2) *}
                {s name="DetailThumbnailText" namespace="frontend/detail/index" assign="snippetDetailThumbnailText"}{/s}
                <a href="#" class="dot--link" aria-label="{$snippetDetailThumbnailText|escape}: 1">&nbsp;</a>
                {foreach $sArticle.images as $image}
                    <a href="#" class="dot--link" aria-label="{$snippetDetailThumbnailText|escape}: {$image@iteration + 1}">&nbsp;</a>
                {/foreach}
            </div>
        {/if}
    {/block}

    {* Harmonised label for durability guarantees (R2) *}
    {block name='frontend_detail_image_guarantee_label'}
        {include file="frontend/_includes/guarantee_label.tpl" guaranteeLabel=$sArticle.nuevo5_guarantee_label guaranteeYears=$sArticle.nuevo5_guarantee_years}
    {/block}
{/block}
