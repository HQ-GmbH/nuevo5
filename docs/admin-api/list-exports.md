# Admin-API: Listenexport

Modul `list-exports` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/list-exports.yaml`](./openapi/list-exports.yaml).

Jede Liste mit Listen-Schema lässt sich als CSV oder XLSX ausgeben, mit denselben Filtern, derselben Suche, Sortierung und denselben Rechten wie die Liste. Die Endpunkte stehen jedem angemeldeten Benutzer offen; geprüft wird bei jedem Aufruf das Recht der Liste, bei Artikelübersicht, Kunden, Bestellungen und abgebrochenen Bestellungen zusätzlich `export` derselben Ressource (`articlelist`, `customer`, `order`, `canceledorder`). Einen Export sieht nur, wer ihn angelegt hat (Benutzer oder Zugangsschlüssel), sonst `404`.

## `GET /v1/list-exports` – Eigene Exporte

Angemeldet. Exporte des letzten Tages, neueste zuerst, höchstens 20. `list=/customers` nennt nur die einer Liste.

## `POST /v1/list-exports` – Liste exportieren

Angemeldet, Recht der Liste. Beispiel:

```json
{
  "list": "/customers",
  "query": "filter[active]=true&sort=-id",
  "format": "xlsx",
  "columns": [{"name": "number", "title": "Kundennummer"}, {"name": "lastname", "title": "Nachname"}],
  "language": "de"
}
```

- `list`: Pfad der Liste ohne Version, auch mit Nummer (`/articles/12/variants`). Unbekannt: `422`, Code `unknown`.
- `query`: Filter, Suche und Sortierung wie in der Adresse der Liste. `limit`, `page` und `after` sowie unbekannte Parameter ergeben `400`.
- `columns`: Felder der Liste in dieser Reihenfolge, in Objekte mit Punkt (`payment.name`). Ohne Angabe alle Felder.
- `format`: `csv` (Standard) oder `xlsx`; `options` für CSV: `delimiter`, `encoding`, `decimal` (ohne Angabe Komma für `de`, Punkt für `en`).
- `language`: `de` oder `en` für „ja“/„nein“. Datum mit Uhrzeit steht als `2026-12-21 14:05:00` in der Datei.

Bis 2.000 Zeilen ist die Datei in der Regel in der Antwort fertig (`fileReady`), sonst läuft der Export im Hintergrund weiter ([`background-runs.md`](./background-runs.md)). `409` mit `code`: `no_rows`, `too_many` (mehr als 200.000 Zeilen), `too_many_open` (drei unfertige Exporte), `plugin_columns` (eine Spalte eines Plugins ließ sich nicht lesen).

## `GET /v1/list-exports/{id}` – Stand eines Exports

`status` (`open`, `done`), `total`, `done`, `background`, `backgroundError`, `fileReady`, `expiresAt`.

## `POST /v1/list-exports/{id}/step` – Export fortsetzen

`{"background": true}` übergibt den Export (erneut) dem Hintergrund, etwa nach `backgroundError`. `{"limit": 500}` liest höchstens so viele Zeilen in dieser Anfrage, für Skripte ohne Hintergrundverarbeitung. `409`: `closed`, `busy`.

## `GET /v1/list-exports/{id}/download` – Datei herunterladen

Als Anhang, z. B. `kunden-2026-12-21.csv`. `409` mit `no_file`, solange der Export läuft oder wenn die Datei gelöscht ist.

## `DELETE /v1/list-exports/{id}` – Export löschen

Löscht Eintrag und Datei, auch bei einem laufenden Export. Sonst geschieht das nach einem Tag von selbst.
