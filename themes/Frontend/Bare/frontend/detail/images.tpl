{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-24; see CHANGELOG.md and the Git history for details. *}
{* Thumbnails *}
{if $sArticle.images}

    {* Thumbnail - Container *}
    <div class="image--thumbnails image-slider--thumbnails">

        {* Thumbnail - Slide Container *}
        <div class="image-slider--thumbnails-slide">
            {block name='frontend_detail_image_thumbnail_items'}

                {block name='frontend_detail_image_thumbnail_preview_image'}
                    {* Thumbnail - Main image *}
                    {if $sArticle.image.thumbnails}

                        {$alt = $sArticle.articleName|escape}

                        {if $sArticle.image.description}
                            {$alt = $sArticle.image.description|escape}
                        {/if}

                        <a href="{$sArticle.image.source}"
                           title="{s name="DetailThumbnailText" namespace="frontend/detail/index"}{/s}: {$alt}"
                           class="thumbnail--link is--active">
                            {block name='frontend_detail_image_thumbs_main_img'}
                                <img srcset="{$sArticle.image.thumbnails[0].sourceSet}"
                                     src="{$sArticle.image.thumbnails[0].source}"
                                     alt="{s name="DetailThumbnailText" namespace="frontend/detail/index"}{/s}: {$alt}"
                                     title="{s name="DetailThumbnailText" namespace="frontend/detail/index"}{/s}: {$alt|truncate:160}"
                                     class="thumbnail--image" loading="lazy" />
                            {/block}
                        </a>
                    {/if}
                {/block}

                {* Thumbnails *}
                {foreach $sArticle.images as $image}
                    {if $image.thumbnails}
                        {block name='frontend_detail_image_thumbnail_images'}

                            {$alt = $sArticle.articleName|escape}

                            {if $image.description}
                                {$alt = $image.description|escape}
                            {/if}

                            <a href="{$image.source}"
                               title="{s name="DetailThumbnailText" namespace="frontend/detail/index"}{/s}: {$alt}"
                               class="thumbnail--link">
                                {block name='frontend_detail_image_thumbs_images_img'}
                                    <img srcset="{$image.thumbnails[0].sourceSet}"
                                         src="{$image.thumbnails[0].source}"
                                         alt="{s name="DetailThumbnailText" namespace="frontend/detail/index"}{/s}: {$alt}"
                                         title="{s name="DetailThumbnailText" namespace="frontend/detail/index"}{/s}: {$alt|truncate:160}"
                                         class="thumbnail--image" loading="lazy" />
                                {/block}
                            </a>
                        {/block}
                    {/if}
                {/foreach}
            {/block}
        </div>
    </div>
{/if}
