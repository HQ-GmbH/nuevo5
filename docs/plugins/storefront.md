# Templates, JavaScript und CSS im Shop

Der Shop nimmt Dateien aus `Resources/` von selbst auf, ein Build ist nicht nötig. **Nur Templates brauchen eine Zeile in der Plugin-Klasse:** `protected $autoloadViews = true;`. Ohne sie bleibt `Resources/views/` im Shop ohne Wirkung und ohne Meldung; `bin/console nuevo5:extension:check` weist darauf hin.

Nach jeder Änderung, ebenso nach Einschalten, Update und Ausschalten auf der Konsole:

```bash
bin/console sw:cache:clear
bin/console sw:theme:cache:generate
```

Stand: 24.12.2026. Vorlage: [`plugin-sdk/templates/storefront`](../../plugin-sdk/templates/README.md).

| Ordner | Inhalt |
|---|---|
| `Resources/views/` | Smarty-Templates, gleicher Pfad wie im Theme |
| `Resources/frontend/js/` | JavaScript, alle Dateien |
| `Resources/frontend/less/all.less`, `Resources/frontend/css/` | Stile |
| `Resources/snippets/` | Textbausteine je Sprache |

## 1. Ohne jQuery

Neue Plugins nutzen reines JavaScript. Das Theme meldet Änderungen der Seite als Browser-Ereignisse mit dem Präfix `nuevo5:`; Liste, Felder und Regeln: [Ereignisse der Storefront](../handbuch/storefront-ereignisse.md).

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/templates/storefront/Resources/frontend/js/acme-example.js -->
```js
// SPDX-License-Identifier: MIT-0
// Plain JavaScript without jQuery. The theme tells about changes of the page with the events "nuevo5:…".
(() => {
    const setup = (root) => {
        root.querySelectorAll('[data-acme-example]').forEach((element) => {
            // May run several times for the same element
            element.hidden = false;
        });
    };

    // One listener for all elements, also for those that come later
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-acme-example] button');
        if (button) {
            const text = button.closest('[data-acme-example]').querySelector('[data-acme-example-text]');
            text.hidden = !text.hidden;
            button.setAttribute('aria-expanded', String(!text.hidden));
        }
    });

    document.addEventListener('nuevo5:after-replace', (event) => setup(event.detail.element));

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setup(document));
    } else {
        setup(document);
    }
})();
```

- **Ein Listener auf `document`** statt einer je Element: Er gilt auch für Teile, die später kommen, und es gibt nichts abzubauen.
- **`setup` darf mehrmals laufen.** Es läuft einmal beim Start und nach jedem Austausch.
- **Eigene Stellen mit `data-`Attributen** markieren, nicht mit Klassen des Themes.
- **Ohne JavaScript bleibt die Seite brauchbar:** Was nur mit Skript funktioniert, ist anfangs `hidden`.

Die Stelle dazu im Template, angehängt an einen Block des Themes:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/templates/storefront/Resources/views/frontend/detail/content/buy_container.tpl -->
```smarty
{* SPDX-License-Identifier: MIT-0 *}
{extends file="parent:frontend/detail/content/buy_container.tpl"}

{block name="frontend_detail_index_after_data" append}
    <div class="acme-example" data-acme-example hidden>
        <button type="button" class="btn" aria-expanded="false">{s name="Toggle" namespace="frontend/acme_example"}{/s}</button>
        <p data-acme-example-text hidden>{s name="Text" namespace="frontend/acme_example"}{/s}</p>
    </div>
{/block}
```

Gib eigene Werte immer mit `|escapeHtml` aus.

`bin/console nuevo5:extension:check` gibt einen Hinweis, wenn ein Plugin mit `extension.json` in `Resources/frontend/js/` jQuery benutzt. Es ist kein Fehler.

## 2. Vue im Shop

Der Shop bringt Vue noch nicht mit. [`storefront-vue`](../../plugin-sdk/templates/README.md) baut Deine Komponente zu **einer** Datei mit eigenem Vue und hängt sie bei jedem Austausch ab und wieder ein. Jeder Besucher lädt dieses Vue mit; für einen Knopf genügt reines JavaScript.

## 3. Daten der Kunden

Was im Browser berechnet werden kann, muss den Browser nicht verlassen: Der [Größenberater](../../plugin-sdk/examples/AcmeSizeAdvisor/Resources/frontend/js/size-table.js) schickt keine Maße an den Shop. Brauchst Du Cookies oder fremde Dienste, melde sie beim Cookie-Hinweis an.
