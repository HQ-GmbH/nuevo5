{namespace name="backend/search/index"}

{block name="backend/search/index/result_total"}
    <div class="row articles">

        {block name="backend/search/index/result_header"}
            <div class="header">
                <div class="inner">
                    {s name="title/orders"}Orders{/s}:
                </div>
            </div>
        {/block}

        {block name="backend/search/index/result_content"}
            <div class="result-container">
                {foreach $searchResult.orders as $item}
                    <a onclick="openSearchResult('orders', {$item.id});return false;" href="#"{if $item@iteration is odd by 2} class="odd"{/if}>
                        <span class="name">{$item.number|escape:'html':'UTF-8':false}: {$item.orderStateName|truncate:30|escape:'html':'UTF-8':false} </span>
                        <span class="desc">{if $item.company}{$item.company|escape:'html':'UTF-8':false} {/if}{$item.firstname|escape:'html':'UTF-8':false} {$item.lastname|escape:'html':'UTF-8':false} {$item.street|escape:'html':'UTF-8':false} {$item.zipcode|escape:'html':'UTF-8':false} {$item.city|escape:'html':'UTF-8':false}</span>
                        <span class="desc">{$item.shopName|escape:'html':'UTF-8':false} / {$item.dispatchName|escape:'html':'UTF-8':false} / {$item.paymentName|escape:'html':'UTF-8':false}</span>
                        <span class="right">{$item.invoiceAmount|currency}</span>
                    </a>
                {/foreach}
            </div>
        {/block}
    </div>
{/block}
