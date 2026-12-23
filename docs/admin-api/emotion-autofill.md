# Admin-API: Freie Flächen einer Einkaufswelt füllen

Modul `emotion-autofill` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/emotion-autofill.yaml`](./openapi/emotion-autofill.yaml). Regeln und gespeicherte Form: [`../backend/emotion-autofill.md`](../backend/emotion-autofill.md).

## `POST /v1/emotions/autofill/preview` – Vorschau

Angemeldet, Recht `emotion` / `read`, dazu `productstream` / `read`, sobald eine Quelle ein Product Stream ist; mit Sitzung zusätzlich `X-CSRF-Token`. Rechnet für einen Bearbeitungsstand aus, welche Artikel die freien Flächen füllen und wo sie stehen. Es wird nichts gespeichert.

```json
{
  "cols": 4, "mode": "fluid", "devices": [0, 1, 2, 3, 4], "categoryIds": [5],
  "autofill": {
    "active": true, "rows": 2,
    "tiles": {"xl": {"cols": 1, "rows": 1}, "l": {"cols": 1, "rows": 1}, "m": {"cols": 1, "rows": 1}, "s": {"cols": 2, "rows": 1}, "xs": {"cols": 4, "rows": 1}},
    "sources": [{"type": "category", "categoryId": null, "sortingId": null}],
    "onlyAvailable": true, "imageOnly": false, "noBorder": false, "loadMore": false
  },
  "elements": [{"viewports": {"xl": {"startRow": 1, "startCol": 1, "endRow": 1, "endCol": 4, "visible": true}}}],
  "articleNumbers": ["SW10178"],
  "shopId": 1, "currencyId": null, "customerGroupKey": null
}
```

| Feld | Regel |
|---|---|
| `cols`, `mode`, `devices`, `categoryIds`, `autofill` | Pflicht; `cols` bis 12, `categoryIds` darf leer sein (bis 1000). `autofill` ohne `version`, sonst vollständig |
| `elements` | feste Elemente, bis 1000. Eine nicht genannte Ansicht gleicht der nächstkleineren genannten; gibt es keine, gilt `position`, und ohne `position` steht das Element dort nicht. Zeilen bis 1000. Bei `visible: false` ist keine Fläche nötig |
| `articleNumbers` | Artikel der sichtbaren festen Elemente, bis 1000; sie kommen nicht noch einmal vor. Unbekannte Nummern werden übergangen |
| `shopId` | aktiver Shop. Ohne Angabe gilt der Shop, dessen Hauptkategorie eine der `categoryIds` enthält (bei mehreren zuerst der Standardshop), sonst der Standardshop. Die Antwort nennt ihn in `shopId` |
| `currencyId`, `customerGroupKey` | sonst die Währung des Shops und `EK` |

```json
{
  "reference": "xl", "slots": 4, "placed": 1, "currency": "EUR",
  "items": [{"id": 17, "number": "SW10170", "name": "Rucksack", "price": 69.0, "thumbnail": null,
    "viewports": {"xl": {"startRow": 2, "startCol": 1, "endRow": 2, "endCol": 1}}}],
  "free": {"xl": 3, "l": 3, "m": 3, "s": 2, "xs": 0},
  "sources": [{"state": "ok"}]
}
```

Das Beispiel ist gekürzt: `viewports` enthält alle fünf Ansichten.

- `reference`: Ansicht, deren freie Plätze (`slots`, höchstens 100) die Zahl der Artikel bestimmen. `free`: Felder je Ansicht, die oberhalb der letzten belegten Zeile leer bleiben.
- `sources[].state`: `ok`, `empty` (kein Artikel), `missing` (Stream oder Kategorie gibt es nicht mehr) oder `unused` (die Quellen davor reichten, oder es war nichts zu suchen).
- `422` nennt Felder wie `autofill.sources.0.sortingId`. Eine gelöschte Quelle ist hier kein Fehler, sondern `missing`; der Shop nimmt dann die nächste.
- Im Shop kann die Auswahl abweichen, etwa durch Artikel in Slidern nach Topsellern, die in `articleNumbers` fehlen.
