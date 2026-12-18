{* nuevo5 – Copyright (c) 2026 HQ GmbH and contributors. SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{namespace name="frontend/detail/legal_info"}

{*
 * Legal product information (phase R of docs/ROADMAP.md): guarantee notice (R2),
 * manufacturer details and safety information (R4, Art. 19 Regulation (EU) 2023/988).
 * Every part is only rendered when its option is active.
 *}
{block name="frontend_detail_legal_info"}
    {if {config name="nuevo5GuaranteeNoticeActive"}}
        {block name="frontend_detail_legal_info_guarantee_notice"}
            {include file="frontend/_includes/guarantee_notice.tpl"}
        {/block}
    {/if}

    {if {config name="nuevo5GpsrActive"}}
        {block name="frontend_detail_legal_info_gpsr"}
            {$gpsrName = ''}{$gpsrAddress = ''}{$gpsrEmail = ''}{$gpsrRpName = ''}{$gpsrRpAddress = ''}{$gpsrRpEmail = ''}
            {$gpsrSupplier = $sArticle.supplier_attributes.core}
            {if $gpsrSupplier}
                {$gpsrName = $gpsrSupplier->get('nuevo5_gpsr_name')}
                {$gpsrAddress = $gpsrSupplier->get('nuevo5_gpsr_address')}
                {$gpsrEmail = $gpsrSupplier->get('nuevo5_gpsr_email')}
                {$gpsrRpName = $gpsrSupplier->get('nuevo5_gpsr_rp_name')}
                {$gpsrRpAddress = $gpsrSupplier->get('nuevo5_gpsr_rp_address')}
                {$gpsrRpEmail = $gpsrSupplier->get('nuevo5_gpsr_rp_email')}
            {/if}
            {if !$gpsrName}{$gpsrName = $sArticle.supplierName}{/if}
            {$gpsrIdentifier = $sArticle.nuevo5_gpsr_identifier}
            {$gpsrWarnings = $sArticle.nuevo5_gpsr_warnings}

            {if $gpsrAddress || $gpsrEmail || $gpsrRpName || $gpsrRpAddress || $gpsrRpEmail || $gpsrIdentifier || $gpsrWarnings}
                <section class="legal-info legal-info--gpsr" aria-labelledby="legal-info--gpsr-title">
                    <h2 class="legal-info--title" id="legal-info--gpsr-title">{s name="GpsrTitle"}{/s}</h2>

                    {if $gpsrAddress || $gpsrEmail}
                        <h3 class="legal-info--title">{s name="GpsrManufacturer"}{/s}</h3>
                        <dl class="legal-info--list">
                            <dt>{s name="GpsrName"}{/s}</dt>
                            <dd>{$gpsrName|escape}</dd>
                            {if $gpsrAddress}
                                <dt>{s name="GpsrAddress"}{/s}</dt>
                                <dd>{$gpsrAddress|escape}</dd>
                            {/if}
                            {if $gpsrEmail}
                                <dt>{s name="GpsrEmail"}{/s}</dt>
                                <dd>{$gpsrEmail|escape}</dd>
                            {/if}
                        </dl>
                    {/if}

                    {if $gpsrRpName || $gpsrRpAddress || $gpsrRpEmail}
                        <h3 class="legal-info--title">{s name="GpsrResponsiblePerson"}{/s}</h3>
                        <dl class="legal-info--list">
                            {if $gpsrRpName}
                                <dt>{s name="GpsrName"}{/s}</dt>
                                <dd>{$gpsrRpName|escape}</dd>
                            {/if}
                            {if $gpsrRpAddress}
                                <dt>{s name="GpsrAddress"}{/s}</dt>
                                <dd>{$gpsrRpAddress|escape}</dd>
                            {/if}
                            {if $gpsrRpEmail}
                                <dt>{s name="GpsrEmail"}{/s}</dt>
                                <dd>{$gpsrRpEmail|escape}</dd>
                            {/if}
                        </dl>
                    {/if}

                    {if $gpsrIdentifier}
                        <h3 class="legal-info--title">{s name="GpsrIdentifier"}{/s}</h3>
                        <p class="legal-info--warnings">{$gpsrIdentifier|escape}</p>
                    {/if}

                    {if $gpsrWarnings}
                        <h3 class="legal-info--title">{s name="GpsrWarnings"}{/s}</h3>
                        <p class="legal-info--warnings">{$gpsrWarnings|escape}</p>
                    {/if}
                </section>
            {/if}
        {/block}
    {/if}
{/block}
