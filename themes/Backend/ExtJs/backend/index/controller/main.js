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
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 */

/**
 * SHOPWARE UI - Index Controller
 *
 * This file contains the index application which represents
 * the basic backend structure.
 */

//{namespace name="backend/index/controller/main"}
//{block name="backend/index/controller/main"}
Ext.define('Shopware.apps.Index.controller.Main', {
    extend: 'Ext.app.Controller',

    /**
     * Creates the necessary event listener for this
     * specific controller and opens a new Ext.window.Window
     * to display the subapplication
     *
     * @public
     * @return void
     */
    init: function() {
        var me = this,
            firstRunWizardStep = Ext.util.Cookies.get('firstRunWizardStep'),
            firstRunWizardEnabled = me.subApplication.firstRunWizardEnabled,
            biOverviewEnabled = me.subApplication.biOverviewEnabled,
            paypalSettingsEnabled = Ext.util.Cookies.get('paypalConfigurationPostponed');

        // nuevo5: compatibility mode of the new backend (C1c), only the requested module, no wizards
        if (me.subApplication.nuevo5Embed) {
            me.initBackendDesktop();
            me.startEmbeddedModule(me.subApplication.nuevo5Embed);

            return;
        }

        if (!firstRunWizardEnabled) {
            firstRunWizardStep = 0;
        } else if (Ext.isEmpty(firstRunWizardStep)) {
            firstRunWizardStep = firstRunWizardEnabled;
        }

        if (firstRunWizardStep > 0) {
            Ext.util.Cookies.set('firstRunWizardStep', firstRunWizardStep);

            Shopware.app.Application.addSubApplication({
                name: 'Shopware.apps.PluginManager',
                params: {
                    hidden: true
                }
            },
            undefined,
            function() {
                Shopware.app.Application.addSubApplication({
                    name: 'Shopware.apps.FirstRunWizard'
                });
            }
            );

        } else {
            me.initBackendDesktop();

            if (paypalSettingsEnabled) {
                try {
                    Ext.create('Shopware.apps.PaypalUnifiedSettings');
                } catch (exception) {
                    Shopware.Notification.createGrowlMessage('{s name="title/paypal_settings_unavailable"}{/s}', '{s name="content/paypal_settings_unavailable"}{/s}');

                    return;
                } finally {
                    Ext.util.Cookies.clear('paypalConfigurationPostponed');
                }

                Ext.Function.defer(function() {
                    Shopware.app.Application.addSubApplication({
                        name: 'Shopware.apps.PaypalUnifiedSettings',
                        action: 'index'
                    });
                }, 2000);
            }
        }
    },

    initBackendDesktop: function() {
        var me = this,
            mainApp = Shopware.app.Application,
            viewport = mainApp.viewport = Ext.create('Shopware.container.Viewport');

        /** Create our menu and footer */
        me.menu =  me.getView('Menu').create();
        me.footer = me.getView('Footer').create();

        viewport.add(me.menu);
        viewport.add(me.footer);

        me.addKeyboardEvents();
        me.checkLoginStatus();
    },

    /**
     * nuevo5: compatibility mode (docs/BACKEND-ARCHITEKTUR.md, C1c). The new backend shows this page in
     * a frame with "?nuevo5Embed=<menu entry id>": the own main menu is hidden (the new backend has
     * its menu), the taskbar stays for the windows of the module, and the module of the menu entry opens.
     *
     * @param { Object } embed - found (Boolean), handler (Function) if found
     */
    startEmbeddedModule: function(embed) {
        var me = this;

        Ext.getBody().addCls('nuevo5-embedded');
        me.menu.hide();
        Shopware.app.Application.viewport.doLayout();

        if (!embed.found || !Ext.isFunction(embed.handler)) {
            Ext.Msg.alert(
                '{s name="nuevo5_embed/not_found_title"}Module not available{/s}',
                '{s name="nuevo5_embed/not_found_text"}This module does not exist or your role is not allowed to open it.{/s}'
            );

            return;
        }

        embed.handler();
        me.startEmbedBridge();
    },

    /**
     * nuevo5: messages to the frame of the new backend (admin-app/src/legacyBridge.ts): "ready" after the module
     * started, "dirty" when a visible form has unsaved changes, "toast" for each growl message and "session-expired"
     * when a request is answered with 401. Only to the own origin; the new backend checks origin and frame.
     */
    startEmbedBridge: function() {
        var me = this,
            lastDirty = false,
            originalGrowl;

        if (window.parent === window) {
            return;
        }

        me.postToHost({ type: 'ready' });

        // Unsaved changes: forms in visible windows of the module, checked every 1.5 seconds.
        window.setInterval(function() {
            var dirty = false;

            Ext.each(Ext.ComponentQuery.query('form'), function(form) {
                if (form.isVisible(true) && form.getForm && form.getForm().isDirty()) {
                    dirty = true;
                    return false;
                }
            });

            if (dirty !== lastDirty) {
                lastDirty = dirty;
                me.postToHost({ type: 'dirty', dirty: dirty });
            }
        }, 1500);

        if (Shopware.Notification && Ext.isFunction(Shopware.Notification.createGrowlMessage)) {
            originalGrowl = Shopware.Notification.createGrowlMessage;
            Shopware.Notification.createGrowlMessage = function(title, text) {
                me.postToHost({ type: 'toast', title: String(title || ''), text: String(text || '') });

                return originalGrowl.apply(this, arguments);
            };
        }

        Ext.Ajax.on('requestexception', function(connection, response) {
            if (response && response.status === 401) {
                me.postToHost({ type: 'session-expired' });
            }
        });
    },

    /**
     * nuevo5: sends a message of the compatibility mode to the frame of the new backend (same origin only).
     *
     * @param { Object } message
     */
    postToHost: function(message) {
        try {
            window.parent.postMessage(Ext.apply({ source: 'nuevo5-legacy' }, message), window.location.origin);
        } catch (e) {
            // The frame of another origin or no parent: nothing to report.
        }
    },

    /**
     * This method provides experimental support
     * for shortcuts in the Shopware Backend.
     *
     * @return void
     */
    addKeyboardEvents: function() {
        var me = this, map,
            msg = Shopware.Notification;

        map = new Ext.util.KeyMap(document, [
            /*{if {acl_is_allowed privilege=read resource=article}}*/
            // New article - CTRL + ALT + N
            {
                key: 'n',
                ctrl: true,
                alt: true,
                fn: function() {
                    msg.createGrowlMessage('{s name="title/key_pressed"}{/s}', '{s name="content/article_open"}{/s}');
                    openNewModule('Shopware.apps.Article', {
                        params: {
                            articleId: null
                        }
                    });
                }
            },
            /*{/if}*/

            /*{if {acl_is_allowed privilege=read resource=articlelist}}*/
            // Article overview - CTRL + ALT + O
            {
                key: "o",
                ctrl: true,
                alt: true,
                fn: function(){
                    msg.createGrowlMessage('{s name="title/key_pressed"}{/s}', '{s name="content/article_overview_open"}Article overview module will be opened.{/s}');
                    openNewModule('Shopware.apps.ArticleList');
                }
            },
            /*{/if}*/

            /*{if {acl_is_allowed privilege=read resource=order}}*/
            // Order overview - CTRL + ALT + B
            {
                key: "b",
                ctrl: true,
                alt: true,
                fn: function() {
                    msg.createGrowlMessage('{s name="title/key_pressed"}{/s}', '{s name="content/order_open"}{/s}');
                    openNewModule('Shopware.apps.Order');
                }
            },
            /*{/if}*/

            /*{if {acl_is_allowed privilege=read resource=customer}}*/
            // Order overview - CTRL + ALT + K
            {
                key: "k",
                ctrl: true,
                alt: true,
                fn: function(){
                    msg.createGrowlMessage('{s name="title/key_pressed"}{/s}', '{s name="content/customer_open"}{/s}');
                    openNewModule('Shopware.apps.Customer');
                }
            },
            /*{/if}*/

            // Keymap Overview - CTRL + ALT + H
            {
                key: 'h',
                ctrl: true,
                alt: true,
                fn: function() {
                    createKeyNavOverlay();
                }
            },

            /*{if {acl_is_allowed privilege=read resource=pluginmanager}}*/
            // Plugin Manager - CTRL + ALT + P
            {
                key: 'p',
                ctrl: true,
                alt: true,
                fn: function() {
                    msg.createGrowlMessage('{s name="title/key_pressed"}{/s}', '{s name="content/plugin_open"}{/s}');
                    openNewModule('Shopware.apps.PluginManager');
                }
            },
            /*{/if}*/

            /*{if {acl_is_allowed privilege=clear resource=performance}}*/
            // Cache Manager - CTRL + ALT + TFX
            {
                key: 'tfx',
                ctrl: true,
                alt: true,
                handler: function(keyCode, e) {
                    switch (keyCode) {
                        // Frontend Cache - CTRL + ALT + F
                        case 70: var action = 'Frontend'; break;
                        // Template Cache - CTRL + ALT + T
                        case 84: var action = 'Template'; break;
                        // Config Cache - CTRL + ALT + X
                        case 88: var action = 'Config'; break;
                        default: return;
                    }
                    Shopware.app.Application.addSubApplication({
                        name: 'Shopware.apps.Performance',
                        action: action
                    });
                }
            }
            /*{/if}*/
        ]);
    },

    /**
     * Helper method which checks every 30 seconds wether the user is logged in.
     *
     * @private
     * @return void
     */
    checkLoginStatus: function () {
        Ext.TaskManager.start({
            interval: 30000,
            run: function () {
                Ext.Ajax.request({
                    url: '{url controller=login action=getLoginStatus}',
                    success: function(response) {
                        var json = Ext.decode(response.responseText);

                        if (!json.success) {
                            window.location.href = '{url controller=index}';
                        }
                    },
                    failure: function() {
                        window.location.href = '{url controller=index}';
                    }
                });
            }
        });
    }
});

