{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-23; see CHANGELOG.md and the Git history for details. *}<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="content-type" content="text/html; utf-8">
<meta name="author" content=""/>
<meta name="copyright" content="" />

<title></title>
<style type="text/css">
{block name="document_index_css"}
body {
    {$Containers.Body.style}
}

div#head_logo {
    {$Containers.Logo.style}
}

div#head_sender {
    {$Containers.Header_Recipient.style}
}

div#header {
    {$Containers.Header.style}
}

div#head_left {
    {$Containers.Header_Box_Left.style}
}

div#head_right {
    {$Containers.Header_Box_Right.style}
}

div#head_bottom {
    {$Containers.Header_Box_Bottom.style}
}

div#content {
    {$Containers.Content.style}
}

td {
    {$Containers.Td.style}
}

{* nuevo5: space between the columns, whose headings touched each other; long names wrap instead of pushing the others
   together. Only with the shipped style of the cells: documents with own CSS stay as they are. The space is on the side
   the text is not aligned to, so own templates that replace single cells stay in line with the headings. *}
{if $Containers.Td.style|default:''|regex_replace:'/\s+/':'' == 'white-space:nowrap;padding:5px0;'}
td.number {
    padding-left: 3mm;
}

td.position,
td.articleid {
    padding-right: 2mm;
}

td.description {
    white-space: normal;
}
{/if}

td.name {
    {$Containers.Td_Name.style}
}

td.line {
    {$Containers.Td_Line.style}
}

td.head  {
    {$Containers.Td_Head.style}
}

#footer {
    {$Containers.Footer.style}
}

#amount {
    {$Containers.Content_Amount.style}
}

#sender {
    {$Containers.Header_Sender.style}
}

#info {
    {$Containers.Content_Info.style}
}
{/block}
</style>
</head>

