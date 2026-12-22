# Admin-API: Produktexporte

Modul `product-exports` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/product-exports.yaml`](./openapi/product-exports.yaml). Entscheidungen und Verhalten des Shops: [`../backend/product-exports.md`](../backend/product-exports.md).

Rechte wie im Ext-JS-Backend: Ressource `productfeed` mit `read`, `create`, `update`, `delete`, `generate` und `sqli` (eigenen Filter sehen und ändern).

## `GET /v1/product-exports` – Produktexporte

Angemeldet, Recht `productfeed` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Dateiname, Standard-Sortierung `name`. Filter unter anderem `active`, `formatId`, `shopId` und `interval`. Die Adresse für die Portale steht nur im Detail. Exportierbar als CSV und XLSX.

## `GET /v1/product-exports/schema` – Spalten der Liste

Angemeldet, Recht `productfeed` / `read`.

## `GET /v1/product-exports/{id}` – Produktexport

Angemeldet, Recht `productfeed` / `read`. Alle Felder aus der Tabelle unten, dazu:

| Feld | Bedeutung |
|---|---|
| `url` | Adresse für die Portale mit ihrem Schlüssel. Es zählen nur Nummer und Schlüssel, nicht der Dateiname |
| `lastExport`, `articleCount` | letzte Erzeugung (`null`: noch nie) und Artikel darin |
| `hasOwnFilter`, `ownFilterEditable` | es gibt einen eigenen Filter; das Recht `sqli` ist vorhanden. Ohne das Recht ist `ownFilter` immer `null` |
| `shopInactive`, `categoryMissing`, `customerGroupMissing`, `currencyMissing` | der gewählte Datensatz fehlt oder der Shop ist inaktiv |
| `runId` | offener Lauf, der die Datei erzeugt, sonst `null` |

## `POST /v1/product-exports` – Produktexport anlegen

Angemeldet, Recht `productfeed` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `name` und `fileName`. Ohne weitere Angaben ist der Export inaktiv, enthält aktive Hauptartikel und wird einmal am Tag erzeugt. Den Schlüssel der Adresse vergibt der Server.

| Feld | Regel |
|---|---|
| `name` | bis 255 Zeichen |
| `active` | nur ein aktiver Export hat eine Datei und eine gültige Adresse |
| `fileName` | bis 200 Zeichen, ohne Ordner, ohne ausführbare Endungen (`file_name`) |
| `formatId` | 1 CSV (Semikolon), 2 Text mit Tabulatoren, 3 XML, 4 Text mit senkrechten Strichen; bestimmt die Trennzeichen `{#S#}`, `{#L#}`, `{#F#}` in den Vorlagen |
| `encodingId` | 1 ISO-8859-1, 2 UTF-8 |
| `interval` | Sekunden bis zur nächsten Erzeugung (60 bis 31536000), 0: bei jedem Abruf, -1: nur durch den Cronjob |
| `shopId` | aktiver Shop für Sprache, Links und Preise (`inactive`); `null`: Standardshop |
| `categoryId`, `customerGroupId`, `currencyId` | `null`: wie im Shop |
| `partnerId` | Kennung eines Partners, wird an die Artikel-Links gehängt |
| `allVariants` | jede Variante als eigene Zeile |
| `activeOnly`, `withImageOnly`, `aboveMinStock` | nur aktive Artikel; nur mit Bild; Bestand mindestens so hoch wie der Mindestbestand |
| `minStock`, `minPrice`, `limit` | mindestens dieser Bestand, mindestens dieser Preis (brutto), höchstens so viele Artikel; `null`: ohne Grenze |
| `blockedCategoryIds`, `blockedManufacturerIds`, `blockedArticleIds` | bleiben draußen, Kategorien mit ihren Unterkategorien; je bis 50.000 |
| `ownFilter` | SQL-Bedingung, nur mit dem Recht `sqli` (`sql_privilege`), siehe unten |
| `header`, `body`, `footer` | Smarty, je bis 500.000 Byte. Leerzeichen, Tabulatoren und Zeilenumbrüche bleiben genau erhalten |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_export_attributes` |

**Vorlagenfehler:** `409` mit `code: "template_error"` und `templateErrors` (`field`, `code`, `line`, `message`). `ignorable: true` heißt: Mit `ignoreTemplateErrors: true` lässt sich der Entwurf trotzdem speichern. Das geht nur bei einem inaktiven Export; beim Einschalten werden alle drei Vorlagen geprüft.

**Eigener Filter:** Er wird vor dem Speichern und beim Einschalten ausprobiert. `422` mit einem Code, der mit `sql_` beginnt (zum Beispiel `sql_unknown_column`), ohne das Recht `sqli` nur `sql_faulty`.

## `PUT /v1/product-exports/{id}` – Produktexport ändern

Angemeldet, Recht `productfeed` / `update`. Es ändert sich nur, was gesendet wird: Eine fehlende Liste bleibt, eine leere leert sie, `null` ist ein Fehler (`required`). Pflicht ist `changed` aus der letzten Antwort; `409` mit `code: "changed"`, wenn jemand inzwischen gespeichert hat (`force: true` überschreibt). Die Adresse behält ihren Schlüssel. Die erzeugte Datei wird verworfen und beim nächsten Abruf neu erzeugt.

## `POST /v1/product-exports/{id}/duplicate` – kopieren

Angemeldet, Recht `productfeed` / `create`. Body `{"name": "…"}`. Die Kopie ist inaktiv und hat eine eigene Adresse; ein eigener Filter wird auch ohne das Recht `sqli` übernommen.

## `POST /v1/product-exports/{id}/renew-key` – neue Adresse

Angemeldet, Recht `productfeed` / `update`. Die alte Adresse gilt sofort nicht mehr. Die Antwort ist der Produktexport mit der neuen `url`.

## `DELETE /v1/product-exports/{id}` – löschen

Angemeldet, Recht `productfeed` / `delete`. Datei, Freitextfelder und Sperrlisten werden mit gelöscht.

## `POST /v1/product-exports/{id}/runs` – Datei erzeugen

Angemeldet, Recht `productfeed` / `generate`. Antwort `{"id": 12}`; Fortschritt unter `GET /v1/background-runs/product_export/12`. Ein offener Lauf wird fortgesetzt statt doppelt gestartet. `409` mit `inactive` oder `live` (bei `interval: 0` gibt es keine Datei). Scheitert der Lauf, ist sein `status` `failed`, `result.error.reason` nennt den Grund (`crashed`: der Dienst ist mehrmals mitten im Erzeugen ausgefallen) und bei `template` steht unter `result.error.templateError` die Stelle. Die bisherige Datei bleibt, bis die neue vollständig ist.

## `POST /v1/product-exports/{id}/runs/{runId}/cancel` – Erzeugen abbrechen

Angemeldet, Recht `productfeed` / `generate`. Die bisherige Datei bleibt.

## `POST /v1/product-exports/{id}/preview` – Vorschau

Angemeldet, Recht `productfeed` / `read`. Anfang der Datei mit bis zu zehn Artikeln. Der Body kann ungespeicherte Felder enthalten, das braucht `update`. `POST /v1/product-exports/preview` (Recht `create`) macht dasselbe für einen neuen Export.

```json
{
  "output": "id;name\r\n2;Beispiel\r\n", "truncated": false, "articles": 1, "limited": false,
  "reason": null, "templateError": null, "sqlProblem": null, "hiddenSettings": []
}
```

Gespeichert wird nichts. Scheitert der Export, ist die Antwort trotzdem `200` mit `output: null` und `reason` (`template`, `sql`, `shop`, `settings`, `directory`). `hiddenSettings` nennt Einstellungen des Shops, die die Vorschau nur als `[Name]` zeigt.

## `POST /v1/product-exports/preview` – Vorschau eines neuen Exports

Angemeldet, Recht `productfeed` / `create`. Siehe oben.

## `POST /v1/product-exports/test-sql` – eigenen Filter ausprobieren

Angemeldet, Recht `productfeed` / `sqli`. Body `{"sql": "a.id > 100", "id": 3}`; `id` ist der gespeicherte Export, dessen übrige Einstellungen gelten. Antwort `{"problem": null, "matches": true}`; `matches: false` heißt, dass der Export damit leer wäre. Bei einem Fehler nennt `problem` einen `code` und mit `term` das betroffene Wort. Der Probelauf liest nur und dauert höchstens fünf Sekunden.
