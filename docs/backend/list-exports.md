# Listenexport

Modul `list-exports` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/list-exports.md`](../admin-api/list-exports.md).

## Neue Liste exportierbar machen

An die Methode, die die Liste mit einer `ListDefinition` beantwortet, neben `#[AdminRoute]`:

```php
#[AdminRoute(path: '/suppliers', methods: ['GET'], name: 'suppliers.list', acl: 'supplier:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
#[ListExport('hersteller', personalData: false)]
public function list(Request $request, AdminApiContext $context): array
```

- Erster Wert: Anfang des Dateinamens. `personalData: true`, sobald Zeilen Angaben zu Personen enthalten; dann wird jeder Abruf protokolliert. `acl` nennt ein weiteres nötiges Recht, sonst genügt das der Liste. Steht das Recht erst mit der Adresse fest, nimmt `acl` deren Parameter auf: `custom{name}:read` wird für `/content-entries/faq` zu `customfaq:read`.
- Die Methode darf nur `Request` und `AdminApiContext` erwarten, muss `ListDefinition::result()` mit den Zeilen der Abfrage zurückgeben (Blättern mit `after`) und für die Sprache den Kontext verwenden, nicht die Sitzung: Im Hintergrund gibt es keine.
- `ListExportTest::testEveryListHasAnExport` schlägt fehl, wenn einer Liste das Attribut fehlt.

In der Oberfläche bekommt `ResourceList` die Eigenschaft `exportable`. Exportiert werden die eingeblendeten Spalten mit den aktuellen Filtern, der Suche und der Sortierung; die Texte lädt der Baustein selbst. Listen ohne `ResourceList` verwenden `components/ListExportButton.vue` mit `resource` (Pfad der Liste), `columns` (sichtbare Spalten mit Überschrift) und `query` (Funktion, die die aktuellen Filter liefert).

Heißt eine Spalte der Seite anders als das Feld der Zeilen (etwa `lastname` zum Sortieren, angezeigt wird der Kunde), nennt sie die Felder mit `exportColumns`; eine leere Liste lässt sie weg (Schaltflächen):

```ts
{ key: 'orderStatusId', title: t('orders.orderStatus'), exportColumns: [{ key: 'orderStatus', title: t('orders.orderStatus') }] },
{ key: 'actions', title: t('articles.actions'), exportColumns: [] },
```

Spalten, die die Liste nicht kennt, fehlen in der Datei; der Dialog nennt sie.

Eingeblendete Spalten von Plugins ([`../plugins/listen.md`](../plugins/listen.md)) stehen mit ihrem Schlüssel `ext.<Präfix>.<Name>` in `columns` und im Parameter `with` der Abfrage. Lässt sich eine nicht lesen, bricht der Export mit `plugin_columns` ab, statt leere Zellen zu liefern.

## Aufbau

- `ExportableLists` findet eine Liste über ihren Pfad. Nur Routen mit dem Attribut sind erreichbar.
- `ListExportRuns` ruft dieselbe Methode auf wie eine Anfrage an die Liste, Seite für Seite zu 500 Zeilen mit Cursor. Filter, Sortierung, Felder und Einschränkungen können deshalb nicht abweichen. Gezählt wird nur einmal (`ListQuery::$countTotal`).
- Die Zeilen werden in `var/nuevo5/list-exports/<id>.jsonl` gesammelt (Ordner 0700, Dateien 0600), der letzte Schritt schreibt CSV oder XLSX Zeile für Zeile. Der Speicherbedarf hängt nicht von der Zahl der Zeilen ab. Bricht ein Schritt ab, verwirft der nächste die nicht verbuchten Zeilen.
- Werden während eines längeren Exports Datensätze geändert, kann ein Datensatz, dessen Sortierwert sich ändert, doppelt vorkommen oder fehlen; das Blättern mit Cursor verschiebt die übrigen nicht.
- Zellen, die eine Tabellenkalkulation als Formel lesen würde, erhalten einen Apostroph (`TableValues::protect`), auch Überschriften.

## Rechte und Datenschutz

- Das Recht der Liste gilt beim Anlegen, bei jedem Schritt und beim Herunterladen. Der Hintergrundlauf prüft den Benutzer oder Zugangsschlüssel, wie er gerade ist (`ListExportAccess`): Ist er gesperrt, widerrufen oder fehlt das Recht, hält der Export mit `forbidden` an.
- Anlegen und Herunterladen von Listen mit personenbezogenen Daten stehen im Modul „Log“ (`s_core_log`): Benutzer, Liste, Zahl der Zeilen, Spalten und Namen der verwendeten Filter, nicht deren Werte. Ohne Protokolleintrag wird die Datei nicht ausgeliefert. Sie haben eine eigene Aufbewahrungsfrist (Einstellung `nuevo5ExportLogDays`, Formular `Log`; neue Shops 365 Tage, bestehende übernehmen beim Update die Frist des Backend-Protokolls; 0 = nie löschen) und lassen sich vorher weder im neuen noch im klassischen Backend löschen (`BackendLogDeletion`).
- Kunden, Bestellungen und abgebrochene Bestellungen brauchen zum Exportieren ein eigenes Recht: `customer`, `order` bzw. `canceledorder` / `export`. Migration 3226 gibt es allen Rollen, die die Liste bis dahin lesen durften.
- Eintrag und Datei werden nach einem Tag gelöscht, nach jedem Lauf des Cronjobs `Nuevo5BackgroundRuns` und beim Anlegen eines Exports.
