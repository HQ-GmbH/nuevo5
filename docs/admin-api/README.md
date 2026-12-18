# Admin-API

Die Admin-API ist die Schnittstelle des neuen nuevo5-Backends. Alles, was das neue Backend kann, geht auch über die Admin-API. Architektur: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md). Maschinenlesbare Beschreibung: [`openapi.yaml`](./openapi.yaml) (OpenAPI 3.1).

Stand: 17.12.2026, Schritt C1a. Verfügbar sind Anmeldung, Abmeldung, der angemeldete Benutzer und das Menü. Weitere Bereiche folgen mit den Modulwellen; jeder Endpunkt wird im selben Pull Request hier und in `openapi.yaml` beschrieben.

Die bisherige REST-API unter `/api/` bleibt unverändert bestehen.

## Einstieg

- **Adresse:** `https://<shop>/admin-api/v1/…`. Liegt der Shop in einem Unterverzeichnis, steht es davor (`https://<host>/<verzeichnis>/admin-api/v1/…`). Der Pfad `admin-api` lässt sich in `config.php` ändern:

  ```php
  'admin' => [
      'path' => 'verwaltung',          // neues Backend, Standard: admin
      'api_path' => 'verwaltung-api',  // Admin-API, Standard: admin-api
  ],
  ```

  Erlaubt ist ein Pfadabschnitt aus Kleinbuchstaben, Ziffern und Bindestrichen. Pfade, die der Shop selbst nutzt (z. B. `backend`, `api`, `widgets`), sind nicht erlaubt. Die Admin-API-Pfade haben Vorrang vor SEO-URLs des Shops.
- **Format:** JSON in UTF-8. Anfragen mit Inhalt senden `Content-Type: application/json`.
- **Version:** `v1` im Pfad. Innerhalb von `v1` kommen nur Erweiterungen hinzu (neue Endpunkte, neue Felder). Wer Antworten auswertet, muss unbekannte Felder ignorieren.
- **Alle Routen anzeigen:** `bin/console nuevo5:admin-api:routes` (mit `--json` maschinenlesbar), einschließlich der Routen installierter Plugins.

## Anmeldung

Die Admin-API nutzt die Benutzer, Passwörter und Rollen des Backends und dieselbe Sitzung wie das Ext-JS-Backend. Wer sich über die Admin-API anmeldet, ist auch im Ext-JS-Backend angemeldet, und umgekehrt. Abmelden beendet die Sitzung für beide.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -c cookies.txt -H 'Content-Type: application/json' \
  -d '{"username": "demo", "password": "…"}' \
  https://shop.example/admin-api/v1/auth/login
```

Antwort (gekürzt):

```json
{
  "user": {"id": 1, "username": "demo", "name": "Demo", "email": "demo@example.org", "locale": "de_DE", "role": {"id": 1, "name": "local_admins"}},
  "csrfToken": "Ab3…",
  "paths": {"admin": "admin", "adminApi": "admin-api", "legacyBackend": "backend"}
}
```

- Falscher Benutzername, falsches Passwort und gesperrtes Konto ergeben dieselbe Antwort `401`. Nach mehreren Fehlversuchen wird das Konto wie im Ext-JS-Backend zeitweise gesperrt.
- Die Sitzung läuft nach der Zeit ab, die im Backend unter „Backend-Timeout“ eingestellt ist.
- Das Sitzungs-Cookie ist `HttpOnly` und `SameSite=Lax`, bei HTTPS `Secure`. Es gilt nur für die Pfade der Admin-API und des Ext-JS-Backends, nicht für den Shop.

Zugangsschlüssel für Anbindungen (ERP, Skripte, KI) ohne Benutzerpasswort kommen mit Schritt C1d. Bis dahin ist die Admin-API für das Backend selbst gedacht; Anbindungen nutzen weiter die REST-API unter `/api/`.

## Schreibende Anfragen und CSRF

Jede schreibende Anfrage (`POST`, `PUT`, `PATCH`, `DELETE`) mit Sitzung braucht die Kopfzeile `X-CSRF-Token` mit dem Wert `csrfToken` aus der Anmeldung oder aus `GET /v1/me`. Es ist derselbe Token wie im Ext-JS-Backend. Ausnahme: die Anmeldung selbst.

Anfragen von fremden Ursprüngen (Kopfzeile `Origin` mit anderer Adresse) werden abgelehnt. CORS ist nicht freigeschaltet.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```js
// im Browser, auf derselben Adresse wie der Shop
const login = await fetch('/admin-api/v1/auth/login', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ username, password }),
});
const { csrfToken } = await login.json();