Ext.define('Shopware.apps.Index.view.Main', {
    extend: 'Ext.panel.Panel',
    alias: 'widget.index-desktoppanel',
    cls: 'main-backend-holder',
    height: '100%',
    width: '100%',
    border: false,
    plain: true,
    frame: false,
    region: 'center',
    layout: 'fit',
    bodyStyle: 'background: transparent'
});

/**
 * Wrapper methods which allows to open deprecated
 * modules in the new ExtJS 4 structure.
 *
 * Note that this method is only an alias and isn't
 * needed for new modules. New modules will be loaded
 * with the method Shopware.app.Application.addSubApplication
 * or the shorthand openNewModule()
 *
 * @param [string] module - the module to load
 * @param [boolean] forceNewWindow - has no impact
 * @param [object] requestConfig - additional params which will passed to the module
 * @return void
 */
loadSkeleton = function(module, forceNewWindow, requestConfig) {

    var options = { };
    options.name = 'Shopware.apps.Deprecated';
    options.moduleName = module;
    options.requestConfig = requestConfig || {};

    Shopware.app.Application.addSubApplication(options);
};

/**
 * Wrapper method which loads newer modules. This method
 * is mostly used by backend modules which are shipped
 * within a plugin
 *
 * @param [string] controller - the controllername to load
 * @return void
 */
