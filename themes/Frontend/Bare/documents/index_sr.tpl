{extends file="documents/index.tpl"}
{* Modified by the nuevo5 project (HQ GmbH and contributors)
   since 2026-12-23; see CHANGELOG.md and the Git history for details. *}

{block name="document_index_table_price"}
    {if $Document.netto != true && $Document.nettoPositions != true}
        <td align="right" width="10%" class="number">
            {($position.price*-1)|currency}
        </td>
        <td align="right" width="12%" class="number">
            {($position.amount*-1)|currency}
        </td>
    {else}
        <td align="right" width="10%" class="number">
            {($position.netto*-1)|currency}
        </td>
        <td align="right" width="12%" class="number">
            {($position.amount_netto*-1)|currency}
        </td>
    {/if}
{/block}
{block name="document_index_amount"}
<div id="amount">
      <table width="300px" cellpadding="0" cellspacing="0">
      <tbody>
      <tr>
        <td role="rowheader" align="right" width="100px" class="head">{s name="DocumentIndexTotalNet"}{/s}</td>
        <td align="right" width="200px" class="head">-{$Order._amountNetto|currency}</td>
      </tr>
      {if $Document.netto == false}
          {foreach from=$Order._tax key=key item=tax}
          <tr>
            <td role="rowheader" align="right">{s name="DocumentIndexTax"}{/s}</td>
            <td align="right">-{$tax|currency}</td>
          </tr>
          {/foreach}
      {/if}
      {if $Document.netto == false}
          <tr>
            <td role="rowheader" align="right"><b>{s name="DocumentIndexTotal"}{/s}</b></td>
            <td align="right"><b>-{$Order._amount|currency}</b></td>
          </tr>
      {else}
          <tr>
            <td role="rowheader" align="right"><b>{s name="DocumentIndexTotal"}{/s}</b></td>
            <td align="right"><b>-{$Order._amountNetto|currency}</b></td>
          </tr>
      {/if}
      </tbody>
      </table>
</div>
{/block}

{block name="document_index_head_bottom"}
    <h1>{s name="DocumentIndexCancelationNumber"}{/s}</h1>
    {* nuevo5: own number of the cancellation invoice, assigned while the e-invoice is enabled (Roadmap R3) *}
    {if $Document.id && $Document.id != $Document.bid}
        {* In one line with the page: the block has a fixed height, a further line would lie on the table *}
        {s name="DocumentIndexCancelationOwnNumber"}Stornorechnung Nr. {$Document.id}{/s} &ndash;
    {/if}
    {s name="DocumentIndexPageCounter"}{/s}
{/block}