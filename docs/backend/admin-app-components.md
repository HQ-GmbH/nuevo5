# Gemeinsame Bausteine der Oberfläche

Bausteine unter `admin-app/src/`, die Seiten mehrerer Module nutzen. Eine Seite baut sie nicht nach, sondern bindet sie ein; fehlt etwas, wird der Baustein in einem eigenen Pull Request erweitert. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md).

| Aufgabe | Baustein |
|---|---|
| Kopf einer Seite | [`PageHeader.vue`](#pageheader) |
| Liste mit Filtern | [`ResourceList.vue`](#resourcelist) |
| Formular aus einer Feldbeschreibung | [`ConfigForm.vue`](#configform), [`AttributeForm.vue`](#attributeform) |
| Datensatz wählen | [`EntityField.vue`](#entityfield), [`ShopSelect.vue`](#shopselect) |
| Datei wählen | [`MediaField.vue`, `MediaPicker.vue`](#mediafield-und-mediapicker) |
| Übersetzen | [`TranslationButton.vue`, `TranslationDialog.vue`](#translationbutton-und-translationdialog) |
| Baum, Reihenfolge | [`TreeView.vue`](#treeview), [`SortableList.vue`](#sortablelist) |
| Zeitraum | [`DateRange.vue`](#daterange) |
| Artikel nach Bedingungen wählen | [`ProductConditionEditor.vue`](./product-streams.md#bedingungseditor-in-anderen-modulen) |
| Speichern, Löschen, Verlassen | [`useSave`](#usesave-und-savemessages), [`useDelete`, `ConfirmDialog.vue`](#usedelete-und-confirmdialog), [`useUnsavedChanges`, `useRecordChanges`](#useunsavedchanges) |
| Lauf im Hintergrund | [`RunProgress.vue`](#runprogress) |
| HTML, Vorlagen, Vorschau | [`HtmlEditor.vue`](#htmleditor), [`CodeField.vue`](#codefield), [`SandboxPreview.vue`](#sandboxpreview) |
| Datum, Beträge, Zahlen | [`format.ts`](#formatts) |
| Fehler auf einen Bereich begrenzen | [`ExtensionBoundary.vue`](#extensionboundary) |

## Texte laden

Die Texte stehen in `i18n/shared.ts` und gehören nicht zum Startpaket. Seiten, die Bausteine direkt einbinden, laden sie in ihrer `module.ts`:

```ts
messages: [() => import('./i18n'), () => import('../../i18n/shared')],
```

`ConfigForm`, `ResourceList` und `HtmlEditor` brauchen das nicht: Sie holen Bausteine mit `sharedComponent(() => import('./EntityField.vue'))` (`sharedComponent.ts`) erst bei Bedarf, zusammen mit den Texten. `tests/sharedTexts.test.ts` prüft, dass kein Text fehlt und kein Modul einen davon überschreibt. Abschnitte wie `media`, `entity`, `tree`, `usage` oder `save` sind damit vergeben.

## Rechte

`useSessionStore()` kennt die Rechte der Rolle, sobald die Admin-API sie mit der Sitzung sendet:

```ts
const canSave = computed(() => session.can('article', 'save'));
const canOpen = computed(() => session.canAny([['article', 'read'], ['order', 'read']]));
```

Sendet der Server keine Rechte, ist das Ergebnis `true`. Es blendet nur Bedienelemente aus; geprüft wird immer auf dem Server.

## PageHeader

```vue
<PageHeader :title="customer.name" :subtitle="t('customers.number', { number })">
  <template #status><v-chip>{{ t('customers.active') }}</v-chip></template>
  <template #actions><v-btn color="primary" @click="save">{{ t('customers.save') }}</v-btn></template>
</PageHeader>
```

Einzige `h1` der Seite. Auf Seiten eines Datensatzes bleibt der Kopf beim Scrollen stehen und zeigt „Ungespeicherte Änderungen“, sobald `useUnsavedChanges` sie meldet; auf dem Handy bleibt der erste gefüllte Knopf (`variant` `flat` oder `elevated`) unten stehen, die übrigen Aktionen stehen unter dem Titel. Die Seite muss dafür nichts angeben. Steht „Speichern“ stattdessen am Ende eines Formulars, gehört der Knopf in ein Element mit der Klasse `save-row`: Es bleibt am Handy sichtbar, solange das Formular im Bild ist.

## ResourceList

Liste nach dem Schema des Endpunkts (`GET <resource>/schema`). Ohne die neuen Angaben verhält sie sich wie bisher.

```vue
<ResourceList
  resource="/manufacturers"
  item-key="id"
  url-state=""
  :columns="[
    { key: 'name', title: t('manufacturers.name'), link: (item) => ({ name: 'manufacturer', params: { id: item.id } }) },
    { key: 'articleCount', title: t('manufacturers.articles'), format: 'number' },
  ]"
  :filters="[{ key: 'name', title: t('manufacturers.name') }, { key: 'created', title: t('manufacturers.created') }]"
>
  <template #export>…</template>
</ResourceList>
```

- `filters`: Die Art der Eingabe folgt aus der Spalte des Schemas (Text, Ja/Nein, Auswahl aus `options`, Zeitraum, Zahl); mit `entity: 'shop'` wird ein Datensatz gewählt. Was das Schema nicht filtern kann, erscheint nicht. Ein Zeitraum schließt den letzten Tag ein. Zahlen lassen sich nur auf Gleichheit filtern.
- `urlState`: Seite, Sortierung, Suche und Filter stehen in der Adresse, damit Neuladen und Lesezeichen funktionieren. Der Wert ist ein Vorsatz: `""` für die einzige Liste einer Seite, sonst z. B. `"orders"`. Der Eintrag im Verlauf wird ersetzt, nicht ergänzt; „Zurück“ verlässt also die Seite. Unpassende Werte in der Adresse werden übergangen. **Nicht verwenden**, wenn nach Namen, Mail-Adressen oder anderen personenbezogenen Daten gesucht wird: Adressen landen im Verlauf und in Logs.
- `renamedColumns`: Heißt eine Sortierspalte neu, z. B. `{ name: 'title' }`, gelten Links und gespeicherte Ansichten mit dem alten Namen weiter.
- Ohne Einträge zeigt die Liste nur den Hinweis: keine Fußzeile, keine Auswahlkästchen.
- `hiddenColumns`: mit `column-chooser` Spalten, die ausgeblendet beginnen, bis der Benutzer selbst wählt.
- `exportable`: Schaltfläche für den Export als CSV oder XLSX ([`list-exports.md`](list-exports.md)). Der Slot `export` ersetzt sie durch eine eigene. Filter, Suche und Sortierung ohne Seite liefert `currentQuery()` des Bausteins (`ref`).
- `columnChooser`: ohne Angabe bei Listen ab fünf Spalten. Die Auswahl gehört zum Benutzer ([`user-settings.md`](user-settings.md)).
- `extensions`: `customers`, `orders` oder `articles`; Plugins ergänzen dann Spalten und Aktionen ([`../plugins/listen.md`](../plugins/listen.md)). Das Modul nennt `extensions/i18nLists.ts` in `messages`. `recordKey` nennt das Feld mit der ID für Plugins, wenn es nicht `itemKey` ist. Eine Seite mit eigener Spaltenauswahl bekommt im Slot `toolbar-end` `extensionColumns` und `toggleExtensionColumn`. Eine Spalte `actions` steht immer zuletzt, die Zeilenaktionen der Plugins kommen dort dazu.
- Ansichten: Listen mit Filtern auf Seiten ohne Parameter bieten „Ansicht speichern“ an, sobald Filter oder Spalten vom Standard abweichen. Eine Ansicht enthält Filter, auf Wunsch Spalten, Sortierung und Suchbegriff, und hat die Adresse `?view=<id>`; Filterwerte stehen nicht in der Adresse. `presets` sind Ansichten für alle, z. B. „Offen“: `panel` füllt das Filterfeld der Seite, `filters` die Filterleiste. `hiddenColumns` blendet Spalten aus, bis der Benutzer selbst wählt. Auf einer Seite mit Parameter (z. B. Einträge eines Inhaltstyps) schaltet `views` die Ansichten ein. Setzt die Seite eigene Bedingungen (`operatorFilters`, `extraQuery`), gibt es keine Ansichten, weil sie unvollständig wären; `viewBlocked` sperrt das Speichern zeitweise.
- Eigenes Filterfeld: Slot `filters` mit dem Zustand als `v-model:panel`. `panelEmpty` ist der leere Zustand, `panelConditions` macht daraus Bedingungen der Admin-API, `panelLabel` den Text des Filterchips. Vorbild: `features/orders/OrdersView.vue`.
- Leere Liste, keine Treffer, fehlendes Recht (403) und Ladefehler zeigt der Baustein selbst. Slot `empty` ergänzt die leere Liste, z. B. um „Ersten Gutschein anlegen“.
- Unter 760 px werden Zeilen zu Karten.
- `format` je Spalte: `money` (mit `currencyKey`), `number`, `percent`, `date`, `datetime`, `boolean`.

## ConfigForm

Formular aus `ConfigField[]`. Neu sind die Feldarten `media` und `entity`, Gruppen und abhängige Felder:

```vue
<ConfigForm v-model="values" :fields="answer.fields" :groups="answer.groups" :errors="errors" :reset="reset" />
```

```ts
const body = changedValues(answer.fields, values.value); // ohne ausgeblendete Felder
```

- Gruppen (`groups`, `field.group`) lassen sich auf- und zuklappen; eine Gruppe mit einem Fehler öffnet sich. Felder ohne bekannte Gruppe stehen oben.
- `initialEntities` und `initialMedia` (je Feldname) ersparen Anfragen, wenn die Seite die gewählten Datensätze schon kennt. `entityNames` (je Feldname: Wert => Name) nennt gelöschte Datensätze mit ihrem gespeicherten Namen; am `EntityField` heißt es `names`. Beide Feldarten laden sonst alle Bezeichnungen einer Seite gesammelt.
- `translation: { type, recordId }` bietet bei übersetzbaren Feldern die Übersetzung an.
- `code: true` bei einem Feld `textarea` zeigt den Editor für Quelltext (`CodeField`).
- Slot `field-extra` (`field`, `value`) unter jedem Feld, z. B. für eine Vorschau des Werts.
- `errors` enthält je Feld einen Code (`form.error.*`) oder einen fertigen Text; Texte erkennt das Formular am Leerzeichen.
- Jedes Feld trägt `data-field="<name>"`, damit eine Seite den Fokus dorthin setzen kann.

### Abhängige Felder

`visibleWhen` und `requiredWhen` sind Listen von Bedingungen; alle müssen zutreffen.

```json
{ "name": "smtpHost", "visibleWhen": [{ "field": "mailer", "op": "eq", "value": "smtp" }] }
```

| `op` | trifft zu, wenn |
|---|---|
| `eq`, `ne` | der Wert gleich bzw. nicht gleich `value` ist, mit derselben Art (`1` ist nicht `true`) und Groß-/Kleinschreibung |
| `in` | der Wert in der Liste `value` steht |
| `notEmpty` | der Wert nicht `null`, `""` oder `[]` ist; `0` und `false` gelten als gefüllt |

Ein Feld ist auch ausgeblendet, wenn das Feld ausgeblendet ist, von dem es abhängt. Ausgeblendete Felder werden nicht gesendet, der gespeicherte Wert bleibt. `tests/fixtures/shared/conditions.json` enthält die Fälle, die Server und Oberfläche gleich entscheiden müssen.

## AttributeForm

Freitextfelder einer Tabelle als Teil eines Formulars, einschließlich Einzel- und Mehrfachauswahl:

```vue
<AttributeForm v-model="values.attributes" table="s_categories_attributes" :errors="attributeErrors" :readonly="!canSave" />
```

Die Werte kommen mit dem Datensatz der Seite. Feldarten, die nur das klassische Backend bearbeiten kann, nennt ein Hinweis; ihre Werte bleiben unverändert. `exclude` lässt Felder weg, die die Seite an anderer Stelle selbst zeigt, z. B. die Herstellerangaben (GPSR) auf ihrer eigenen Karte.

## EntityField

Sucht und zeigt Datensätze über `GET /v1/entities/{type}`.

```vue
<EntityField v-model="form.articleNumbers" type="article" value-key="number" multiple sortable :max-items="50" :filter="{ active: true }" :label="t('premium.articles')" />
```

Wert: ID (`value-key="id"`, Standard) oder Nummer, mit `multiple` eine Liste. Gelöschte Datensätze bleiben als „nicht mehr vorhanden“ stehen, bis jemand sie entfernt. Ohne Leserecht zeigt das Feld nur die Anzahl und je Eintrag „Nr. 12 (keine Berechtigung oder nicht gefunden)“; entfernen geht nach einer Rückfrage, suchen nicht. Das gilt auch für `MediaField`. `picked` liefert die gewählten Datensätze. Bei mehr als 100 Einträgen (ohne `sortable`) lädt und zeigt das Feld die ersten 100, weitere auf Klick; der Wert bleibt vollständig.

## ShopSelect

```vue
<ShopSelect v-model="shopId" allow-all :confirm-change="confirmLeave" />
```

`null` heißt „Alle Shops“ (nur mit `allow-all`); bedeutet ein leerer Shop etwas anderes, nennt `all-label` das, z. B. „Standardshop“. `compact` ist die flache Form für Filterzeilen. `main-only` und `exclude-default` schränken die Auswahl ein. `confirm-change` fragt vor dem Wechsel; bei `false` bleibt der Shop. Die Liste wird einmal je Sitzung geladen (`useShops()`). `shopTitle(shop)` ist der Name für jede Anzeige: Die Sprache steht nur dabei, wenn sie nicht schon im Namen steckt.

## MediaField und MediaPicker

```vue
<MediaField v-model="form.image" accept="image" store="path" :album-id="-12" :label="t('manufacturers.logo')" />
```

`store` bestimmt den Wert: `id` oder `path` (Pfad wie `media/image/logo.png`). Mit `multiple` ist der Wert eine sortierbare Liste. `allow-external` (nur mit `path`) nimmt auch eine Webadresse an; die Vorschau zeigt sie nicht, weil die Content-Security-Policy fremde Bilder sperrt.

`MediaPicker` ist der Dialog dahinter, mit Alben, Suche, Kacheln oder Liste und Hochladen (mit dem Recht dazu). Einzeln verwendet:

```vue
<MediaPicker v-model:open="open" accept="image" multiple @chosen="(items) => add(items)" />
```

## TranslationButton und TranslationDialog

```vue
<TranslationButton type="manufacturer" :record-id="id" />
<TranslationButton type="manufacturer" :record-id="id" field="metaTitle" :label="t('manufacturers.metaTitle')" />
```

Für noch nicht gespeicherte Datensätze (`null` oder `0`) ist die Schaltfläche gesperrt und nennt den Grund. Der Dialog zeigt je Shop Original und geerbten Text, sendet nur Änderungen und fragt vor dem Verlust ungespeicherter Eingaben. Bezeichnungen der Felder: `translation.field.<type>.<name>` in `i18n/shared.ts`.

Hat ein Datensatz eigene Endpunkte statt `/v1/translations/{type}/{id}`, bekommt die Schaltfläche `:source` (`TranslationSource` in `translations.ts`: Übersicht, Adresse je Shop, Umrechnung von Antwort und Body, optional ein Hinweis). Laden, Konflikte und Fehler (`values.<Feld>`) laufen wie sonst. Beispiel: `emotion-elements-content/ElementTranslations.vue`. Felder mit `code: true` zeigt der Dialog im Code-Editor.

## TreeView

Baum, der Ebene für Ebene lädt.

```vue
<script setup lang="ts">
// außerhalb des Templates: Eine neue Funktion lädt den Baum neu
const load = loadCategories(() => session.api(), { blog: false });
const search = searchCategories(() => session.api());
</script>

<TreeView v-model:selected="selected" :load="load" :search="search" :label="t('categories.tree')" movable selection="single" @open="(node, path) => open(node)" @move="save" />
```

- Verschieben mit der Maus durch Ziehen, mit der Tastatur über „nach oben“, „nach unten“ und „verschieben nach …“ (Dialog mit Baum und Suche). Der Fokus bleibt auf der Schaltfläche, Screenreader hören die neue Position.
- `move` nennt `parentId` und `previousId` (davor stehender Eintrag, `null`: ganz vorn). Der Baum zeigt die neue Stelle sofort; schlägt das Speichern fehl, ruft die Seite `reload()` des Bausteins auf.
- `canDrop(node, parent)` verbietet Ziele, `open-path` klappt beim Öffnen auf. Eigene Bäume: ein `TreeLoader` (`trees.ts`); Alben: `loadAlbums()`.

## SortableList

```vue
<SortableList v-model:items="items" item-key="id" :item-label="(item) => item.name" :label="t('manufacturers.order')" @reorder="(ids) => save(ids)">
  <template #item="{ item }">{{ item.name }}</template>
</SortableList>
```

Schaltflächen für Anfang, oben, unten und Ende; Ziehen als Abkürzung für die Maus.

## DateRange

```vue
<DateRange v-model="range" :label="t('orders.period')" :presets="['7d', '30d', 'month']" max="2026-12-31" />
```

Wert: `{ from: 'JJJJ-MM-TT' | null, to: … }`, beide Tage eingeschlossen. `compact` ist die Form für Filterzeilen, der Name steht dann im Feld der Schnellwahl. Für Filter mit Uhrzeit `lt` auf `nextDay(range.to)` setzen (`format.ts`).

## useSave und SaveMessages

Speichern mit Schutz gegen gleichzeitige Änderungen:

```ts
const { save, saving, message, conflict, fieldErrors } = useSave<Body, Answer>({
  path: () => `/manufacturers/${id}`,
  changed: () => record.value.changed,
  done: (answer) => { record.value = answer; },
});
```

```vue
<SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(body(), true)" />
<v-text-field v-model="form.name" :error-messages="fieldErrors('name')" />
```

| Antwort | Verhalten |
|---|---|
| `409` mit `changed` | `conflict`: Auswahl „Neu laden“ oder „Trotzdem speichern“ (`force`) |
| `422` | Fehler je Feld über `fieldErrors()` |
| `403`, `404`, `413`, keine Verbindung, andere | verständliche Meldung in `message` |

`save()` gibt `true` zurück, wenn gespeichert wurde. Ein zweiter Aufruf während des Speicherns wird nicht gesendet. Eigene Codes eines Moduls: `problemKey: (problem) => string | null` liefert den Schlüssel des Textes dazu, `null` den allgemeinen; dieselbe Option hat `useDelete`.

## useDelete und ConfirmDialog

```ts
const { remove, busy, error } = useDelete({ type: 'manufacturer', path: (id) => `/manufacturers/${id}`, done: () => list.value?.reload() });
await remove(item.id, item.name);
```

Fragt zuerst `GET /v1/usages/{type}`, nennt im Dialog, wo der Datensatz verwendet wird, und löscht nach der Bestätigung. Verhindert eine Verwendung das Löschen, informiert der Dialog nur. Meldet der Server erst beim Löschen eine Verwendung (`409 in_use`), fragt er mit den neuen Angaben noch einmal. `type` darf eine Funktion sein, wenn die Seite den Typ erst mit den Daten erfährt. `text` (Funktion, damit die Sprache stimmt) ersetzt den allgemeinen Satz im Dialog, wenn das Löschen mehr mitnimmt, z. B. alle Unterkategorien.

Für andere Fragen: `const ask = useConfirm(); if (await ask({ title, text, confirmLabel, danger: true })) …` (in `setup()` aufrufen). `cancelLabel` ändert den Text von „Abbrechen“, `suggestCancel` hebt diese Schaltfläche hervor. `requireText` verlangt die Eingabe eines Worts. Der Fokus steht anfangs nicht auf der gefährlichen Schaltfläche. In der Komponente selbst nimmt der Slot `actions` einen zweiten Weg auf, z. B. „Speichern“ beim Verlassen einer Seite.

## Datensatz gibt es nicht

```ts
const noteMissing = useMissingRecord(); // missingRecord.ts
try { … } catch (error) { noteMissing(error); … }
```

Jede Seite eines Datensatzes meldet damit Fehler beim Laden. Antwortet der Server zum Datensatz aus der Adresse mit `404`, zeigt das Backend statt der Seite „Diesen Datensatz gibt es nicht“ und nimmt ihn aus „Offene Vorgänge“. Alle anderen Fehler zeigt die Seite selbst. `tests/missingRecord.test.ts` findet Seiten, die es vergessen.

## Namen von Dialogen

`<v-dialog>` bekommt für Screenreader den ersten `<v-card-title>` darin als Namen (`components/namedDialog.ts`, für alle Seiten in `plugins/vuetify.ts` angemeldet). Ein eigenes `aria-label` oder `aria-labelledby` hat Vorrang; ohne `v-card-title` ist eines davon Pflicht (`tests/namedDialog.test.ts`).

## useUnsavedChanges

```ts
const { confirmLeave } = useUnsavedChanges(() => JSON.stringify(form.value) !== saved.value);
```

Warnt beim Wechsel der Seite im Backend und beim Schließen oder Neuladen des Fensters. `confirmLeave()` für eigene Wechsel, z. B. des Shops.

Legt die Seite auch neue Datensätze an und gilt ihr Formular dabei von Anfang an als geändert, nimmt sie `useRecordChanges({ dirty, saving, creating })`: Gefragt wird erst nach der ersten Eingabe.

Speichern Karten einer Seite einzeln (Artikelseite), fragt nur die Seite, einmal für alle:

```ts
const dirtyCards = provideDirtyParts();                       // Seite: Anzahl der Karten mit offenen Eingaben
useRecordChanges({ dirty: computed(() => dirty.value || dirtyCards.value > 0), saving, creating });
reportDirtyPart(() => dirty.value);                           // Karte; ohne eine solche Seite ohne Wirkung
```

`useDiscardQuestion(dirty)` stellt dieselbe Frage innerhalb der Seite, z. B. bevor eine Liste blättert und offene Zeilen verwirft.

## RunProgress

```vue
<RunProgress run-type="import" :run-id="runId" stoppable @stop="pause" @finished="load" />
```

Fragt `GET /v1/background-runs/{type}/{id}` ab, nur solange der Tab sichtbar ist. Anhalten übernimmt die Seite mit dem Endpunkt ihres Moduls. `stoppedHint` erklärt, wie es weitergeht, wenn der Worker den Lauf nach einem Fehler angehalten hat.

## HtmlEditor

Visueller Editor (Tiptap) mit Umschalter zum Quelltext:

```vue
<HtmlEditor v-model="form.description" :label="t('manufacturers.description')" :error-messages="fieldErrors('description')" />
```

- Die Seiten laden ihn mit `defineAsyncComponent(() => import('…/HtmlEditor.vue'))`, er ist groß.
- Smarty-Platzhalter bleiben erhalten, auch Vergleiche wie `{if $a > 1}`. Befehle zwischen den Zeilen einer Tabelle lassen sich nur im Quelltext bearbeiten. `insert(text)` (über `ref`) fügt einen Platzhalter an der Schreibmarke ein.
- Er kennt neben Text, Listen und Links auch Bilder, Tabellen, `<div>` und `<span>`, die Attribute `class` und `id` `valign` an Tabellenzeilen sowie die Styles `text-align`, `vertical-align`, `width`, `height`, `float` und `font-size` (`EDITOR_MARKUP` in `html.ts`, Umsetzung in `htmlExtensions.ts`, ohne weitere Pakete). Skripte, Event-Attribute und andere Styles erzeugt und behält er nicht.
- Enthält ein Wert etwas anderes oder wäre er nach dem Öffnen anders aufgebaut (`sameMarkup()`), bleibt das Feld im Quelltext und nennt den Grund. So geht nichts verloren. Einheitlich geschrieben wird erst bei einer Änderung (`<b>` wird `<strong>`).
- Bilder kommen aus der Medienverwaltung und werden wie im klassischen Backend gespeichert: `src="{media path='media/image/a.jpg'}"`. Beide Editoren können den Text öffnen. Die Schaltfläche erscheint nur mit dem Recht, Medien zu lesen.
- In einer Tabelle springt Tab zur nächsten Zelle und verlässt den Editor nach der letzten.

## CodeField

Einfaches Feld für Vorlagen, mit Zeilennummern:

```vue
<CodeField v-model="form.contentHtml" :label="t('mails.html')" :variables="[{ value: '{$sOrderNumber}', label: t('mails.orderNumber'), group: t('mails.order') }]" />
```

Tab rückt ein, Umschalt+Tab rückt aus. Damit die Tastatur nicht gefangen ist, verlässt Tab das Feld nach Esc. Einfügen und Einrücken lassen sich rückgängig machen. Keine Syntaxfarben: dafür wäre ein weiteres Paket nötig.

## SandboxPreview

```vue
<SandboxPreview :html="preview.html" :title="t('mails.preview')" :height="600" />
```

Zeigt HTML, dem die Seite nicht vertrauen darf, in einem `<iframe sandbox>` ohne Erlaubnisse: keine Skripte, keine Formulare, kein Zugriff auf das Backend, Links öffnen nichts. Die Content-Security-Policy der Seite gilt auch darin; `<style>` der Vorschau bekommt den Nonce der Seite. Bilder anderer Server erscheinen nicht, ein Hinweis sagt es. HTML nie mit `v-html` anzeigen.

`shop-assets` nur für HTML, das der Shop selbst mit einem Theme erzeugt (z. B. die Formular-Vorschau): Der Rahmen behält den Ursprung des Shops, sonst lädt der Browser die Schriften des Themes nicht. Skripte, Formulare und Links bleiben gesperrt. Nicht für E-Mails und andere Inhalte von außen.

## format.ts

```ts
formatDate('2026-12-21');                 // 21.12.2026
formatDateTime('2026-12-21 10:15:00');    // 21.12.2026, 10:15
formatMoney(1234.5, 'EUR');               // 1.234,50 €
formatNumber(1234.5, 2);                  // 1.234,50
formatPercent(19);                        // 19 %
formatFileSize(1536);                     // 1,5 KB
```

Sprache ist die des Backends, sonst als letztes Argument. Fehlende Werte ergeben „–“. Tage ohne Uhrzeit werden nicht durch die Zeitzone verschoben.

## ExtensionBoundary

`extensions/ExtensionBoundary.vue` umgibt einen Teil einer Seite, der scheitern darf, z. B. das Formular eines Plugins. Ein Fehler darin ersetzt nie die Seite, Eingaben außerhalb bleiben.

```vue
<script setup lang="ts">
const loadForm = () => import('./OwnForm.vue');
</script>

<ExtensionBoundary :component="loadForm" plugin="Größenberater" :note="t('…')" :model-value="values" @update:model-value="update">
  <ConfigForm … />
</ExtensionBoundary>
```

- `component` wird bei Bedarf geladen. Die Funktion gehört ins Skript: Im Template entstünde sie bei jedem Zeichnen neu, und der Bereich würde jedes Mal neu geladen. Die Komponente bekommt alle übrigen Attribute und Ereignisse. Der Inhalt des Slots springt ein, wenn sie fehlt oder scheitert. Ohne `component` schützt der Baustein nur den Slot.
- Fehler in `setup()` und `data()`, beim Zeichnen, beim Laden oder nach 15 Sekunden ohne Antwort: Der Ersatz erscheint mit Meldung und „Erneut versuchen“. Scheitert auch der Slot, bleibt nur die Meldung. Trifft die Komponente nach der Zeitgrenze doch noch ein, wechselt die Anzeige nicht mehr.
- Fehler in Klicks (auch in deren Promises), Watchern und `onMounted()`: Alles bleibt stehen, darüber steht eine schließbare Meldung mit „Bereich neu laden“. Fehler beim Entfernen stehen nur in der Konsole.
- Ein neuer Versuch erzeugt die Komponente neu. Was sie nur selbst gehalten hat, ist dann weg; Eingaben deshalb sofort mit `update:modelValue` melden.
- `mode="page"` für ganze Seiten: `heading` ist die Überschrift, solange die Seite des Plugins ihre eigene nicht zeigt. Die Meldung bietet zusätzlich „Zur Startseite“ an.
- Lässt sich die Komponente nicht laden, fragt der Baustein den Server, ob sich Plugins geändert haben. Dann steht statt „Erneut versuchen“ dort „Seite neu laden“, denn die alten Dateien gibt es nicht mehr.
- `mode="cell"` für Tabellen: nur Slot, bei einem Fehler „–“ mit Text für Screenreader.
- `plugin` steht in der Meldung, `note` nennt die Folge für die Seite, `@stage` meldet, was zu sehen ist (`loading`, `component`, `slot`, `none`). Der Fehler selbst steht nur in der Konsole.
- Verschwindet das Element mit dem Fokus, auch in einem Dialog des Bereichs, oder wird die Meldung geschlossen, geht der Fokus auf den Bereich.
- Vue zeichnet den Inhalt in einem eigenen Schritt (`separateContent.ts`). Sonst bräche ein Fehler in `data()` das Zeichnen der ganzen Seite ab, und sie ließe sich nicht mehr bedienen.
- Nicht erfasst: Promises und Zeitgeber, die eine Komponente ohne Vue startet, und ein asynchrones `setup()`; es zeigt nichts an.
- Texte: `() => import('../../extensions/i18n')` in `messages` der `module.ts`.

## Tests

- Vue-Tests, die nach einer Änderung neu zeichnen: erste Zeile `// @vitest-environment client-templates`, Zeichnen mit `tests/support/nodeTree.ts` (Vorbild `emotion-form-errors.test.ts`). Weiterhin ohne Browser.
- `tests/fixtures/shared/`: Beispielantworten der gemeinsamen Endpunkte. Ändert sich eine Antwort der Admin-API, ändert sich die Datei mit.
- Regeln stehen in eigenen Dateien ohne Vue (`lists.ts`, `forms.ts`, `trees.ts`, `media.ts` …) und werden dort geprüft. Die übrigen Vue-Tests rendern nur auf dem Server; Bedienung, Fokus und Aussehen im Browser prüfen.
