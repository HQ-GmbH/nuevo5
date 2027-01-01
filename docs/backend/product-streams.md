# Product Streams

Modul `product-streams` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/product-streams.md`](../admin-api/product-streams.md).

Liste (`/product-streams`), neuer Stream (`/product-streams/new`) und Detailseite (`/product-streams/{id}`). Das Ext-JS-Modul bleibt erreichbar und liest dieselben Daten.

## Aufbau

| Datei | Aufgabe |
|---|---|
| `Nuevo5\AdminApi\Controller\ProductStreamController` | Endpunkte |
| `Nuevo5\AdminApi\Form\ProductConditions` | Bedingungen prüfen, lesen, speichern; ohne Datenbank |
| `Nuevo5\AdminApi\Form\ConditionValues` | Prüfungen, die auch die Customer Streams nutzen |
| `Nuevo5\AdminApi\ProductStream\ProductConditionCatalog` | Beschreibung für die Oberfläche, Freitextfelder, Prüfung der IDs |
| `Nuevo5\AdminApi\ProductStream\ProductConditionPreview` | Vorschau über die Suche des Shops |
| `admin-app/src/components/ProductConditionEditor.vue`, `ProductConditionField.vue` | Bedingungseditor |
| `admin-app/src/productConditions.ts`, `conditionValues.ts` | Logik des Editors ohne Vue |
| `admin-app/src/features/product-streams/` | Seiten |

## Vergleich mit dem Ext-JS-Modul

- Bedingungen: dieselben Typen. Die Admin-API nimmt keine Klassennamen an, sondern `{type, …}`, und prüft jeden Parameter.
- Unbekannte Bedingungen (z. B. aus Plugins) bleiben beim Speichern erhalten und lassen sich nur ausdrücklich entfernen.
- Mehrere Bedingungen auf Freitextfelder: Im Ext-JS-Modul fielen gespeicherte Bedingungen beim Öffnen auf eine zusammen; dort ist das ebenfalls behoben.
- Freitextfelder: Der Vergleich richtet sich nach der Art des Felds (Text, Zahl, Datum, Ja/Nein, Auswahl, Datensatz).
- Ein Stream nach Bedingungen braucht mindestens eine Bedingung, auf dem Server geprüft.
- Vorschau: folgt der Eingabe, auch ungespeichert, für Shop, Währung und Kundengruppe.
- Löschen nennt vorher die Verwendungen und fragt nach. Es zählen auch Kategorien, die den Stream nur in einer Übersetzung nutzen. Verweist eine Plugin-Tabelle auf den Stream, antwortet die API mit `409`.
- Gleichzeitige Änderungen werden erkannt (`409`).
- Nach dem Speichern erneuert der Shop die betroffenen Seiten im HTTP-Cache, auch die Slider, die die Artikel des Streams nachladen (Cache-ID `ps<ID>`).
- Sortierung: Auswahl aus den angelegten Sortierungen. Ältere Streams mit eigener Sortierung behalten sie, bis jemand eine auswählt. Von Hand sortierte Listen gehören zu einer Kategorie und stehen nicht zur Auswahl.
- Duplizieren kopiert Übersetzungen von Name und Beschreibung nicht, wie bisher.

Hersteller, Kategorien und Eigenschaften in Bedingungen kommen aus der Datensatzsuche. Fehlt einer Rolle das Leserecht dafür, zeigt das Feld nur Anzahl und Nummern; entfernen geht nach einer Rückfrage.

## Bedingungseditor in anderen Modulen

Der Editor kennt keine Product Streams. Ein Modul, das Artikel nach Bedingungen auswählt, bindet ihn so ein:

```vue
<ProductConditionEditor v-model="form.conditions" v-model:unsupported="form.unsupportedConditions" :options="options.conditions" :errors="errors" :readonly="!canSave" />
```

- `options`: das Ergebnis von `ProductConditionCatalog::describe($locale)`, vom Server des Moduls geliefert.
- `errors`: die Fehler der Antwort `422`. Heißt das Feld nicht `conditions`, den Namen mit `field` angeben.
- `unsupported` nur, wenn das Modul fremde Bedingungen speichern kann.
- Texte in `module.ts`: `messages: [() => import('./i18n'), () => import('../../i18n/productConditions'), () => import('../../i18n/shared')]`.

Auf dem Server liest `ProductConditionCatalog::read()` die gespeicherten Bedingungen, `check()` prüft die Eingabe und `toStored()` liefert das Format zum Speichern. Ein neuer Typ braucht einen Eintrag in `ProductConditions`, eine Gruppe in `CONDITION_GROUPS` und je einen Text unter `type` und `help`; `tests/productConditions.test.ts` prüft, dass keiner fehlt.