openAction = function(controller, action) {
    var options =  {};
    options.name = 'Shopware.apps.Deprecated';
    options.controllerName = controller;
    options.actionName = action;
    Shopware.app.Application.addSubApplication(options);
};

/**
 * Initialize a new sub application. This method
 * will be used in the future to load new
 * backend modules
 *
 * @param [string] subapp - the complete name of the controller
 * @param [object] options - additional options
 * @return void
 *
 * @example openModule('Shopware.apps.Auth')
 */
openNewModule = function(subapp, options) {
    options = options || { };
    options.name = subapp;
    Shopware.app.Application.addSubApplication(options);
};

createKeyNavOverlay = function() {
    var store = Ext.create('Ext.data.Store', {
            fields: [ 'name', 'key', 'alt', 'ctrl' ],
            data: [
                /*{if {acl_is_allowed privilege=read resource=article}}*/
                { name: '{s name="title/article"}Article{/s}', key: 'n', alt: true, ctrl: true },
                /*{/if}*/
                /*{if {acl_is_allowed privilege=read resource=articlelist}}*/
                { name: '{s name="title/article_overview"}Article overview{/s}', key: 'o', alt: true, ctrl: true },
                /*{/if}*/
                /*{if {acl_is_allowed privilege=read resource=order}}*/
                { name: '{s name="title/order"}Order{/s}', key: 'b', alt: true, ctrl: true },
                /*{/if}*/
                /*{if {acl_is_allowed privilege=read resource=customer}}*/
                { name: '{s name="title/customer"}Customer{/s}', key: 'k', alt: true, ctrl: true },
                /*{/if}*/
                /*{if {acl_is_allowed privilege=read resource=pluginmanager}}*/
                { name: '{s name="title/plugin_manager"}Plugin manager{/s}', key: 'p', alt: true, ctrl: true },
                /*{/if}*/
                /*{if {acl_is_allowed privilege=clear resource=performance}}*/
                { name: '{s name="title/cache_template"}Clear template cache{/s}', key: 't', alt: true, ctrl: true },
                { name: '{s name="title/cache_config"}Clear config cache{/s}', key: 'x', alt: true, ctrl: true },
                { name: '{s name="title/cache_frontend"}Clear shop cache{/s}', key: 'f', alt: true, ctrl: true }
                /*{/if}*/
            ]
        }),
        tpl = new Ext.XTemplate(
            '{literal}<tpl for=".">',
            '<div class="row">',
            '<span class="title">{name}:</span>',
            '<div class="keys">',

            // Ctrl key
            '<tpl if="ctrl === true">',
            '<span class="sprite-key_ctrl_alternative">ctrl</span>',
            '</tpl>',

            // Alt key
            '<tpl if="alt === true">',
            '<span class="key_sep">+</span>',
            '<span class="sprite-key_alt_alternative">alt</span>',
            '</tpl>',

            // Output the actual key
            '<span class="key_sep">+</span>',
            '<span class="sprite-key_{key}">{key}</span>',
            '</div>',
            '</div>',
            '</tpl>{/literal}'
        ),
        emptyTpl = '<span class="no-shortcuts">{s name="shortcuts/no_shortcuts_acl"}Due to your permissions, there are no shortcuts available{/s}</span>',
        itemCount = store.totalCount,
        dataView = Ext.create('Ext.view.View', {
            store: store,
            tpl: itemCount ? tpl : emptyTpl
        });

    var win = Ext.create('Ext.window.Window', {
        modal: true,
        layout: 'fit',
        title: '{s name="title/keyboard_shortcuts"}Keyboard shortcuts{/s}',
        width: 500,
        height: 400,
        bodyPadding: 20,
        autoScroll: true,
        cls: Ext.baseCSSPrefix + 'shortcut-overlay',
        items: [ dataView ]
    });
    win.show();
};

