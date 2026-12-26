{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-24; see CHANGELOG.md and the Git history for details. *}
{block name='frontend_content_type_detail_head'}
    {$imageDescription = $image.description|truncate:160|escape}
    {$largeThumbnail = null}

    {if $image.thumbnails|count > 0}
        {$largeThumbnail = $image.thumbnails[$image.thumbnails|count - 1]}
    {/if}

    {block name='frontend_content_type_detail_head_panel'}

        <div class="content-type--head panel">
            {block name='frontend_content_type_detail_head_headline'}
                <h1 class="panel--title is--underline">{$title|escape:'html':'UTF-8':false}</h1>
            {/block}

            {block name='frontend_content_type_detail_head_body'}
                <div class="panel--body">
                    {block name='frontend_content_type_detail_head_image'}
                        <div class="head--picture">
                            {if $largeThumbnail === null}
                                <img src="{link file='frontend/_public/src/img/no-picture.jpg'}"
                                     alt="{$imageDescription}"
                                     title="{$imageDescription}" />
                            {else}
                                <picture>
                                    <source srcset="{$largeThumbnail.retinaSource}" media="(min-resolution: 192dpi), (-webkit-min-device-pixel-ratio: 2)">
                                    <source srcset="{$largeThumbnail.sourceSet}">

                                    <img srcset="{$largeThumbnail.sourceSet}" fetchpriority="high"
                                         src="{$largeThumbnail.source}"
                                         alt="{$imageDescription}"
                                         title="{$imageDescription}"/>
                                </picture>
                            {/if}
                        </div>
                    {/block}
                    {block name='frontend_content_type_detail_head_description'}
                        <p>{$description}</p>
                    {/block}
                </div>
            {/block}
        </div>

    {/block}
{/block}
