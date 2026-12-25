{namespace name="backend/search/index"}

{block name="backend/search/index/result_total"}
    <div class="row customers">

        {block name="backend/search/index/result_header"}
            <div class="header">
                <div class="inner">
                    {s name="title/customers"}Customers{/s}:
                </div>
            </div>
        {/block}

        {block name="backend/search/index/result_content"}
            <div class="result-container">
                {foreach $searchResult.customers as $item}
                    <a onclick="openSearchResult('customers', {$item.id});return false;" href="#"{if $item@iteration is odd by 2} class="odd"{/if}>
                        <span class="name">
                            {if $item.company}{$item.company|escape:'html':'UTF-8':false} {/if}{$item.firstname|escape:'html':'UTF-8':false} {$item.lastname|escape:'html':'UTF-8':false}
                        </span>

                        <span class="desc">
                            {$item.street|escape:'html':'UTF-8':false} {$item.zipcode|escape:'html':'UTF-8':false} {$item.city|escape:'html':'UTF-8':false}
                        </span>

                        <span class="right">{$item.number|escape:'html':'UTF-8':false}</span>
                    </a>
                {/foreach}
            </div>
        {/block}
    </div>
{/block}
