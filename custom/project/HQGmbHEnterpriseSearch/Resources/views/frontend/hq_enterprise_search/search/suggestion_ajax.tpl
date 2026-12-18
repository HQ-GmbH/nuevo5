{*
   nuevo5 – modified version of Shopware 5
   Copyright (c) HQ GmbH and contributors

   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception

   Licensed under the GNU Affero General Public License, version 3, with the
   nuevo5 plugin exception; see
   LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
   This program is distributed WITHOUT ANY WARRANTY; see license.txt.

   "Shopware" is a registered trademark of shopware AG. This project is
   not an official product of shopware AG.
*}
{namespace name="frontend/hq_enterprise_search/search/suggestion"}
{block name="search_ajax_inner_hq_enterprise_search"}           
    <ul class="suggestion--list panel--list list--inline">
        {if !empty($HQGmbHEnterpriseSearchSuggestion)}

            {s name="did_you_mean"}Did you mean:{/s}
            {foreach $HQGmbHEnterpriseSearchSuggestion AS $term}
                <li>
                    <a class="search-result--link" href="{url controller='search' sSearch=$term}"><span class="entry--name">{$term|escape}</span></a>
                </li>
            {/foreach}

        {/if}
        {*{if $searchResult && $searchResult->getFacets()}
            {$facets = $searchResult->getFacets()}  
{*            <pre style='position:fixed;background:white;top:10%;left:0;overflow:auto;height:600px;width:500px;'>{$facets|print_r}</pre>*}
            {*{foreach $facets as $facet}
                {*                {if $facet->getFacetName() == "category"}*}
                {*<li class="list--entry filter--facet-container">
                    (todo:neue templates/js für facetten in ajax notwendig)
                    {if $facet|is_a:"\HQGmbHEnterpriseSearch\Bundle\SearchBundle\FacetResult\AjaxFacetResultInterface"}
                        {if $facet->getAjaxTemplate() !== null}
                            {include file=$facet->getAjaxTemplate() facet=$facet}
                        {/if}
                    {/if}
                    {if $facet->getTemplate() !== null}
                        {include file=$facet->getTemplate() facet=$facet}
                    {/if}
                </li>*}

                {*{/if}
                {if $facet->getFacetName() == "manufacturer"}
                <li class="list--entry filter--facet-container">
                {if $facet->getTemplate() !== null}
                {include file=$facet->getTemplate() facet=$facet}
                {/if}
                </li>
                {/if}*}
{*            {/foreach}            *}
{*        {/if}*}
    </ul>
    {*    {debug}*}
    {*<pre style='position:fixed;background:white;top:10%;left:0;overflow:auto;height:600px;width:500px;'>
    {$searchResult|var_dump}
    </pre>*}
{/block}