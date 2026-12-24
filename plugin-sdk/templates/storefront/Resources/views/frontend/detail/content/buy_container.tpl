{* SPDX-License-Identifier: MIT-0 *}
{extends file="parent:frontend/detail/content/buy_container.tpl"}

{block name="frontend_detail_index_after_data" append}
    <div class="acme-example" data-acme-example hidden>
        <button type="button" class="btn" aria-expanded="false">{s name="Toggle" namespace="frontend/acme_example"}{/s}</button>
        <p data-acme-example-text hidden>{s name="Text" namespace="frontend/acme_example"}{/s}</p>
    </div>
{/block}