<body>
{block name="document_index_body"}
{foreach from=$Pages item=positions name="pagingLoop" key=page}

    {* @Deprecated: Wrong variable will be removed in next major release *}
    {$postions = $positions}

    {* nuevo5: what the first page already says is not read out again on the following pages *}
    {$nuevo5Repeated = ''}
    {if !$smarty.foreach.pagingLoop.first}{$nuevo5Repeated = ' aria-hidden="true"'}{/if}

    {block name="document_index_head_logo"}
        <div id="head_logo"{$nuevo5Repeated}>
            {$Containers.Logo.value}
        </div>
    {/block}
    {block name="document_index_head_wrapper"}
        <div id="header">
            {block name="document_index_head_left_wrapper"}
                <div id="head_left">
                {if $smarty.foreach.pagingLoop.first}
                    {block name="document_index_selectAdress"}
                        {assign var="address" value="billing"}
                    {/block}
                    <div id="head_sender">
                        {block name="document_index_address"}
                            {block name="document_index_address_sender"}
                                <p class="sender">{$Containers.Header_Sender.value}</p>
                            {/block}
                            {block name="document_index_address_base"}
                                {if $User.$address.company}{$User.$address.company|escape:'html':'UTF-8':false}<br />{/if}
                                {if $User.$address.department}{$User.$address.department|escape:'html':'UTF-8':false}<br />{/if}
                                {if {config name="shopSalutationRequired"} && $User.$address.salutation !== 'not_defined'}{$User.$address.salutation|salutation}{/if}
                                {if {config name="displayprofiletitle"}}
                                    {$User.$address.title|escape:'html':'UTF-8':false}<br/>
                                {/if}
                                {$User.$address.firstname|escape:'html':'UTF-8':false} {$User.$address.lastname|escape:'html':'UTF-8':false}<br />
                                {$User.$address.street|escape:'html':'UTF-8':false}<br />
                            {/block}
                            {block name="document_index_address_additionalAddressLines"}
                                {if {config name="showAdditionAddressLine1"}}
                                    {$User.$address.additional_address_line1|escape:'html':'UTF-8':false}<br />
                                {/if}
                                {if {config name="showAdditionAddressLine2"}}
                                    {$User.$address.additional_address_line2|escape:'html':'UTF-8':false}<br />
                                {/if}
                            {/block}
                            {block name="document_index_address_cityZip"}
                                {if {config name="showZipBeforeCity"}}
                                    {$User.$address.zipcode|escape:'html':'UTF-8':false} {$User.$address.city|escape:'html':'UTF-8':false}<br />
                                {else}
                                    {$User.$address.city|escape:'html':'UTF-8':false} {$User.$address.zipcode|escape:'html':'UTF-8':false}<br />
                                {/if}
                            {/block}
                            {block name="document_index_address_countryData"}
                                {if $User.$address.state.shortcode|default:''}{$User.$address.state.shortcode|escape:'html':'UTF-8':false} - {/if}{$User.$address.country.countryen|escape:'html':'UTF-8':false}<br />
                            {/block}
                        {/block}
                    </div>
                {/if}
                </div>
            {/block}
            {block name="document_index_head_right_wrapper"}
                <div id="head_right"{$nuevo5Repeated}>
                        <strong>
                        {block name="document_index_head_right"}
                            {$Containers.Header_Box_Right.value}
                            {s name="DocumentIndexCustomerID"}{/s} {$User.billing.customernumber|default:''|string_format:"%06d"}<br />
                            {if $User.billing.ustid}
                            {s name="DocumentIndexUstID"}{/s} {$User.billing.ustid|replace:" ":""|replace:"-":""|escape:'html':'UTF-8':false}<br />
                            {/if}
                            {s name="DocumentIndexOrderID"}{/s} {$Order._order.ordernumber}<br />
                            {s name="DocumentIndexDate"}{/s} {$Document.date}<br />
                            {if $Document.deliveryDate}{s name="DocumentIndexDeliveryDate"}{/s} {$Document.deliveryDate}<br />{/if}
                        {/block}
                        </strong>
                </div>
            {/block}
        </div>
    {/block}

    {block name="document_index_head_bottom_wrapper"}
        <div id="head_bottom" style="clear:both"{$nuevo5Repeated}>
            {block name="document_index_head_bottom"}
                <h1>{s name="DocumentIndexInvoiceNumber"}Rechnung Nr. {$Document.id}{/s}</h1>
                {s name="DocumentIndexPageCounter"}Seite {$page+1} von {$Pages|@count}{/s}
             {/block}
        </div>
    {/block}

    <div id="content">
        {block name="document_index_table_header"}
            <table cellpadding="0" cellspacing="0" width="100%">
            <tbody valign="top">
            <tr>
                {block name="document_index_table_head_pos"}
                    <td align="left" width="5%" role="columnheader" class="head position">
                        <strong>{s name="DocumentIndexHeadPosition"}{/s}</strong>
                    </td>
                {/block}
                {block name="document_index_table_head_nr"}
                    <td align="left" width="10%" role="columnheader" class="head articleid">
                        <strong>{s name="DocumentIndexHeadArticleID"}{/s}</strong>
                    </td>
                {/block}
                {block name="document_index_table_head_name"}
                    <td align="left" width="48%" role="columnheader" class="head description">
                        <strong>{s name="DocumentIndexHeadName"}{/s}</strong>
                    </td>
                {/block}
                {block name="document_index_table_head_quantity"}
                    <td align="right" width="5%" role="columnheader" class="head number">
                        <strong>{s name="DocumentIndexHeadQuantity"}{/s}</strong>
                    </td>
                {/block}
                {block name="document_index_table_head_tax"}
                    {if $Document.netto != true}
                        <td align="right" width="6%" role="columnheader" class="head number">
                            <strong>{s name="DocumentIndexHeadTax"}{/s}</strong>
                        </td>
                    {/if}
                {/block}
                {block name="document_index_table_head_price"}
                    {if $Document.netto != true && $Document.nettoPositions != true}
                        <td align="right" width="10%" role="columnheader" class="head number">
                            <strong>{s name="DocumentIndexHeadPrice"}{/s}</strong>
                        </td>
                        <td align="right" width="12%" role="columnheader" class="head number">
                            <strong>{s name="DocumentIndexHeadAmount"}{/s}</strong>
                        </td>
                    {else}
                         <td align="right" width="10%" role="columnheader" class="head number">
                            <strong>{s name="DocumentIndexHeadNet"}{/s}</strong>
                         </td>
                         <td align="right" width="12%" role="columnheader" class="head number">
                            <strong>{s name="DocumentIndexHeadNetAmount"}{/s}</strong>
                         </td>
                    {/if}
                {/block}
            </tr>
        {/block}
    {foreach from=$positions item=position key=number}
    {block name="document_index_table_each"}
    <tr>
        {block name="document_index_table_pos"}
            <td align="left" width="5%" valign="top" class="position">
                {$number+1}
            </td>
        {/block}
        {block name="document_index_table_nr"}
            <td align="left" width="10%" valign="top" class="articleid">
                {$position.articleordernumber|truncate:14:""|escape:'html':'UTF-8':false}
            </td>
        {/block}
        {block name="document_index_table_name"}
            <td align="left" width="48%" valign="top" class="description">
            {if $position.name == 'Versandkosten'}
                {s name="DocumentIndexPositionNameShippingCosts"}{$position.name}{/s}
            {else}
                {s name="DocumentIndexPositionNameDefault"}{$position.name|escape:'html':'UTF-8':false|replace:'&lt;br&gt;':'<br>'|replace:'&lt;br /&gt;':'<br />'|replace:'&lt;br/&gt;':'<br/>'|nl2br|wordwrap:65:"<br />\n"}{/s}
            {/if}
            </td>
        {/block}
        {block name="document_index_table_quantity"}
            <td align="right" width="5%" valign="top" class="number">
                {$position.quantity}
            </td>
        {/block}
        {block name="document_index_table_tax"}
            {if $Document.netto != true}
                <td align="right" width="6%" valign="top" class="number">
                    {$position.tax} %
                </td>
            {/if}
        {/block}
        {block name="document_index_table_price"}
            {if $Document.netto != true && $Document.nettoPositions != true}
                <td align="right" width="10%" valign="top" class="number">
                    {$position.price|currency}
                </td>
                <td align="right" width="12%" valign="top" class="number">
                    {$position.amount|currency}
                </td>
            {else}
                <td align="right" width="10%" valign="top" class="number">
                    {$position.netto|currency}
                </td>
                <td align="right" width="12%" valign="top" class="number">
                    {$position.amount_netto|currency}
                </td>
            {/if}
        {/block}
    </tr>
    {/block}
    {/foreach}
    </tbody>
    </table>
    </div>

    {if $smarty.foreach.pagingLoop.last}
        {block name="document_index_amount"}
            <div id="amount">
              <table width="300px" cellpadding="0" cellspacing="0">
              <tbody>
              <tr>
                <td role="rowheader" align="right" width="100px" class="head">{s name="DocumentIndexTotalNet"}{/s}</td>
                <td align="right" width="200px" class="head">{$Order._amountNetto|currency}</td>
              </tr>
              {if $Document.netto == false}
                  {foreach from=$Order._tax key=key item=tax}
                  <tr>
                    <td role="rowheader" align="right">{s name="DocumentIndexTax"}zzgl. {$key|tax}{/s}</td>
                    <td align="right">{$tax|currency}</td>
                  </tr>
                  {/foreach}
              {/if}
              {if $Document.netto == false}
                  <tr>
                    <td role="rowheader" align="right"><b>{s name="DocumentIndexTotal"}{/s}</b></td>
                    <td align="right"><b>{$Order._amount|currency}</b></td>
                  </tr>
              {else}
                  <tr>
                    <td role="rowheader" align="right"><b>{s name="DocumentIndexTotal"}{/s}</b></td>
                    <td align="right"><b>{$Order._amountNetto|currency}</b></td>
                  </tr>
              {/if}
              </tbody>
              </table>
            </div>
        {/block}
        {block name="document_index_info"}
            <div id="info">
            {* nuevo5: reverse charge notice (section 14a (5) UStG), only with the e-invoice settings (Roadmap R3) *}
            {block name="document_index_info_reverse_charge"}
                {if $Document.nuevo5ReverseChargeNotice}
                    <p style="font-weight:bold">{$Document.nuevo5ReverseChargeNotice|escape}</p>
                {/if}
            {/block}
            {block name="document_index_info_comment"}
                {if $Document.comment}
                    <div style="font-size:11px;color:#333;font-weight:bold">
                        {$Document.comment|replace:"€":"&euro;"}
                    </div>
                {/if}
            {/block}
            {block name="document_index_info_net"}
                {if $Document.netto == true}
                <p>{s name="DocumentIndexAdviceNet"}{/s}</p>
                {/if}
                <p>{s name="DocumentIndexSelectedPayment"}{/s} {$Order._payment.description}</p>
            {/block}
            {block name="document_index_info_voucher"}
                {if $Document.voucher}
                    <div style="font-size:11px;color:#333;">
                    {s name="DocumentIndexVoucher"}
                        Für den nächsten Einkauf schenken wir Ihnen einen {$Document.voucher.value} {$Document.voucher.prefix} Gutschein
                        mit dem Code "{$Document.voucher.code}".<br />
                    {/s}
                    </div>
                {/if}
            {/block}
            {block name="document_index_info_ordercomment"}
                {if $Order._order.customercomment}
                    <div style="font-size:11px;color:#333;">
                        {s name="DocumentIndexComment"}{/s}
                        {$Order._order.customercomment|escape:'html':'UTF-8':false|replace:"€":"&euro;"}
                    </div>
                {/if}
            {/block}
            {block name="document_index_info_dispatch"}
                {if $Order._dispatch.name}
                    <p>
                        {s name="DocumentIndexSelectedDispatch"}{/s}
                        {$Order._dispatch.name}
                    </p>
                {/if}
            {/block}

                {$Containers.Content_Info.value}
            {block name="document_index_info_currency"}
                {if $Order._currency.factor != 1}{s name="DocumentIndexCurrency"}
                    <br>Euro Umrechnungsfaktor: {$Order._currency.factor|replace:".":","}
                    {/s}
                {/if}
            {/block}
            </div>
        {/block}
    {/if}

    {block name="document_index_footer"}
        <div id="footer"{$nuevo5Repeated}>
        {$Containers.Footer.value}
        </div>
        {if !$smarty.foreach.pagingLoop.last}
            <pagebreak />
        {/if}
    {/block}
{/foreach}
{/block}
</body>
</html>
