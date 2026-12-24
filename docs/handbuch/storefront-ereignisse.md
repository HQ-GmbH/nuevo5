<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# JavaScript in Storefront-Plugins: Ereignisse ohne jQuery

Stand: 24.12.2026 · Für alle, die Plugins oder Themes mit eigenem JavaScript für die Storefront schreiben.

*English summary at the end.*

> [!IMPORTANT]
> **Bitte nutze in neuen Plugins kein jQuery mehr, sondern reines JavaScript oder Vue. nuevo5 stellt den Shop nach Version 1.0 schrittweise auf Vue um. Bestehende Plugins mit jQuery laufen weiter.**

Das Theme meldet Änderungen der Seite als native Ereignisse auf `document`. Sie brauchen kein jQuery und bleiben, wenn jQuery eines Tages entfällt. Die bisherigen Ereignisse über `$.publish` gibt es weiter, mit denselben Namen.

## Ereignisse

Jedes Ereignis ist ein `CustomEvent` mit dem Präfix `nuevo5:`. In `event.detail` stehen nur einfache Werte und DOM-Elemente, nie jQuery-Objekte oder Bausteine des Themes.

| Ereignis | Wann | `detail` |
|---|---|---|
| `nuevo5:before-replace` | Der Inhalt von `element` wird gleich ausgetauscht oder geleert und ist noch da. Hier eigene Teile abbauen. | `element`, `area` |
| `nuevo5:after-replace` | Der neue Inhalt steht in der Seite, das Theme ist mit seinen Bausteinen fertig. Hier eigene Teile aufbauen. | `element`, `area` |
| `nuevo5:cart-changed` | Der Warenkorb wurde ohne neuen Seitenaufruf geändert. Bei `shipping` wird die Anzeige danach noch nachgeladen, siehe `after-replace`. | `reason`: `add` (Artikel hinzugefügt), `remove` (Position im Off-Canvas-Warenkorb gelöscht) oder `shipping` (Land oder Versandart im Versandkostenrechner) |
| `nuevo5:payment-changed` | Auf der Zahlungsseite ist nach der Antwort des Servers eine andere Zahlungsart gewählt. | `id`, `previousId` (Zeichenkette oder `null`) |
| `nuevo5:shipping-changed` | Ebenso für die Versandart, auch wenn sie sich durch die Zahlungsart geändert hat. | `id`, `previousId` (Zeichenkette oder `null`) |
| `nuevo5:variant-changed` | Auf der Artikelseite wurde eine andere Variante geladen. | `orderNumber` |
| `nuevo5:listing-changed` | Das Listing wurde gefiltert, sortiert oder ergänzt. | `element`, `mode`: `replace`, `append` oder `prepend`, `totalCount` |
| `nuevo5:dialog-opened` | Ein Off-Canvas-Menü oder ein modales Fenster wurde geöffnet. Der Inhalt kann danach noch nachgeladen werden, siehe `after-replace`. | `element`, `type`: `off-canvas` oder `modal` |
| `nuevo5:dialog-closed` | Es wurde geschlossen. | `element`, `type` |

`area` nennt den Bereich: `cart` (Off-Canvas- oder aufklappender Warenkorb), `shipping-payment` (Zahlungsseite), `product` und `product-description` (Artikelseite), `listing`, `emotion` (Einkaufswelt), `modal` und `off-canvas` (nachgeladenes Menü). Weitere Bereiche können dazukommen: unbekannte Werte einfach übergehen.

**Gut zu wissen**

- Beim ersten Aufruf einer Seite kommt für den Inhalt vom Server kein Ereignis. Baue Deine Teile beim Start einmal selbst auf. Melde die Listener sofort an, nicht erst nach dem Laden der Seite.
- Ein Bereich kann mehrmals hintereinander ausgetauscht werden: Der Warenkorb zeigt erst die Ladeanzeige und dann den Inhalt.
- Bei `append` und `prepend` bleiben die vorhandenen Artikel stehen; `before-replace` und `after-replace` kommen dann nicht. Suche in `element` nach Stellen, die Du noch nicht bearbeitet hast.
- Kleine Teile wie Suchvorschläge, Vergleichsliste, Captcha und Zähler melden sich nicht.
- Seiten, die der Browser ganz neu lädt (z. B. eine geänderte Menge auf der Warenkorbseite), melden kein `cart-changed`.
- **Inline-Skripte in ausgetauschtem HTML laufen weiterhin**, und zwar beim Einsetzen, also vor `after-replace`.
- Die Listener laufen sofort und der Shop wartet auf sie. Aufwendiges bitte verzögert erledigen.

