# Einkaufswelten: freie Flächen mit Artikeln füllen

Eine Einkaufswelt kann ihre freien Flächen beim Laden selbst mit Artikeln füllen: aus Product Streams oder Kategorien, in deren Reihenfolge. Fest gesetzte Elemente bleiben an ihrem Platz. Welten ohne diese Einstellung geben dasselbe HTML aus wie vorher und lösen keine zusätzliche Abfrage aus.

Stand: Kern, Darstellung im Shop, Vorschau und Speichern in der Admin-API ([Vorschau](../admin-api/emotion-autofill.md), [Einkaufswelten](../admin-api/emotions.md)), dazu die [Oberfläche](#oberfläche) als Vorschau. Anleitung für Betreiberinnen und Betreiber: [`emotion-autofill-guide.md`](./emotion-autofill-guide.md).

## Aufbau

| Datei | Aufgabe |
|---|---|
| `_sql/migrations/3230-emotion-autofill.php` | Spalte `s_emotion.autofill`; `NULL` = aus |
| `Nuevo5\Components\Emotion\AutofillConfig` | gespeicherte Form, Vorgaben, Prüfung der Eingaben; ohne Datenbank |
| `Nuevo5\Components\Emotion\AutofillReferences` | Prüfung von Streams, Kategorien und Sortierungen |
| `Nuevo5\Components\Emotion\AutofillLayout` | freie Plätze und Positionen; ohne Datenbank |
| `Nuevo5\Components\Emotion\AutofillProducts` | Artikel suchen und laden |
| `Nuevo5\Components\Emotion\InStockCondition` | Bedingung „bestellbar“, unabhängig von der Grundeinstellung `hideNoInStock`; `InStockConditionHandler` für die Datenbanksuche, `InStockSearchHandler` für den Suchserver |
| `Nuevo5\Components\Emotion\EmotionAutofill` | füllt die Welt, liefert weitere Teile |
| `Nuevo5\Components\Emotion\AutofillDate` | kürzere Laufzeit im HTTP-Cache |
| `Nuevo5\AdminApi\Emotion\AutofillPreviewInput`, `AutofillPreview` | Vorschau der Admin-API: Anfrage prüfen, mit denselben Klassen rechnen wie der Shop |
| `themes/Frontend/Responsive/frontend/_public/src/js/jquery.emotion-autofill.js` | Schaltfläche „Weitere Artikel laden“ |

`EmotionService::getList()` ruft `EmotionAutofill::fill()` auf, nachdem die festen Elemente geladen sind. Die Kacheln sind Artikel-Elemente (`emotion-components-article`) mit negativer ID. Sie stehen nie in der Datenbank und erscheinen deshalb nicht im klassischen Modul.

## Gespeicherte Form

```json
{"version":1,"active":true,"rows":8,"tiles":{"xl":{"cols":1,"rows":2},"l":{"cols":1,"rows":2},"m":{"cols":2,"rows":2},"s":{"cols":2,"rows":2},"xs":{"cols":4,"rows":2}},"sources":[{"type":"stream","streamId":12},{"type":"category","categoryId":null,"sortingId":null}],"onlyAvailable":true,"imageOnly":false,"noBorder":false,"loadMore":true}
```

- `rows` (1 bis 50): letzte Zeile, bis zu der gefüllt wird.
- `tiles`: Größe einer Kachel je Ansicht, in Spalten und Zeilen; im Modus `rows` immer eine Zeile.
- `sources` (höchstens 5): der Reihe nach, jeder Artikel nur einmal. `categoryId: null` steht für die Kategorien der Welt, `sortingId: null` für die erste aktive Sortierung.
- `onlyAvailable`: keine ausverkauften Abverkaufsartikel.
- Text, der sich nicht lesen lässt, oder eine andere Version gilt als „aus“ und steht im Protokoll `core`.

`AutofillConfig::validate()` und danach `AutofillReferences::errors()` prüfen Eingaben und geben Listen aus `field` und `code` zurück.

## Regeln

- Kacheln stehen zeilenweise von links oben, nur wo die ganze Kachel Platz hat. Die breiteste aktive Ansicht bestimmt die Zahl der Artikel. Andere Ansichten zeigen dieselben Artikel und wachsen bei Bedarf nach unten.
- Hat ein festes Element für eine Ansicht keine gespeicherte Position, gilt die der nächstkleineren, sonst die Grundposition; so rechnet auch der Designer. Sobald Artikel dazukommen, gibt der Shop diese Position mit aus: Sein Skript ließe das Element sonst oben stehen (Modus `rows`: gar nicht erscheinen).
- Artikel aus festen Elementen (Artikel, Artikel-Slider) kommen nicht noch einmal vor, solange das Element in mindestens einer Ansicht sichtbar ist.
- Es gelten Hauptkategorie des Shops, Kundengruppe und Preise wie im Listing. Bedingungen eines Streams schränken weiter ein und ersetzen diese Grenzen nicht.
- Gelöschte Streams und Kategorien liefern keine Artikel. Scheitert die Suche, bleiben die festen Elemente stehen; der Fehler steht im Protokoll.
- Modus `masonry` wird nicht gefüllt.
- Ein Stream findet dieselben Artikel wie im Listing. Varianten ohne Zeile in `s_articles_attributes` findet die Datenbanksuche nicht. Mit Suchserver gelten Variantenbedingungen nur für Gruppen, die der Variantenfilter der Storefront enthält, mit derselben Angabe zum Aufklappen; das gilt für jede Suche.
- Höchstens 100 Artikel je Teil, 500 insgesamt, 50 Teile.

## Weitere Artikel laden

`GET /widgets/emotion/autofill?emotionId=…&page=2` liefert den nächsten Teil als eigenes Raster mit der Vorlage der Welt und dem Kopf `X-Robots-Tag: noindex, follow`. Ohne weitere Artikel, für inaktive Welten, ohne `loadMore` und für Vorschauen ohne Geheimnis antwortet die Adresse mit `404`. Mit zufälliger Sortierung gibt es nur einen Teil, sonst würden sich Artikel wiederholen. Zeigt der Shop keinen Artikel eines Teils an (z. B. ohne Preis), folgt gleich der nächste, höchstens zehn je Aufruf. Scheitert die Suche, ist das ein Serverfehler und kein `404`: Die Schaltfläche bleibt für einen neuen Versuch stehen.

Die Seiten entstehen bei jedem Aufruf neu: Kommt zwischen zwei Teilen ein Artikel hinzu oder fällt einer weg, kann einer doppelt erscheinen oder fehlen.

Barrierefreiheit: Schaltfläche statt Nachladen beim Scrollen; das Ergebnis steht in einem Bereich mit `role="status"`; danach liegt der Fokus auf dem ersten neuen Artikel, ohne neue Artikel auf der Meldung. Wer inzwischen an einer anderen Stelle der Seite ist, bleibt dort.

Themes mit eigener Vorlage in `widgets/emotion/`, die `index.tpl` nicht erweitert, brauchen den Block `widgets/emotion/index/autofill_more` selbst. Das Skript meldet `plugin/swEmotionAutofill/onLoad`, `onLoaded` und `onFailed`.

## Oberfläche

`admin-app/src/features/emotion-autofill/`: Seite `/emotions/<ID>/autofill` („Freie Flächen“) und die automatischen Kacheln im Designer. „Vorschau“ im Seitenkopf zeigt den Stand im Shop ([Vorschau](./emotion-preview.md)). Wo Artikel stehen, entscheidet nur der Server; die Oberfläche fragt dafür die Vorschau.

| Datei | Aufgabe |
|---|---|
| `autofill.ts` | Vorgaben, Vergleich, Anfrage und Plätze; ohne Vue |
| `useAutofillPreview.ts` | Vorschau 700 ms nach der letzten Änderung; nur die letzte Antwort gilt |
| `useGridAutofill.ts` | Shop, Anfrage und Kacheln für Seite und Designer |
| `EmotionAutofillPage.vue`, `AutofillForm.vue`, `AutofillSources.vue` | Einstellungen |
| `AutofillResult.vue`, `AutofillPreviewGrid.vue` | Ergebnis als Text und als Raster |
| `DesignerAutofill.vue` | Ergebnis unter Raster und Tabelle des Designers |

- **Öffnen ändert nichts.** Ohne gespeicherte Einstellung zeigt die Seite die Vorgaben des Servers, bei weniger Spalten passende Breiten. Beides gilt nicht als Änderung. Gesendet wird nur `autofill`, nie Einstellungen oder Elemente.
- **Designer.** Er zeigt den gespeicherten Stand der Einstellung mit dem gerade bearbeiteten Raster. Die Kacheln laufen über `overlays`, gehören nicht zum Bearbeitungsstand und lassen sich nicht auswählen. Liegt inzwischen ein Element auf einem Platz, verschwindet die Kachel bis zur nächsten Antwort.
- **Nicht gespeicherte Ansichten** fehlen in der Anfrage, damit der Server wie im Shop rechnet.
- **Kein Aufruf**, solange das Füllen aus ist, eine Quelle fehlt oder der Aufbau nicht passt.
- **Ohne Recht auf Product Streams** ist diese Quelle in der Auswahl gesperrt und nennt den Grund. Gespeicherte Streams bleiben und werden beim Speichern nicht erneut geprüft.

## Laufzeit

Gemessen am 2026-12-22 mit MariaDB 10.11 auf einem belegten Testserver, eine Kategorie als Quelle, 16 Artikel, Median aus fünf Läufen: 21 bis 49 ms bei 197 Artikeln, 340 bis 830 ms bei rund 19.900 Artikeln (vervielfachte Demodaten; Sortierung nach Preis am langsamsten). Fast die ganze Zeit entfällt auf die Suche; eine Listing-Suche brauchte dort 280 ms. Jede weitere Quelle kostet eine weitere Suche, falls die vorigen nicht reichen. Das Ergebnis liegt danach im HTTP-Cache. Nicht gemessen: MySQL 8, Elasticsearch, Product Streams mit vielen Bedingungen, größere Sortimente.

## HTTP-Cache

- Cache-IDs zusätzlich zu Welt und Artikeln: `ps<ID>` je Stream und `c<ID>` je Kategorie der Quellen.
- Ein neuer Artikel trägt keine dieser IDs. Gefüllte Welten gelten deshalb höchstens eine Stunde, vor dem Ende ihres Zeitraums (`valid_to`) entsprechend kürzer. Kürzere Zeiten aus den Einstellungen bleiben.

## Klassisches Modul

Speichern, Kopieren und Löschen erhalten bzw. entfernen die Einstellung mit der Welt; die Vorschau übernimmt sie. Vorlagen und Export enthalten sie ebenfalls, verwendet wird sie aber nur im [neuen Backend](./emotion-transfer.md#freie-flächen).
