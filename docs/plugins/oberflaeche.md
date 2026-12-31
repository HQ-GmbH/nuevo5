# Seiten, Menü, Reiter, Karten und Aktionen

Das Skript eines Plugins exportiert eine Funktion. Sie bekommt `sdk` und meldet an, was das Plugin zeigt. Alle Typen mit Erklärung: [`plugin-sdk/admin/index.d.ts`](../../plugin-sdk/admin/index.d.ts). Nur was dort steht, ist zugesagt.

Stand: 24.12.2026, SDK-Version 1.0. Die Ausschnitte stammen aus dem Beispiel mit Build. Ohne Build heißt es `() => sdk.load('pages/tables.js')` statt `() => import('./TablesPage.vue')`, sonst ist alles gleich.

## 1. Seite und Menü

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/admin-src/main.ts -->
```ts
sdk.pages.add({ name: 'tables', path: '', title: 'title', rights: READ, menu: { area: 'articles', order: 200, label: 'title', hint: 'hint' }, component: () => import('./TablesPage.vue') });
sdk.pages.add({ name: 'table-new', path: 'tables/new', title: 'add', rights: UPDATE, component: () => import('./TablePage.vue') });
sdk.pages.add({ name: 'table', path: 'tables/:id(\\d+)', title: 'editTitle', rights: UPDATE, component: () => import('./TablePage.vue') });
sdk.pages.add({ name: 'assign', path: 'assign', title: 'assign', rights: UPDATE, component: () => import('./AssignPage.vue') });
```

- Adresse: `/admin/ext/<präfix>/<path>`. Eine Zahl darin heißt `:id(\d+)` (in JavaScript als `'tables/:id(\\d+)'`), die Seite liest sie mit `useRoute().params`.
- Ein neuer Datensatz bekommt eine eigene Seite: Der Name endet auf `-new`, der Pfad auf `/new`. Nur dann verschwindet „Neue Tabelle“ nach dem Speichern oder Abbrechen aus „Offene Vorgänge“.
- `menu.area`: `orders`, `articles`, `customers`, `content`, `marketing`, `reports`, `settings` oder `own` für einen eigenen Hauptpunkt. Seiten ohne `menu` erreichst Du über `sdk.pageLink('table', { id: '5' })`.
- `replaces: { controller: 'AcmeOld' }`: Der klassische Menüpunkt Deines Plugins öffnet diese Seite.
- Die Seite selbst beginnt mit `sdk.ui.PageHeader`. `sdk.guardUnsaved(dirty)` fragt vor dem Verlassen nach.
- Gibt es einen Datensatz nicht mehr, weil Dein Plugin ihn gelöscht hat oder der Server mit `404` antwortet, nimmt `sdk.closeRecord(sdk.pageLink('table', { id: '5' }))` ihn aus „Offene Vorgänge“ ([`TablePage.vue`](../../plugin-sdk/examples/AcmeSizeAdvisor/admin-src/TablePage.vue)).

### Knöpfe der `config.xml` ersetzen

Knöpfe und eigene Ext-JS-Felder aus der `config.xml` zeigt das Formular im neuen Backend nicht. Hat Dein Plugin eigene Seiten, verlinkt die Konfiguration sie unter „Mehr zu diesem Plugin“, ebenso die Plugin-Liste und die Seite des Plugins. Seiten mit einer Zahl in der Adresse fehlen dort, ebenso Seiten, für die dem Benutzer das Recht fehlt.