await fetch('/admin-api/v1/auth/logout', {
  method: 'POST',
  headers: { 'X-CSRF-Token': csrfToken },
});
```

## Rechte

Es gelten die Rollen und Rechte der Benutzerverwaltung des Backends (ACL). Jeder Endpunkt legt fest, was er braucht:

| Angabe | Bedeutung |
|---|---|
| `public` | ohne Anmeldung (nur `auth/login`) |
| `authenticated` | jeder angemeldete Backend-Benutzer |
| `ressource:recht`, z. B. `order:read` | Recht der Rolle auf die ACL-Ressource |

Ein Recht auf eine Ressource, die es nicht gibt, ist nie erteilt, auch nicht für Administratoren. Ohne Recht antwortet die API mit `403`.

## Fehler

Fehler kommen als `application/problem+json` nach RFC 9457:

```json
{"type": "about:blank", "title": "Unauthorized", "status": 401, "detail": "Sign in first."}
```

| Status | Bedeutung |
|---|---|
| 400 | Anfrage fehlerhaft, z. B. Pflichtfeld fehlt oder kein gültiges JSON |
| 401 | nicht angemeldet, Sitzung abgelaufen oder Anmeldung fehlgeschlagen |
| 403 | Recht fehlt, CSRF-Token fehlt oder falsch, fremder Ursprung |
| 404 | Endpunkt oder Datensatz nicht gefunden |
| 405 | Methode nicht erlaubt (Kopfzeile `Allow` nennt die erlaubten) |
| 413 | Inhalt zu groß (mehr als 1 MB JSON) |
| 415 | Inhalt nicht als `application/json` gesendet |
| 500 | interner Fehler; Einzelheiten stehen nur im Log des Shops |

Fehlerantworten enthalten keine Pfade, SQL-Befehle oder Stacktraces.

## Anbindungen mit Zugangsschlüssel

Für Warenwirtschaft, Skripte oder Assistenten gibt es Zugangsschlüssel statt Benutzername und Passwort (seit C1d). Ein Schlüssel hat die Rechte einer Rolle des Backends, ein optionales Ablaufdatum und lässt sich jederzeit widerrufen.

- Anlegen: im neuen Backend unter „Zugangsschlüssel“ oder mit `POST /v1/integration-tokens`. Der Schlüssel (`nv5at_…`) wird **nur einmal** angezeigt; gespeichert wird nur sein SHA-256-Hash.
- Senden: Kopfzeile `Authorization: Bearer <schlüssel>`. Keine Sitzung, kein Cookie, kein CSRF-Token.
- Unbekannte, abgelaufene oder widerrufene Schlüssel bekommen `401` mit `WWW-Authenticate: Bearer error="invalid_token"`. Ist die Rolle des Schlüssels deaktiviert, gilt dasselbe.
- Mit einem Schlüssel lassen sich keine Schlüssel verwalten und keine Sitzung beenden (`403`). So kann ein verlorener Schlüssel sich nicht selbst verlängern.
- Für Anbindungen eine eigene Rolle mit genau den nötigen Rechten anlegen, nicht die Administrator-Rolle. Schlüssel nicht in Repositories, Tickets oder Chats ablegen.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -H "Authorization: Bearer $NUEVO5_TOKEN" https://shop.example/admin-api/v1/menu
```

## Endpunkte

### `POST /v1/auth/login` – anmelden

Ohne Anmeldung. Inhalt: `username`, `password`, optional `localeId` (Sprache des Backends). Antwort wie unter „Anmeldung“.

### `POST /v1/auth/logout` – abmelden

