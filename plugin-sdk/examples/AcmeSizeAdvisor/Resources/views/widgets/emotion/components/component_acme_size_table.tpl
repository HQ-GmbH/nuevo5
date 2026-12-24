{* SPDX-License-Identifier: MIT-0 *}
{* The table is readable without JavaScript. The form only appears once size-table.js can answer it. *}
{namespace name="widgets/acme_size_table"}
{block name="widgets_acme_size_table"}
    {if $Data.sizeTable.rows}
        <section class="acme-size-table" data-acme-size-table
                 data-match="{s name="Match"}{/s}"
                 data-no-match="{s name="NoMatch"}{/s}"
                 data-empty="{s name="Empty"}{/s}">
            {if $Data.headline}
                <h2 class="acme-size-table--headline">{$Data.headline|escapeHtml}</h2>
            {/if}

            {block name="widgets_acme_size_table_form"}
                <form class="acme-size-table--form" novalidate hidden>
                    <p><strong>{s name="AdviceTitle"}{/s}</strong> {s name="Privacy"}{/s}</p>
                    <label>{s name="Chest"}{/s} {s name="Centimetres"}{/s} <input type="number" name="chest" min="1" max="300" inputmode="numeric"></label>
                    <label>{s name="Waist"}{/s} {s name="Centimetres"}{/s} <input type="number" name="waist" min="1" max="300" inputmode="numeric"></label>
                    <label>{s name="Hip"}{/s} {s name="Centimetres"}{/s} <input type="number" name="hip" min="1" max="300" inputmode="numeric"></label>
                    <button type="submit" class="btn is--primary">{s name="Submit"}{/s}</button>
                    <p class="acme-size-table--advice" role="status"></p>
                </form>
            {/block}

            {block name="widgets_acme_size_table_rows"}
                <table class="acme-size-table--rows">
                    <caption>{$Data.sizeTable.name|escapeHtml} ({s name="Centimetres"}{/s})</caption>
                    <thead>
                        <tr>
                            <th scope="col">{s name="Size"}{/s}</th>
                            <th scope="col">{s name="Chest"}{/s}</th>
                            <th scope="col">{s name="Waist"}{/s}</th>
                            <th scope="col">{s name="Hip"}{/s}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach $Data.sizeTable.rows as $row}
                            <tr data-size="{$row.size|escapeHtml}" data-chest="{$row.chest[1]}" data-waist="{$row.waist[1]}" data-hip="{$row.hip[1]}">
                                <th scope="row">{$row.size|escapeHtml}</th>
                                <td>{$row.chest[0]}–{$row.chest[1]}</td>
                                <td>{$row.waist[0]}–{$row.waist[1]}</td>
                                <td>{$row.hip[0]}–{$row.hip[1]}</td>
                            </tr>
                        {/foreach}
                    </tbody>
                </table>
            {/block}
        </section>
    {/if}
{/block}
