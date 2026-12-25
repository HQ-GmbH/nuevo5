{extends file="parent:frontend/listing/filter/facet-range.tpl"}
{* nuevo5 – slider for a property. Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}

{block name="frontend_listing_filter_facet_range_slider_config"}
    {$startMin = $facet->getActiveMin()}
    {$startMax = $facet->getActiveMax()}
    {$rangeMin = $facet->getMin()}
    {$rangeMax = $facet->getMax()}
    {$roundPretty = 'false'}
    {$format = "{'0.00'|number:['precision' => 2]}"}
    {$suffix = $facet->getSuffix()|escape:'htmlall'}
    {$digits = $facet->getDigits()}
    {$stepCount = 100}
    {$stepCurve = 'linear'}
{/block}

{* data-range-step: exact steps instead of a division of the range into 100. 0 and negative numbers are values like any
   other: an end of the slider that nobody moved is no filter. *}
{block name="frontend_listing_filter_facet_range_input_min"}
    <input type="hidden"
           id="{$facet->getMinFieldName()|escape:'htmlall'}"
           name="{$facet->getMinFieldName()|escape:'htmlall'}"
           data-range-input="min"
           data-range-step="{$facet->getStep()}"
           value="{$startMin|escape}" {if !$facet->isActive() || $startMin <= $rangeMin}disabled="disabled" {/if}/>
{/block}

{block name="frontend_listing_filter_facet_range_input_max"}
    <input type="hidden"
           id="{$facet->getMaxFieldName()|escape:'htmlall'}"
           name="{$facet->getMaxFieldName()|escape:'htmlall'}"
           data-range-input="max"
           value="{$startMax|escape}" {if !$facet->isActive() || $startMax >= $rangeMax}disabled="disabled" {/if}/>
{/block}
