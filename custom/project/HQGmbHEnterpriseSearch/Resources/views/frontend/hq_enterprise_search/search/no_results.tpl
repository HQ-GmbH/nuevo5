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
{namespace name="frontend/hq_enterprise_search/search/no_results"}
{* Hint and search term suggestions below the "no results" message of the search page *}
{block name="frontend_hq_enterprise_search_no_results"}
    <div class="hq-es--no-results-page">
        {block name="frontend_hq_enterprise_search_no_results_hint"}
            <p class="hq-es--no-results-page-hint">{s name="noResultsHint"}Prüfen Sie die Schreibweise oder versuchen Sie es mit einem allgemeineren oder kürzeren Suchbegriff.{/s}</p>
        {/block}

        {block name="frontend_hq_enterprise_search_no_results_suggestions"}
            {if !empty($searchSuggestion)}
                <h2 class="hq-es--no-results-page-headline" id="hq-es--no-results-suggestions">{s name="noResultsSuggestionsHeadline"}Meinten Sie:{/s}</h2>
                <ul class="hq-es--no-results-page-list" aria-labelledby="hq-es--no-results-suggestions">
                    {foreach $searchSuggestion as $suggestion}
                        {if $suggestion.encoded}
                            <li class="hq-es--no-results-page-entry">
                                <a class="hq-es--no-results-page-link" href="{url controller='search' sSearch=$suggestion.encoded}">{$suggestion.encoded|escape}</a>
                            </li>
                        {/if}
                    {/foreach}
                </ul>
            {/if}
        {/block}
    </div>
{/block}
