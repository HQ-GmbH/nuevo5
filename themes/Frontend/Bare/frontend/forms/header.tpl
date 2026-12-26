{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-26; see CHANGELOG.md and the Git history for details. *}
{extends file="frontend/index/header.tpl"}

{block name='frontend_index_header_canonical'}
    <link rel="canonical" href="{url controller=forms sFid=$sSupport.id}" />
{/block}

{* title *}
{block name="frontend_index_header_title"}{if $sSupport.metaTitle}{$sSupport.metaTitle|escapeHtml} | {{config name="sShopname"}|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}

{* Keywords *}
{block name="frontend_index_header_meta_keywords"}{if $sSupport.metaKeywords}{$sSupport.metaKeywords|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}

{* Description *}
{block name="frontend_index_header_meta_description"}{if $sSupport.metaDescription}{$sSupport.metaDescription|truncate:$SeoDescriptionMaxLength:'…'|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name="frontend_index_header_meta_description_og"}{if $sSupport.metaDescription}{$sSupport.metaDescription|truncate:$SeoDescriptionMaxLength:'…'|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name="frontend_index_header_meta_description_twitter"}{if $sSupport.metaDescription}{$sSupport.metaDescription|truncate:$SeoDescriptionMaxLength:'…'|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}

{* Title and address for social networks *}
{block name='frontend_index_header_meta_title_og'}{$sSupport.metaTitle|default:$sSupport.name|escape:'html':'UTF-8':false}{/block}
{block name='frontend_index_header_meta_title_twitter'}{$sSupport.metaTitle|default:$sSupport.name|escape:'html':'UTF-8':false}{/block}
{block name='frontend_index_header_meta_url_og'}
        <meta property="og:url" content="{url controller=forms sFid=$sSupport.id}" />
{/block}