Ob eine Seite einen Knopf ersetzt, weiß der Shop nur von Dir. Nenne in der [`extension.json`](../admin-api/plugins.md#6-manifest-resourcesadminextensionjson) je Element den `name` der Seite aus `sdk.pages.add()`:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{
  "sdk": "1.0",
  "prefix": "acme-payment",
  "entry": "index.js",
  "replacedSettings": { "btnTestConnection": "setup" }
}
```

- Der Knopf erscheint dann als Link auf die Seite statt als Verweis auf das klassische Backend. Im klassischen Backend ändert sich nichts.
- Nenne nur Knöpfe, deren Aufgabe die Seite ganz übernimmt.
- Ein Shop ohne diese Funktion übergeht das Feld und schreibt einen Hinweis ins Core-Log.
- `nuevo5:extension:check` warnt, wenn es das Element in der `config.xml` oder den Namen der Seite in Deinen Skripten nicht gibt.

*In English: buttons of `config.xml` are not part of the form in the new backend. `replacedSettings` in `extension.json` names, for each element, the page (`name` in `sdk.pages.add()`) that does the same; the configuration then links to it.*

## 2. Reiter und Karten

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/admin-src/main.ts -->
```ts
sdk.tabs.add('article', { name: 'sizes', title: 'table', rights: READ, component: () => import('./ArticleTab.vue') });
sdk.cards.add('order', { name: 'advice', title: 'adviceTitle', position: 'side', rights: READ, component: () => import('./OrderCard.vue') });
```

- Reiter gibt es bei `customer`, `order`, `article` und `category`, Karten bei den ersten drei (`position: 'main'` oder `'side'`).
- Die Komponente bekommt `recordId`, `changed` und `readonly`. Sie speichert selbst, über eine eigene Route.
- Ereignisse: `saved` und `reload` laden den Datensatz neu. `dirty` mit `true` oder `false` meldet ungespeicherte Eingaben.
- Lade in `onMounted`, nicht in `onActivated`: Beim Zurückwechseln gingen sonst Eingaben verloren.
- Ein offener Reiter bleibt stehen, wenn der Datensatz neu geladen wird. Ändert eine Aktion Deine Daten, sag es ihm selbst ([`tabState.ts`](../../plugin-sdk/examples/AcmeSizeAdvisor/admin-src/tabState.ts)).
- Rahmen und Titel einer Karte kommen vom Backend, eigene Überschriften darin sind `h3`.

Vollständig: [`ArticleTab.vue`](../../plugin-sdk/examples/AcmeSizeAdvisor/admin-src/ArticleTab.vue), [`OrderCard.vue`](../../plugin-sdk/examples/AcmeSizeAdvisor/admin-src/OrderCard.vue).

## 3. Aktionen

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/admin-src/main.ts -->
```ts
const clear = async ({ id }: { id: number }): Promise<ActionResult> => {
  await sdk.api.post(`${sdk.apiBase}/assign`, { ids: [id], tableId: null });
  assignmentCleared.value += 1;
  return { message: 'cleared', reload: true };
};
const confirm = { title: 'clearTitle', confirmLabel: 'clear', danger: true };
sdk.actions.add({ place: 'record', on: 'article', name: 'clear', label: 'clear', rights: UPDATE, confirm, run: clear });
sdk.actions.add({ place: 'row', on: 'articles', name: 'clear', label: 'clear', rights: UPDATE, confirm, run: clear });
sdk.actions.add({ place: 'selection', on: 'articles', name: 'assign', label: 'assign', rights: UPDATE, max: 200, run: ({ ids }) => sdk.router.push(sdk.pageLink('assign', {}, { ids: ids.join(',') })) });
sdk.actions.add({ place: 'toolbar', on: 'articles', name: 'tables', label: 'title', rights: READ, run: () => sdk.router.push(sdk.pageLink('tables')) });
```

`record` steht unter „Weitere Aktionen“ im Kopf eines Datensatzes; die übrigen Plätze beschreibt [Listen](listen.md#5-aktionen). `assignmentCleared` meldet es dem offenen Reiter (Abschnitt 2). Rückfrage, Sperre, Meldung und Neuladen übernimmt das Backend: Gib `{ message, failed, reload }` zurück oder wirf den Fehler von `sdk.api` weiter.

## 4. Texte

`sdk.texts({ de, en })` nimmt beide Sprachen mit denselben Schlüsseln, `sdk.t('title')` liefert den Text. Felder wie `title`, `label` und `hint` nennen den **Schlüssel**, nicht den Text.

## 5. Anfragen und Fehler

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/admin-src/TablesPage.vue -->
```ts
async function load(): Promise<void> {
  error.value = null;
  try {
    tables.value = (await sdk.api.get<{ data: TableEntry[] }>(`${sdk.apiBase}/tables`)).data;
  } catch (problem) {
    error.value = problem;
  }
}
```

- `sdk.api` nutzt die Anmeldung des Benutzers und kümmert sich um CSRF und Passwortabfrage. `sdk.apiBase` ist `/plugins/<präfix>`.
- Ein Fehler hat `status`, `code` und `fields`. `sdk.ui.ErrorMessage` erklärt ihn verständlich. Codes aus `fields` gehören an die Felder ([`TablePage.vue`](../../plugin-sdk/examples/AcmeSizeAdvisor/admin-src/TablePage.vue)).

## 6. Bausteine

`sdk.ui`: `PageHeader`, `ResourceList`, `ConfigForm`, `EntityField`, `MediaField`, `HtmlEditor`, `CodeField`, `DateRange`, `ShopSelect`, `DataChart`, `TranslationButton`, `InfoHint`, `ErrorMessage`.

Dazu die Vuetify-Komponenten des Backends, in `.vue`-Dateien als `<v-btn>`, ohne Build über `resolveComponent('VBtn')`: Alert, Autocomplete, Btn, BtnToggle, Card (Actions, Item, Subtitle, Text, Title), Checkbox, Chip, ChipGroup, Col, Combobox, Container, DataTable, DataTableServer, Dialog, Divider, FileInput, Form, Icon, List (Group, Item, Subheader), Menu, Pagination, ProgressLinear, Radio, RadioGroup, Row, Select, Sheet, Snackbar, Spacer, Switch, Tab, Table, Tabs, Textarea, TextField, Window, WindowItem.

## 7. Aussehen und Bedienung

- Farben nur über das Theme, dann passen sie auch dunkel: `rgb(var(--v-theme-primary))`. Namen: `background`, `surface`, `surface-light`, `primary`, `secondary`, `info`, `success`, `warning`, `error`, `muted`, `selection`.
- CSS gehört in eine Datei unter `styles` in `extension.json`. Jeder Selektor braucht eine Klasse Deines Plugins. Stile, die ein Skript einfügt, blockiert der Browser.
- Jedes Feld hat eine Beschriftung, alles geht mit der Tastatur, kein Zustand steht nur in einer Farbe. Meldungen bekommen `role="status"`.

## 8. Wenn etwas schiefgeht

Ein Fehler in Deiner Komponente ersetzt nur sie, nicht die Seite. Der Start eines Skripts darf höchstens 5 Sekunden dauern, `register` meldet deshalb nur an und lädt nichts. Endet es mit einem Fehler, gilt nichts davon.
