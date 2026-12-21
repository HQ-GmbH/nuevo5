# Admin-API: Zugangsschlüssel und Rollen

Modul `integration-tokens` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/integration-tokens.yaml`](./openapi/integration-tokens.yaml).

## `GET /v1/integration-tokens` – Zugangsschlüssel auflisten

Angemeldet mit Sitzung, Recht `usermanager` / `read`. Liste ohne die Schlüssel selbst: Name, Anfang des Schlüssels (`prefix`), Rolle, angelegt von und am, Ablauf, Widerruf, letzte Nutzung (höchstens minütlich aktualisiert). Aktive Schlüssel zuerst.

## `POST /v1/integration-tokens` – Zugangsschlüssel anlegen

Angemeldet mit Sitzung, Recht `usermanager` / `create`, mit `X-CSRF-Token`. Inhalt: `name` (1–100 Zeichen), `roleId` (aktive Rolle), optional `expiresAt` als Datum `JJJJ-MM-TT` (nach heute, höchstens 731 Tage voraus; der Schlüssel gilt bis einschließlich dieses Tages) oder `null` für kein Ablaufdatum. Antwort `201` mit `id`, `token` und `expiresAt`. Der Schlüssel steht nur in dieser Antwort.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -X POST -H "X-CSRF-Token: $TOKEN" -H "Content-Type: application/json" \
  -d '{"name": "Warenwirtschaft", "roleId": 4, "expiresAt": "2027-12-31"}' \
  https://shop.example/admin-api/v1/integration-tokens
```

## `DELETE /v1/integration-tokens/{id}` – Zugangsschlüssel widerrufen

Angemeldet mit Sitzung, Recht `usermanager` / `delete`, mit `X-CSRF-Token`. Antwort `204`; ab der nächsten Anfrage gilt der Schlüssel nicht mehr. `404`, wenn es keinen aktiven Schlüssel mit dieser ID gibt.

## `GET /v1/roles` – Rollen

Angemeldet, Recht `usermanager` / `read`. Alle Rollen des Backends mit `id`, `name`, `description`, `enabled` und `admin` (alle Rechte), sortiert nach Name. Das neue Backend nutzt die Liste bei der Auswahl der Rolle eines Zugangsschlüssels.
