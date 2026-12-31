# Plugins für nuevo5 entwickeln

*English version: [README.en.md](./README.en.md)*

Der Einstieg für Hersteller. Du brauchst einen Testshop mit nuevo5 und einen Texteditor. Stand: 31.12.2026, SDK-Version 1.0 (in Arbeit, bis zum ersten Release kann sich noch etwas ändern).

**Bitte nutze in neuen Plugins kein jQuery mehr**, sondern reines JavaScript oder Vue. Bestehende Plugins mit jQuery laufen weiter, dafür gibt es kein Enddatum.

## 1. Das kleinste Plugin

Fünf kleine Dateien, kein Build: Danach steht im neuen Backend unter „Inhalte“ eine eigene Seite.

```text
custom/plugins/AcmeHello/
  plugin.xml
  AcmeHello.php
  Resources/admin/
    extension.json
    index.js
    pages/hello.js
```

Kopiere [`plugin-sdk/examples/AcmeHello`](../../plugin-sdk/examples/AcmeHello) nach `custom/plugins/` oder lege die Dateien selbst an.

`plugin.xml` nennt Name und Version, `AcmeHello.php` macht den Ordner zu einem Plugin. Ordner, Datei, Namensraum und Klasse heißen gleich:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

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

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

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

`extension.json` sagt dem neuen Backend, dass es etwas zu laden gibt. Das Präfix beginnt mit Deinem Firmenkürzel und ändert sich nie mehr:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeHello/Resources/admin/extension.json -->
```json
{
  "sdk": "1.0",
  "prefix": "acme-hello",
  "entry": "index.js"
}
```

`index.js` meldet die Seite an, `pages/hello.js` zeigt sie. Vue kommt vom Backend:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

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

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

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

Einschalten, im Ordner des Shops:

```bash
bin/console sw:plugin:refresh
bin/console sw:plugin:install --activate --clear-cache AcmeHello
bin/console nuevo5:extension:check AcmeHello
```

Melde Dich unter `/admin/` an: Die Seite steht im Menü unter „Inhalte“. Nach einer Änderung an einer dieser Dateien genügt es, die Seite im Browser neu zu laden. Änderungen an PHP und XML brauchen „Cache leeren“, ebenso Einschalten, Update und Ausschalten: Auf der Konsole erledigt das `--clear-cache`. Ohne ihn fehlen neue Routen (404) und Templates.

**Es erscheint nichts?** Der Prüfbefehl nennt Fehler in den Dateien, die Konsole des Browsers Fehler im Skript. Hängt das Backend, startet `/admin/?extensions=off` dieses Fenster ohne Plugins.

## 2. Wie es weitergeht

| Du willst … | Anleitung |
|---|---|
| Seiten, Menü, Reiter, Karten, Aktionen | [Oberfläche](oberflaeche.md) |
| Daten vom Server lesen und speichern, Rechte | [Admin-API: eigene Endpunkte](../admin-api/plugins.md) |
| Spalten und Aktionen in Listen | [Listen](listen.md) |
| eine Kachel auf der Startseite | [Kacheln](kacheln.md) |
| einen Bericht in den Auswertungen | [Berichte](../backend/reports.md#plugins-eigener-bericht) |
| auf Änderungen reagieren | [Ereignisse](ereignisse.md) |
| Status einer Bestellung oder Bestand ändern | [Status und Bestand](bestellung-bestand.md) |
| andere Systeme anbinden | [Webhooks](webhooks.md) |
| ein Element für Einkaufswelten | [Elemente](einkaufswelt-elemente.md) |
| eine Prüfung in der Systemprüfung | [Systemprüfung](systempruefung.md) |
| Zugangsdaten in eigenen Tabellen verschlüsseln | [Geheimnisse](geheimnisse.md) |
| JavaScript und Templates im Shop | [Storefront](storefront.md) |
| Belegvorlagen und PDF für Screenreader | [PDF-Belege](pdf-belege.md) |
| Vue-Dateien und TypeScript | [Mit Build](build.md) |
| lange Vorgänge im Hintergrund | [Hintergrundläufe](../backend/background-runs.md) |

Vor der Veröffentlichung: [Sicherheit](sicherheit.md) und [Versionen](version.md).

Was genau zugesagt ist, hält das [Abbild der Schnittstelle](../../plugin-sdk/api/README.md) fest. Wir versuchen, höchstens eine Änderung im Jahr zu gewährleisten, die Anpassungen an Plugins verlangt; eine Garantie ist das nicht.

## 3. Beispiel und Vorlagen

Alles unter `plugin-sdk/examples/` und `plugin-sdk/templates/` steht unter MIT-0: Du darfst es ohne Nennung übernehmen.

- [`AcmeSizeAdvisor`](../../plugin-sdk/examples/README.md) („Größenberater“) nutzt jeden Erweiterungspunkt einmal. Unsere Tests installieren es in einem Shop; was dort steht, funktioniert.
- [Vorlagen](../../plugin-sdk/templates/README.md) für Server, Backend mit Build und Storefront. Zusammen kopiert ergeben sie ein lauffähiges Plugin.

Bisherige Wege bleiben: Models, Ressourcen, Enlight-Ereignisse, Smarty-Blöcke und Plugins ohne `extension.json` funktionieren weiter.
