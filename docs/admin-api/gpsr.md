# Admin-API: Rechtliche Produktinformationen (GPSR)

Modul `gpsr` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/gpsr.yaml`](./openapi/gpsr.yaml).

## `GET /v1/legal/gpsr/status` – Artikel mit fehlenden Herstellerangaben (GPSR)

Angemeldet, Recht `article` / `read`. Nur Hinweise, nichts wird blockiert. `status` liefert `active` (Option „Herstellerangaben und Sicherheitshinweise anzeigen“ in mindestens einem Shop an), `articles` und `manufacturers` (Anzahl betroffener aktiver Artikel und Hersteller). `articles` ist eine Liste nach dem Listen-Schema (Suche in Bestellnummer, Artikelname und Hersteller; Filter `noManufacturer`, `noAddress`, `noEmail`, `noResponsiblePerson`) mit `id`, `number`, `name`, `manufacturerId`, `manufacturer` und `missing` (Liste aus `manufacturer`, `address`, `email`, `responsiblePerson`). Regel (Art. 19 VO (EU) 2023/988): Postanschrift und elektronische Adresse des Herstellers; verantwortliche Person in der EU (Name, Anschrift, elektronische Adresse) nur, wenn am Hersteller „außerhalb der EU niedergelassen“ gesetzt ist.

## `GET /v1/legal/gpsr/articles` – Liste der Artikel mit fehlenden Herstellerangaben

Angemeldet, Recht `article` / `read`. Siehe `GET /v1/legal/gpsr/status`.

## `GET /v1/legal/gpsr/articles/schema` – Spalten der GPSR-Übersicht

Angemeldet, Recht `article` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).
