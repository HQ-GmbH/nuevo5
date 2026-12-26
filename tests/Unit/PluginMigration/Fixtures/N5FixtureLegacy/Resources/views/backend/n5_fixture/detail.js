// nuevo5 test fixture for the plugin migration rules (tests/Unit/PluginMigration); not executed, only read.
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
window.open('{url controller=Order action=createDocument}?orderId=1'); // expect: nuevo5-document-link
window.open('{url controller=Order action=createDocument}?orderId=1&preview=1');
Ext.Ajax.request({ url: '{url controller=Order action=createDocument}' });
