# Admin-API: Fehlende Bilder

Modul `missing-images` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/missing-images.yaml`](./openapi/missing-images.yaml). Regeln: [`../backend/missing-images.md`](../backend/missing-images.md).

Recht für alle Endpunkte: `article` / `read`. Beide Listen sind exportierbar und sortieren ab Werk nach `id`, damit sie auch bei sehr vielen Varianten schnell sind.

## `GET /v1/missing-images/overview` – Letzte Suche

`lastUpdate` ist der Zeitpunkt der letzten vollständigen Suche nach Dateien (`null`: noch nie), `run` der jüngste Lauf. Starten: `POST /v1/maintenance-runs` mit `kind: image-files`, siehe [`maintenance-runs.md`](./maintenance-runs.md).

## `GET /v1/missing-images/variants` – Varianten ohne eigenes Bild

Aktive Varianten aktiver Artikel. `articleImage`: Der Shop zeigt stattdessen ein Bild des Artikels. `othersHaveImage`: Andere Varianten desselben Artikels haben ein eigenes Bild. Filter zusätzlich `manufacturerId`.

## `GET /v1/missing-images/variants/schema` – Spalten

## `GET /v1/missing-images/originals` – Bilder ohne Datei

`reason`: `no_record` (Medium gelöscht, immer aktuell) oder `no_file` (Datei fehlte bei der letzten Suche).

## `GET /v1/missing-images/originals/schema` – Spalten
