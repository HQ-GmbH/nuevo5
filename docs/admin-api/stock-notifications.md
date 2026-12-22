# Admin-API: Benachrichtigungen bei Verfügbarkeit

Modul `stock-notifications` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/stock-notifications.yaml`](./openapi/stock-notifications.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/stock-notifications.md`](../backend/stock-notifications.md).

Rechte wie im Ext-JS-Backend mit der Ressource `notification`: `read` und `delete` (Anmeldungen löschen, Aufbewahrung ändern).

## `GET /v1/stock-notifications/overview` – Übersicht

Angemeldet, Recht `notification` / `read`. `waiting` (Anmeldungen ohne E-Mail), `sent`, `articles` (Artikelnummern, auf die jemand wartet), `cronjob` (`id`, `active`, `state`, `lastRun` oder `null`), `retentionDays` (0: Anmeldungen bleiben) und `changed`.

## `GET /v1/stock-notifications/articles` – Gewünschte Artikel

Angemeldet, Recht `notification` / `read`. Liste nach den Regeln unter „Listen“, eine Zeile je Artikelnummer; Suche (`q`) in Artikelnummer und Name, Standard-Sortierung `-waiting`. `state` sagt, was als Nächstes geschieht:

| `state` | Bedeutung |
|---|---|
| `ready` | E-Mails gehen mit dem nächsten Lauf des Cronjobs hinaus |
| `waiting` | Bestand fehlt oder liegt unter der Mindestabnahme |
| `inactive` | Artikel oder Variante ist inaktiv |
| `disabled` | Benachrichtigung ist beim Artikel ausgeschaltet |
| `missing` | Artikelnummer gibt es nicht mehr |
| `done` | niemand wartet |

## `GET /v1/stock-notifications/articles/schema` – Spalten der Artikel

Angemeldet, Recht `notification` / `read`.

## `GET /v1/stock-notifications` – Anmeldungen

Angemeldet, Recht `notification` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in E-Mail-Adresse, Artikelnummer und Artikel, Standard-Sortierung `-date`. `customer` nennt die Kundin oder den Kunden mit dieser Adresse, nur mit dem Recht `customer` / `read`. `sentAt` ist der Zeitpunkt der E-Mail. Exportierbar als CSV und XLSX (personenbezogen, wird protokolliert).

## `GET /v1/stock-notifications/schema` – Spalten der Anmeldungen

Angemeldet, Recht `notification` / `read`.

## `PUT /v1/stock-notifications/settings` – Aufbewahrung ändern

Angemeldet, Recht `notification` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `retentionDays` (0 bis 3650) und `changed`, bei Bedarf `force`. Antwort wie die Übersicht. Gelöscht wird nach dem nächsten Lauf des Cronjobs, nur bereits benachrichtigte Anmeldungen.

## `DELETE /v1/stock-notifications/{id}` – Anmeldung löschen

Angemeldet, Recht `notification` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `204`, `404` bei unbekannter ID. Niemand wird informiert.

## `POST /v1/stock-notifications/delete` – Mehrere löschen

Angemeldet, Recht `notification` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `ids`, bis 500. Antwort: `deleted` (Anzahl).
