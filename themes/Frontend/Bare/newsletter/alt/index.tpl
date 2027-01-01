{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-22; see CHANGELOG.md and the Git history for details. *}
{foreach from=$sCampaign.containers item=sCampaignContainer}
{if $sCampaignContainer.type == "ctText"}
{include file="string:{$sCampaignContainer.description|strip_tags|trim|strip}"}
#################################################################
{include file="string:{$sCampaignContainer.data.html|strip|strip_tags|strip|trim}"}
{/if}
{if $sCampaignContainer.type == "ctLinks"}
{$sCampaignContainer.description|strip}
{foreach from=$sCampaignContainer.data item=sLink}
{$sLink.description|strip_tags|strip}
#################################################################
** {$sLink.link}
{/foreach}
{/if}

{if $sCampaignContainer.type == "ctSuggest"}
{$sRecommendations.description|strip_tags|strip}
#################################################################
{foreach from=$sRecommendations.data item=sArticle name="artikelListe"}
{$sArticle.articleName|truncate:40:"[..]"|strip_tags}

{$sArticle.description_long|truncate:50:"..."|strip_tags|trim}

{if $sArticle.has_pseudoprice}

{s name="NewsletterIndexPseudoInsteadOf"}{/s}{$sArticle.pseudoprice|currency:use_shortname}
{/if}

{$sArticle.price|currency:use_shortname}
{if $sArticle.has_pseudoprice && $sArticle.lowestPrice30Days}
{s name="priceLowest30DaysLabel" namespace="frontend/detail/data"}{/s} {$sArticle.lowestPrice30Days.price|currency:use_shortname}
{elseif $sArticle.has_pseudoprice && $sArticle.perishableNotice}
{$sArticle.perishableNotice}
{/if}

{$sArticle.linkDetails}

#################################################################
{/foreach}
{/if}

{if $sCampaignContainer.type == "ctArticles"}
{include file="string:{$sCampaignContainer.description|strip_tags}"}
#################################################################
{foreach from=$sCampaignContainer.data item=sArticle name="artikelListe"}
{$sArticle.articleName|truncate:40:"[..]"|strip_tags}

{$sArticle.description_long|truncate:50:"..."|strip_tags|trim}

{if $sArticle.has_pseudoprice}

{s name="NewsletterIndexPseudoInsteadOf"}{/s}{$sArticle.pseudoprice|currency:use_shortname}
{/if}

{$sArticle.price|currency:use_shortname}
{if $sArticle.has_pseudoprice && $sArticle.lowestPrice30Days}
{s name="priceLowest30DaysLabel" namespace="frontend/detail/data"}{/s} {$sArticle.lowestPrice30Days.price|currency:use_shortname}
{elseif $sArticle.has_pseudoprice && $sArticle.perishableNotice}
{$sArticle.perishableNotice}
{/if}

{url module='frontend' controller='detail' sArticle=$sArticle.articleID}

#################################################################
{/foreach}

{/if}
{/foreach}

{s name="NewsletterIndexInfoPlain"}{/s}
{if $sUserGroupData.tax}
{s name="NewsletterIndexInfoIncludeVat"}{/s}
{else}
{s name="NewsletterIndexInfoExcludeVat"}{/s}
{/if}
{* The line breaks around the link must stay: nothing else may follow it in its line *}
{block name="newsletter_alt_unsubscribe"}

{s name="NewsletterFooterLinkUnsubscribe" namespace="newsletter/index/footer"}{/s}:
{if $sUnsubscribeLink}{$sUnsubscribeLink}{else}{url module='frontend' controller='newsletter' sUnsubscribe=1}{/if}


{/block}
{s name="NewsletterIndexCopyright"}{/s}