Angemeldet, mit `X-CSRF-Token`. Antwort `204` ohne Inhalt; die Sitzung ist für beide Backends beendet.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -X POST -H "X-CSRF-Token: $TOKEN" https://shop.example/admin-api/v1/auth/logout
```

### `GET /v1/me` – angemeldeter Benutzer

Angemeldet. Antwort wie bei der Anmeldung: Benutzer, Rolle, Sprache, CSRF-Token und die eingestellten Pfade. Mit einem Zugangsschlüssel beschreibt `user` den Schlüssel (`id` 0, `username` `integration:<name>`, Rolle des Schlüssels) und `csrfToken` ist `null`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt https://shop.example/admin-api/v1/me
```

### `GET /v1/menu` – Menü

Angemeldet. Das Hauptmenü des Backends aus der Menüverwaltung, in der Sprache des Benutzers, gefiltert nach den Rechten der Rolle (gleiche Regeln wie das Ext-JS-Menü). Kategorien ohne sichtbare Einträge fehlen.

```json
{"items": [
  {"id": 1, "label": "Artikel", "icon": "ico package_green", "controller": null, "action": null, "shortcut": null,
   "target": "legacy", "hasLegacyHandler": false, "children": [
     {"id": 2, "label": "Anlegen", "icon": "sprite-inbox--plus", "controller": "Article", "action": "Detail",
      "shortcut": "STRG + ALT + N", "target": "legacy", "hasLegacyHandler": false, "children": []}
  ]}
]}
```

`target` ist vorerst immer `legacy`: Der Eintrag öffnet das Ext-JS-Modul im Kompatibilitätsmodus. Das neue Backend bettet dazu `/backend/?nuevo5Embed=<id>` ein; das Ext-JS-Backend prüft den Eintrag dort mit denselben Regeln wie dieser Endpunkt. Sobald ein Modul im neuen Backend vorhanden ist, kommt ein weiterer Wert hinzu. `hasLegacyHandler` kennzeichnet Einträge, die im Ext-JS-Backend eigenen JavaScript-Code ausführen statt ein Modul zu öffnen.

### `GET /v1/integration-tokens` – Zugangsschlüssel auflisten

Angemeldet mit Sitzung, Recht `usermanager` / `read`. Liste ohne die Schlüssel selbst: Name, Anfang des Schlüssels (`prefix`), Rolle, angelegt von und am, Ablauf, Widerruf, letzte Nutzung (höchstens minütlich aktualisiert). Aktive Schlüssel zuerst.

### `POST /v1/integration-tokens` – Zugangsschlüssel anlegen

Angemeldet mit Sitzung, Recht `usermanager` / `create`, mit `X-CSRF-Token`. Inhalt: `name` (1–100 Zeichen), `roleId` (aktive Rolle), optional `expiresAt` als Datum `JJJJ-MM-TT` (nach heute, höchstens 731 Tage voraus; der Schlüssel gilt bis einschließlich dieses Tages) oder `null` für kein Ablaufdatum. Antwort `201` mit `id`, `token` und `expiresAt`. Der Schlüssel steht nur in dieser Antwort.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -X POST -H "X-CSRF-Token: $TOKEN" -H "Content-Type: application/json" \
  -d '{"name": "Warenwirtschaft", "roleId": 4, "expiresAt": "2027-12-31"}' \
  https://shop.example/admin-api/v1/integration-tokens
```

### `DELETE /v1/integration-tokens/{id}` – Zugangsschlüssel widerrufen

Angemeldet mit Sitzung, Recht `usermanager` / `delete`, mit `X-CSRF-Token`. Antwort `204`; ab der nächsten Anfrage gilt der Schlüssel nicht mehr. `404`, wenn es keinen aktiven Schlüssel mit dieser ID gibt.

### `GET /v1/roles` – Rollen

Angemeldet, Recht `usermanager` / `read`. Alle Rollen des Backends mit `id`, `name`, `description`, `enabled` und `admin` (alle Rechte), sortiert nach Name. Das neue Backend nutzt die Liste bei der Auswahl der Rolle eines Zugangsschlüssels.

## Für Plugin-Hersteller

Eigene Endpunkte: [`plugins.md`](./plugins.md).
