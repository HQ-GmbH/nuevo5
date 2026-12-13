{* nuevo5 – modified version of Shopware 5
   Copyright (c) 2026 HQ GmbH and contributors
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{extends file="parent:frontend/index/topbar-navigation.tpl"}

{* Conversion header above the top bar (theme configuration, tab "Conversion header"); existing blocks stay unchanged.
   Deliberately not on the top bar container block of frontend/index/index.tpl: checkout, register,
   error and minimal pages override that block to hide the top bar, and an append/prepend in a theme between Bare
   and these pages makes the top bar visible there again (tested with Smarty 3.1 and Smarty 4). This file is only included where the
   top bar is shown, so the conversion header is hidden together with it. *}
{block name='frontend_index_top_bar_main' prepend}
    {include file="frontend/index/nuevo5-usp-bar.tpl"}
{/block}
