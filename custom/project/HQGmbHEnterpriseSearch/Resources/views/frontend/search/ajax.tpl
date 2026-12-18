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
{extends file="parent:frontend/search/ajax.tpl"}

{block name="search_ajax_inner_no_results"}
    {include file="frontend/hq_enterprise_search/search/main.tpl"}
{/block}

{block name="search_ajax_inner"}
    {include file="frontend/hq_enterprise_search/search/main.tpl"}  
{/block}
