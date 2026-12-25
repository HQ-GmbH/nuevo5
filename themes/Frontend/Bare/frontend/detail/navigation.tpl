{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
{namespace name="frontend/detail/index"}

{* Previous product *}
{block name='frontend_detail_article_back'}
    {s name='DetailNavPrevious' assign="snippetDetailNavPrevious"}{/s}
    <a href="#" class="navigation--link link--prev" aria-label="{$snippetDetailNavPrevious|escape}">
        <div class="link--prev-button">
            <span class="link--prev-inner">{s name='DetailNavPrevious'}{/s}</span>
        </div>
        <div class="image--wrapper">
            <div class="image--container"></div>
        </div>
    </a>
{/block}

{* Next product *}
{block name='frontend_detail_article_next'}
    {s name='DetailNavNext' assign="snippetDetailNavNext"}{/s}
    <a href="#" class="navigation--link link--next" aria-label="{$snippetDetailNavNext|escape}">
        <div class="link--next-button">
            <span class="link--next-inner">{s name='DetailNavNext'}{/s}</span>
        </div>
        <div class="image--wrapper">
            <div class="image--container"></div>
        </div>
    </a>
{/block}