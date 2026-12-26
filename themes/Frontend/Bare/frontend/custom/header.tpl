{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-26; see CHANGELOG.md and the Git history for details. *}
{extends file="frontend/index/header.tpl"}

{block name='frontend_index_header_canonical'}
    <link rel="canonical" href="{url controller=custom sCustom=$sCustomPage.id}" />
{/block}

{* Keywords *}
{block name="frontend_index_header_meta_keywords"}{if $sCustomPage.meta_keywords}{$sCustomPage.meta_keywords|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}

{* Description *}
{block name="frontend_index_header_meta_description"}{if $sCustomPage.meta_description}{$sCustomPage.meta_description|truncate:$SeoDescriptionMaxLength:'…'|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name="frontend_index_header_meta_description_og"}{if $sCustomPage.meta_description}{$sCustomPage.meta_description|truncate:$SeoDescriptionMaxLength:'…'|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name="frontend_index_header_meta_description_twitter"}{if $sCustomPage.meta_description}{$sCustomPage.meta_description|truncate:$SeoDescriptionMaxLength:'…'|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}

{* Title and address for social networks *}
{block name='frontend_index_header_meta_title_og'}{$sCustomPage.page_title|default:$sCustomPage.description|escape:'html':'UTF-8':false}{/block}
{block name='frontend_index_header_meta_title_twitter'}{$sCustomPage.page_title|default:$sCustomPage.description|escape:'html':'UTF-8':false}{/block}
{block name='frontend_index_header_meta_url_og'}
        <meta property="og:url" content="{url controller=custom sCustom=$sCustomPage.id}" />
{/block}
