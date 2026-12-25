{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-25; see CHANGELOG.md and the Git history for details. *}
<div class="dispatch--method-list panel has--border is--rounded block">

    {block name='frontend_checkout_shipping_headline'}
        <h3 id="dispatch--method-headline" class="dispatch--method-headline panel--title is--underline">{s namespace='frontend/checkout/shipping_payment' name='ChangeShippingTitle'}{/s}</h3>
    {/block}

    {block name='frontend_checkout_shipping_content'}
        <div class="panel--body is--wide block-group" role="radiogroup" aria-labelledby="dispatch--method-headline">
            {foreach $sDispatches as $dispatch}
                {block name="frontend_checkout_dispatch_container"}
                    <div class="dispatch--method{if $dispatch@last} method_last{else} method{/if} block">

                        {* Radio Button *}
                        {block name='frontend_checkout_dispatch_shipping_input_radio'}
                            <div class="method--input">
                                <input type="radio" id="confirm_dispatch{$dispatch.id}" class="radio auto_submit" value="{$dispatch.id}" name="sDispatch"{if $dispatch.description} aria-describedby="confirm_dispatch{$dispatch.id}--description"{/if}{if $dispatch.id eq $sDispatch.id} checked="checked"{/if} />
                            </div>
                        {/block}

                        {* Method Name *}
                        {block name='frontend_checkout_dispatch_shipping_input_label'}
                            <div class="method--label is--first">
                                <label class="method--name is--strong" for="confirm_dispatch{$dispatch.id}">{$dispatch.name}</label>
                            </div>
                        {/block}

                        {* Method Description *}
                        {block name='frontend_checkout_shipping_fieldset_description'}
                            {if $dispatch.description}
                                <div id="confirm_dispatch{$dispatch.id}--description" class="method--description">
                                    {$dispatch.description}
                                </div>
                            {/if}
                        {/block}
                    </div>
                {/block}
            {/foreach}

            {* Actions *}
            {block name="frontend_checkout_shipping_action_buttons"}
                <input type="hidden" class="agb-checkbox" name="sAGB" value="{if $sAGBChecked}1{else}0{/if}" />
            {/block}
        </div>
    {/block}
</div>