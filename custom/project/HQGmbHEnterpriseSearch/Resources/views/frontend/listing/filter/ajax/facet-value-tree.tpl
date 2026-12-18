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

<div class="filter-panel filter--value-tree facet--{$facet->getFacetName()|escape:'htmlall'}}"
     data-ajax-filter-type="value-tree"
     data-facet-name="{$facet->getFacetName()}"
     data-field-name="{$facet->getFieldName()|escape:'htmlall'}">

    <div class="filter-panel--flyout">
        <label class="filter-panel--title">{$facet->getLabel()|escape}</label>
        <span class="filter-panel--icon"></span>
        <div class="filter-panel--content">

            {function name=valueTree level=0}
                <ul class="filter-panel--option-list{if $level > 0} sub-level level--{$level}{/if}">
                    {foreach $options as $option}

                        {block name="frontend_listing_filter_facet_value_tree_option"}
                            <li class="filter-panel--option value-tree--option">

                                {block name="frontend_listing_filter_facet_value_tree_option_container"}
                                    <div class="option--container value-tree--container">
                                        {$disabled = !$option->isActive() && $facet->isActive()}

                                        {block name="frontend_listing_filter_facet_value_tree_input"}
                                            <span class="filter-panel--input filter-panel--checkbox{if $disabled} is--disabled{/if}">
                                                <input type="checkbox"
                                                       data-parent-id="{$parent}"
                                                       id="__{$facet->getFieldName()|escape:'htmlall'}__{$option->getId()|escape:'htmlall'}"
                                                       name="__{$facet->getFieldName()|escape:'htmlall'}__{$option->getId()|escape:'htmlall'}"
                                                       value="{$option->getId()|escape:'htmlall'}"
                                                       {if $option->isActive()}checked="checked"{elseif $disabled}disabled="disabled"{/if}/>

                                                <span class="input--state checkbox--state">&nbsp;</span>
                                            </span>
                                        {/block}

                                        {block name="frontend_listing_filter_facet_value_tree_label"}
                                            <label class="filter-panel--label value-tree--label"
                                                   for="__{$facet->getFieldName()|escape:'htmlall'}__{$option->getId()|escape:'htmlall'}">
                                                {$option->getLabel()|escape}
                                            </label>
                                        {/block}
                                    </div>
                                {/block}

                                {if !empty($option->getValues())}
                                    {valueTree options=$option->getValues() level=$level+1 parent=$option->getId()}
                                {/if}
                            </li>
                        {/block}
                    {/foreach}
                </ul>
            {/function}

            {valueTree options=$facet->getValues() parent=null}
        </div>
    </div>
</div>