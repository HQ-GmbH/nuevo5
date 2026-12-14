{* nuevo5 test fixture for the plugin migration rules (tests/Unit/PluginMigration); test data.
   SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception *}
{extends file="parent:frontend/index/index.tpl"}

{block name="frontend_index_header"}
    {block_parent} {* expect: smarty5-block-parent-child *}
    {$smarty.block.parent}
    {php}echo 'x';{/php} {* expect: smarty-php-tag *}
    {include_php file="legacy.php"} {* expect: smarty-php-tag *}
    {if Shopware\Components\Fixture::ENABLED}{/if} {* expect: smarty-class-access *}
    {\N5FixtureLegacy\Components\Helper::render()} {* expect: smarty-class-access *}
    {$date = DateTime::createFromFormat('Y', '2026')}
    {$sArticle.price|currency}
    {config name='Fixture::value'}
    {* {php} and Foo::bar inside a comment are no finding *}
    {literal}<script>var a = { b: Foo::bar };</script>{/literal}
    {$object->method()} {$object::CONSTANT}
{/block}
