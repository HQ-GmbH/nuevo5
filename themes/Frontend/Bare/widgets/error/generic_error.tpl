{* Error of a widget. Empty, because it can end up in the middle of a page (ESI); the status code tells what happened. *}
{if $exception}{include file='frontend/error/exception.tpl'}{/if}