## Beispiel: reines JavaScript

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```js
(() => {
    const setup = (root) => {
        root.querySelectorAll('[data-my-plugin-hint]').forEach((element) => {
            element.textContent = element.dataset.myPluginHint;
        });
    };

    document.addEventListener('nuevo5:after-replace', (event) => setup(event.detail.element));
    document.addEventListener('nuevo5:listing-changed', (event) => setup(event.detail.element));

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setup(document));
    } else {
        setup(document);
    }
})();
```

`setup` darf mehrmals über dieselbe Stelle laufen, hier ändert das nichts.

## Beispiel: Vue-Komponente einhängen und abbauen

Dein Plugin bringt seine eigene Vue-Kopie mit und liefert die Datei fertig gebaut aus, ohne CDN. Dein Template enthält eine leere Stelle: `<div data-my-plugin-box data-order-number="SW10001"></div>`. Vue leert das Element, in das es einhängt; lass dort also nichts stehen, was Du noch brauchst.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```js
import { createApp } from 'vue'; // is bundled into the file of your plugin
import MyBox from './MyBox.vue';

const apps = new Map();

const mount = (root) => {
    root.querySelectorAll('[data-my-plugin-box]').forEach((host) => {
        if (!apps.has(host)) {
            const app = createApp(MyBox, { orderNumber: host.dataset.orderNumber });
            app.mount(host);
            apps.set(host, app);
        }
    });
};

const unmount = (root) => {
    apps.forEach((app, host) => {
        if (root.contains(host)) {
            app.unmount();
            apps.delete(host);
        }
    });
};

document.addEventListener('nuevo5:before-replace', (event) => unmount(event.detail.element));
document.addEventListener('nuevo5:after-replace', (event) => mount(event.detail.element));
document.addEventListener('nuevo5:listing-changed', (event) => mount(event.detail.element));

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => mount(document));
} else {
    mount(document);
}
```

Ohne Abbau bleiben Zeitgeber und Listener der alten Komponente im Speicher.

## Worauf sich ein neues Plugin nicht verlassen soll

- auf `window.jQuery`, `$` und Bausteine, die an jQuery hängen (`$.modal`, `$.loadingIndicator`, `StateManager`, `$.overridePlugin`)
- auf Objekte des Themes, z. B. `$(…).data('plugin_swCollapseCart')`, und auf die Ereignisse von `$.publish`
- auf `window.nuevo5Events`: Damit sendet das Theme die Ereignisse, es ist keine Schnittstelle.
- auf eine Vue-Kopie von nuevo5 oder eines anderen Plugins in der Storefront
- auf CSS-Klassen für das Verhalten: Eigene Stellen im Smarty-Block mit eigenen `data-`Attributen markieren.
- auf eine feste Zahl oder Reihenfolge der Austausche; nur `before-replace` kommt immer vor dem zugehörigen `after-replace`.
- darauf, dass ein Element nach einem Austausch noch dasselbe ist

Namen und Felder dieser Ereignisse bleiben stabil. Neue Ereignisse und Felder können dazukommen.

---

## English summary

Please do not use jQuery in new plugins any more, but plain JavaScript or Vue. After version 1.0 nuevo5 moves the shop to Vue step by step. Existing plugins with jQuery keep working. The theme sends native `CustomEvent`s on `document` with the prefix `nuevo5:` (table above). Their `detail` contains plain data and DOM elements only. Remove your parts on `nuevo5:before-replace` and build them on `nuevo5:after-replace`; build them once yourself when the page loads. Inline scripts in replaced HTML still run, before `after-replace`. Bring your own bundled copy of Vue and do not rely on `$.publish`, `StateManager`, plugin instances of the theme or `window.nuevo5Events`.
