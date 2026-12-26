{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}

{* The name of the page as its first heading, for pages that show no heading themselves. Only for screen readers and search
   engines; the page looks the same. Switched on in the SEO settings.
   Parameter: headline - the name as text *}
{block name='frontend_includes_page_headline'}
    {if {config name="nuevo5PageHeadline"} && $headline}
        <h1 class="is--visually-hidden">{$headline|escape:'html':'UTF-8':false}</h1>
    {/if}
{/block}
