{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-21; see CHANGELOG.md and the Git history for details. *}
{$configurator = $sArticle.sConfigurator}

{block name='frontend_detail_configurator_variant'}
    <div class="configurator--variant">

        {block name='frontend_detail_configurator_variant_form'}
            <form method="post" action="{url sArticle=$sArticle.articleID sCategory=$sArticle.categoryID}" class="configurator--form">

                {foreach $configurator as $configuratorGroup}
                    {block name='frontend_detail_configurator_variant_group'}
                        {* WCAG 1.3.1 and 4.1.2: the options of a group are one radio group named after the group. *}
                        <div class="variant--group" role="radiogroup" aria-labelledby="variant--name-{$configuratorGroup.groupID}">

                            {block name='frontend_detail_configurator_variant_group_name'}
                                <p class="variant--name" id="variant--name-{$configuratorGroup.groupID}">{$configuratorGroup.groupname}</p>
                            {/block}

                            {block name='frontend_detail_configurator_variant_group_options'}
                                {foreach $configuratorGroup.values as $option}

                                    {block name='frontend_detail_configurator_variant_group_option'}
                                        <div class="variant--option{if $option.media} is--image{/if}">

                                            {block name='frontend_detail_configurator_variant_group_option_input'}
                                                <input type="radio"
                                                       class="option--input"
                                                       id="group[{$option.groupID}][{$option.optionID}]"
                                                       name="group[{$option.groupID}]"
                                                       value="{$option.optionID}"
                                                       title="{$option.optionname|escape:'html':'UTF-8':false}"
                                                       {if $theme.ajaxVariantSwitch}data-ajax-select-variants="true"{else}data-auto-submit="true"{/if}
                                                       {if !$sArticle.notification && !$option.selectable}disabled="disabled"{/if}
                                                       {if $option.selected && ($sArticle.notification || $option.selectable)}checked="checked"{/if} />
                                            {/block}

                                            {block name='frontend_detail_configurator_variant_group_option_label'}
                                                <label for="group[{$option.groupID}][{$option.optionID}]" class="option--label{if !$sArticle.notification && !$option.selectable} is--disabled{/if}">

                                                    {if $option.media}
                                                        {$media = $option.media}

                                                        {block name='frontend_detail_configurator_variant_group_option_label_image'}
                                                            <span class="image--element">
                                                                <span class="image--media">
                                                                    {if isset($media.thumbnails)}
                                                                        <img srcset="{$media.thumbnails[0].sourceSet}" src="{$media.thumbnails[0].source}" alt="{$option.optionname|escape}" />
                                                                    {else}
                                                                        <img src="{link file='frontend/_public/src/img/no-picture.jpg'}" alt="{$option.optionname|escape}">
                                                                    {/if}
                                                                </span>
                                                            </span>
                                                        {/block}
                                                    {else}
                                                        {block name='frontend_detail_configurator_variant_group_option_label_text'}
                                                            {$option.optionname}
                                                        {/block}
                                                    {/if}
                                                </label>
                                            {/block}
                                        </div>
                                    {/block}
                                {/foreach}
                            {/block}
                        </div>
                    {/block}
                {/foreach}
            </form>
        {/block}
    </div>
{/block}

{block name='frontend_detail_configurator_variant_reset'}
    {include file="frontend/detail/config_reset.tpl"}
{/block}
