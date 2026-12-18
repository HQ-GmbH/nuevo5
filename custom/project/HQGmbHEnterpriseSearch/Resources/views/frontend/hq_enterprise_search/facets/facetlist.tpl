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
{foreach $facets as $facet}
    
{*    <div class="facet--container">*}
        {if $facet|is_a:"\HQGmbHEnterpriseSearch\Bundle\SearchBundle\AjaxFacetResultInterface"}
            {if $facet->getAjaxTemplate() !== null}
                {include file=$facet->getAjaxTemplate() facet=$facet}
            {/if}
        
        {elseif $facet->getTemplate() !== null}
            {include file=$facet->getTemplate() facet=$facet}
        {/if}
{*    </div>       *}
{/foreach}