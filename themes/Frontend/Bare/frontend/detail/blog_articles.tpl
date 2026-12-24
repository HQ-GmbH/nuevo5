{* nuevo5 – Copyright (c) 2026 HQ GmbH and contributors. SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{namespace name="frontend/detail/blog_articles"}

{*
 * Blog articles about the product: $nuevo5BlogArticles, prepared by Nuevo5\Components\Blog\ProductBlogArticles.
 * Each entry has the fields of a blog article of the emotions (id, title, shortDescription, displayDate, media ...)
 * and its address in "link".
 *}
{block name="frontend_detail_blog_articles"}
    <section class="product-blog" aria-labelledby="product-blog--title">
        {block name="frontend_detail_blog_articles_title"}
            <h2 class="product-blog--title" id="product-blog--title">{s name="ProductBlogTitle"}{/s}</h2>
        {/block}

        {block name="frontend_detail_blog_articles_list"}
            <ul class="product-blog--list">
                {foreach $nuevo5BlogArticles as $blogArticle}
                    {block name="frontend_detail_blog_articles_entry"}
                        <li class="product-blog--entry">
                            {* The picture belongs to the link of the title and needs no text of its own *}
                            {block name="frontend_detail_blog_articles_entry_link"}
                                <a class="product-blog--link" href="{$blogArticle.link|escape}">
                                    {block name="frontend_detail_blog_articles_entry_image"}
                                        {if $blogArticle.media}
                                            <span class="product-blog--image">
                                                {if isset($blogArticle.media.thumbnails[0])}
                                                    <img srcset="{$blogArticle.media.thumbnails[0].sourceSet|escape}" src="{$blogArticle.media.thumbnails[0].source|escape}" alt="" loading="lazy" />
                                                {else}
                                                    <img src="{$blogArticle.media.source|escape}" alt="" loading="lazy" />
                                                {/if}
                                            </span>
                                        {/if}
                                    {/block}
                                    {block name="frontend_detail_blog_articles_entry_title"}
                                        <span class="product-blog--headline">{$blogArticle.title|escape}</span>
                                    {/block}
                                </a>
                            {/block}

                            {block name="frontend_detail_blog_articles_entry_date"}
                                {if $blogArticle.displayDate}
                                    <time class="product-blog--date" datetime="{$blogArticle.displayDate->format('Y-m-d')}">{$blogArticle.displayDate|date:"DATE_MEDIUM"}</time>
                                {/if}
                            {/block}

                            {block name="frontend_detail_blog_articles_entry_text"}
                                {if $blogArticle.shortDescription}
                                    <p class="product-blog--text">{$blogArticle.shortDescription|strip_tags|truncate:160|escape:'html':'UTF-8':false}</p>
                                {/if}
                            {/block}
                        </li>
                    {/block}
                {/foreach}
            </ul>
        {/block}
    </section>
{/block}