/**
 * Proxy method which opens up the specific module
 * if the user clicks on an entry in the search result.
 *
 * @public
 * @param [string] module - Name of the module
 * @param [integer] id - id of the item
 * @return [boolean]
 */
openSearchResult = function(module, id) {
    // Force the id to be an integer
    id = ~~(1 * id);

    // Hide search drop down
    Ext.defer(function() {
        Shopware.searchField.searchDropDown.hide();
    }, 100);

    switch (module) {
        case 'articles':
            Shopware.app.Application.addSubApplication({
                name: 'Shopware.apps.Article',
                action: 'detail',
                params: {
                    articleId: id
                }
            });
            break;
        case 'customers':
            Shopware.app.Application.addSubApplication({
                name: 'Shopware.apps.Customer',
                action: 'detail',
                params: {
                    customerId: id
                }
            });
            break;
        case 'orders':
            Shopware.app.Application.addSubApplication({
                name: 'Shopware.apps.Order',
                params: {
                    orderId: id
                }
            });
            break;
        default:
            break;
    }
    return false;
};

/**
 * Proxy method which just shows a growl like
 * message with the current version of Shopware.
 *
 * @public
 * @return void
 */
createShopwareVersionMessage = function() {

    var aboutWindow = Ext.create('Ext.window.Window', {
        autoShow: true,
        unstyled: true,
        baseCls: Ext.baseCSSPrefix + 'about-shopware',
        layout: 'border',
        width: 460,
        header: false,
        height: 430,
        resizable: false,
        closable: false,
        items: [{
            region: 'north',
            xtype: 'container',
            height: 126,
            cls: Ext.baseCSSPrefix + 'about-shopware-header-logo'
        }, {
            height: 35,
            xtype: 'container',
            region: 'south',
            cls: Ext.baseCSSPrefix + 'about-shopware-footer',
            html: '<a href="https://github.com/HQ-GmbH/nuevo5" target="_blank" rel="noopener">{s name="about/footer"}&copy; shopware AG and contributors &middot; Modifications &copy; HQ GmbH and contributors{/s}</a>'
        }, {
            xtype: 'container',
            region: 'center',
            padding: '15 75',
            autoScroll: true,
            cls: Ext.baseCSSPrefix + 'about-shopware-content',
            // nuevo5: appropriate legal notices according to AGPLv3 section 5 d and the source code
            // offer according to section 13. The former edition branch (editions under the proprietary license of
            // shopware AG) does not apply to this modified version.
            html: '<p>' +
                    '<strong>nuevo5{if $NUEVO5_VERSION} {$NUEVO5_VERSION}{/if}</strong>' +
                    '<span>Modified version of Shopware {$SHOPWARE_VERSION} {$SHOPWARE_VERSION_TEXT}, Build Rev {$SHOPWARE_REVISION}</span></p>' +
                    '<p><strong>License</strong><span>GNU Affero General Public License, version 3 (AGPL-3.0-only), with an additional permission for plugins under section 7. See the file license.txt or <a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener">gnu.org/licenses/agpl-3.0</a>.</span></p>' +
                    '<p><strong>No warranty</strong><span>This program is distributed WITHOUT ANY WARRANTY, to the extent permitted by applicable law; see sections 15 and 16 of the license. No support is included.</span></p>' +
                    '<p><strong>Copyright</strong><span>Shopware 5: &copy; shopware AG and contributors. Modifications: &copy; HQ GmbH and contributors, documented in CHANGELOG.md.</span></p>' +
                    '<p><strong>Source code</strong><span><a href="https://github.com/HQ-GmbH/nuevo5" target="_blank" rel="noopener">github.com/HQ-GmbH/nuevo5</a> (AGPLv3 section 13). If you modify this program, offer the source code of your version to its users.</span></p>' +
                    '<p><strong>Trademark</strong><span>&quot;Shopware&quot; is a registered trademark of shopware AG. This project is an independent open-source development based on Shopware 5 and not an official product of shopware AG.</span></p>' +

                    '<p><strong>nuevo5 uses the following components</strong></p>' +
                    '<p><strong>Enlight 2</strong><span>BSD License</span><span>&nbsp;Origin: shopware AG</span></p>' +
                    '<p><strong>Zend Framework</strong><span>New BSD License</span><span>&nbsp;Origin: Zend Technologies</span></p>' +
                    '<p><strong>ExtJS 4</strong><span>GPL v3 License</span><span>&nbsp;Origin: Sencha Corp.</span></p>' +
                    '<p>Ext JS is licensed under GPL v3. For extensions based on Ext JS, see engine/Library/ExtJs/license.txt. Further third-party notices: THIRD-PARTY-NOTICES.md.</p>' +
                    '<p><strong>Doctrine 2</strong><span>MIT License</span><span>&nbsp;Origin: http://www.doctrine-project.org/</span></p>' +
                    '<p><strong>TinyMCE 3</strong><span>LGPL 2.1 License</span><span>&nbsp;Origin: Moxiecode Systems AB.</span></p>' +
                    '<p><strong>Symfony 4</strong><span>MIT License</span><span>&nbsp;Origin: SensioLabs</span></p>' +
                    '<p><strong>Smarty 3</strong><span>LGPL 2.1 License</span><span>&nbsp;Origin: New Digital Group, Inc.</span></p>' +
                    '<p><strong>Ace</strong><span>BSD License</span><span>&nbsp;Origin: https://ace.c9.io/</span></p>' +
                    '<p><strong>Dompdf</strong><span>LGPL 2.1 License</span><span>&nbsp;Origin: https://github.com/dompdf/dompdf</span></p>' +
                    '<p><strong>FPDF</strong><span>MIT License</span><span>&nbsp;Origin: http://www.fpdf.org/</span></p>' +
                    '<p><strong>FPDI</strong><span>MIT License</span><span>&nbsp;Origin: https://www.setasign.com/products/fpdi/about</span></p>' +
                    '<p><strong>Guzzle</strong><span>MIT License</span><span>&nbsp;Origin: http://guzzlephp.org</span></p>' +
                    '<p><strong>Less.php</strong><span>Apache-2.0</span><span>&nbsp;Origin: https://github.com/wikimedia/less.php</span></p>' +
                    '<p><strong>Monolog</strong><span>MIT License</span><span>&nbsp;Origin: https://github.com/Seldaek/monolog</span></p>' +
                    '<p><strong>ElasticSearch</strong><span>LGPL License</span><span>&nbsp;Origin: https://github.com/elastic/elasticsearch-php</span></p>' +
                    '<p><strong>ongr/elasticsearch-dsl</strong><span>License</span><span>&nbsp;Origin: https://github.com/ongr-io/ElasticsearchDSL</span></p>' +
                    '<p><strong>egulias/email-validator</strong><span>MIT License</span><span>&nbsp;Origin: https://github.com/egulias/EmailValidator</span></p>' +
                    '<p><strong>Flysystem</strong><span>MIT License</span><span>&nbsp;Origin: http://flysystem.thephpleague.com</span></p>' +
                    '<p><strong>paragonie/random_compat</strong><span>MIT License</span><span>&nbsp;Origin: https://github.com/paragonie/random_compat</span></p>' +
                    '<p><strong>beberlei/assert</strong><span>License</span><span>&nbsp;Origin: https://github.com/beberlei/assert</span></p>' +
                "</p>"
        }]
    });

    // Add event listener method closes the about window
    Ext.getBody().on('click', function() {
        this.destroy();
    }, aboutWindow, {
        single: true
    });
};
//{/block}
