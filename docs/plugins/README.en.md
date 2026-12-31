# Developing plugins for nuevo5

*German version: [README.md](./README.md)*

The starting point for vendors. You need a test shop with nuevo5 and a text editor. As of 31 December 2026, SDK version 1.0 (work in progress, details may still change until the first release).

**Please do not use jQuery in new plugins any more**; use plain JavaScript or Vue instead. Existing plugins with jQuery keep working; there is no end date for this.

## 1. The smallest plugin

Five small files, no build: afterwards the new backend has a page of your own under “Content”.

```text
custom/plugins/AcmeHello/
  plugin.xml
  AcmeHello.php
  Resources/admin/
    extension.json
    index.js
    pages/hello.js
```

Copy [`plugin-sdk/examples/AcmeHello`](../../plugin-sdk/examples/AcmeHello) to `custom/plugins/` or create the files yourself.

`plugin.xml` states the name and version, `AcmeHello.php` turns the folder into a plugin. Folder, file, namespace and class have the same name:

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeHello/plugin.xml -->
```xml
<?xml version="1.0" encoding="utf-8"?>
<!-- SPDX-License-Identifier: MIT-0 -->
<plugin>
    <label lang="de">Hallo Welt</label>
    <label lang="en">Hello world</label>
    <version>1.0.0</version>
    <author>Acme GmbH</author>
</plugin>
```

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeHello/AcmeHello.php -->
```php
<?php
// SPDX-License-Identifier: MIT-0

namespace AcmeHello;

use Shopware\Components\Plugin;

class AcmeHello extends Plugin
{
}
```

`extension.json` tells the new backend that there is something to load. The prefix starts with your company's abbreviation and never changes again:

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeHello/Resources/admin/extension.json -->
```json
{
  "sdk": "1.0",
  "prefix": "acme-hello",
  "entry": "index.js"
}
```

`index.js` registers the page, `pages/hello.js` displays it. Vue is provided by the backend:

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeHello/Resources/admin/index.js -->
```js
// SPDX-License-Identifier: MIT-0
export default function register(sdk) {
  sdk.texts({
    de: { title: 'Hallo Welt', text: 'Diese Seite kommt aus einem Plugin.', count: 'Geklickt: {number}' },
    en: { title: 'Hello world', text: 'This page comes from a plugin.', count: 'Clicked: {number}' },
  });

  sdk.pages.add({
    name: 'hello',
    path: '',
    title: 'title',
    menu: { area: 'content', label: 'title' },
    component: () => sdk.load('pages/hello.js'),
  });
}
```

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeHello/Resources/admin/pages/hello.js -->
```js
// SPDX-License-Identifier: MIT-0
export default function (sdk) {
  const { defineComponent, h, ref, resolveComponent } = sdk.vue;

  return defineComponent({
    setup() {
      const number = ref(0);

      return () => h('div', [
        h(sdk.ui.PageHeader, { title: sdk.t('title') }),
        h('p', { class: 'mb-4' }, sdk.t('text')),
        h(resolveComponent('VBtn'), { color: 'primary', onClick: () => { number.value += 1; } }, () => sdk.t('count', { number: number.value })),
      ]);
    },
  });
}
```

Activate it, in the folder of the shop:

```bash
bin/console sw:plugin:refresh
bin/console sw:plugin:install --activate --clear-cache AcmeHello
bin/console nuevo5:extension:check AcmeHello
```

Log in at `/admin/`: the page is in the menu under “Content”. After a change to one of these files, it is enough to reload the page in the browser. Changes to PHP and XML need “Clear cache”, and so do activating, updating and deactivating: on the console, `--clear-cache` does this. Without it, new routes (404) and templates are missing.

**Nothing appears?** The check command names errors in the files, the browser console names errors in the script. If the backend hangs, `/admin/?extensions=off` starts this window without plugins.

## 2. Next steps

| You want … | Guide (in German) |
|---|---|
| pages, menu, tabs, cards, actions | [User interface](oberflaeche.md) |
| to read data from the server and save it, permissions | [Admin API: your own endpoints](../admin-api/plugins.md) |
| columns and actions in lists | [Lists](listen.md) |
| a tile on the start page | [Tiles](kacheln.md) |
| a report under “Analytics” | [Reports](../backend/reports.md#plugins-eigener-bericht) |
| to react to changes | [Events](ereignisse.md) |
| to change the status of an order or the stock | [Status and stock](bestellung-bestand.md) |
| to connect other systems | [Webhooks](webhooks.md) |
| an element for shopping worlds | [Elements](einkaufswelt-elemente.md) |
| a check in the system check | [System check](systempruefung.md) |
| to encrypt credentials in your own tables | [Secrets](geheimnisse.md) |
| JavaScript and templates in the shop | [Storefront](storefront.md) |
| document templates and PDFs for screen readers | [PDF documents](pdf-belege.md) |
| Vue files and TypeScript | [With a build](build.md) |
| long operations in the background | [Background runs](../backend/background-runs.md) |

Before you publish: [Security](sicherheit.md) and [Versions](version.md) (both in German).

What exactly is promised is recorded in the [snapshot of the interface](../../plugin-sdk/api/README.md) (in German). We try to ensure that there is at most one change a year that requires plugins to be adapted; this is not a guarantee.

## 3. Example and templates

Everything under `plugin-sdk/examples/` and `plugin-sdk/templates/` is licensed under MIT-0: you may use it without attribution.

- [`AcmeSizeAdvisor`](../../plugin-sdk/examples/README.md) (“Size advisor”, description in German) uses every extension point once. Our tests install it in a shop; what you find there works.
- [Templates](../../plugin-sdk/templates/README.md) (in German) for the server, the backend with a build, and the storefront. Copied together, they make a working plugin.

The existing approaches remain: models, resources, Enlight events, Smarty blocks and plugins without `extension.json` keep working.
