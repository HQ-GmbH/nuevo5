# Admin-API: Nicht gefundene Seiten

Modul `not-found-pages` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/not-found-pages.yaml`](./openapi/not-found-pages.yaml). Aufbau und Grenzen: [`../backend/not-found-pages.md`](../backend/not-found-pages.md).

Rechte: `systeminfo` / `read` zum Ansehen, `systeminfo` / `update` für alles, was ändert. Schreibende Aufrufe brauchen mit Sitzung `X-CSRF-Token`.

## `GET /v1/not-found-pages/overview` – Übersicht

`active`, `retentionDays`, `entries`, `maxEntries` und `changed`.

## `PUT /v1/not-found-pages/settings` – Sammeln einstellen

Body: `active`, `retentionDays` (1 bis 365), `changed`, bei Bedarf `force`. Antwort wie die Übersicht. Gilt für alle Shops.

## `GET /v1/not-found-pages` – Adressen

Liste nach den Regeln unter „Listen“, Suche (`q`) in Adresse und Herkunft, Standard-Sortierung `-hits`. `***` in `path` oder `referer` steht für einen entfernten Teil. `redirectable` ist `false`, wenn die Adresse nicht vollständig ist. `redirect.active` ist `false`, wenn die Adresse inzwischen zu etwas anderem gehört. Exportierbar.

## `GET /v1/not-found-pages/schema` – Spalten

## `PUT /v1/not-found-pages/{id}/redirect` – Weiterleiten

Body: `type` (`article`, `category`, `manufacturer`, `shop-page`) und `targetId`. Der Shop leitet die Adresse danach mit 301 auf die aktuelle Adresse des Ziels. Ein zweiter Aufruf ändert das Ziel.

| Antwort | Bedeutung |
|---|---|
| `409`, `code: incomplete` | ein Teil der Adresse wurde entfernt oder sie hat Parameter |
| `409`, `code: taken` | die Adresse gehört zu einem vorhandenen Datensatz, auch als dessen frühere Adresse |
| `422`, `targetId`: `not_found` | das Ziel gibt es nicht |
| `422`, `targetId`: `inactive` | das Ziel ist ausgeschaltet |
| `422`, `targetId`: `no_address` | das Ziel hat in diesem Shop keine SEO-URL |

## `DELETE /v1/not-found-pages/{id}/redirect` – Weiterleitung aufheben

Antwort: der Eintrag. `404`, wenn es keine Weiterleitung gibt.

## `POST /v1/not-found-pages/delete` – Einträge löschen

Body: `ids` (bis 500). Antwort: `deleted`. Weiterleitungen bleiben bestehen.

## `DELETE /v1/not-found-pages` – Liste leeren

Löscht alle Einträge ohne Weiterleitung.
