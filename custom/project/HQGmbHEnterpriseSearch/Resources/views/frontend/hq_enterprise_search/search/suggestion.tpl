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
{block name="search_inner_hq_enterprise_search"}           
    {if !empty($HQGmbHEnterpriseSearchSuggestion)}
        <ul class="navigation--list">
            {s name="did_you_mean"}Did you mean:{/s}
            {foreach $HQGmbHEnterpriseSearchSuggestion AS $term}
                <li class="navigation--entry">
                    <a class='navigation--link' href="{url controller='search' sSearch=$term}"><span class="entry--name">{$term|escape}</span></a>
                </li>
            {/foreach}
        </ul>
    {/if}    
{/block}