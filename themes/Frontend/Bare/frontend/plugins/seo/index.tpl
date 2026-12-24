{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-24; see CHANGELOG.md and the Git history for details. *}
{block name='frontend_index_header_meta_robots'}{if $SeoMetaRobots}{$SeoMetaRobots}{else}{$smarty.block.parent}{/if}{/block}
{block name='frontend_index_header_meta_description'}{if $SeoMetaDescription}{$SeoMetaDescription|html_entity_decode|truncate:$SeoDescriptionMaxLength:"…":true|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name='frontend_index_header_meta_description_og'}{if $SeoMetaDescription}{$SeoMetaDescription|html_entity_decode|truncate:$SeoDescriptionMaxLength:"…":true|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name='frontend_index_header_meta_description_twitter'}{if $SeoMetaDescription}{$SeoMetaDescription|html_entity_decode|truncate:$SeoDescriptionMaxLength:"…":true|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}