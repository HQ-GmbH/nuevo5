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
{block name="frontend_search_hq_enterprise_search_emotion"}
    <div class="hq_es--product-stream-container">
        {foreach $HQGmbHEnterpriseSearchSynonymGroups as $key => $HQGmbHEnterpriseSearchProductStream}
            {if $HQGmbHEnterpriseSearchProductStream.normalSearchProductStreamId != 0}
                {action module=widgets controller=productstreamlisting action=stream streamId=$HQGmbHEnterpriseSearchProductStream.normalSearchProductStreamId sSearch=$sRequests.sSearch}
            {/if}
        {/foreach}
    </div>
{/block}