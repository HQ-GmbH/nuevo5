/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 *
 * @category   Shopware
 * @package    PluginManager
 * @subpackage Account
 * @version    $Id$
 * @author shopware AG
 */
// {namespace name="backend/plugin_manager/translation"}

// {block name="backend/plugin_manager/view/account/upload"}
Ext.define('Shopware.apps.PluginManager.view.account.Upload', {
    cls: 'plugin-manager-upload-window',

    alias: 'widget.plugin-manager-upload-window',

    extend: 'Ext.window.Window',
    modal: true,

    header: false,

    layout: {
        type: 'vbox',
        align: 'stretch'
    },

    width: 500,
    height: 250,

    initComponent: function() {
        var me = this;

        me.items = me.createItems();

        me.dockedItems = [ me.createToolbar() ];
        me.callParent(arguments);
    },

    /**
     * nuevo5: plugins are uploaded on the page of the new backend, which checks the package and asks for the password
     */
    createItems: function() {
        return Ext.create('Ext.container.Container', {
            flex: 1,
            padding: 20,
            items: [{
                xtype: 'fieldset',
                cls: 'info',
                title: '{s name="upload_info_title"}Tip{/s}',
                html: '{s name="upload_info_text"}Plugins are uploaded in the new backend. It checks the ZIP file before anything changes and asks for your password. You may have to sign in there first. Afterwards, reload this list.{/s}'
            }]
        });
    },

    createToolbar: function() {
        var me = this;

        return Ext.create('Ext.toolbar.Toolbar', {
            dock: 'bottom',
            items: [{
                xtype: 'button',
                cls: 'secondary',
                text: '{s name="cancel"}Cancel{/s}',
                handler: function() {
                    me.destroy();
                }
            }, '->', {
                xtype: 'button',
                cls: 'primary',
                text: '{s name="upload_open"}Open upload page{/s}',
                handler: function() {
                    window.open('{$nuevo5PluginUploadUrl|escape:'javascript'}', '_blank');
                    me.destroy();
                }
            }]
        });
    }
});
// {/block}
