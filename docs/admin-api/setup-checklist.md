# Admin-API: Einrichtung

Modul `setup-checklist` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar mit allen Feldern: [`openapi/setup-checklist.yaml`](./openapi/setup-checklist.yaml). Punkte, Regeln und Vergleich mit dem klassischen Erstassistenten: [`../backend/setup-checklist.md`](../backend/setup-checklist.md).

## `GET /v1/setup-checklist` – alle Punkte

Angemeldet, Recht `config` / `read`. Der Stand wird bei jedem Aufruf aus den Daten des Shops gelesen, gespeichert ist nur „nicht nötig“.

- `items[]`: `key`, `status`, `findings`, `facts` (höchstens fünf Namen, `factCount` ist die volle Zahl), `skipped` mit `reason`, `user`, `createdAt`.
- `status`: `open` (es fehlt etwas), `done`, `skipped` (nicht nötig), `unknown` (nicht lesbar, Grund im Log). Ein erledigter Punkt ist `done`, auch wenn er als nicht nötig gekennzeichnet war.
- `findings[]`: `code` und `count`. `check` nennt die [Systemprüfung](./system-check.md), von der der Fund stammt, `shops` höchstens fünf Namen betroffener Shops (leer bei nur einem aktiven Shop).
- `restricted: true`: Dem Benutzer fehlt das Recht des Punkts, `findings`, `facts` und `skipped` sind leer.
- `complete`: Nichts ist offen, und alles war lesbar.

## `POST /v1/setup-checklist/items/{key}/skip` – nicht nötig

Angemeldet, Recht `config` / `update` und das Recht des Punkts; mit Sitzung zusätzlich `X-CSRF-Token`. Rumpf `{"reason": "Verkauf nur auf Rechnung"}`, Pflicht, höchstens 500 Zeichen. Ein neuer Grund ersetzt den alten. Antwort ist die ganze Liste. `404` bei unbekanntem Punkt, `422` bei fehlendem Grund.

## `POST /v1/setup-checklist/items/{key}/skip/delete` – wieder aufnehmen

Rechte wie beim Kennzeichnen, ohne Rumpf. Antwort ist die ganze Liste.
