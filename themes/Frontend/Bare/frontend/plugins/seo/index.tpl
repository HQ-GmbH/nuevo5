{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-24; see CHANGELOG.md and the Git history for details. *}
{block name='frontend_index_header_meta_robots'}{if $SeoMetaRobots}{$SeoMetaRobots}{else}{$smarty.block.parent}{/if}{/block}
{block name='frontend_index_header_meta_description'}{if $SeoMetaDescription}{$SeoMetaDescription|html_entity_decode|truncate:$SeoDescriptionMaxLength:"…":true|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name='frontend_index_header_meta_description_og'}{if $SeoMetaDescription}{$SeoMetaDescription|html_entity_decode|truncate:$SeoDescriptionMaxLength:"…":true|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{block name='frontend_index_header_meta_description_twitter'}{if $SeoMetaDescription}{$SeoMetaDescription|html_entity_decode|truncate:$SeoDescriptionMaxLength:"…":true|escapeHtml}{else}{$smarty.block.parent}{/if}{/block}
{* A page that was not found is no page for search engines, also if the shop shows its home page or a landing page instead *}
{block name='frontend_index_header_canonical'}{if empty($SeoPageNotFound)}{$smarty.block.parent}{/if}{/block}
{block name='frontend_index_header_meta_url_og'}{if empty($SeoPageNotFound)}{$smarty.block.parent}{/if}{/block}
