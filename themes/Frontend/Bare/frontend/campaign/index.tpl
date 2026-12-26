{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-26; see CHANGELOG.md and the Git history for details. *}
{extends file='parent:frontend/home/index.tpl'}

{block name='frontend_index_header_canonical'}
    <link rel="canonical" href="{url controller=campaign emotionId=$landingPage.id}" />
{/block}

{block name='frontend_index_header_title'}{strip}
    {if $seo_title}
        {$seo_title|escapeHtml} | {{config name="sShopname"}|escapeHtml}
    {else}
        {$smarty.block.parent}
    {/if}
{/strip}{/block}

{* Title and address for social networks *}
{block name='frontend_index_header_meta_title_og'}{$seo_title|default:$landingPage.name|escape:'html':'UTF-8':false}{/block}
{block name='frontend_index_header_meta_title_twitter'}{$seo_title|default:$landingPage.name|escape:'html':'UTF-8':false}{/block}
{block name='frontend_index_header_meta_url_og'}
        <meta property="og:url" content="{url controller=campaign emotionId=$landingPage.id}" />
{/block}

{* In case this campaign is rendered as a pageNotFoundError, we make sure the sidebar menu is hidden by setting the campaign body class *}
{block name="frontend_index_body_classes"}{$smarty.block.parent}{if {controllerName|lower} =='error'} is--ctl-campaign{/if}{/block}

{* Keywords *}
{block name="frontend_index_header_meta_keywords"}{if $seo_keywords}{$seo_keywords|escapeHtml}{/if}{/block}

{* Description *}
{block name="frontend_index_header_meta_description"}{if $seo_description}{$seo_description|escapeHtml}{/if}{/block}
{block name="frontend_index_header_meta_description_og"}{if $seo_description}{$seo_description|escapeHtml}{/if}{/block}
{block name="frontend_index_header_meta_description_twitter"}{if $seo_description}{$seo_description|escapeHtml}{/if}{/block}

{* Heading: the name of the landing page *}
{block name='frontend_home_index_headline'}
            {include file="frontend/_includes/page-headline.tpl" headline=$landingPage.name}
{/block}

{* Promotion *}
{block name='frontend_home_index_promotions'}
    {foreach $landingPage.emotions as $emotion}

        <div class="content--emotions">
            {block name='frontend_home_index_promotions_emotion'}
                {include file="frontend/_includes/emotion.tpl"}
            {/block}
        </div>
    {/foreach}
{/block}
