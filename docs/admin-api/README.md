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
| 400 | Anfrage fehlerhaft, z. B. Pflichtfeld fehlt, kein gültiges JSON oder unbekannter Query-Parameter |
| 401 | nicht angemeldet, Sitzung abgelaufen oder Anmeldung fehlgeschlagen |
| 403 | Recht fehlt, CSRF-Token fehlt oder falsch, fremder Ursprung |
| 404 | Endpunkt oder Datensatz nicht gefunden |
| 405 | Methode nicht erlaubt (Kopfzeile `Allow` nennt die erlaubten) |
| 413 | Inhalt zu groß (mehr als 1 MB JSON) |
| 415 | Inhalt nicht als `application/json` gesendet |
| 422 | Werte passen nicht zur Feldbeschreibung; `errors` nennt je Feld `field` und `code` |
| 500 | interner Fehler; Einzelheiten stehen nur im Log des Shops |

Fehlerantworten enthalten keine Pfade, SQL-Befehle oder Stacktraces.

### Unbekannte Query-Parameter

Jeder Endpunkt nimmt nur die Query-Parameter an, die er kennt; sie stehen in `openapi.yaml` beim Endpunkt und in `bin/console nuevo5:admin-api:routes` (Spalte „Query“). Jeder andere Parameter ergibt `400`, auch bei schreibenden Anfragen und bei Endpunkten ohne Parameter. So fällt ein Tippfehler sofort auf, statt still eine ungefilterte Liste zu liefern (z. B. `search` statt `q`: vorher kamen einfach die ersten Artikel zurück). Bei Array-Parametern zählt der Wurzelname: `filter` erlaubt `filter[active]=true`. Geprüft wird nach Anmeldung und Rechteprüfung.

```json
{"type": "about:blank", "title": "Bad Request", "status": 400,
 "detail": "Unknown query parameter(s): search. Allowed: attributes, conditions, filter, limit, page, q, sort.",
 "unknownParameters": ["search"], "allowedParameters": ["attributes", "conditions", "filter", "limit", "page", "q", "sort"]}
```

Hinweis für Anbindungen und Skripte (seit 21.12.2026): Parameter, die bisher stillschweigend übergangen wurden, führen jetzt zu `400`. Dazu gehören auch Cache-Brecher wie `_=` oder `t=`; die Antworten der API werden ohnehin nicht zwischengespeichert (`Cache-Control: no-store`). Für Plugin-Endpunkte gilt dieselbe Regel; ihre Parameter deklariert das Plugin ([`plugins.md`](./plugins.md)).

Bei `422` steht in `errors` je Feld ein Code: `unknown` (Feld gibt es nicht), `unsupported` (nur im Ext-JS-Backend bearbeitbar), `scope` (Feld gilt für alle Shops und ist nur mit Shop 1 schreibbar), `type` (falscher JSON-Typ), `required`, `length`, `min`, `max`, `option` (keine der Auswahlmöglichkeiten). Gespeichert wird dann nichts.

```json
{"type": "about:blank", "title": "Unprocessable Content", "status": 422, "detail": "Some values are not valid.",
 "errors": [{"field": "timeout", "code": "max"}]}
```

## Listen

Alle Listen-Endpunkte folgen demselben Schema (Schritt C2b):

| Parameter | Bedeutung |
|---|---|
| `limit` | Zeilen je Seite, 1 bis 500, Standard 25 |
| `page` | Seite, ab 1 |
| `after` | statt `page`: Wert von `meta.next` der vorigen Antwort (Keyset-Pagination, siehe unten) |
| `sort` | bis zu 3 Spalten, durch Komma getrennt; `-` davor sortiert absteigend, z. B. `sort=-active,label` |
| `filter[spalte]=wert` | gleich |
| `filter[spalte][operator]=wert` | `eq`, `ne`, `lt`, `lte`, `gt`, `gte`, `contains`, `in` (Werte durch Komma getrennt) |
| `q` | Suche in den dafür freigegebenen Spalten, höchstens 100 Zeichen |

Welche Spalten sortiert, gefiltert und durchsucht werden können, nennt `GET /v1/<bereich>/schema` (`columns` mit `name`, `type`, `sortable`, `slowSort`, `filters`, `searchable`). Wahrheitswerte als `true`/`false`, Datumswerte als `JJJJ-MM-TT` oder ISO 8601. Alles andere ergibt `400`. Antwort:

```json
{"data": [{"name": "SwagExample", "active": true}], "meta": {"total": 42, "page": 1, "limit": 25, "next": "eyJzIjoibGFiZWwiLCJ2IjpbIlN3YWdFeGFtcGxlIiw3XX0"}}
```

**Keyset-Pagination:** Für große Listen (Bestellungen, Kunden, Artikel) und für Anbindungen, die eine Liste vollständig durchlaufen, `after` statt `page` verwenden. `meta.next` ist ein Cursor auf die letzte Zeile der Seite. Mit `after=<meta.next>` und sonst gleichen Parametern (`sort`, `filter`, `q`, `limit`) liefert die nächste Anfrage die Zeilen dahinter. Die Datenbank springt dabei direkt an die Stelle, statt alle vorigen Zeilen zu zählen und zu überspringen (`OFFSET`). Tiefe Seiten bleiben so schnell, und neu hinzukommende Zeilen verschieben die Seiten nicht. `meta.next` ist `null`, wenn die Seite nicht voll ist. Ist die letzte Seite genau voll, liefert die folgende Anfrage eine leere Liste. Ein Cursor gilt nur für die Sortierung, für die er erstellt wurde; sonst gibt es `400`. `after` und `page` größer 1 schließen sich aus. `meta.total` zählt weiterhin alle passenden Zeilen.

**Sortierung ohne Index:** `slowSort: true` kennzeichnet Spalten, die sortiert werden können, für die die Datenbank aber keinen Index hat. Das betrifft vor allem Freitextfelder (`attr.*`). Die Datenbank liest und sortiert dann alle passenden Zeilen, bevor sie die erste Seite liefert. Bei großen Listen besser zuerst filtern. Wer oft nach einem Freitextfeld sortiert, kann dafür einen Index anlegen; das ist eine Entscheidung des Shopbetreibers und gehört nicht zum Standard.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -H "Authorization: Bearer $NV5_TOKEN" \
  "https://shop.example/admin-api/v1/plugins?filter%5Bactive%5D=true&sort=label&limit=50"

# nächste Seite per Cursor (Wert von meta.next)
curl -H "Authorization: Bearer $NV5_TOKEN" \
  "https://shop.example/admin-api/v1/orders?sort=-orderTime&limit=500&after=$NEXT"
```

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

Angemeldet. Antwort wie bei der Anmeldung: Benutzer, Rolle (`id`, `name`, `admin` für die Administratorrolle mit allen Rechten), Sprache, CSRF-Token und die eingestellten Pfade. Mit einem Zugangsschlüssel beschreibt `user` den Schlüssel (`id` 0, `username` `integration:<name>`, Rolle des Schlüssels) und `csrfToken` ist `null`.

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

### `GET /v1/plugins` – Plugins

Angemeldet, Recht `pluginmanager` / `read` (wie der Plugin-Manager im Ext-JS-Backend). Liste nach dem Listen-Schema mit `name`, `label` (in der Sprache des Benutzers; sortiert wird nach der Grundbezeichnung), `version`, `author`, `source`, `active`, `installed`, `installedAt`, `updatedAt`, `hasConfig`. Suche in Name, Bezeichnung und Hersteller. Standardsortierung `label`.

### `GET /v1/plugins/schema` – Spalten der Plugin-Liste

Angemeldet, Recht `pluginmanager` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

### `GET /v1/legal/gpsr/status` – Artikel mit fehlenden Herstellerangaben (GPSR)

Angemeldet, Recht `article` / `read`. Nur Hinweise, nichts wird blockiert. `status` liefert `active` (Option „Herstellerangaben und Sicherheitshinweise anzeigen“ in mindestens einem Shop an), `articles` und `manufacturers` (Anzahl betroffener aktiver Artikel und Hersteller). `articles` ist eine Liste nach dem Listen-Schema (Suche in Bestellnummer, Artikelname und Hersteller; Filter `noManufacturer`, `noAddress`, `noEmail`, `noResponsiblePerson`) mit `id`, `number`, `name`, `manufacturerId`, `manufacturer` und `missing` (Liste aus `manufacturer`, `address`, `email`, `responsiblePerson`). Regel (Art. 19 VO (EU) 2023/988): Postanschrift und elektronische Adresse des Herstellers; verantwortliche Person in der EU (Name, Anschrift, elektronische Adresse) nur, wenn am Hersteller „außerhalb der EU niedergelassen“ gesetzt ist.
### `GET /v1/legal/gpsr/articles` – Liste der Artikel mit fehlenden Herstellerangaben

Angemeldet, Recht `article` / `read`. Siehe `GET /v1/legal/gpsr/status`.

### `GET /v1/legal/gpsr/articles/schema` – Spalten der GPSR-Übersicht

Angemeldet, Recht `article` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).
### `GET /v1/plugins/configurable` – Plugins mit Konfiguration

Angemeldet, Recht `config` / `read` (wie das Laden der Plugin-Konfiguration im Ext-JS-Backend). Installierte Plugins mit einem Konfigurationsformular (`config.xml`): `name`, `label` in der Sprache des Benutzers, `active`. Sortiert nach `label`.

### `GET /v1/plugins/{name}/config` – Konfiguration eines Plugins

Angemeldet, Recht `config` / `read`. Optional `?shopId=` (Standard 1). Antwort:

- `plugin` (`name`, `label`, `description` als reiner Text), `shopId`, `shops` (alle Shops mit `id`, `name`, `default`, `mainId`).
- `fields`: Feldbeschreibungen mit `name`, `type` (`text`, `textarea`, `password`, `html`, `color`, `boolean`, `integer`, `float`, `select`, `date`, `datetime`, `time`, `interval`), `label`, `help` (reiner Text), `required`, `scope` (`shop` oder `global`), `default`, `value` (der für diesen Shop geltende Wert), `inherited` (der Shop hat keinen eigenen Wert), `readOnly` (globales Feld bei einem anderen Shop als 1), je nach Typ `maxLength`, `min`, `max`, `options` (`value`, `label`) und `multiple`.
- Datum, Uhrzeit, Intervall (seit 17.12.2026): `date` als `JJJJ-MM-TT`, `datetime` als `JJJJ-MM-TT hh:mm:ss`, `time` als `hh:mm:ss`, `interval` in ganzen Sekunden (0 oder mehr). Gespeichert wird im Format des klassischen Backends (`JJJJ-MM-TTThh:mm:ss` ohne Zeitzone, Uhrzeit auf den 1.1.2008), damit beide Backends und die Plugins dieselben Werte lesen. Nicht lesbare gespeicherte Werte erscheinen als `null`.
- Passwortfelder: `value` ist immer `null`; `isSet` sagt, ob ein Passwort gespeichert ist. Gespeicherte Passwörter verlassen den Server nicht.
- `unsupported`: Elemente, die nur das Ext-JS-Backend darstellen kann, mit `name`, `label` und `reason` (`type`: Medienauswahl, Baum, Schaltfläche oder unbekannter Typ; `extjs`: eigener Ext-JS-Code oder eine in Ext JS definierte Auswahlliste). Werte dieser Elemente werden nicht ausgegeben. Bearbeiten im klassischen Backend (Kompatibilitätsmodus).

### `PUT /v1/plugins/{name}/config` – Konfiguration speichern

Angemeldet, Recht `config` / `update`, mit `X-CSRF-Token` (bei Sitzung). Optional `?shopId=` (Standard 1). Inhalt: `values` mit den Feldern, die sich ändern sollen; nicht genannte Felder bleiben unverändert. `null` entfernt den eigenen Wert des Shops, dann gilt wieder der geerbte Wert bzw. die Vorgabe. Pflichtfelder werden nur für Shop 1 geprüft. Der Server prüft alle Werte; ist einer ungültig, wird nichts gespeichert (`422`). Danach wird der zwischengespeicherte Konfigurationsstand des Plugins verworfen. Antwort wie bei `GET`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -X PUT -H "Authorization: Bearer $NV5_TOKEN" -H "Content-Type: application/json" \
  -d '{"values": {"apiUrl": "https://erp.example.org", "timeout": 30}}' \
  "https://shop.example/admin-api/v1/plugins/MeinPlugin/config?shopId=1"
```

Unterschied zum Ext-JS-Backend: Die Ereignisse `Shopware_Controllers_Backend_Config_Before_Save_Config_Element` und `…_After_Save_Config_Element` des Ext-JS-Controllers werden hier nicht ausgelöst; gespeichert wird über den Konfigurations-Writer von Shopware (`Shopware\Components\Plugin\Configuration\WriterInterface`), wie bei Plugins, die ihre Konfiguration selbst schreiben.

### `GET /v1/attributes/{table}` – Freitextfelder einer Tabelle

Angemeldet, ohne besonderes Recht: Wie im Ext-JS-Backend darf jeder Backend-Benutzer die Beschreibungen der Freitextfelder lesen, weil jedes Modulformular sie zeigt. `table` ist eine Attribut-Tabelle, z. B. `s_articles_attributes` oder `s_order_attributes`; eine andere Tabelle ergibt `404`. Antwort:

- `fields`: alle Freitextfelder, die in der Freitextfeld-Verwaltung angelegt und „im Backend anzeigen“ markiert sind, sortiert nach Position. Je Feld `name` (Spalte), `type` (`text`, `textarea`, `html`, `boolean`, `integer`, `float`, `select`, `date` als `JJJJ-MM-TT`, `datetime` als `JJJJ-MM-TT hh:mm:ss`), `label`, `help` (Hilfe- und Supporttext als reiner Text), `required` (immer `false`), `scope` (immer `record`), `default`, `readOnly`, `translatable` und je nach Typ `maxLength` oder `options` (`value`, `label`) mit `multiple`.
- Bezeichnungen, Hilfetexte und Auswahltexte kommen in der Sprache des Benutzers, wenn dafür Textbausteine im Namespace `backend/attribute_columns` gepflegt sind, sonst aus der Freitextfeld-Verwaltung.
- `unsupported`: Felder, die Datensätze auswählen (`single_selection`, `multi_selection`), mit `name`, `label` und `reason` `type`. Sie brauchen die Datensatzsuche der Module (C3) und bleiben bis dahin dem klassischen Backend vorbehalten.

Die Werte der Freitextfelder lesen und schreiben die Endpunkte der Module mit ihren Datensätzen (C3).

### `GET /v1/customers` – Kunden

Angemeldet, Recht `customer` / `read` (wie die Kundenübersicht im Ext-JS-Backend). Liste nach dem Listen-Schema mit den Spalten der Kundenübersicht: `id`, `active`, `number`, `email`, `salutation`, `title`, `company`, `firstname`, `lastname`, `zipcode`, `city`, `countryId`, `country`, `customerGroupId`, `customerGroup`, `shopId`, `shop`, `firstLogin`, `lastLogin`, `guest`, `newsletter`, `lockedUntil`, `birthday`. Firma, Postleitzahl, Ort und Land stammen aus der Standard-Rechnungsadresse. `firstLogin` und `birthday` sind Daten (`YYYY-MM-DD`), die übrigen Zeitangaben ISO 8601; leere Daten sind `null`. Suche in Kundennummer, E-Mail-Adresse, Vor- und Nachname, Firma, Postleitzahl und Ort. Standardsortierung `-id` (neueste zuerst). Passwörter und Passwort-Hashes liefert die API nie.

### `GET /v1/customers/schema` – Spalten der Kundenliste

Angemeldet, Recht `customer` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

### `GET /v1/customers/filter-options` – Auswahl für die Filter der Kundenliste

Angemeldet, Recht `customer` / `read`. `customerGroups` und `shops` mit `id` und `name`, `countries` mit `id`, `name` und `active` (aktive Länder zuerst, dann nach Name), wie im Filterbereich der Kundenübersicht im Ext-JS-Backend. Gefiltert wird in der Liste mit `filter[customerGroupId]`, `filter[shopId]` und `filter[countryId]`.

### `DELETE /v1/customers/{id}` – Kunde löschen

Angemeldet, Recht `customer` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht über die Kunden-Ressource der REST-API (Doctrine-Ereignisse wie bisher) und entfernt wie das Ext-JS-Backend auch die Zuordnungen zu Kunden-Streams und den Eintrag im Kunden-Suchindex. Adressen werden mit dem Kunden gelöscht. Antwort `204`, `404` bei unbekannter ID.

### `POST /v1/customers/delete` – mehrere Kunden löschen

Wie `DELETE /v1/customers/{id}`, für bis zu 100 Kunden (`{"ids": [1, 2]}`). Antwort `{"deleted": [...], "notFound": [...]}`; unbekannte IDs sind kein Fehler.

### `GET /v1/customers/form-options` – Auswahl und Einstellungen für das Kundenformular

Angemeldet, Recht `customer` / `read`. Kundengruppen (`key`, `name`), Shops, Länder mit Bundesländern (`stateRequired`: Bundesland Pflicht), Anreden aus der Grundeinstellung `shopsalutations` mit Bezeichnung in der Sprache des Benutzers, Einstellungen (`salutationRequired`, `managedNumbers` = Kundennummern vergibt der Shop, `minPasswordLength`, Telefon und Adresszusätze anzeigen bzw. Pflicht), Zahlungsarten (`payments` mit `kind`: `sepa`, `debit` oder `null` je nach Bankdaten; Name in der Sprache des Benutzers), `paymentSettings` (BIC anzeigen bzw. Pflicht laut Grundeinstellungen) und die Freitextfelder von `s_user_attributes` (wie `GET /v1/attributes/{table}`).

### `GET /v1/customers/{id}` – Kunde

Angemeldet, Recht `customer` / `detail` (wie das Kundenfenster des Ext-JS-Backends). Stammdaten, Sprach-Shop (`languageShopId`) und Shop, `guest` (Schnellbesteller ohne Konto), `lockedUntil` (nur wenn noch gesperrt), Erst- und Letztlogin, `changed` (Zeitpunkt der letzten Änderung, für `PUT`), Kennzahlen `stats` (Bestellungen ohne Status −1 und 4, deren Umsatz, Betrag der Bestellungen mit Zahlungsstatus 16 „Zahlungsausfall“), zugeordnete Customer Streams, Standard-Rechnungs- und Lieferadresse, Zahlungsart (`paymentId`), gespeicherte Bankdaten je Zahlungsart (`paymentData`: SEPA und Lastschrift) und die Freitextfelder (`attributes`), dazu `canLoginAs` (seit C3a8: Recht `customer` / `perform_order` und Anmeldung mit Sitzung). Das Passwort wird nie ausgegeben. `404` bei unbekannter ID.

### `PUT /v1/customers/{id}` – Kunde ändern

Angemeldet, Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder werden geändert: `email`, `active`, `customerGroupKey`, `languageShopId`, `number` (nicht änderbar, wenn der Shop die Kundennummern vergibt), `salutation`, `title`, `firstname`, `lastname`, `birthday` (`JJJJ-MM-TT` oder `null`), `internalComment`, `newPassword` (mindestens so lang wie in der Grundeinstellung `minpassword`), `attributes` (Objekt mit Freitextfeldern).

`changed` ist Pflicht: der Wert aus dem letzten Lesen. Wurde der Kunde inzwischen gespeichert, antwortet die API mit `409` (`code: changed`, aktueller Wert in `changed`); mit `"force": true` wird trotzdem gespeichert („Änderungen überschreiben?“ im Ext-JS-Backend). Gespeichert wird über die Kunden-Ressource der REST-API, die Kunde und Standardadressen auf dem Server prüft. Wie im Ext-JS-Backend: Beim Aktivieren eines Kunden ohne Erstlogin (Double-Opt-in nicht abgeschlossen) wird das Erstlogin gesetzt; ein Kunde ohne Nummer bekommt eine aus dem Nummernkreis, wenn der Shop die Nummern vergibt. Antwort wie `GET`. Fehler: `422` mit `errors` (`field`, `code`), z. B. `email`/`format`, `email`/`taken`, `firstname`/`required`, `newPassword`/`length`, `attributes.<name>`/`type`, Feldnamen ohne Bedeutung mit `unknown`; Fehler der Standardadressen mit `defaultAddress.<feld>`. Zahlungsart und Bankdaten (seit C3a7): `paymentId` (geänderte Zahlungsart wird wie im Ext-JS-Backend auch als Voreinstellung gespeichert) und `paymentData` für die gesendete bzw. aktuelle Zahlungsart, nur bei SEPA (`iban` Pflicht und mit Prüfziffer, `bic` je nach Grundeinstellung Pflicht, `bankName`, `useBillingData`) und Lastschrift (`accountNumber`, `bankCode`, `bankName`, `accountHolder`, alle Pflicht); Felder der anderen Art werden geleert. Fehler mit `paymentData.<feld>`, z. B. `iban`/`iban`, `bic`/`bic`.

### `POST /v1/customers` – Kunde anlegen

Angemeldet, Recht `customer` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `PUT`, Pflicht: `email`, `customerGroupKey`, `languageShopId`, `firstname`, `lastname`, `newPassword`, `billingAddress` (und `salutation`, wenn die Anrede Pflicht ist). `billingAddress`: `salutation`, `title`, `company`, `department`, `vatId`, `firstname`, `lastname`, `street`, `additionalAddressLine1`, `additionalAddressLine2`, `zipcode`, `city`, `countryId`, `stateId`, `phone`; Pflichtfelder wie bei der Registrierung im Shop. Die Adresse wird Standard-Rechnungs- und Lieferadresse. Angelegt wird über die Kunden-Ressource der REST-API (Registrierungsdienst des Shops); es wird keine E-Mail versendet. Ohne `paymentId` gilt die Standard-Zahlungsart des Shops; `paymentData` nur zusammen mit `paymentId`. Antwort `201` wie `GET`. Fehler der Adresse mit `billingAddress.<feld>`.

### `POST /v1/customers/{id}/unlock` – Kundenkonto entsperren

Angemeldet, Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Hebt die Sperre nach fehlgeschlagenen Anmeldungen auf (Sperrzeit und Zähler der Fehlversuche zurückgesetzt, über den Entsperrdienst des Shops). Ändert `changed` nicht. Antwort `204`, `404` bei unbekanntem Kunden.

### `POST /v1/customers/{id}/convert-guest` – Gast in Kundenkonto umwandeln

Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Wie „Konto erstellen“ im Ext-JS-Backend: Der Gast wird ein Kundenkonto und bekommt eine Kundennummer, wenn der Shop die Nummern vergibt. Es wird keine E-Mail versendet; das Passwort bleibt das zufällige des Gastes, der Kunde vergibt eins über „Passwort vergessen“ (oder ein neues Passwort mit `PUT`). Antwort wie `GET /v1/customers/{id}`. `409` mit `code: not_guest`, wenn der Kunde kein Gast ist, `code: email_taken`, wenn ein anderes Kundenkonto die E-Mail-Adresse nutzt.

### `POST /v1/customers/{id}/login-as` – Als Kunde einloggen

Angemeldet mit Sitzung, Recht `customer` / `perform_order`, `X-CSRF-Token`; nicht mit Zugangsschlüssel (`403`). Wie „Bestellung durchführen“ im Ext-JS-Backend: Antwort `200` mit `url` (einmaliger Link `{Shop-URL}/loginascustomer?customerId=…&token=…` in den Sprach-Shop des Kunden), `expiresIn` (Sekunden, 60) und `shop` (`id`, `name`). Der Link meldet den Browser im Shop als Kunde an und leitet auf die Startseite; er gilt nur einmal und verfällt nach 60 Sekunden, auch ein gescheiterter Versuch (anderer Kunde, anderer Shop) verbraucht ihn. Gespeichert wird nur der SHA-256-Hash des Tokens, gebunden an Backend-Benutzer, Kunde und Shop. Beim Einlösen prüft der Shop erneut Benutzer, Recht und Kundenkonto. Jeder Vorgang steht im Backend-Log (`s_core_log`, „Login as customer“), ohne Token. Das Passwort des Kunden wird nicht verwendet. Fehler: `404` bei unbekanntem Kunden, `409` mit `code: inactive` (Konto inaktiv), `locked` (nach Fehlversuchen gesperrt) oder `shop_inactive` (Shop des Kunden inaktiv). `GET /v1/customers/{id}` meldet mit `canLoginAs`, ob der Benutzer die Aktion nutzen darf.

### `GET /v1/customers/{id}/addresses` – Adressen eines Kunden

Angemeldet, Recht `customer` / `detail`. Alle Adressen des Kunden (höchstens 500) mit `defaultBilling`/`defaultShipping`, Land und Bundesland (ID und Name) und Freitextfeldern; dazu die Beschreibung der Freitextfelder von `s_user_addresses_attributes` (`attributes`). `404` bei unbekanntem Kunden.

### `POST /v1/customers/{id}/addresses` – Adresse anlegen

Angemeldet, Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie `billingAddress` bei `POST /v1/customers`, dazu `defaultBilling`, `defaultShipping` (true: wird Standardadresse) und `attributes`. Gespeichert wird über die Adress-Ressource der REST-API (AddressService, AddressValidator). Antwort `201` mit der Adresse wie in der Liste. Fehler `422` je Feld.

### `PUT /v1/customers/{id}/addresses/{addressId}` – Adresse ändern

Wie `POST`, Recht `customer` / `update`. Ersetzt alle Felder der Adresse: nicht gesendete Textfelder werden geleert, wie beim Formular des Ext-JS-Backends. `defaultBilling`/`defaultShipping` `true` machen die Adresse zur Standardadresse; `false` entfernt die Eigenschaft nicht, weil jeder Kunde eine Standardadresse braucht. Freitextfelder werden nur geändert, wenn `attributes` gesendet wird. `404`, wenn die Adresse nicht zum Kunden gehört.

### `DELETE /v1/customers/{id}/addresses/{addressId}` – Adresse löschen

Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Antwort `204`. Standard-Rechnungs- und Lieferadressen lassen sich nicht löschen (`409`, `code: default_address`); erst eine andere Adresse zur Standardadresse machen.

### `GET /v1/customers/{id}/orders` – Bestellungen eines Kunden

Angemeldet, Recht `customer` / `detail` und zusätzlich `order` / `read` (sonst `403`). Wie im Ext-JS-Backend ohne Bestellungen mit Status `-1` („Abgebrochen“) und `4` („Storniert / Abgelehnt“). Parameter: `page` (ab 1), `limit` (1 bis 100, Standard 20), `sort` (`orderTime`, `number`, `invoiceAmount`, `orderStatus`, `paymentStatus`; mit `-` absteigend, Standard `-orderTime`), `search` (Bestellnummer, Zahlungs- oder Versandart vom Anfang an, Rechnungsbetrag mit `,` oder `.`). Antwort: `items` mit `id`, `number`, `orderTime`, `invoiceAmount`, `currency`, `payment` und `dispatch` (`id`, `name` in der Sprache des Benutzers, `null` wenn gelöscht), `orderStatus` und `paymentStatus` (`id`, `name`), dazu `total`, `page`, `limit`. `400` bei ungültigen Parametern, `404` bei unbekanntem Kunden.

### `GET /v1/customers/{id}/orders/chart` – Umsatz je Monat

Rechte wie bei der Liste. Parameter `from` und `to` (`YYYY-MM-DD`, beide Tage eingeschlossen); Standard: die letzten zwölf Monate bis heute. Höchstens 120 Monate. Antwort: `from`, `to` und `months` mit jedem Monat des Zeitraums (`month` als `YYYY-MM`, `amount`, `count`), auch Monaten ohne Bestellung. Beträge sind wie im Ext-JS-Backend die Rechnungsbeträge ohne Umrechnung der Währung, ohne Bestellungen mit Status `-1` und `4`.

### Customer Streams

Seit Schritt C3a6. Rechte der Ressource `customerstream` wie im Ext-JS-Backend: `read` für Liste, Detail, Vorschau und zugeordnete Kunden, `save` für Anlegen, Ändern und Zuordnen, `delete` für Löschen. Anders als im Ext-JS-Backend schreibt kein lesender Aufruf: Ein Stream, dessen Einfrierzeitpunkt vorbei ist, kommt mit `frozen: false`; Cronjob und Indexierung aktualisieren ihn wie bisher.

Bedingungen sind eine Liste von Objekten mit `type` und den Parametern, die `GET /v1/customer-streams/form-options` je Typ nennt, z. B. `{"type": "hasOrderCount", "minimumOrderCount": 2, "operator": ">="}` oder `{"type": "age", "operator": "BETWEEN", "value": {"min": 18, "max": 30}}`. Die Namen entsprechen den Konstruktor-Argumenten der Bedingungsklassen des Kerns. Jeder Typ darf einmal vorkommen, `customerAttribute` einmal je Feld; alle Bedingungen müssen zutreffen. Anders als das Ext-JS-Backend nimmt die Admin-API keine Klassennamen an: nur die 35 Bedingungen des Kerns, jeder Parameter wird geprüft (Fehler mit `conditions.<n>.<parameter>`, z. B. `option`, `type`, `required`, `unknown`, `duplicate`). Gespeichert wird im Format des Ext-JS-Backends, beide Backends, der Cronjob und die Indexierung lesen dieselben Daten. Bedingungen von Plugins nennt die API in `unsupportedConditions` und lässt sie beim Speichern unverändert.

### `GET /v1/customer-streams` – Customer Streams

Angemeldet, Recht `customerstream` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Beschreibung, Standard-Sortierung `name`. Je Stream `id`, `name`, `description`, `static`, `freezeUp`, `frozen` (Einfrierzeitpunkt liegt in der Zukunft), `hasConditions`, `customerCount` (zugeordnete Kunden) und `newsletterCount` (davon mit Newsletter-Anmeldung).

### `GET /v1/customer-streams/schema` – Spalten der Stream-Liste

Angemeldet, Recht `customerstream` / `read`. Spalten, Sortierung, Filter und Suche wie bei `GET /v1/customers/schema`.

### `GET /v1/customer-streams/form-options` – Bedingungen und Auswahl

Angemeldet, Recht `customerstream` / `read`. `conditionTypes` (Typ und Parameter mit Art: `ids`, `strings`, `weekdays`, `devices`, `count`, `amount`, `compare`, `date`, `text`, `accountMode`, `ageOperator`, `ageValue`, `field`, `attributeOperator`, `attributeValue`), Kundengruppen, Shops, Länder, Zahlungsarten (Name in der Sprache des Benutzers), Versandarten, Hersteller, Anreden, Wochentage, Geräte, die Spalten von `s_user_attributes` für `customerAttribute` (`attributeFields`) und die Freitextfelder der Streams (`attributes`, wie `GET /v1/attributes/{table}`).

### `GET /v1/customer-streams/{id}` – Customer Stream

Angemeldet, Recht `customerstream` / `read`. Felder wie in der Liste, dazu `conditions`, `unsupportedConditions` (Klassen, die die API nicht bearbeitet) und `attributes`. `404` bei unbekannter ID.

### `POST /v1/customer-streams` – Customer Stream anlegen

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder: `name` (Pflicht, bis 255 Zeichen), `description` (bis 5000 Zeichen), `static`, `freezeUp` (ISO-8601 mit Zeitzone, nur bei statischen Streams, `static`, und nur in der Zukunft, `past`), `conditions` (bei dynamischen Streams mindestens eine, `required`), `attributes`. HTML-Tags in Name und Beschreibung werden entfernt, wie in den Formularen des Ext-JS-Backends. Gespeichert wird über die Ressource der REST-API. Die Kunden eines dynamischen Streams ordnet die Indexierung zu (`POST /v1/customer-streams/{id}/index`, Cronjob „Customer Stream refresh“ oder „Stream indizieren“ im Ext-JS-Backend), nicht das Speichern. Antwort `201` wie `GET`, `422` mit `errors`.

### `PUT /v1/customer-streams/{id}` – Customer Stream ändern

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `POST`; fehlende Felder behalten ihren Wert, `conditions` ersetzt alle Bedingungen, die die API kennt. Wird ein dynamischer Stream statisch, bleiben die Kunden der letzten Indexierung zugeordnet. Antwort wie `GET`.

### `DELETE /v1/customer-streams/{id}` – Customer Stream löschen

Angemeldet, Recht `customerstream` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht den Stream und die Zuordnungen seiner Kunden, wie im Ext-JS-Backend. Einkaufswelten, Gutscheine und Newsletter, die den Stream nutzen, werden dabei nicht geändert (wie dort). `204`, `404` bei unbekannter ID.

### `POST /v1/customer-streams/preview` – Vorschau

Angemeldet, Recht `customerstream` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Kunden, auf die `conditions` zutreffen (Pflicht, darf leer sein), aus dem Suchindex der Kunden wie die Vorschau des Ext-JS-Backends; es wird nichts gespeichert. Kunden, die noch nicht im Suchindex stehen, fehlen („Kunden analysieren“ im Ext-JS-Backend). Weitere Felder: `page`, `limit` (1 bis 200, Standard 20), `sort` (`number`, `lastname`, `age`, `customerGroup`, `customerSince`, `street`, `zipcode`, `city`, `orderCount`, `totalAmount`, `averageAmount`, `averageProductAmount`, `lastOrder`; mit `-` absteigend). Antwort: `items` mit `id`, `number`, `email`, Anrede, Titel, Name, Firma, Kundengruppe, Alter, Erstanmeldung, Adresse, Bestellanzahl, Umsatz, Durchschnitt je Bestellung und je Artikel, letzte Bestellung, `indexed` und `streams` (zugeordnete Streams); dazu `total`, `page`, `limit`.

### `GET /v1/customer-streams/{id}/customers` – zugeordnete Kunden

Angemeldet, Recht `customerstream` / `read`. Die Kunden der letzten Indexierung (dynamischer Stream) bzw. die gewählten Kunden (statischer Stream). Parameter `page`, `limit` (1 bis 200), `search` (Kundennummer, E-Mail-Adresse, Name; bis 100 Zeichen). Antwort wie bei der Vorschau; Kennzahlen aus dem Suchindex, `null` bei Kunden, die dort noch fehlen (`indexed: false`).

### `POST /v1/customer-streams/{id}/customers` – Kunde zuordnen

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"customerId": 123}`. Nur bei statischen Streams (sonst `409` mit `code: not_static`), wie „Kunde hinzufügen“ im Ext-JS-Backend. Doppeltes Zuordnen ist kein Fehler. `204`; `422` (`customerId` / `option`) bei unbekanntem Kunden.

### `DELETE /v1/customer-streams/{id}/customers/{customerId}` – Zuordnung entfernen

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur bei statischen Streams (`409`, `not_static`). `204`, `404` wenn der Kunde nicht zugeordnet ist.

### `GET /v1/customer-streams/index-state` – Stand der Kundenanalyse

Angemeldet, Recht `customerstream` / `read`. `customerCount` (alle Kunden), `notIndexedCount` (heute noch nicht analysiert) und `lastIndexTime` (älteste Analyse im Suchindex, die „Letzte Analyse“ des Ext-JS-Backends; `null` bei leerem Index).

### `POST /v1/customer-streams/search-index` – Kunden analysieren (ein Schritt)

Angemeldet, Recht `customerstream` / `search_index`; mit Sitzung zusätzlich `X-CSRF-Token`. Baut den Suchindex der Kunden für die nächsten 250 Kunden nach `lastId` neu auf (Standard 0), mit `"full": true` alle Kunden, sonst nur die heute noch nicht analysierten. Antwort: `processed`, `lastId` (für den nächsten Schritt), `finished`. Der letzte Schritt entfernt Einträge gelöschter Kunden. Die Kunden werden nach ID sortiert abgearbeitet.

### `POST /v1/customer-streams/{id}/index` – Stream indizieren (ein Schritt)

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Ordnet einem dynamischen Stream die Kunden zu, auf die seine gespeicherten Bedingungen zutreffen, 250 ab `offset` (Standard 0); der erste Schritt entfernt die alten Zuordnungen. Grundlage ist der Suchindex, deshalb vorher die Kunden analysieren. Antwort: `indexed` (`false` bei statischen und eingefrorenen Streams, die nicht indiziert werden; ein abgelaufener Einfrierzeitpunkt wird vorher zurückgesetzt, wie im Ext-JS-Backend), `total`, `offset` (für den nächsten Schritt), `finished`. `404` bei unbekannter ID.

### `GET /v1/customer-streams/chart` – Bestellungen je Monat

Angemeldet, Recht `customerstream` / `charts`. Parameter `months` (1 bis 120, Standard 12, bis einschließlich des laufenden Monats) und `streamId` (nur die Kunden des Streams, sonst alle). Je Monat `month` (`YYYY-MM`), `orderCount`, `minAmount` und `maxAmount` (kleinster und größter Rechnungsbetrag), `averageProductAmount` (Durchschnittspreis eines Artikels); Beträge in der Standardwährung, ohne Bestellungen mit Status `-1` („Abgebrochen“), wie im Ext-JS-Backend.

### `GET /v1/customer-streams/chart/amount-per-stream` – Umsatz je Stream

Angemeldet, Recht `customerstream` / `charts`. Parameter `months` wie oben. Antwort: `streams` (`id`, `name`) und je Monat `unassigned` (Umsatz der Kunden ohne Stream) und `streams` (Umsatz je Stream-ID). Ein Kunde in mehreren Streams zählt für jeden. Beträge wie oben.

### Bestellungen

Schritt C3b (Bestellungen im neuen Backend). Rechte der Ressource `order` wie im Ext-JS-Bestellmodul. Bestellungen ohne Bestellnummer und mit Status `-1` („Abgebrochen“, Modul „Abbruch-Analyse“) gehören wie dort nicht zur Liste und sind über diese Endpunkte nicht erreichbar.

### `GET /v1/orders` – Bestellungen

Angemeldet, Recht `order` / `read`. Liste nach dem Listen-Schema mit `id`, `number`, `orderTime` (`YYYY-MM-DD HH:MM:SS`, Zeit des Shops), `invoiceAmount`, `currency`, `transactionId`, `payment`, `dispatch` und `shop` (`id`, `name`, Namen in der Sprache des Benutzers), `customer` (`id`, `deleted`, `number`, `email`, `company`, `firstname`, `lastname`; Name und Firma aus der Rechnungsadresse der Bestellung), `orderStatus` und `paymentStatus` (`id`, `name`) sowie den drei Kommentaren `comment`, `customerComment`, `internalComment` und `changed` (für `PUT /v1/orders/{id}/status`). Standardsortierung `-orderTime`. Filter wie im Ext-JS-Modul: `orderTime` (`gte`, `lt` …), `orderStatusId`, `paymentStatusId`, `paymentId`, `dispatchId`, `customerGroupKey`, `shopId`, `partnerId`, `billingCountryId`, `shippingCountryId`, `customerId`, auf den Positionen `articleNumber` (nur `contains`) und `supplierId` (`eq`, `in`). Suche (`q`) in Bestellnummer, Transaktions-ID, den Kommentaren, Kundennummer, E-Mail-Adresse, Name, Firma, Straße, Postleitzahl und Ort der Rechnungs- und Lieferadresse sowie in Dokumentnummern.

### `GET /v1/orders/schema` – Spalten der Bestellliste

Angemeldet, Recht `order` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

### `GET /v1/orders/filter-options` – Auswahl für die Filter der Bestellliste

Angemeldet, Recht `order` / `read`. `orderStates` (ohne `-1`) und `paymentStates`, `payments` und `dispatches` (mit `active`), `shops`, `countries`, `customerGroups` (`key`, `name`), `suppliers` und `partners` (Partner, die in Bestellungen vorkommen; `id` ist der Partnercode). Namen in der Sprache des Benutzers.

### `GET /v1/orders/{id}/positions` – Positionen einer Bestellung

Angemeldet, Recht `order` / `read`. `items` mit `id`, `articleId`, `variantId`, `number`, `name`, `quantity`, `price`, `total` (Preis mal Menge), `taxId`, `taxRate`, `mode` (0 Artikel, 1 Prämie, 2 Gutschein, 3 Rabatt, 4 Zahlungsart-Auf- oder -Abschlag), `status` (`id`, `name`), `inStock` (aktueller Lagerbestand der Variante, `null` wenn es sie nicht mehr gibt) und `attributes` (Freitextfelder von `s_order_details_attributes`). `404` bei unbekannter Bestellung.

### `GET /v1/orders/position-options` – Auswahl für das Positionsformular

Angemeldet, Recht `order` / `read`. `statuses` (Positionsstatus, `id` und `name`), `taxes` (`id`, `name`, `rate`) und `attributes` (Freitextfelder der Positionen mit Beschriftungen in der Sprache des Benutzers, `fields` und `unsupported` wie bei `GET /v1/attributes/{table}`).

### `GET /v1/orders/{id}/product-search` – Artikel für eine neue Position suchen

Angemeldet, Recht `order` / `update`. Parameter `search` (2 bis 100 Zeichen), `quantity` (Standard 1) und `limit` (1 bis 50, Standard 20). Sucht Varianten, deren Nummer, Artikelname oder Hersteller den Suchbegriff enthält; eine genau passende Nummer steht vorn. `items` mit `variantId`, `articleId`, `number`, `name` (mit Zusatztext oder den Konfigurator-Optionen), `supplier`, `active`, `inStock`, `taxId`, `taxRate` (nach der Steuerregel des Shops für die Lieferadresse) und `price`: Preis der Kundengruppe des Kunden (sonst `EK`) für die Menge, brutto, wenn die Kundengruppe Bruttopreise zeigt; `null` ohne Preis.

### `POST /v1/orders/{id}/positions` – Position hinzufügen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `changed` (wie bei `PUT /v1/orders/{id}`, mit `force`), `articleNumber`, `articleName` (je höchstens 255 Zeichen), `quantity` (0 bis 1.000.000), `price` (−1.000.000 bis 1.000.000) und `taxId`; dazu `statusId` (Standard 0) und `attributes`. Gespeichert wird wie im Ext-JS-Modul über das Modell der Position: Der Lagerbestand des Artikels sinkt, die Beträge der Bestellung werden neu berechnet. Der Steuersatz kommt aus der Steuerregel des Shops für die Lieferadresse; EAN, Einheit und Verpackungseinheit kommen aus dem Artikel mit dieser Nummer, übersetzt in die Sprache der Bestellung. Eine Nummer ohne Artikel ergibt eine freie Position. Der Preis wird gespeichert wie gesendet; den Preis für die Menge (auch Staffelpreise) liefert die Artikelsuche. Antwort: `items` wie bei `GET`, `order` mit `changed`, `invoiceAmount`, `invoiceAmountNet`, `invoiceShipping` und `invoiceShippingNet` sowie `id` der neuen Position.

### `PUT /v1/orders/{id}/positions/{positionId}` – Position ändern

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie beim Hinzufügen, nur `changed` ist Pflicht; geändert werden nur die gesendeten Felder. `404`, wenn die Position nicht zu dieser Bestellung gehört. Lagerbestand und Beträge wie beim Hinzufügen; Antwort ohne `id`.

### `POST /v1/orders/{id}/positions/delete` – Positionen löschen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"changed": …, "ids": [1, 2]}` mit höchstens 100 Positionen dieser Bestellung (sonst `422`, Feld `ids`, `code: option`; dann wird nichts gelöscht). Der Lagerbestand wird zurückgebucht, die Beträge werden neu berechnet. Antwort wie beim Ändern.

### `GET /v1/orders/{id}/documents` – Dokumente einer Bestellung

Angemeldet, Recht `order` / `read`. `items` mit `id`, `date`, `type` (`id`, `key`, `name` in der Sprache des Benutzers), `number`, `amount` und `accounting` (Buchungsbeleg: alle Dokumentarten außer dem Lieferschein; solche Dokumente bleiben unverändert erhalten, siehe unten), neueste zuerst. `404` bei unbekannter Bestellung.

### `GET /v1/orders/{id}/documents/numbers` – Nummern für das Dokumentformular

Angemeldet, Recht `order` / `read`. `types`: je Dokumentart (`id`) die Nummer, die das nächste Dokument beim Erzeugen aus seinem Nummernkreis bekommt (`nextNumber`, aus `s_order_number` wie in der Dokumentkomponente des Kerns). Nur gelesen, nichts wird reserviert: Ein zwischenzeitlich erzeugtes Dokument kann die Nummer bekommen. `kept`: Die Bestellung hat schon ein Dokument dieser Art (ein neu erzeugter Lieferschein behält dessen Nummer). Bei der Stornorechnung `null`, wenn sie keine eigene Nummer bekommt (sie trägt dann die Nummer der stornierten Rechnung; eigene Nummer nur mit aktiver E-Rechnung im Shop der Bestellung). `invoices`: die Rechnungen der Bestellung (`id`, `number`, `date`), neueste zuerst, als Auswahl für den Bezug einer Gutschrift oder Stornorechnung. `404` bei unbekannter Bestellung.

### `GET /v1/orders/document-options` – Auswahl für das Dokumentformular

Angemeldet, Recht `order` / `read`. `types` (Dokumentarten mit `id`, `key`, `name` in der Sprache des Benutzers und `accounting`) und `vouchers` (Einzelgutscheine mit freien Codes: `id`, `description`, `code`, `value`, `percental`, `minimumCharge`), wie die Auswahllisten des Ext-JS-Moduls.

### `POST /v1/orders/{id}/documents` – Dokument erzeugen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `typeId`. Optionen wie im Reiter „Dokumente“ des Ext-JS-Moduls: `taxFree` (Netto-Beleg), `invoiceNumber` (Bezug einer Gutschrift oder Stornorechnung: Nummer einer Rechnung dieser Bestellung, sonst `422` mit `code: option`; bei anderen Dokumentarten `422` mit `code: readOnly`, denn die eigene Nummer kommt immer aus dem Nummernkreis), `displayDate` und `deliveryDate` (`YYYY-MM-DD`; ohne `displayDate` das heutige Datum), `comment` (Dokumentkommentar, höchstens 5.000 Zeichen), `voucherId` (Einzelgutschein aus `GET /v1/orders/document-options`; ein freier Code wird wie dort dem Kunden zugeordnet) und `overwrite`. Erzeugt wird über die Dokumentkomponente des Kerns (`Shopware_Components_Document`, Ereignisse `Shopware_Models_Order_Document_Filter_Config` und `Shopware_Components_Document_*` wie bisher); Nummer, Betrag und PDF-Datei wie dort. Abweichungen vom Ext-JS-Modul:

- Hat die Bestellung schon ein Dokument dieser Art, wird ein Buchungsbeleg (Rechnung, Gutschrift, Stornorechnung, eigene Dokumentart) nicht neu erzeugt: `409` mit `code: accounting_document_exists` und den Nummern in `documents`. Der Kern würde Datum, Betrag und PDF des vorhandenen Belegs unter derselben Nummer überschreiben (GoBD: Belege bleiben unverändert). Ein Lieferschein wird nur mit `"overwrite": true` neu erzeugt, sonst `409` mit `code: document_exists` (das Ext-JS-Modul fragte vorher nach).
- Eine Stornorechnung bekommt wie im Kern die Nummer der Rechnung, die sie storniert (`invoiceNumber`); ohne Angabe die der neuesten Rechnung der Bestellung. Hat die Bestellung keine Rechnung, ist `invoiceNumber` Pflicht (`422`, `code: required`); der Kern hätte sie mit der Nummer 0 gespeichert.
- Der Kommentar ist reiner Text: Zeilenumbrüche bleiben erhalten, HTML wird nicht übernommen (die Vorlagen geben den Kommentar als HTML aus).

Antwort `201` mit `document` (das neue Dokument wie bei `GET`) und `items` (alle Dokumente der Bestellung).

### `GET /v1/orders/{id}/documents/preview` – Vorschau

Angemeldet, Recht `order` / `update` (wie beim Erzeugen). Die Optionen wie beim Erzeugen als Parameter (`typeId` Pflicht, `taxFree` als `1`/`0`), ohne `voucherId` und `overwrite`. Antwort: die PDF-Datei (`application/pdf`, zum Anzeigen im Browser). Es wird nichts gespeichert und keine Nummer vergeben; wie im Ext-JS-Modul ohne Gutschein, weil der Kern dabei einen Gutscheincode zuordnen würde.

### `GET /v1/orders/{id}/documents/{documentId}/file` – Dokument öffnen

Angemeldet, Recht `order` / `read`. Die PDF-Datei des Dokuments, mit `download=1` als Download. Dateiname ist die Dokumentnummer, gefiltert über `Shopware_Controllers_Order_OpenPdf_FilterName` wie im Ext-JS-Modul. `404`, wenn das Dokument nicht zu dieser Bestellung gehört oder die Datei fehlt.

### `DELETE /v1/orders/{id}/documents/{documentId}` – Lieferschein löschen

Angemeldet, Recht `order` / `deleteDocument` (wie im Ext-JS-Modul); mit Sitzung zusätzlich `X-CSRF-Token`. Löscht einen Lieferschein mit seiner PDF-Datei. Buchungsbelege (alle anderen Dokumentarten) bleiben erhalten: `409` mit `code: accounting_document` (GoBD, § 147 AO, § 14b UStG). Das Ext-JS-Modul löschte jede Dokumentart. Eine Rechnung wird stattdessen mit einer Stornorechnung oder Gutschrift ausgeglichen. Antwort `204`.

### `GET /v1/orders/{id}/documents/{documentId}/e-invoice` – Status der E-Rechnung eines Belegs

Angemeldet, Recht `order` / `read`. E-Rechnungen (XRechnung 3.0 oder EN 16931, CII) entstehen zusammen mit der PDF von Rechnungen, Gutschriften und Stornorechnungen, wenn die Einstellung „E-Rechnung erstellen“ an ist (Roadmap R3). Antwort: `status` (`created` oder `failed`), `format` (`xrechnung`, `en16931`), `number`, `messages` (Gründe, warum keine E-Rechnung erstellt werden konnte, z. B. fehlende Einstellungen, oder warum die ZUGFeRD-PDF nicht erstellt werden konnte), `downloadable` und `pdf` (`zugferd`: XML in die PDF eingebettet; `failed`: Einbetten fehlgeschlagen, PDF ohne XML; leer: ZUGFeRD aus oder XRechnung). `404`, wenn der Beleg nicht zur Bestellung gehört oder keine E-Rechnung hat.

### `GET /v1/orders/{id}/documents/{documentId}/e-invoice/xml` – E-Rechnung herunterladen

Angemeldet, Recht `order` / `read`. Die XML-Datei der E-Rechnung (`application/xml`, als Anhang). `404`, wenn es keine E-Rechnung gibt oder sie nicht erstellt werden konnte.

### `GET /v1/orders/{id}` – Bestellung

Angemeldet, Recht `order` / `read`. Die Angaben des Reiters „Übersicht“ im Ext-JS-Modul: `number`, `orderTime`, `changed` (beim Ändern zurückschicken), Beträge (`invoiceAmount`, `invoiceAmountNet`, `invoiceShipping`, `invoiceShippingNet`, `invoiceShippingTaxRate`), `proportionalTaxCalculation`, `currency`, `currencyFactor`, `net`, `taxFree`, `transactionId`, `clearedDate` („bezahlt am“, `YYYY-MM-DD`), `trackingCode`, die drei Kommentare, `referer`, `remoteAddress`, `deviceType`, `partnerId`, `shop`, `languageShop`, `payment`, `dispatch`, `orderStatus`, `paymentStatus`, `customer` (`id`, `deleted`, `number`, `email`, `customerGroup`), `billingAddress` und `shippingAddress` (mit `countryId`, `stateId` und den Freitextfeldern der Adresse in `attributes`) sowie `attributes` (Freitextfelder von `s_order_attributes`, beschrieben unter `GET /v1/attributes/s_order_attributes`). Die IP-Adresse wird wie im Ext-JS-Modul gekürzt: IPv4 ohne den letzten Teil, IPv6 auf die ersten 48 Bit. `404` bei unbekannter Bestellung.

### `PUT /v1/orders/{id}` – Bestellung ändern

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Ändert nur die gesendeten Felder: `clearedDate` (`YYYY-MM-DD` oder `null`), `trackingCode` (höchstens 255 Zeichen), `invoiceShipping`, `invoiceShippingNet` (0 bis 1.000.000), `invoiceShippingTaxRate` (0 bis 100), `comment`, `customerComment`, `internalComment` (je höchstens 65.535 Zeichen) und `attributes`. `changed` ist Pflicht: der Wert des letzten Lesens. Wurde die Bestellung inzwischen gespeichert, antwortet die API mit `409` (`code: changed`, dazu der aktuelle Wert), außer `force` ist `true`. Wie im Ext-JS-Modul werden die Gesamtbeträge neu berechnet, wenn sich die Versandkosten ändern; bei anteiliger Steuerberechnung ist der Steuersatz der Versandkosten nicht änderbar (`422`, `code: readOnly`). Seit C3b4 außerdem `shopId`, `paymentId` und `dispatchId` (alle Shops, Zahlungs- und Versandarten, auch inaktive, wie im Ext-JS-Modul; die Beträge werden dabei nicht neu berechnet) sowie `billingAddress` und `shippingAddress`: die Adresse immer vollständig wie bei den Kundenadressen (`salutation`, `title`, `company`, `department`, `firstname`, `lastname`, `street`, `additionalAddressLine1`, `additionalAddressLine2`, `zipcode`, `city`, `countryId`, `stateId`, `phone`, nur in der Rechnungsadresse `vatId`, dazu `attributes`); nicht gesendete Textfelder werden geleert. Pflichtfelder, Längen, Anrede, Land und Bundesland werden nach den Grundeinstellungen des Shops geprüft (Fehler mit Präfix, z. B. `billingAddress.firstname`). Die Adresse im Kundenkonto bleibt unverändert. Hat die Bestellung die Adresse nicht (etwa aus einem Import), antwortet die API mit `422`, `code: missing`. Unbekannte Felder werden abgelehnt (`422`, `code: unknown`); Bestell- und Zahlungsstatus ändert `PUT /v1/orders/{id}/status`. Antwort: die gespeicherte Bestellung wie bei `GET`.

### `GET /v1/orders/{id}/history` – Statusverlauf

Angemeldet, Recht `order` / `read`. `items` mit `id`, `date`, `user` (Name des Backend-Benutzers; `null` bei Änderungen ohne Benutzer, etwa durch den Shop oder ein Plugin), `previousOrderStatus`, `orderStatus`, `previousPaymentStatus`, `paymentStatus` (je `id` und `name` oder `null`) und `comment`, neueste zuerst. `404` bei unbekannter Bestellung.

### `GET /v1/orders/{id}/withdrawals` – Widerrufe einer Bestellung

Angemeldet, Recht `order` / `read`. Widerrufserklärungen, die über die Widerrufsfunktion der Storefront (§ 356a BGB, Roadmap R1) eingegangen sind und dieser Bestellung zugeordnet wurden, neueste zuerst: `items` mit `id`, `receivedAt` (Zeitpunkt des Eingangs, `YYYY-MM-DD HH:MM:SS`), `name`, `email` (Adresse für die Eingangsbestätigung), `orderNumber` (wie eingegeben), `scope` (Freitext zum widerrufenen Teil, sonst leer), `positions` (im Kundenkonto gewählte Positionen mit `id`, `number`, `name`, `quantity`, sonst leer) und `receiptSentAt` (`null`, wenn die Eingangsbestätigung nicht versendet werden konnte). Erklärungen, die zu keiner Bestellung passen, stehen hier nicht; der Shop erhält sie per E-Mail (Vorlage `sNUEVO5WITHDRAWALSHOP`). `404` bei unbekannter Bestellung.

### `PUT /v1/orders/{id}/status` – Bestell- und Zahlungsstatus ändern

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `orderStatusId` und/oder `paymentStatusId` (IDs aus `GET /v1/orders/filter-options`), dazu `changed` und `force` wie bei `PUT /v1/orders/{id}`. Status −1 („Abgebrochen“) lässt sich hier nicht setzen (`422`, `code: option`). Gespeichert wird über Doctrine wie im Ext-JS-Modul, der Statusverlauf hält den angemeldeten Benutzer fest. Antwort: `changed`, `orderStatus`, `paymentStatus` und `mail`, der Entwurf der Statusmail (wie bei `GET /v1/orders/{id}/mail`) für den neuen Bestellstatus oder, wenn sich nur der Zahlungsstatus geändert hat, für den neuen Zahlungsstatus; `null`, wenn der Shop dafür keine Vorlage hat. `mailError` ist `true`, wenn die Vorlage nicht gefüllt werden konnte; der Status ist trotzdem gespeichert. Die Mail wird erst mit `POST /v1/orders/{id}/mail` gesendet.

### `GET /v1/orders/form-options` – Auswahl für die Adressformulare

Angemeldet, Recht `order` / `read`. `salutations` (Anreden der Einstellung `shopsalutations` mit Bezeichnung in der Sprache des Benutzers), `countries` mit `states` und `stateRequired`, `settings` (Anrede und Telefon Pflicht, Adresszusätze anzeigen und Pflicht) und `attributes` mit den Freitextfeldern von `billingAddress` und `shippingAddress` (`fields`, `unsupported` wie bei `GET /v1/attributes/{table}`). Shops, Zahlungs- und Versandarten liefert `GET /v1/orders/filter-options`.

### `GET /v1/orders/mail-templates` – Mail-Vorlagen für Bestellungen

Angemeldet, Recht `order` / `read`. `items` mit `name` und `label`: zuerst die Standardvorlage `sORDERDOCUMENTS`, dann alle Vorlagen mit dem Mailtyp „Dokument“ (4; Dokumentarten `document_<key>` und eigene Vorlagen von Betreibern oder Plugins unter beliebigem Namen) und „Status“ (3; `sORDERSTATEMAIL<id>`). Das ist die Auswahl des Mail-Fensters im Ext-JS-Modul (Filter `mailtype` 4) einschließlich der Statusvorlagen, die es beim Statuswechsel verwendete. Zusätzlich, abweichend vom Ext-JS-Modul, die im Mail-Modul selbst angelegten Vorlagen (Mailtyp „Benutzer“, 1); sie werden mit den Bestellvariablen gerendert. Systemvorlagen (2, z. B. Registrierung oder Newsletter) gehören nicht zu Bestellungen und werden nicht angeboten. `GET` und `POST /v1/orders/{id}/mail` akzeptieren genau diese Namen.

### `GET /v1/orders/{id}/mail` – Mail-Entwurf

Angemeldet, Recht `order` / `update`. Füllt die Vorlage aus dem Parameter `template` (Standard `sORDERDOCUMENTS`) für die Bestellung über `sOrder::createStatusMail`, wie das Mail-Fenster des Ext-JS-Moduls (die Ereignisse `Shopware_Controllers_Backend_OrderState_Notify` und `_Filter` werden ausgelöst). Antwort: `template`, `to`, `from`, `subject`, `bodyText`, `bodyHtml`, `isHtml`. `400` für eine Vorlage außerhalb der Liste, `404`, wenn sich aus ihr keine Mail erzeugen lässt.

### `POST /v1/orders/{id}/mail` – Mail senden

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `template`, `subject` (eine Zeile, höchstens 255 Zeichen), `isHtml`, `bodyText` (Pflicht ohne `isHtml`), `bodyHtml` (Pflicht mit `isHtml`; ein `bodyText` wird dann als Textfassung mitgesendet) und `attachments` (IDs von Dokumenten dieser Bestellung, höchstens 20). Empfänger und Absender kommen aus der Vorlage: der Kunde der Bestellung und der Absender des Shops. Anders als im Ext-JS-Modul lassen sie sich nicht ändern, und Anhänge werden über die ID des Dokuments der Bestellung gewählt. Der Filter `Shopware_Controllers_Order_SendMail_Prepare` läuft wie dort (als `subject` erhalten Plugins den Controller der Admin-API), gesendet wird über `sOrder::sendStatusMail` mit Blindkopie (BCC) an die Adresse der Einstellung „Bestellstatus - Änderungen CC-Adresse“ (`orderstatemailack`), falls gesetzt. Antwort `204`.

### `DELETE /v1/orders/{id}` – Bestellung löschen

Angemeldet, Recht `order` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht wie das Ext-JS-Backend über Doctrine: Positionen, Adressen, Lieferscheine und Statusverlauf werden mit gelöscht, der Lagerbestand der Positionen wird zurückgebucht. Anders als dort werden auch die PDF-Dateien der Lieferscheine gelöscht. Hat die Bestellung ein anderes Dokument (Rechnung, Gutschrift, Stornorechnung oder eine eigene Dokumentart), wird sie nicht gelöscht, weil Buchungsbelege aufbewahrt werden müssen (GoBD, § 147 AO, § 14b UStG): Antwort `409` mit `code: accounting_documents` und den Dokumentnummern in `documents`; die Bestellung ist stattdessen zu stornieren. Antwort `204`, `404` bei unbekannter Bestellung.

### `POST /v1/orders/batch` – Stapelverarbeitung

Angemeldet, Recht `order` / `update` (wie `batchProcess` im Ext-JS-Modul); mit Sitzung zusätzlich `X-CSRF-Token`. `orderIds` (1 bis 50 Bestellungen je Anfrage; das neue Backend schickt eine Bestellung je Anfrage und zeigt so den Fortschritt), dazu mindestens eines von `orderStatusId`, `paymentStatusId`, `document` (`typeId`, `overwrite`), `mail: true`; sonst `400`. Je Bestellung in dieser Reihenfolge: Status ändern (über Doctrine mit Statusverlauf, wie `PUT /v1/orders/{id}/status`, ohne Prüfung von `changed`), Dokument mit den Standardwerten erzeugen (Datum heute, ohne Kommentar und Gutschein), Mail-Entwurf. Antwort `items` mit einem Ergebnis je Bestellung: `ok`, `orderStatus`, `paymentStatus`, `document` (`id`, `number`), `documentSkipped`, `mail` (Entwurf wie `GET /v1/orders/{id}/mail`), `mailError`, `attachments`, `error` (`status`, `code`, `detail`). Ein Fehler einer Bestellung hält die anderen nicht auf.

- Vorhandene Dokumente der Art bleiben: Buchungsbelege immer (`documentSkipped: accounting_document_exists`, GoBD), Lieferscheine ohne `overwrite` (`document_exists`). Das Ext-JS-Modul überschrieb im Modus „alle neu erzeugen“ auch Rechnungen.
- Stornorechnung: mit der Nummer der neuesten Rechnung der Bestellung; ohne Rechnung `error.code: invoice_missing`. Das Ext-JS-Modul fragte die Nummer einmal für alle Bestellungen ab.
- Mail: Vorlage des neuen Status, sonst `document_<key>` der Dokumentart, sonst `sORDERDOCUMENTS`. Gesendet wird mit `POST /v1/orders/{id}/mail` (mit `attachments` aus dem Ergebnis, wenn `attachDocument: true`); so gelten dieselben Prüfungen und Ereignisse wie bei einer einzelnen Bestellung.
- Abgebrochene Bestellungen (Status −1) und Bestellungen ohne Nummer: `error.code: not_found`.

### `GET /v1/orders/documents/merged` – Dokumente mehrerer Bestellungen als ein PDF

Angemeldet, Recht `order` / `read`. `orderIds` (durch Komma getrennt, höchstens 200) und `typeId`; mit `download=1` als Anhang. Die Dokumente der Art in der Reihenfolge der IDs, wie „Ein Dokument für alle“ im Stapelfenster des Ext-JS-Moduls (`mergeDocuments`). `404`, wenn keine der Bestellungen ein solches Dokument hat.

### `GET /v1/orders/cancelled` – Abgebrochene Bestellungen

Angemeldet, Recht `canceledorder` / `read` (Modul „Abbruch-Analyse“). Listenschema wie `GET /v1/orders` (`limit`, `page`, `sort`, `filter[…]`, `q`): Spalten `id`, `orderTime`, `invoiceAmount`, `paymentId`, `payment`, `shopId`, `customerId`, `email`, `lastname`, `firstname`, `company`; Suche in Zahlungsart, E-Mail-Adresse, Name und Firma. Bestellungen mit Status −1 aus dem Bestellabschluss; Name und Firma aus der Standard-Rechnungsadresse des Kundenkontos, weil solche Bestellungen keine eigenen Adressen haben. Antwort wie die Bestellliste, je Eintrag mit `positions` (Anzahl).

### `GET /v1/orders/cancelled/schema` – Spalten der Liste abgebrochener Bestellungen

Angemeldet, Recht `canceledorder` / `read`. Aufbau wie `GET /v1/orders/schema`.

### `POST /v1/orders/cancelled/{id}/convert` – Abgebrochene Bestellung übernehmen

Angemeldet, Rechte `order` / `update` und `canceledorder` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Optional `refreshInStock: true` (Lagerbestand um die Mengen verringern). Wie `convertOrder` des Ext-JS-Moduls: nächste Nummer des Nummernkreises „Bestellungen“, Status „In Bearbeitung (Wartet)“, Rechnungs- und Lieferadresse aus dem Kundenkonto. Antwort `id` und `number`.

- Nur Bestellungen, die noch abgebrochen sind; sonst `404`. Das Ext-JS-Modul vergab jeder Bestellung eine neue Nummer.
- Die Nummer wird atomar vergeben (`NumberRangeIncrementer`); das Ext-JS-Modul las und schrieb sie getrennt.
- Adressen nur, wenn die Bestellung keine hat; das Ext-JS-Modul legte sie erneut an.
- `409` mit `code: customer_missing` ohne Kundenkonto, Rechnungsadresse oder Land; `409` mit `code: not_enough_stock` und `numbers`, wenn ein Abverkaufsartikel unter null fiele (nur mit `refreshInStock`).
- Recht: Die Ext-JS-Aktion verlangte nur `canceledorder` / `read`; hier zusätzlich `order` / `update`, weil eine Bestellung entsteht.

### Artikel

Schritt C3c (Artikel im neuen Backend): C3c1 Artikelübersicht und Löschen, C3c2 Artikel-Detail (Stammdaten der Artikel und ihrer Hauptvariante, Anlegen, Duplizieren), C3c3 Preise (Staffelpreise je Kundengruppe, Preishistorie lesend), C3c4 Kategorien (Baum, Suche, SEO-Kategorie je Shop), C3c5 Bilder (Upload, Auswahl, Reihenfolge, Hauptbild, Alternativtext, Regeln für Varianten). Rechte wie im Ext-JS-Backend: Die Liste ist dort das Modul „Artikel > Übersicht“ mit der ACL-Ressource `articlelist`; das Artikel-Detail verlangt `article` / `read` zum Lesen und `article` / `save` zum Anlegen, Ändern und Duplizieren; Löschen verlangt `article` / `delete` (das Ext-JS-Modul blendete die Schaltflächen ohne dieses Recht aus; der Server prüfte dort nichts). Artikel-IDs sind `s_articles.id`, Varianten-IDs `s_articles_details.id`.

C3c4 Kategorien und C3c5 Bilder werden je für sich gespeichert (`PUT /v1/articles/{id}/categories`, `PUT /v1/articles/{id}/images`), mit demselben Schutz gegen gleichzeitiges Bearbeiten über `changed` wie der Artikel; jede Antwort liefert den neuen Wert. Bilder aus der Medienverwaltung auswählen verlangt zusätzlich `mediamanager` / `read`, hochladen `mediamanager` / `upload`, wie die Medienverwaltung, die das Ext-JS-Modul dafür öffnet.

### `GET /v1/articles` – Artikel (Varianten)

Angemeldet, Recht `articlelist` / `read`. Liste nach dem Listen-Schema; wie in der Artikelübersicht des Ext-JS-Backends ist jede Zeile eine Variante, `filter[mainVariant]=true` zeigt nur Hauptvarianten (einfache Artikel und Standardvarianten). Felder: `id` (Variante), `articleId`, `number`, `name`, `additionalText` (Variantentext; bei Varianten eines Konfigurator-Artikels ohne eigenen Text die Namen ihrer Optionen in der Reihenfolge der Gruppen, ohne Übersetzung), `supplier` (`id`, `name`), `active` (Artikel), `variantActive`, `mainVariant`, `price` und `pseudoPrice` (Brutto der Kundengruppe `EK` ab Menge 1, wie die Spalte „Preis“ dort; ohne Preis `null`), `tax` (`id`, `name`, `rate`), `inStock`, `stockMin`, `lastStock` (Abverkauf der Variante), `highlight`, `ean`, `supplierNumber`, `added` und `releaseDate` (`YYYY-MM-DD`), `changed` (ISO 8601) sowie für die Info-Spalte `configurator`, `hasImage`, `hasCategory`. Standardsortierung `number`.

- Suche (`q`) in Artikelname, Artikelnummer und Hersteller, wie die Schnellsuche dort.
- Filter: die Spalten des Schemas, dazu `categoryId` (`eq`, `in`; Kategorie mit Unterkategorien, über `s_articles_categories_ro`), `priceGroup` (`eq`, `in`; Varianten mit Preisen dieser Kundengruppen, z. B. Händlerpreise), `hasImage`, `hasCategory`, `hasBlockPrices` (Staffelpreise) und `configurator`. Damit lassen sich die mitgelieferten Filter des Ext-JS-Moduls nachbilden, z. B. „Abverkauf, nicht auf Lager“ mit `filter[lastStock]=true&filter[inStock][lte]=0`, „Ohne Kategorie“ mit `filter[hasCategory]=false&filter[mainVariant]=true`.
- Erweiterter Filter (C3c12): `conditions` mit einem Baum des Filterbaukastens als JSON (siehe `GET /v1/articles/filter-fields`), zusätzlich zu Filtern und Suche, z. B. `conditions={"match":"any","conditions":[{"field":"price","operator":"lt","value":10,"parameter":"EK"},{"field":"inStock","operator":"lte","value":0}]}`. Ungültiges JSON `400`, ungültige Bedingungen `422` mit Feldern wie `conditions.conditions.0.field`. Die Abfragesprache und die gespeicherten Filter des Ext-JS-Moduls gibt es in der Admin-API nicht.

### `GET /v1/articles/schema` – Spalten der Artikelliste

Angemeldet, Recht `articlelist` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

### `GET /v1/articles/filter-options` – Auswahl für die Filter der Artikelliste

Angemeldet, Recht `articlelist` / `read`. `suppliers` (`id`, `name`), `taxes` (`id`, `name`, `rate`) und `customerGroups` (`key`, `name`). Gefiltert wird mit `filter[supplierId]`, `filter[taxId]` und `filter[priceGroup]`. `canMassEdit`: Benutzer darf die Massenbearbeitung ausführen (`articlelist` / `doMultiEdit` und `article` / `save`); ohne das blendet die Oberfläche sie aus, `canManageRuns`: Benutzer darf Läufe wiederherstellen und löschen (`articlelist` / `doBackup`); damit bleibt „Läufe“ erreichbar. Die Endpunkte prüfen weiter selbst.

### `GET /v1/articles/category-options` – Kategorien für den Filter suchen

Angemeldet, Recht `articlelist` / `read`. Pflicht `q` (1 bis 100 Zeichen). Bis zu 50 Kategorien, deren Name `q` enthält, nach Name sortiert, je mit `id`, `name`, `active` und `path` (Namen der übergeordneten Kategorien von oben, ohne die Wurzel). Ersetzt den Kategoriebaum des Ext-JS-Moduls.

### `GET /v1/articles/form-options` – Auswahl und Einstellungen für die Artikelseite

Angemeldet, Recht `article` / `read`. `suppliers` (`id`, `name`), `taxes` (`id`, `name`, `rate`), `customerGroups` (`key`, `name`, `taxInput`, `requiresPrices`; nach ID wie die Preis-Reiter des Ext-JS-Moduls, `EK` zuerst), `priceGroups` (`id`, `name`), `units` (`id`, `unit`, `name`), `templates` (`value`, `label`; Einstellung „Artikel > Detailseite > Verfügbare Templates“), `numberSuggestion` (nächste Nummer des Nummernkreises mit Präfix aus den Grundeinstellungen oder `null`), `attributes` (Freitextfelder von `s_articles_attributes` wie bei `GET /v1/attributes/{table}`) und `classicModuleId` (Menüeintrag des klassischen Artikelmoduls für Varianten, Bilder, Kategorien und die übrigen Reiter, sonst `null`).

- `taxInput`: Preise dieser Kundengruppe werden brutto eingegeben und gezeigt, gespeichert wird netto (wie im Ext-JS-Backend).
- `requiresPrices`: Kundengruppen der Shops. Ihre Preise gelten für Kunden anderer Gruppen ohne eigene Preise (Ausweich-Kundengruppe), deshalb sind sie Pflicht.

### `GET /v1/articles/number-check` – Artikelnummer prüfen

Angemeldet, Recht `article` / `read`. `?number=SW10001&variantId=12`. Prüft wie das Ext-JS-Formular während der Eingabe: Muster des Kerns (Parameter `shopware.product.orderNumberRegex`, Standard Buchstaben, Ziffern, `-`, `_` und `.`) und eindeutig über alle Varianten; `variantId` ist die Variante, die ihre Nummer behalten darf. Antwort `{"valid": false, "code": "taken"}`; Codes `required`, `length`, `format`, `taken`. Beim Speichern wird dasselbe geprüft.

### `GET /v1/articles/{id}` – Artikel

Angemeldet, Recht `article` / `read`. Stammdaten des Artikels (`name`, `supplierId`, `supplierName`, `taxId`, `taxRate`, `active`, `highlight`, `description`, `descriptionLong` (HTML), `keywords`, `metaTitle`, `added`, `pseudoSales`, `notification`, `template`, `priceGroupId`, `priceGroupActive`, `hiddenForCustomerGroups` (Kundengruppen-Schlüssel), `configurator`, `variantCount`), die Hauptvariante `mainVariant` (`id`, `number`, `additionalText`, `inStock`, `stockMin`, `lastStock`, `shippingTime`, `releaseDate`, `weight`, `width`, `height`, `length`, `ean`, `supplierNumber`, `purchasePrice`, `unitId`, `purchaseUnit`, `referenceUnit`, `packUnit`, `minPurchase`, `purchaseSteps`, `maxPurchase`, `shippingFree`), `prices`, `attributes` (Freitextfelder der Hauptvariante), `canSave` und `changed` (`YYYY-MM-DD HH:MM:SS`, zum Speichern nötig). `404` bei unbekannter ID.

- `prices`: alle Preiszeilen aller Kundengruppen mit `customerGroupKey`, `from`, `to` (`null` für „beliebig“), `price`, `pseudoPrice` (Streichpreis), `percent` (Rabatt in Prozent) und `regulationPrice` (Preis „vorher“). Beträge so, wie die Kundengruppe sie eingibt: brutto bei `taxInput`, sonst netto. Fehlende Beträge sind `null` (gespeichert als 0).
- `priceWarnings`: Hinweise, keine Fehler: Staffeln, deren Preis nicht unter dem der Staffel davor liegt, mit `customerGroupKey`, `from`, `previousFrom` und `code: not_lower`. Gespeichert wird trotzdem (Entscheidung vom 19.12.2026; das Ext-JS-Raster ließ solche Preise nicht zu).

### `PUT /v1/articles/{id}` – Artikel ändern

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie beim Lesen; nur gesendete Felder ändern sich. `mainVariant` enthält nur die Felder der Hauptvariante (ohne `id`). Pflicht ist `changed` mit dem Wert des letzten Lesens: Wurde der Artikel inzwischen gespeichert, antwortet der Server mit `409` (`code: changed`, aktuelles `changed`), außer bei `"force": true`. Jedes Speichern setzt den Änderungszeitpunkt, auch wenn sich nur Preise, Hauptvariante oder Freitextfelder ändern. Antwort wie `GET /v1/articles/{id}`.

- Gespeichert wird über die Artikel-Ressource der REST-API (`Shopware\Components\Api\Resource\Article`), damit Ereignisse der Modelle, Cache, Preishistorie, Suche, SEO und Plugins wie beim Ext-JS-Backend und der REST-API laufen.
- `supplierName` statt `supplierId` legt einen Hersteller an, wenn es keinen mit diesem Namen gibt. `priceGroupId: null` und `unitId: null` entfernen die Zuordnung.
- `active` gilt auch für die Hauptvariante, `mainVariant.lastStock` auch für den Artikel – wie das Formular des Ext-JS-Moduls.
- `descriptionLong` wird als HTML so gespeichert, wie es kommt (wie im Ext-JS-Backend; Inhalt nur für Benutzer mit `article` / `save`).
- `prices` ersetzt die Preise aller Kundengruppen: Kundengruppen, die fehlen, verlieren ihre Preise. Je Kundengruppe beginnen die Zeilen bei Menge 1 und steigen (`from`); `to` ergibt sich aus der nächsten Zeile und wird beim Speichern nicht gelesen. `price` muss größer als 0 sein, `percent` höchstens 100. Gespeicherte Zeilen mit gleicher Kundengruppe und gleichem `from` bleiben erhalten und werden nur geändert, wenn sich ein Betrag (auf zwei Stellen gerundet) ändert – so sieht die Preishistorie (R7) eine Preisänderung und keinen neuen Preis.
- `422` mit `errors` je Feld (`mainVariant.<Feld>`, `prices.<Index>.<Feld>`, `prices.<Kundengruppe>`, `attributes.<Feld>`); Codes `required`, `type`, `length`, `min`, `max`, `option`, `format`, `taken` (Artikelnummer vergeben), `first` (erste Staffel nicht ab 1), `order` (Mengen steigen nicht), `unknown`.
- `409` mit `code: main_variant_missing`, wenn der Artikel keine Hauptvariante hat.

### `POST /v1/articles` – Artikel anlegen

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `PUT /v1/articles/{id}` ohne `changed`; Pflicht sind `name`, `taxId`, `supplierId` oder `supplierName`, `mainVariant.number` und `prices` (mindestens für die Kundengruppen mit `requiresPrices`). `added` ist ohne Angabe heute. Ist die Artikelnummer der Vorschlag aus `numberSuggestion`, rückt der Nummernkreis weiter (wie im Ext-JS-Backend; er geht nie zurück). Antwort `201` wie `GET /v1/articles/{id}`.

### `POST /v1/articles/{id}/duplicate` – Artikel duplizieren

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Optional `{"number": "SW10002"}`, sonst die nächste Nummer des Nummernkreises. Wie „Duplizieren“ im Ext-JS-Backend: Name mit „-Copy“, Hauptvariante mit Preisen und Freitextfeldern (auch übersetzt), Kategorien, ausgeschlossene Kundengruppen, Zubehör, ähnliche Artikel, Eigenschaften, Bilder (dieselben Medien), Links, Downloads und Übersetzungen des Artikels. Gespeichert wird über die Artikel-Ressource. Artikel mit Varianten (C3c6) erhalten ein eigenes, nicht öffentliches Set mit denselben Gruppen, Optionen, Abhängigkeiten und Aufpreisen und, anders als im Ext-JS-Modul, eine Kopie aller Varianten (Felder, Preise, Optionen, Freitextfelder, Übersetzungen, Regeln der Variantenbilder). Variantennummern, die mit der Quell-Hauptnummer und einem Trennzeichen beginnen, erhalten statt dieses Teils die neue Hauptnummer (`SW10.1` → `SW20.1`), andere und belegte `{neue Hauptnummer}.{n}`. Mehr als 10.000 Varianten: `409` mit Code `too_many`. Antwort `201` mit der Kopie.

### `GET /v1/articles/{id}/price-history` – Preishistorie und niedrigster Preis (nur lesen)

Angemeldet, Recht `article` / `read`. Aus R7 (`s_nuevo5_price_history`) je Kundengruppe der Hauptvariante: `steps` (aktuelle Preisstaffeln mit `from`, `current` und `lowest`, dem niedrigsten Preis der letzten `periodDays` Tage nach § 11 PAngV, wie der Shop ihn ermittelt; `null`, solange die Historie kürzer ist) und `history` (neueste zuerst, höchstens 1000 Zeilen: `from`, `price`, `pseudoPrice`, `validFrom`, `validUntil` (`null` für den aktuellen Preis), `reduction`, `seed` für die Startzeile aus der Installation von R7). Beträge wie bei `prices` brutto bei `taxInput`. Bearbeiten lässt sich die Historie nicht.

### `GET /v1/articles/category-tree` – Kategoriebaum ebenenweise (Kategorien des Artikels)

Angemeldet, Recht `article` / `read`. Die Unterkategorien von `parent` (Standard `1`, die Wurzel) in der Reihenfolge der Kategorieverwaltung, je Antwort höchstens 200 (`total`, weitere mit `offset`), jeweils mit `id`, `name`, `active`, `blog` und `childCount`. So lädt der Baum der Artikelseite weitere Ebenen erst beim Aufklappen, auch bei sehr großen Bäumen. Unbekannte Kategorie `404`.

### `GET /v1/articles/category-search` – Kategorien suchen (Kategorien des Artikels)

Angemeldet, Recht `article` / `read`. `q` (1 bis 100 Zeichen): höchstens 50 Kategorien, deren Name `q` enthält, mit `path` (Namen der übergeordneten Kategorien von oben, ohne Wurzel), `pathIds` (deren IDs), `active`, `blog` und `childCount`.

### `GET /v1/articles/{id}/categories` – Kategorien und SEO-Kategorien eines Artikels

Angemeldet, Recht `article` / `read`. `categories` (zugeordnete Kategorien mit `path` und `pathIds`), `seoCategories` (`shopId`, `categoryId`), `shops` (alle Shops mit `mainId` und `categoryId`, der Hauptkategorie des Shops) und `changed` für das Speichern; `canSave` mit `article` / `save`.

### `PUT /v1/articles/{id}/categories` – Kategorien eines Artikels ersetzen

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"changed": "…", "categories": [5, 7], "seoCategories": [{"shopId": 1, "categoryId": 7}]}`: alle Kategorien, in denen der Artikel stehen soll (nicht die Wurzel), und je Shop höchstens eine SEO-Kategorie. Die SEO-Kategorie muss zugeordnet sein (`not_assigned`) und im Kategoriebaum des Shops liegen (`not_in_shop`); unbekannte Kategorien oder Shops `unknown`. `changed` wie bei `PUT /v1/articles/{id}` (`409` mit `code` `changed`, Überschreiben mit `force`). Gespeichert wird über die Artikel-Ressource und das Artikel-Modell; die Tabelle `s_articles_categories_ro` aktualisiert der Kern selbst. Antwort wie `GET`.

### `GET /v1/articles/{id}/images` – Bilder eines Artikels

Angemeldet, Recht `article` / `read`. `images` in der Reihenfolge des Shops mit `id`, `mediaId`, `main` (Hauptbild), `position`, `description` (Alternativtext im Shop), `name`, `extension`, `width`, `height`, `url` (öffentliche Adresse), `path` und `previewPath` (Vorschau 140 × 140; beide nur bei lokaler Medienablage, relativ zur Installation), `mappings` (Regeln für Varianten: je Regel die Optionen, die eine Variante alle haben muss) und `variantImages`. `imageWarnings` nennt Bilder ohne Alternativtext (`{"imageId": 4, "code": "missing_alt"}`) – ein Hinweis für die Barrierefreiheit des Shops, kein Fehler. Dazu `configurator`, `configuratorGroups` (Gruppen und Optionen für die Regeln), `canSave`, `canSelectMedia` (`mediamanager` / `read`) und `canUpload` (`mediamanager` / `upload`).

### `PUT /v1/articles/{id}/images` – Bilder eines Artikels ersetzen

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"changed": "…", "images": [{"id": 4, "main": true, "description": "Flasche von vorn"}, {"mediaId": 17, "description": ""}]}`: alle Bilder in der Reihenfolge des Shops, vorhandene mit `id`, neue mit der `mediaId` eines Bildes der Medienverwaltung (`not_image` bei anderen Medienarten, `duplicate`, wenn der Artikel es schon hat). Höchstens ein `main`; ohne Angabe wird das erste Bild Hauptbild. Nicht gesendete Bilder werden vom Artikel entfernt, das Medium bleibt in der Medienverwaltung. `description` höchstens 255 Zeichen; ein fehlender Alternativtext verhindert das Speichern nicht. `mappings` (nur bei Artikeln mit Varianten, sonst `no_configurator`) ersetzt die Regeln eines Bildes, z. B. `[[12], [15, 21]]`: Varianten mit Option 12 oder mit den Optionen 15 und 21; höchstens eine Option je Gruppe (`same_group`); die Variantenbilder entstehen neu. Ohne `mappings` bleiben die Regeln unverändert. `changed` wie bei `PUT /v1/articles/{id}`. Antwort wie `GET`.

### `GET /v1/articles/media` – Bilder der Medienverwaltung zur Auswahl

Angemeldet, Recht `mediamanager` / `read`. Medien der Art „Bild“, neueste zuerst, mit `q` (Suche im Namen), `albumId` (ein Album; `-1` ist das Album „Artikel“), `limit` (bis 100, Standard 50) und `page`. Antwort `{"data": [...], "meta": {...}, "albums": [...]}`; jedes Medium mit `mediaId`, `name`, `extension`, `width`, `height`, `albumId`, `album`, `created`, `url`, `path` und `previewPath` wie bei den Bildern des Artikels, dazu `type` (Art der Medienverwaltung, z. B. `IMAGE`, `PDF`) und `file` (gespeicherter Pfad wie `media/pdf/anleitung.pdf`; diesen Wert erwarten Downloads und Garantie-Label, C3c8/C3c9). Mit `type=any` (C3c8) Dateien jeder Art außer dem Papierkorb (Album `-13`), für die Downloads eines Artikels.

### `POST /v1/articles/media` – Bild in das Album „Artikel“ hochladen

Angemeldet, Recht `mediamanager` / `upload`; mit Sitzung zusätzlich `X-CSRF-Token`. Die Datei als `multipart/form-data` im Feld `file`. Es gelten die Prüfungen der Medienverwaltung des Kerns: erlaubte Dateiarten und gesperrte Endungen (`422` mit Feldfehler `extension`) und das Upload-Limit von PHP (`413`). Angenommen werden nur Bilder (`not_image`, z. B. für SVG oder PDF). Der Inhalt muss zur Endung passen (PHP-Erweiterung fileinfo; sonst `422` mit Feldfehler `content_type`): Bilder jpg, png, gif, webp, avif, bmp, tif; andere Bildendungen werden abgewiesen. Bei `purpose=download` werden diese sowie pdf und zip geprüft, andere Arten nur auf PHP-Inhalt. Die Vorschaubilder erzeugt der Kern mit den Größen des Albums. Antwort `201` mit dem Medium wie bei `GET /v1/articles/media`; dem Artikel zugeordnet wird es erst mit `PUT /v1/articles/{id}/images`. Mit dem Feld `purpose=download` (C3c8) landet die Datei im Album „Dateien“ (`-6`) und darf jede vom Kern erlaubte Art haben; zugeordnet wird sie über `file` mit `PUT /v1/articles/{id}/cross-selling`. Ohne `purpose` oder mit `image` wie oben.

### `DELETE /v1/articles/{id}` – Artikel löschen

Angemeldet, Recht `article` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht den Artikel mit allen Varianten über die Artikel-Ressource der REST-API (Preise, Übersetzungen und die übrigen Daten des Artikels mit), wie das Löschen einer Hauptvariante in der Artikelübersicht. Antwort `204`, `404` bei unbekannter ID.

### `POST /v1/articles/delete` – Zeilen der Artikelliste löschen

Angemeldet, Recht `article` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"variantIds": [1, 2]}`, bis zu 100 Varianten-IDs. Wie „Markierte löschen“ in der Artikelübersicht: Eine Hauptvariante löscht ihren Artikel mit allen Varianten, jede andere Variante nur sich selbst (Varianten-Ressource der REST-API). Antwort `{"deletedArticles": [...], "deletedVariants": [...], "notFound": [...]}`; Varianten, deren Artikel in derselben Anfrage gelöscht wird, erscheinen nicht noch einmal. Unbekannte IDs sind kein Fehler.

#### Varianten und Konfigurator (C3c6)

Alle Endpunkte mit Sitzung und schreibender Methode zusätzlich mit `X-CSRF-Token`. Gruppen und Optionen gelten für alle Artikel; ihre Reihenfolge ist die globale Position des Shops (wie im Ext-JS-Modul). Gespeichert wird über die Doctrine-Modelle (Konfigurator) und die Varianten- bzw. Artikel-Ressource der REST-API (Varianten). Erzeugen, Löschen in Mengen, neue Nummern und „Stammdaten übernehmen“ laufen in Schritten (`offset`, `limit` bis 100); die Antwort nennt den nächsten `offset` und `finished`.

### `GET /v1/articles/configurator/groups` – Konfigurator-Gruppen

Angemeldet, Recht `article` / `read`. `{"groups": [{"id", "name", "description", "position", "options": [{"id", "groupId", "name", "position"}]}]}`.

### `POST /v1/articles/configurator/groups` – Gruppe anlegen

Angemeldet, Recht `article` / `save`. `{"name": "Farbe", "description": null}`; der Name darf noch nicht vorkommen (`422`, `code: taken`). Antwort `201` mit der Gruppe.

### `PUT /v1/articles/configurator/groups/{id}` – Gruppe umbenennen

Angemeldet, Recht `article` / `save`. Felder wie beim Anlegen, nur die gesendeten ändern sich. Die Änderung gilt für alle Artikel.

### `DELETE /v1/articles/configurator/groups/{id}` – Gruppe löschen

Angemeldet, Recht `article` / `delete`. Nur unbenutzte Gruppen: Nutzen Varianten oder Konfigurator-Sets sie, antwortet die API `409` (`code: in_use`, `numbers` mit bis zu zehn Variantennummern, `sets`). Antwort `204`.

### `POST /v1/articles/configurator/groups/{id}/options` – Option anlegen

Angemeldet, Recht `article` / `save`. `{"name": "Rot"}`; der Name darf in der Gruppe noch nicht vorkommen. Antwort `201` mit der Option.

### `PUT /v1/articles/configurator/options/{id}` – Option umbenennen

Angemeldet, Recht `article` / `save`. `{"name": "Dunkelrot"}`; gilt für alle Artikel.

### `DELETE /v1/articles/configurator/options/{id}` – Option löschen

Angemeldet, Recht `article` / `delete`. Wie beim Löschen einer Gruppe nur unbenutzte Optionen (`409`, `code: in_use`). Antwort `204`.

### `GET /v1/articles/configurator/sets` – Gespeicherte Konfiguratoren

Angemeldet, Recht `article` / `read`. Öffentliche Sets („Konfigurator speichern“) mit `id`, `name`, `type` und den Gruppen und Optionen.

### `GET /v1/articles/{id}/configurator` – Konfigurator eines Artikels

Angemeldet, Recht `article` / `read`. `set` (`null` ohne Konfigurator; sonst `id`, `name`, `type` 0 Standard, 1 Auswahl, 2 Bild, `public`), `groups` (ausgewählte Gruppen und Optionen in ihrer Reihenfolge), `dependencies` (`parentId`, `childId`: Kombinationen mit beiden Optionen werden nicht erzeugt), `priceVariations` (`options`, `variation`, `isGross`: Aufpreis für Varianten mit allen genannten Optionen), `taxRate`, `mainVariantId`, `variantCount`, `canSave`, `canDelete`.

### `PUT /v1/articles/{id}/configurator` – Konfigurator speichern

Angemeldet, Recht `article` / `save`. Nur gesendete Felder ändern sich: `type`, `name`, `public` (als gespeicherten Konfigurator anbieten), `groups` (`[{"id": 5, "options": [11, 12]}]`, bis 20 Gruppen; die Reihenfolge der Liste ist die Reihenfolge im Shop), `dependencies` und `priceVariations` (bis je 500, nur ausgewählte Optionen; Regeln mit abgewählten Optionen fallen weg). Ohne Set legt die API eines an („Set-“ und die Nummer); ein Set, das mehrere Artikel nutzen, wird vorher kopiert. Varianten ändern sich nicht; sie entstehen mit `POST /v1/articles/{id}/variants/generate`. Fehler `422` mit `groups.0.options.1` usw. (`unknown`, `option`, `duplicate`, `empty`, `same`, `max`).

### `POST /v1/articles/{id}/configurator/load-set` – Gespeicherten Konfigurator laden

Angemeldet, Recht `article` / `save`. `{"setId": 3}` (öffentliches Set). Der Artikel erhält eine Kopie mit Gruppen, Optionen und Art (Name des Sets, „-“ und die Nummer, nicht öffentlich), ohne Abhängigkeiten und Aufpreise, wie im Ext-JS-Modul. Nur ohne Varianten außer der Hauptvariante (`409`, `code: variants_exist`).

### `GET /v1/articles/{id}/variants` – Varianten eines Artikels

Angemeldet, Recht `article` / `read`. Listenschema wie `GET /v1/articles` (`limit`, `page`, `sort`, `filter`, `q`); Spalten `id`, `number`, `additionalText`, `active`, `mainVariant`, `inStock`, `price`, `ean`, `weight`, `shippingTime`, Filter `optionId` (`eq`, `in`). Je Zeile außerdem `options` (Gruppe und Option), `optionText`, `pseudoPrice` und `priceRows`. `price` ist die erste Staffel der Kundengruppe „EK“ so, wie sie eingegeben wird (`meta.priceGroup`, `meta.taxInput`). Standardsortierung: Hauptvariante zuerst, dann nach ID.

### `GET /v1/articles/{id}/variants/generation` – Vorschau für das Erzeugen

Angemeldet, Recht `article` / `read`. `combinations` (Kreuzprodukt des gespeicherten Konfigurators), `excluded` (durch Abhängigkeiten ausgeschlossen), `existing` (schon vorhanden), `otherVariants`, `outdatedVariants` (Varianten mit Optionen außerhalb des Konfigurators), `mainVariantOutdated`, `confirmAbove` (250: darüber braucht der erste Schritt `confirmed`), `maxCombinations` (10.000: darüber lehnt die API ab) und `tooMany`.

### `POST /v1/articles/{id}/variants/generate` – Varianten erzeugen (ein Schritt)

Angemeldet, Recht `article` / `save`. `{"mode": "merge", "offset": 0, "limit": 50, "confirmed": true, "numberPattern": "{mainDetail.number}.{n}", "copy": {"stock": true, "settings": true, "basePrice": true, "purchasePrice": true, "attributes": true}}`. `replace` („Überschreiben“) verlangt einen Artikel ohne weitere Varianten (`409`, `code: variants_exist`; vorher mit `POST /v1/articles/{id}/variants/delete` und `scope: all` löschen); die erste Kombination erhält die Hauptvariante. `merge` („Zusammenführen“) erzeugt nur fehlende Kombinationen (`409` mit `outdated_variants` oder `main_variant_outdated`, wenn Varianten Optionen außerhalb des Konfigurators haben). Weitere Konflikte: `no_configurator`, `no_options`, `too_many`, `confirm`. Neue Varianten erhalten die Preise der Hauptvariante plus Aufpreise (netto, mindestens 0,01), sind aktiv und übernehmen die in `copy` gewählten Daten. Belegte Nummern werden übersprungen. Antwort `{"offset", "total", "finished", "created": [IDs], "mainVariant", "skipped", "errors"}`. Bilder je Variante entstehen nach den Bildregeln des Artikels (C3c5), wie nach dem Speichern der Bilder.

### `POST /v1/articles/{id}/variants/delete` – Varianten löschen

Angemeldet, Recht `article` / `delete`. `{"variantIds": [...]}` (bis 100) oder `{"scope": "all" | "outdated", "limit": 50}` für die nächsten Varianten; wiederholen, solange `remaining` größer 0 ist. Löscht über die Varianten-Ressource; die Hauptvariante nie (`refused`). Antwort `{"deleted", "notFound", "refused", "remaining"}`.

### `DELETE /v1/articles/{id}/variants/{variantId}` – Eine Variante löschen

Angemeldet, Recht `article` / `delete`. Über die Varianten-Ressource; die Hauptvariante antwortet `409` (`code: main_variant`). Anders als im Ext-JS-Modul bleiben ihre Optionen im Konfigurator. Antwort `204`.

### `GET /v1/articles/{id}/variants/{variantId}` – Eine Variante

Angemeldet, Recht `article` / `read`. Alle Felder einer Variante wie `mainVariant` in `GET /v1/articles/{id}`, dazu `active`, `options`, `prices` (alle Staffeln aller Kundengruppen), `priceWarnings`, `attributes`, `articleChanged` und `canSave`.

### `PUT /v1/articles/{id}/variants/{variantId}` – Variante ändern

Angemeldet, Recht `article` / `save`. Felder wie `mainVariant` bei `PUT /v1/articles/{id}` (gleiche Prüfungen, auch der Nummer), dazu `active`, `prices` (wie beim Artikel: vollständige Liste, Staffeln je Kundengruppe, Pflichtpreise, Hinweise bei nicht günstigeren Staffeln) und `attributes`. Die Hauptvariante speichert die API über die Artikel-Ressource und setzt die Änderungszeit des Artikels; Antwort wie `GET`.

### `POST /v1/articles/{id}/variants/batch` – Mehrere Varianten ändern

Angemeldet, Recht `article` / `save`. `{"variants": [{"id": 7, "inStock": 5, "active": false}]}`, bis 100 Zeilen; Felder `number`, `additionalText`, `active`, `inStock`, `stockMin`, `ean`, `weight`, `shippingTime`, `supplierNumber`, `purchasePrice`, `lastStock`, `shippingFree`. Erst werden alle Zeilen geprüft (Fehler `variants.0.number`); bei einem Fehler speichert die API nichts. Antwort `{"variants": [IDs], "articleChanged"}`.

### `POST /v1/articles/{id}/variants/{variantId}/main` – Hauptvariante festlegen

Angemeldet, Recht `article` / `save`. Wie „Standard“ im Variantenfenster des Ext-JS-Moduls: Die Arten der Varianten tauschen, der Artikel zeigt auf die neue Hauptvariante, die Übersetzungen werden getauscht und die Änderungszeit des Artikels gesetzt. Antwort `{"mainVariantId", "articleChanged"}`.

### `POST /v1/articles/{id}/variants/numbers` – Bestellnummern neu erzeugen (ein Schritt)

Angemeldet, Recht `article` / `save`. `{"pattern": "{mainDetail.number}.{n}", "offset": 0, "limit": 50}`; Befehle `{mainDetail.number}`, `{n}` (ab 1 je Variante außer der Hauptvariante, nach ID) und `{options.name}` (Optionen mit Bindestrich statt Leerzeichen). Belegte oder ungültige Nummern stehen in `errors`; die Variante behält dann ihre Nummer. Antwort `{"offset", "total", "finished", "changed", "errors"}`.

### `POST /v1/articles/{id}/variants/apply-main-data` – Stammdaten übernehmen (ein Schritt)

Angemeldet, Recht `article` / `save`. `{"fields": ["settings", "stock", "prices", "basePrice", "purchasePrice", "attributes"], "translations": false, "variantIds": null, "offset": 0}`. Die Varianten erhalten die gewählten Daten der Hauptvariante wie „Stammdaten übernehmen“ im Ext-JS-Modul; Preise werden je Kundengruppe und Staffel abgeglichen, damit die Preishistorie (R7) nur Änderungen sieht. Mit `translations` ersetzen die Übersetzungen des Artikels die der Varianten (ohne Name, Beschreibungen, Keywords und Meta-Titel). Antwort `{"offset", "total", "processed", "finished"}`.

#### Eigenschaften, Cross-Selling, Links, Downloads und rechtliche Angaben (C3c7 bis C3c9)

Gemeinsam für die schreibenden Endpunkte dieses Abschnitts: Recht `article` / `save`, mit Sitzung zusätzlich `X-CSRF-Token`; Pflicht ist `changed` wie bei `PUT /v1/articles/{id}` (`409` mit `code: changed`, außer bei `"force": true`). Jedes Speichern setzt den Änderungszeitpunkt des Artikels; die Antwort enthält das neue `changed`. Gespeichert wird über die Artikel-Ressource der REST-API. `422` mit `errors` je Feld.

### `GET /v1/articles/property-groups` – Eigenschaftengruppen

Angemeldet, Recht `article` / `read`. `groups` (Eigenschaftengruppen, im Ext-JS-Modul „Set“) nach Position mit `id`, `name`, `sortMode` (`0` alphanumerisch, `1` numerisch, `3` nach Position, wie der Shop die Werte sortiert) und `options` (Eigenschaften der Gruppe in der Reihenfolge der Gruppe: `id`, `name`, `filterable`).

### `GET /v1/articles/property-values` – Werte einer Eigenschaft

Angemeldet, Recht `article` / `read`. `?optionId=4&groupId=1&q=rot&limit=50`. Werte der Eigenschaft `optionId`, deren Text `q` enthält, sortiert wie im Shop nach dem `sortMode` der Gruppe `groupId`. Antwort `{"data": [{"id": 12, "value": "rot"}], "total": 1}`; `limit` 1 bis 200, Standard 50.

### `GET /v1/articles/{id}/properties` – Eigenschaften eines Artikels

Angemeldet, Recht `article` / `read`. `groupId` (zugeordnete Gruppe oder `null`), `values` (zugeordnete Werte mit `id`, `optionId`, `value`, je Eigenschaft sortiert wie im Shop), `canSave`, `changed`.

### `PUT /v1/articles/{id}/properties` – Eigenschaften ändern

`{"changed": "…", "groupId": 1, "values": [{"optionId": 4, "id": 12}, {"optionId": 5, "value": "Baumwolle"}]}`. `values` ersetzt alle Werte; ein Eintrag mit `value` statt `id` nimmt den vorhandenen Wert der Eigenschaft mit diesem Text oder legt ihn an (wie „Neuen Wert anlegen“ im Ext-JS-Modul, hier erst beim Speichern). `groupId: null` entfernt Gruppe und Werte. Codes: `required`, `type`, `too_long` (über 255 Zeichen), `not_found` (Gruppe oder Wert), `not_in_group` (Eigenschaft gehört nicht zur Gruppe), `no_group` (Werte ohne Gruppe), `too_many` (über 1000 Werte), `unknown`. Antwort wie `GET`.

### `GET /v1/articles/{id}/cross-selling` – Cross-Selling, Links und Downloads

Angemeldet, Recht `article` / `read`. `accessories` (Zubehör) und `similar` (ähnliche Artikel) mit `id`, `number`, `name`, `active` und `mutual` (der andere Artikel hat diesen Artikel ebenfalls zugeordnet), `streams` (Product Streams mit `id`, `name`, `description`), `links` (`id`, `name`, `link`, `newWindow`, `webLink`: `false` bei älteren Links mit anderem Schema als `http`/`https`), `downloads` (`id`, `name`, `file`, `url`), `canSave`, `canSearchMedia` (Recht `mediamanager` / `read`), `canUploadMedia` (`mediamanager` / `upload`), `changed`.

### `PUT /v1/articles/{id}/cross-selling` – Cross-Selling, Links und Downloads ändern

Jeder gesendete Teil ersetzt seine Liste: `accessories` und `similar` (`[{"id": 7, "mutual": true}]`), `streams` (`[{"id": 3}]`), `links` (`[{"id": 1, "name": "Hersteller", "link": "https://…", "newWindow": true}]`, ohne `id` neu) und `downloads` (`[{"id": 2, "name": "Anleitung", "file": "media/pdf/anleitung.pdf"}]`, ohne `id` neu).

- `mutual: true` ordnet den anderen Artikel ebenfalls zu (wie „Gegenseitig zuordnen“ im Ext-JS-Modul); `mutual: false` bei einem Eintrag, der bleibt, entfernt diese Zuordnung beim anderen Artikel. Ein entfernter Eintrag lässt die Zuordnung des anderen Artikels unverändert (wie dort).
- Links nur mit `http` oder `https` (Code `web_link`; Entscheidung vom 19.12.2026). `javascript:`, `data:` und relative Pfade werden abgelehnt.
- Downloads: Ein neuer oder geänderter Download muss eine Datei der Medienverwaltung nennen (Suche mit `GET /v1/articles/media?type=any`, Upload mit `POST /v1/articles/media` und `purpose=download`, siehe C3c5; dort zählt `file`); unveränderte Downloads bleiben, wie sie sind. Ohne Namen gilt der Name der Datei.
- Codes: `required`, `type`, `too_long`, `too_many` (über 500), `not_found`, `self` (der Artikel selbst), `web_link`, `unknown`.

### `GET /v1/articles/{id}/cross-selling/article-options` – Artikel für Zubehör und ähnliche Artikel suchen

Angemeldet, Recht `article` / `read`. `?q=SW100&limit=20`. Artikel, deren Nummer (Hauptvariante) oder Name `q` enthält, ohne den Artikel selbst; genaue Nummer zuerst. `data` mit `id`, `number`, `name`, `active`; ohne `q` leer. `limit` 1 bis 50.

### `GET /v1/articles/cross-selling/stream-options` – Product Streams suchen

Angemeldet, Recht `article` / `read`. `?q=Sommer&limit=20`. Product Streams nach Name, `data` mit `id`, `name`, `description`.

### `GET /v1/articles/{id}/legal` – Rechtliche Angaben

Angemeldet, Recht `article` / `read`. `values` der Hauptvariante: `identifier` (Produktkennung, GPSR Art. 19 Buchst. c), `warnings` (Warn- und Sicherheitshinweise, Buchst. d), `guaranteeYears` (Haltbarkeitsgarantie in Jahren), `guaranteeLabel` (Bildpfad des Garantie-Labels), dazu `guaranteeLabelUrl`, `hints` (`label_without_years`, `years_without_label`), `manufacturer` (`id`, `name` und die Angaben am Hersteller: `tradeName` (Name, Handelsname oder Handelsmarke; leer = `name`), `address`, `email`, `outsideEu`, `responsibleName`, `responsibleAddress`, `responsibleEmail`; `null` ohne Hersteller), `missing` (fehlende Pflichtangaben wie bei `GET /v1/legal/gpsr/articles`, hier auch für inaktive Artikel), `settings` (`gpsrActive`, `guaranteeLabelActive`: Anzeige im Shop eingeschaltet), `manufacturerModuleId` (Menüeintrag des Herstellermoduls im klassischen Backend), `canSave`, `canSearchMedia`, `canUploadMedia` (wie beim Cross-Selling), `changed`.

### `PUT /v1/articles/{id}/legal` – Rechtliche Angaben ändern

Gesendete Felder von `values` ändern sich, `null` oder `""` leert ein Feld. `guaranteeYears` wie `5`, `3,5` oder `3.5` (Code `years_format`); 2 oder weniger wird gespeichert und in `warnings` gemeldet (`[{"field": "guaranteeYears", "code": "years_min"}]`, auch bei `GET`), weil die gesetzliche Gewährleistung schon 2 Jahre beträgt; `guaranteeLabel` muss ein Bild der Medienverwaltung sein (`not_found`, `image`); Längen `too_long`. Fehlende Herstellerangaben verhindern das Speichern nicht. Die Herstellerangaben selbst werden am Hersteller gepflegt (klassisches Herstellermodul). Antwort wie `GET`.

### `GET /v1/articles/{id}/translations` – Übersetzungen: Shops und Felder

Angemeldet, Recht `article` / `read` (C3c10). `shops`: alle Shops außer dem Standard-Shop (dessen Texte sind das Original), Hauptshops zuerst, danach ihre Sprachshops, je mit `id`, `name`, `locale`, `mainId`, `fallbackId` und `fallbackName` (Ersatz-Shop für fehlende Übersetzungen), `active` und `translated` (es gibt eine Übersetzung des Artikels). `attributes`: die Freitextfelder von `s_articles_attributes`, die als übersetzbar markiert sind und Text enthalten (Feldbeschreibung wie `GET /v1/attributes/{table}`). Dazu `configurator` (Artikel mit Varianten), `variants` (Zahl der Varianten ohne Hauptvariante), `canSave`, `changed`.

### `GET /v1/articles/{id}/translations/{shopId}` – Übersetzung für einen Shop

`values` mit den Feldern `name`, `description` (Kurzbeschreibung, im Shop Meta-Beschreibung), `descriptionLong` (HTML), `keywords`, `metaTitle`, `additionalText`, `packUnit`, `shippingTime` (die letzten drei für die Hauptvariante), `attributes` (je übersetzbarem Freitextfeld), `links` und `downloads` (`id` und Bezeichnung), `images` (Bilder des Artikels in der Reihenfolge des Shops mit `id`, `file`, `main` und dem Titel, Übersetzungstyp `articleimage`); jedes Feld mit `original` und `value` (`null` = nicht übersetzt, der Shop zeigt das Original oder die Übersetzung des Ersatz-Shops). Unbekannter Shop oder Standard-Shop: `404`.

### `PUT /v1/articles/{id}/translations/{shopId}` – Übersetzung ändern

Recht `article` / `save`, mit `changed` wie `PUT /v1/articles/{id}` (`409` mit `code` `changed`, außer mit `force`). `values` und `attributes` als Objekt (Feldname → Text), `links`, `downloads` und `images` (Bild-Titel) als Liste `[{"id": …, "value": …}]`. Nur gesendete Felder ändern sich; `null` oder `""` entfernt die Übersetzung eines Felds. Andere Inhalte der gespeicherten Übersetzung (zum Beispiel von Plugins) bleiben erhalten. Gespeichert über die Übersetzungskomponente des Kerns (wie das Übersetzungsfenster des klassischen Moduls, mit der Suchtabelle `s_articles_translations`); die Zeit der Änderung des Artikels wird gesetzt. Fehlercodes `unknown`, `type`, `too_long`, `not_found`. Antwort wie `GET`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -X PUT -H "X-CSRF-Token: $CSRF" -H "Origin: https://shop.example" -H "Content-Type: application/json" \
  -d '{"changed":"2026-12-19 10:00:00","values":{"name":"Sun hat","metaTitle":null}}' \
  https://shop.example/admin-api/v1/articles/42/translations/2
```

### `GET /v1/articles/{id}/translations/{shopId}/variants` – Variantentexte eines Shops

Listen-Schema (`limit`, `page`, `sort` nach `id`, `number`, `additionalText`, Suche `q` in Nummer und Zusatztext), ohne Hauptvariante (ihre Texte stehen in der Übersetzung des Artikels). Je Variante `id`, `number`, `optionText`, `fields` (`additionalText`, `packUnit`, `shippingTime`, je mit `original` und `value`) und `attributes` (die übersetzbaren Freitextfelder aus `GET …/translations` mit dem Wert der Variante als `original`, gespeichert in der Übersetzung der Variante wie im Variantenfenster des klassischen Moduls).

### `PUT /v1/articles/{id}/translations/{shopId}/variants` – Variantentexte ändern

Recht `article` / `save`, mit `changed`. `variants`: höchstens 100 Einträge `{"id": …, "values": {…}, "attributes": {…}}` mit Varianten des Artikels außer der Hauptvariante (sonst `not_found`); Regeln wie beim Artikel. Antwort `changed` und `saved` (Zahl der Varianten).

### `GET /v1/articles/{id}/translations/{shopId}/configurator` – Konfigurator-Gruppen und -Optionen eines Shops

Recht `article` / `read`. `groups`: die Gruppen des Konfigurators des Artikels in der Reihenfolge des Shops, je mit `id`, `articles` (Zahl der Artikel, die die Gruppe nutzen), `fields` (`name`, `description`, je mit `original` und `value`) und `options` (nur die Optionen des Artikels, je `id` und `fields.name`). Gruppen und Optionen gelten für alle Artikel: Eine Übersetzung ändert sie in jedem Artikel, der sie nutzt (Übersetzungstypen `configuratorgroup` und `configuratoroption` wie im Konfigurator des klassischen Moduls). Ohne Konfigurator ist `groups` leer. Dazu `changed`, `shopId`, `canSave`.

### `PUT /v1/articles/{id}/translations/{shopId}/configurator` – Konfigurator-Übersetzungen ändern

Recht `article` / `save` (wie das Bearbeiten der Gruppen im Konfigurator), mit `changed`. `groups` `[{"id": …, "values": {"name": …, "description": …}}]` und `options` `[{"id": …, "values": {"name": …}}]`, je höchstens 1000, nur Gruppen und Optionen des Artikels (sonst `not_found`); Regeln wie beim Artikel, andere Inhalte der gespeicherten Übersetzung bleiben. Die Zeit der Änderung des Artikels wird gesetzt; den Cache anderer Artikel mit diesen Gruppen leert das Speichern wie im klassischen Modul nicht. Antwort wie `GET`.

### `GET /v1/articles/{id}/seo` – SEO-Adressen und Meta-Angaben je Shop

Recht `article` / `read`. Je aktivem Shop (Standard-Shop zuerst): `id`, `name`, `default`, `mainId`, `locale`, `fallbackName`, `inShop` (der Artikel ist einer Kategorie des Shops zugeordnet; sonst zeigt der Shop die Fehlerseite), `urls` (höchstens 10 SEO-Adressen aus `s_core_rewrite_urls`, die gültige mit `main` zuerst, je mit `path` und vollständiger `url`; nur lesen, erzeugt werden sie wie bisher von der SEO-Aktualisierung des Kerns) und `texts` (`name`, `metaTitle`, `description`, `keywords`, je mit `value` und `source`: `translation`, `fallback` oder `original`). Dazu `active` (Artikel aktiv) und `canPreview`.

### `POST /v1/articles/{id}/preview` – Vorschau im Shop

Recht `article` / `read`, nur mit Sitzung und `X-CSRF-Token` (mit Zugangsschlüssel `403`). Body `{"shopId": …}` (aktiver Shop, sonst `422` mit `not_found`) oder `{}` für den Standard-Shop. Antwort `url` (`{Shop-URL}/articlepreview?articleId=…&token=…&__shop=…`), `expiresIn` (60 Sekunden), `shop` (`id`, `name`), `active`, `inShop`. Der Link gilt einmal und nur für diesen Artikel und Shop; gespeichert wird nur der SHA-256-Hash des Tokens mit Backend-Benutzer, Artikel und Shop. Beim Einlösen prüft der Shop erneut, ob der Benutzer aktiv ist und das Recht hat. Jeder Schritt (Link ausgegeben, gezeigt, abgewiesen mit Grund) steht im Backend-Log (`s_core_log`, Schlüssel `Article preview`, mit Artikel, Shop und Backend-Benutzer, nie dem Token) und im Core-Log. Aktive Artikel: Weiterleitung auf die Artikelseite. Inaktive Artikel: Der Shop zeigt die Seite nur in dieser einen Antwort (nicht zwischengespeichert, `noindex`), mit der Hauptvariante, auch wenn sie inaktiv ist (das Backend setzt „Aktiv“ des Artikels auch an ihr); andere inaktive Artikel oder Varianten bleiben verborgen. Niemand wird angemeldet. Ungültiger Link: `403`.
#### Filterbaukasten, Filtervorlagen und Massenbearbeitung (C3c12)

Ersetzt Abfragesprache, gespeicherte Filter, „Mehrfachänderung“ und Sicherungen der Artikelübersicht des Ext-JS-Backends. Rechte der Ressource `articlelist` wie dort: lesen `read`; Vorlagen anlegen `createFilters`, ändern `editFilters`, löschen `deleteFilters`; Massenbearbeitung ausführen `doMultiEdit`, wiederherstellen und Läufe löschen `doBackup`. Ausführen und Wiederherstellen verlangen zusätzlich `article` / `save`, wie die Rechte-Abhängigkeiten von `doMultiEdit` im Ext-JS-Backend. Alle schreibenden Endpunkte mit Sitzung zusätzlich mit `X-CSRF-Token`.

Bedingungen sind ein Baum: `{"match": "all" | "any", "conditions": [...]}`; ein Eintrag ist eine Bedingung `{"field", "operator", "value", "parameter"}` oder wieder eine Gruppe. Höchstens 40 Bedingungen, 3 Ebenen, 100 Werte je Auswahl, Texte bis 255 Zeichen. Felder und Vergleiche gibt nur der Server vor (`GET /v1/articles/filter-fields`); er übersetzt sie in Abfragen mit gebundenen Parametern. Vergleiche je Typ: `boolean` `eq`; `integer`, `number` `eq`, `ne`, `lt`, `lte`, `gt`, `gte`, `empty`, `notEmpty`; `text` zusätzlich `contains`, `notContains`, `startsWith`, `endsWith`; `date` (`YYYY-MM-DD`) `eq`, `lt`, `lte`, `gt`, `gte`, `empty`, `notEmpty`; `option` `in`, `notIn`, `empty`, `notEmpty`. Verneinte Vergleiche treffen auch Zeilen ohne Wert. Preise (`price`, `pseudoPrice`) brauchen `parameter` mit der Kundengruppe und vergleichen den Preis ab Menge 1 so, wie die Kundengruppe ihn eingibt (brutto oder netto). Fehlercodes `422`: `type`, `unknown`, `option`, `required`, `length`, `depth`, `min`, `max`, `format`.

### `GET /v1/articles/filter-fields` – Felder des Filterbaukastens

Angemeldet, Recht `articlelist` / `read`. `fields` (`name`, `type`, `group` (`article`, `variant`, `price`, `attribute`), `operators`, bei Freitextfeldern `label`; bei Auswahlfeldern `optionType` (`id` oder `key`) und `options` oder `optionSource` (`suppliers`, `taxes`: aus `GET /v1/articles/filter-options`; `categories`: über `GET /v1/articles/category-options`); bei Preisen `parameter` mit den Kundengruppen), dazu `maxConditions`, `maxDepth`, `maxValues`, `canCreate`, `canEdit`, `canDelete`. Freitextfelder der Artikel (`attr.<Spalte>`) erscheinen, wenn sie im Backend angezeigt werden.

### `GET /v1/articles/filter-templates` – Filtervorlagen

Angemeldet, Recht `articlelist` / `read`. `items` nach Name: eigene Vorlagen und Vorlagen für alle (`id`, `name`, `conditions`, `public`, `own`, `createdAt`, `changedAt`, `canEdit`, `canDelete`); private Vorlagen anderer Benutzer erscheinen nicht. `categoryNames` nennt die Kategorien der Bedingungen (`{"12": "Genuss"}`).

### `POST /v1/articles/filter-templates` – Filtervorlage speichern

Recht `articlelist` / `createFilters`. `{"name", "conditions", "public"}`: Name 1 bis 100 Zeichen, mindestens eine Bedingung (`required`), `public` (Standard `false`) verlangt zusätzlich `editFilters` (sonst `403`). Mit Zugangsschlüssel gibt es keinen Benutzer: nur `public: true` (sonst `422`, Code `user_required`). Höchstens 200 Vorlagen je Benutzer und für alle (`409`, `too_many`). Antwort `201` wie ein Eintrag der Liste.

### `PUT /v1/articles/filter-templates/{id}` – Filtervorlage ändern

Recht `articlelist` / `editFilters`. `name`, `conditions` und `public`, je optional. Private Vorlagen anderer Benutzer sind unbekannt (`404`). Antwort wie ein Eintrag der Liste.

### `DELETE /v1/articles/filter-templates/{id}` – Filtervorlage löschen

Recht `articlelist` / `deleteFilters`. Antwort `204`; `404` wie bei `PUT`.

### `GET /v1/articles/mass-edit/fields` – Änderbare Felder

Angemeldet, Recht `articlelist` / `read`. `fields` (`name`, `scope` (`article`, `variant`, `price`, `attribute`), `type`, `operators`; bei Freitextfeldern `label`, `options`, `maxLength`), `customerGroups` (`key`, `name`, `taxInput`), `requiredCustomerGroups`, `maxOperations`, `maxRows`, `maxSelection`, `maxStep`, `canRun`, `canRestore`, `canDelete`. Felder: `active`, `highlight`, `supplierId`, `categories` (`add`, `remove`; Artikel-Felder ändern sich einmal je Artikel), `variantActive`, `inStock`, `stockMin` (`set`, `add`, `subtract`), `lastStock`, `shippingFree`, `shippingTime`, `releaseDate` (`set`, `clear`), `weight`, `purchasePrice` (`set`, `add`, `subtract`, `percent`, Gewicht auch `clear`), `price` und `pseudoPrice` (je Kundengruppe `customerGroup`; `set`, `add`, `subtract`, `percent`, Pseudopreis auch `clear`) sowie Freitextfelder `attr.<Spalte>` (`set`, `clear`; Zahlen auch `add`, `subtract`, Kommazahlen `percent`). Die rechtlichen Angaben (C3c9) gehören nicht dazu.

### `POST /v1/articles/mass-edit/preview` – Vorschau

Angemeldet, Recht `articlelist` / `read`. Zeilen entweder `{"variantIds": [...]}` (bis 1000 Varianten-IDs) oder `{"conditions": {...}, "mainVariantsOnly": true}` (alle Varianten des Filters; `mainVariantsOnly` nur Hauptvarianten, wie die Liste ohne „Varianten anzeigen“), dazu optional `operations` (bis 20, `{"field", "operator", "value", "customerGroup"}`; je Feld eine Änderung, Preise je Kundengruppe). Antwort `variants`, `articles`, `tooMany` (mehr als 50 000 Zeilen) und `sample`: die ersten 9 Zeilen mit `number`, `name`, `additionalText`, `changes` (`field`, `customerGroup`, `before`, `after`, bei Preisen `rows`) und `errors`. Gespeichert wird nichts.

### `POST /v1/articles/mass-edit/runs` – Massenbearbeitung anlegen

Recht `articlelist` / `doMultiEdit` und `article` / `save`. Körper wie die Vorschau, `operations` Pflicht. Prüft die Änderungen (`422`, auch unbekannte Hersteller und Kategorien mit Code `option`) und hält die Zeilen fest, nach Artikel geordnet, Hauptvariante zuerst; geändert wird noch nichts. Keine Zeile `409` mit `no_rows`, mehr als 50 000 `409` mit `too_many`. Mit `"background": true` arbeitet die Hintergrundverarbeitung den Lauf sofort ab (so macht es das neue Backend, siehe „Hintergrundverarbeitung der Läufe“); ohne bleibt er für Schritte per `…/step`. Antwort `201` mit dem Lauf: `id`, `status` (`open`, `done`, `restoring`, `restored`), `createdAt`, `finishedAt`, `userName`, `source`, `operations`, `total`, `counts` (`open`, `done`, `failed`, `restored`, `unchanged`, `restoreFailed`), `warnings`, `background`, `backgroundError`, `canContinue`, `canRestore`.

### `GET /v1/articles/mass-edit/runs` – Läufe

Angemeldet, Recht `articlelist` / `read`. Die letzten 50 Läufe aller Benutzer, neueste zuerst, wie ein Lauf bei `POST`.

### `GET /v1/articles/mass-edit/runs/{id}` – Ein Lauf

Angemeldet, Recht `articlelist` / `read`. Wie bei `POST`, dazu `failedItems` (`variantId`, `number`, `name`, `restore`, `errors`) und `warningItems` (`variantId`, `number`, `name`, `warnings` mit `customerGroupKey`, `from`, `code` `not_lower`), je bis zu 100.

### `POST /v1/articles/mass-edit/runs/{id}/step` – Nächster Schritt

Recht `articlelist` / `doMultiEdit` und `article` / `save`. `{"limit": 20}` (1 bis 100, Standard 20). Ändert die nächsten offenen Zeilen und speichert jede für sich über die Artikel- bzw. Varianten-Ressource der REST-API (Preise wie `PUT /v1/articles/{id}`: Preishistorie, Cache und Ereignisse des Kerns laufen mit). Je Zeile werden die Werte vor der Änderung gesichert. Regeln wie auf der Artikelseite: `active` des Artikels setzt auch die Hauptvariante, Pflichtpreise der Kundengruppen bleiben Pflicht, Staffelpreise, die nicht niedriger als die vorige Staffel sind, sind ein Hinweis (`warnings`). Preise: `set` ändert den Preis ab Menge 1 (oder legt ihn an), `add`, `subtract` und `percent` ändern alle Staffeln; Beträge wie die Kundengruppe sie eingibt, auf 2 Stellen gerundet. Zeilen ohne Änderung zählen als `unchanged`, abgelehnte als `failed`. Antwort: der Lauf mit `processed`; ist keine Zeile mehr offen, `status` `done`. Abgeschlossene oder wiederhergestellte Läufe `409` mit `closed`; sind Felder, Hersteller oder Kategorien der Änderungen inzwischen gelöscht, `409` mit `operations_invalid`; ein Lauf wird nur von einer Anfrage zugleich bearbeitet (`409`, `busy`). Statt eines Schritts übergibt `{"background": true}` den Lauf der Hintergrundverarbeitung (Fortsetzen nach dem Anhalten); Antwort sofort, ohne `processed`.

### `POST /v1/articles/mass-edit/runs/{id}/pause` – Anhalten

Recht `articlelist` / `doMultiEdit` oder `articlelist` / `doBackup` (in der Anwendung geprüft), mit `X-CSRF-Token`, Körper `{}`. Nimmt den Lauf aus der Hintergrundverarbeitung: Sie beendet den laufenden Schritt und lässt den Lauf dann liegen (`background` `false`). Fortsetzen mit `{"background": true}` bei `…/step` bzw. `…/restore`. Antwort: der Lauf.

### `POST /v1/articles/mass-edit/runs/{id}/restore` – Wiederherstellen (ein Schritt)

Recht `articlelist` / `doBackup` und `article` / `save`. `{"limit": 20}` wie bei `step`. Schreibt die gesicherten Werte der geänderten Zeilen zurück, die zuletzt geänderte zuerst; der Lauf hat danach `status` `restoring` und kann nicht mehr fortgesetzt werden. Hinzugefügte Kategorien werden entfernt, entfernte wieder zugeordnet (mit ihrer SEO-Kategorie), soweit es sie noch gibt. Sind alle Zeilen zurück, `status` `restored`; ein zweites Mal `409` mit `restored`. `{"background": true}` startet bzw. setzt das Wiederherstellen in der Hintergrundverarbeitung fort.

#### Hintergrundverarbeitung der Läufe

Massenbearbeitung, Import und Export laufen seit dem 20.12.2026 im Hintergrund, unabhängig vom Browser: Der Cronjob `Nuevo5BackgroundRuns` (jede Minute, Arbeitszeit je Aufruf Grundeinstellung `nuevo5BackgroundRunsCronSeconds`, Formular „Hintergrundverarbeitung“, Standard 45 Sekunden) oder der Worker `bin/console nuevo5:runs:work` (für Supervisor oder systemd; `--time`, `--max-runtime`, `--memory-limit`, `--sleep`, `--once`) setzen jeden Lauf mit `background` `true` in Schritten fort, reihum, immer nur ein Worker zugleich (Sperre). Ein Lauf, den der Worker nicht fortsetzen kann (z. B. `409` mit `operations_invalid`, unerwarteter Fehler `error`, kein Fortschritt `stalled`), wird angehalten; der Grund steht in `backgroundError`. Die Schritt-Endpunkte bleiben für Skripte; ein Lauf, an dem der Worker gerade arbeitet, antwortet dort `409` mit `busy`.

### `GET /v1/background-runs/status` – Stand der Hintergrundverarbeitung

Angemeldet. `lastStartedAt`, `lastFinishedAt` und `via` (`cron` oder `console`) des Workers, der zuletzt gearbeitet hat, `pending` (Läufe mit Arbeit im Hintergrund) und `stale` (`true`, wenn Läufe warten und seit `staleSeconds` kein Worker gearbeitet hat; das neue Backend zeigt dann einen Hinweis, den Cronjob einzurichten).

Weitere Arten von Läufen (z. B. ein Export der Belege) melden sich über das Interface `Nuevo5\AdminApi\Runs\BackgroundRunHandler` (Dienst mit dem Tag `nuevo5.background_run_handler`, eigener Wert der Spalte `type` in `s_nuevo5_article_mass_edit_runs`); Einzelheiten in `docs/BACKEND-ARCHITEKTUR.md`, „Hintergrundverarbeitung der Läufe“.

### `DELETE /v1/articles/mass-edit/runs/{id}` – Lauf löschen

Recht `articlelist` / `doBackup`. Löscht den Lauf mit seinen Sicherungen; danach lässt er sich nicht mehr wiederherstellen. Antwort `204`.

#### Aufbewahrung der Läufe

Läufe werden mit ihren Sicherungen automatisch gelöscht, wenn ihr Abschluss (`finishedAt`, bei nie abgeschlossenen `createdAt`) länger zurückliegt als die Grundeinstellung `nuevo5MassEditRetentionDays` (Formular „Mehrfachänderung“, Standard 90 Tage, 0 = nie). Betroffen sind die Status `done`, `restored` und `open` (bei Importen auch `checking` und `checked`, siehe „Import und Export von Artikeln“); Läufe mit `restoring` bleiben, ebenso ein Lauf, den gerade eine Anfrage bearbeitet (Sperre wie bei `busy`; er wird beim nächsten Mal erneut geprüft). Es löscht der tägliche Cronjob `Nuevo5MassEditCleanup`; von Hand `bin/console nuevo5:mass-edit:cleanup` (listet nur), `--force` (löscht), `--days=<n>` (andere Frist, `0` löscht nichts). Danach liefern die Endpunkte des Laufs `404`.

#### Zeilenbearbeitung und Freitextfelder als Spalten (C3c13)

Ersetzt den Zeileneditor der Artikelübersicht des Ext-JS-Backends (`editSingleArticle`, `ArticleList::saveSingleEntityAction`). `GET /v1/articles/filter-options` liefert dafür `attributeColumns` (Freitextfelder von `s_articles_attributes`, die im Backend angezeigt werden: `name` `attr.<Spalte>`, `column`, `label`, `type`, `editable`, bei Auswahlfeldern `options`, bei Texten ggf. `maxLength`) und `canEditRows`.

`GET /v1/articles?attributes=attr.attr1,attr.attr2` (bis 30 Felder) gibt jeder Zeile `attributes` mit den Werten dieser Freitextfelder (Schlüssel: Spaltenname; Text, Zahl, `true`/`false`, Datum `YYYY-MM-DD`, Datum mit Uhrzeit `YYYY-MM-DD HH:MM:SS`, leer `null`). Jedes dieser Felder ist zugleich eine Spalte des Listen-Schemas (`GET /v1/articles/schema`) zum Sortieren (`sort=-attr.attr1`) und Filtern (`filter[attr.attr1][contains]=…`): Text `eq`, `contains`; langer Text und HTML `contains`; Auswahl `eq`, `in`; Ganzzahlen wie Zahlen, Ja/Nein `eq` (ohne Wert gilt „nein“), Datum `lt` bis `gte`; Kommazahlen nur sortieren (Filtern über den Filterbaukasten). Unbekannte Felder in `attributes` ergeben `400`.

### `PUT /v1/articles/rows/{id}` – Zeile der Artikelliste ändern

Recht `articlelist` / `editSingleArticle` und `article` / `save` (wie im Ext-JS-Backend: der Server prüfte `editSingleArticle`, die Liste zeigte den Editor nur mit `article` / `save`), mit `X-CSRF-Token`. `id` ist die Variante (die `id` der Zeile). Körper `{"changed": …, "force": false, "values": {…}}`: `changed` wie in der Zeile der Liste (ISO 8601) oder wie bei `GET /v1/articles/{id}`; wurde der Artikel inzwischen gespeichert, `409` mit `code` `changed` (und dem gespeicherten `changed`), außer mit `force: true`.

`values` enthält nur die geänderten Werte: `name` und `number` (Pflicht; geprüft wie auf der Artikelseite, Artikelnummer eindeutig), `ean`, `supplierNumber` (`null` leert), `active` und `highlight` des Artikels (`active` setzt wie auf der Artikelseite auch die Hauptvariante), `variantActive`, `lastStock`, `inStock`, `stockMin`, `releaseDate` (`YYYY-MM-DD`, `null` leert), `price` und `pseudoPrice` (brutto der Kundengruppe `EK` ab Menge 1, wie die Liste sie zeigt; gibt `EK` Nettopreise ein, wird umgerechnet; `pseudoPrice: null` entfernt den Pseudopreis) und Freitextfelder `attr.<Spalte>` mit `editable` (`null` leert; die rechtlichen Angaben gehören nicht dazu). Gespeichert wird über die Artikel- bzw. Varianten-Ressource der REST-API wie bei der Massenbearbeitung (Ereignisse, Cache, SEO, Preishistorie); die Änderungszeit des Artikels wird gesetzt, auch wenn sich nur eine andere Variante ändert. Fehler `422` mit `errors`, deren `field` der Name des Werts ist (`unknown`, `type`, `required`, `length`, `min`, `max`, `option`, für die Artikelnummer die Codes der Artikelseite). Antwort `row` (die Zeile wie in der Liste, mit allen Freitextfeldern aus `attributeColumns`), `saved` (`false`, wenn sich nichts geändert hat) und `warnings` (Staffelpreise wie auf der Artikelseite).

#### Import und Export von Artikeln (CSV, XLSX)

Ersetzt den Import/Export des Ext-JS-Backends für Artikel (Roadmap „Import und Export von Artikeln“, zweite Stufe mit neuen Varianten, Konfiguratoren, Eigenschaften und Bildern). Spaltennamen sind die Feldnamen von `GET /v1/articles/import-export/fields`; ein Export lässt sich unverändert wieder importieren. Zugeordnet wird über die Artikelnummer der Variante (`number`). Grenzen sind Grundeinstellungen (Formular „Artikel-Import und -Export“): größte Datei (Standard 20 MB), Zeilen je Import und je Export (Standard je 10 000). Dateien liegen außerhalb des Web-Verzeichnisses in `var/nuevo5/article-import-export/` und werden gelöscht, sobald ihre Zeilen im Lauf stehen, spätestens nach einem Tag (Cronjob `Nuevo5MassEditCleanup`). Formeln in XLSX-Dateien werden nicht berechnet, die Zelle ist ein Fehler (`formula`); Texte, die mit `=`, `+`, `-`, `@` oder Tabulator beginnen, bekommen beim Export ein führendes `'` (Formel-Injection), der Import entfernt es wieder. Läufe liegen in den Tabellen der Massenbearbeitung (Spalte `type`), laufen wie diese im Hintergrund (siehe „Hintergrundverarbeitung der Läufe“; Anlegen mit `"background": true`, Schritte mit `{"background": true}`, Anhalten mit `…/pause`) und werden wie diese nach der Aufbewahrungsfrist gelöscht. Konsole: `bin/console nuevo5:article:import <Datei> [--template=<id>] [--dry-run]` und `bin/console nuevo5:article:export <Datei.csv|.xlsx> [--fields=…] [--main-only]`.

### `GET /v1/articles/import-export/fields` – Felder, Optionen und Grenzen

Angemeldet, Recht `articlelist` / `read`. `fields` (`name`, `group` (`key`, `article`, `variant`, `price`, `legal`, `attribute`), `type`, `clear` (leere Zelle kann das Feld leeren), `createOnly` (nur beim Anlegen gelesen, z. B. `tax`), bei Preisen `customerGroup`, bei Freitextfeldern `label`, `help`, `options`). Preise: `price.<Kundengruppe>` als `19,99` (ab Menge 1) oder Staffel `1:19,99|10:17,99`, ersetzt alle Staffeln der Kundengruppe; `pseudoPrice.<Kundengruppe>` am Preis ab Menge 1. Kategorien als IDs `3|5|7` (fehlende werden zugeordnet, nicht genannte entfernt). Dazu `customerGroups`, `requiredCustomerGroups`, `taxRates`, `limits` (`maxFileSize` in Byte, `maxImportRows`, `maxExportRows`, `maxSelection`), `formats`, `delimiters`, `encodings`, `importOptions`, `exportOptions`, `canImport` (`articlelist` / `import` und `article` / `save`), `canExport` (`articlelist` / `export`).

### `GET /v1/articles/import-templates` – Importvorlagen

Recht `articlelist` / `import`. Vorlagen aller Benutzer nach Name: `id`, `name`, `mapping` (Feld → Spaltenname), `options`, `userName`, `changedAt`.

### `POST /v1/articles/import-templates` – Vorlage speichern

Recht `articlelist` / `import` und `article` / `save`. `name` (bis 100 Zeichen, eindeutig, sonst `422` mit `taken`), `mapping` (mit `number`), `options`. Antwort `201`.

### `PUT /v1/articles/import-templates/{id}` – Vorlage ändern

Rechte wie beim Anlegen, Körper wie dort.

### `DELETE /v1/articles/import-templates/{id}` – Vorlage löschen

Rechte wie beim Anlegen. Antwort `204`.

### `GET /v1/articles/import/example` – Beispieldatei

Recht `articlelist` / `import`. `?format=csv|xlsx`, optional `?template=<id>`: die Spalten der Vorlage, sonst Standardspalten mit dem Preis jeder Kundengruppe der Shops, dazu zwei Beispielzeilen (ein Preis, Staffelpreise).

### `POST /v1/articles/import/uploads` – Datei hochladen

Recht `articlelist` / `import` und `article` / `save`. `multipart/form-data` mit dem Feld `file` (`.csv`, `.txt` oder `.xlsx`). Zu groß `413` (`size`), anderes Format `422` (`format`), unlesbar `422` mit `file_<Grund>` (`encoding`, `empty`, `columns`, `format`). Antwort `201`: `fileId`, `name`, `format`, erkannte `options` (`delimiter`, `encoding`), `headers`, `sample` (erste 5 Zeilen) und ein Vorschlag für `mapping` (Spalten, die wie ein Feld heißen). Die Datei gehört nur dem hochladenden Benutzer.

### `POST /v1/articles/import/uploads/{fileId}` – Datei neu lesen

Recht wie beim Hochladen. `{"delimiter": ";", "encoding": "Windows-1252"}`; Antwort wie beim Hochladen.

### `GET /v1/articles/import/runs` – Importe

Recht `articlelist` / `import`. Die letzten 50 Importe: `id`, `status` (`checking`, `checked`, `open`, `done`, `restoring`, `restored`), `createdAt`, `finishedAt`, `userName`, `file`, `format`, `mapping`, `options`, `total`, `plans` (Zeilen je Testergebnis `new`, `change`, `unchanged`, `error`, `skip`, `pending`), `counts` (je Zustand `open`, `changed`, `created`, `unchanged`, `skipped`, `failed`, `restored`, `restoreFailed`), `warnings`, `background`, `backgroundError`, `canCheck`, `canRun`, `canRestore`.

### `POST /v1/articles/import/runs` – Import anlegen

Recht `articlelist` / `import` und `article` / `save`. `fileId`, `mapping` (Feld → Spaltenname, `number` Pflicht; unbekannte Spalte `422` mit `column`, doppelte `column_duplicate`) und `options`: `delimiter`, `encoding`, `decimal` (`,` oder `.`), `emptyCells` (`keep` lässt das Feld, `clear` leert es), `create` (neue Artikel anlegen), `update` (bestehende ändern), `backup` (Werte vorher sichern), Standard wie in `importOptions`. Übernimmt die Zeilen und löscht die Datei; eine Artikelnummer zum zweiten Mal ist ein Fehler (`duplicate`), mehr Zeilen als erlaubt `422` mit `file_rows`. Mit `"background": true` beginnt der Testlauf sofort im Hintergrund. Antwort `201` mit dem Lauf im Status `checking`.

Neue Varianten und Konfiguratoren (zweite Stufe): Felder `mainNumber` (Nummer der Hauptvariante) und `configurator` (`Farbe: Rot|Größe: XL`, je Gruppe eine Option), beide nur beim Anlegen. Eine unbekannte Nummer ohne `mainNumber` (oder mit der eigenen) legt einen Artikel an, mit `configurator` samt eigenem Konfigurator; mit `mainNumber` einer anderen Variante entsteht eine weitere Variante dieses Artikels (Hauptvariante im Shop oder in einer früheren Zeile der Datei). Fehlercodes je Zeile: `configurator` (Format), `main_unknown`, `configurator_none` (Artikel ohne Konfigurator), `configurator_shared` (Set mehrerer Artikel), `configurator_groups` (nicht genau eine Option je Gruppe), `configurator_taken` (Kombination vergeben), bei bestehenden Varianten `configurator_change` (andere Optionen) und `main_number` (anderer Artikel); Warnung `variant_article` (Artikelfelder in der Zeile einer neuen Variante). Ohne Preise erhält die neue Variante die der Hauptvariante, ohne `variantActive` ist sie inaktiv. Die Zeilen eines Imports (`…/rows`) nennen bei neuen Varianten `articleId` des Artikels.

Eigenschaften: `propertyGroup` (Name einer bestehenden Eigenschaftengruppe, sonst `property_group_unknown`) und `properties` (`Farbe: Rot|Farbe: Blau|Material: Baumwolle`, Format-Fehler `properties`), Artikelfelder aus der ersten Zeile des Artikels. `properties` ersetzt alle Werte (Änderung `properties` mit `before`/`after` als Text); fehlende Eigenschaften und Werte werden in der Gruppe angelegt. Die Sicherung der Zeile enthält die Werte von vorher, `…/restore` stellt sie wieder her.

Bilder: `images`, Einträge getrennt durch `|` (höchstens 50), Reihenfolge = Position, das erste ist das Vorschaubild; Artikelfeld aus der ersten Zeile des Artikels. Ein Eintrag ist der Pfad eines Mediums (`media/image/schuh.jpg`, wie der Export schreibt) oder sein Dateiname (`schuh.jpg`); Fehler `image_unknown`, `image_ambiguous` (mehrere Medien mit diesem Dateinamen), `image_not_image`, `images` (leerer Eintrag, zu viele). Die Liste ersetzt die Bilder des Artikels (entfernte bleiben in der Medienverwaltung); die vorherigen liegen in der Sicherung (`images`). http/https-Adressen nur mit der Grundeinstellung „Bilder von Internetadressen laden“ (`nuevo5ArticleImportImageUrls`, Standard aus; sonst `image_url_disabled`, ungültige Adresse `image_url`). Heruntergeladen wird beim Speichern im Hintergrund: nur öffentliche Adressen nach Namensauflösung (`image_host`), höchstens 3 Weiterleitungen (`image_redirects`), 20 Sekunden, Upload-Grenze (`image_size`), echter Dateityp wie beim Upload (`image_type`), sonst `image_download`. Ein heruntergeladenes Bild kommt ins Album „Artikel“ (Beschreibung = Adresse) und wird für dieselbe Adresse wiederverwendet.

### `GET /v1/articles/import/runs/{id}` – Ein Import

Recht `articlelist` / `import`. Wie in der Liste.

### `GET /v1/articles/import/runs/{id}/rows` – Zeilen eines Imports

Recht `articlelist` / `import`. 50 je Seite (`?page=`), `?filter=` ein Testergebnis, ein Zustand oder `warning`. `items` mit `line` (Zeile der Datei), `number`, `name`, `variantId`, `articleId`, `plan`, `state`, `changes` (`field`, `before`, `after`), `errors` (`field`, `code`), `warnings`; dazu `total`, `page`, `limit`.

### `POST /v1/articles/import/runs/{id}/check` – Testlauf (ein Schritt)

Recht `articlelist` / `import` und `article` / `save`. `{"limit": 25}` (1 bis 200). Prüft die nächsten Zeilen mit den Prüfungen von Artikelseite und Massenbearbeitung (Pflichtfelder, Pflichtpreise, Staffeln, rechtliche Angaben, Freitextfelder), ohne zu speichern. Fehlercodes je Feld wie dort, dazu `formula`, `number`, `integer`, `boolean`, `date`, `prices`, `ids`, `supplier_unknown`, `tax_unknown`, `tax_change`, `option` (unbekannte Kategorie), `main_variant` (Artikel- und rechtliche Felder nur in der Zeile der Hauptvariante). Nach der letzten Zeile `status` `checked`. `{"background": true}` setzt den Testlauf im Hintergrund fort.

### `POST /v1/articles/import/runs/{id}/pause` – Anhalten

Recht `articlelist` / `import`, mit `X-CSRF-Token`, Körper `{}`. Nimmt Testlauf, Import oder Wiederherstellen aus der Hintergrundverarbeitung wie bei der Massenbearbeitung. Antwort: der Lauf.

### `POST /v1/articles/import/runs/{id}/step` – Import (ein Schritt)

Recht `articlelist` / `import` und `article` / `save`. Erst nach dem Testlauf (sonst `409` mit `not_checked`). `{"limit": 25}`. Speichert die nächsten Zeilen über die Artikel- und Varianten-Ressource der REST-API: bestehende Varianten wie die Massenbearbeitung (mit Sicherung), neue Artikel wie die Artikelseite (inaktiv, wenn `active` fehlt). Jede Zeile wird erneut geprüft; Zeilen mit Fehlern scheitern, von ihnen wird nichts gespeichert. Nach der letzten Zeile `status` `done`. `{"background": true}` bestätigt den Import nach dem Testlauf und lässt ihn im Hintergrund laufen.

### `POST /v1/articles/import/runs/{id}/restore` – Wiederherstellen (ein Schritt)

Recht `articlelist` / `import` und `article` / `save`. Wie bei der Massenbearbeitung, letzte Zeile zuerst; angelegte Artikel bleiben. Danach `status` `restored`. `{"background": true}` im Hintergrund.

### `DELETE /v1/articles/import/runs/{id}` – Import löschen

Recht `articlelist` / `import`. Löscht den Lauf mit seinen Sicherungen. Antwort `204`.

### `GET /v1/articles/export/runs` – Exporte

Recht `articlelist` / `export`. Die letzten 50 Exporte: `id`, `status` (`open`, `done`), `createdAt`, `finishedAt`, `userName`, `source`, `fields`, `options`, `total`, `done`, `fileReady`, `background`, `backgroundError`.

### `POST /v1/articles/export/runs` – Export anlegen

Recht `articlelist` / `export`. Zeilen wie bei der Massenbearbeitung: `conditions` (Filter der Artikelübersicht) mit `mainVariantsOnly` oder `variantIds` (bis 1000); `fields` (Standard alle außer Freitextfeldern, `number` immer zuerst) und `options` (`format` `csv` oder `xlsx`, `delimiter`, `encoding`, `decimal`). Mehr Zeilen als erlaubt `409` mit `too_many`, keine `409` mit `no_rows`. Mit `"background": true` schreibt die Hintergrundverarbeitung die Datei. Antwort `201`.

### `GET /v1/articles/export/runs/{id}` – Ein Export

Recht `articlelist` / `export`. Wie in der Liste.

### `POST /v1/articles/export/runs/{id}/step` – Export (ein Schritt)

Recht `articlelist` / `export`. `{"limit": 200}` (1 bis 500). Der letzte Schritt schreibt die Datei (`status` `done`, `fileReady`). `{"background": true}` im Hintergrund.

### `POST /v1/articles/export/runs/{id}/pause` – Anhalten

Recht `articlelist` / `export`, mit `X-CSRF-Token`, Körper `{}`. Nimmt den Export aus der Hintergrundverarbeitung. Antwort: der Lauf.

### `GET /v1/articles/export/runs/{id}/download` – Datei herunterladen

Recht `articlelist` / `export`. Die Datei als Anhang; nach einem Tag gelöscht (`409` mit `no_file`).

### `DELETE /v1/articles/export/runs/{id}` – Export löschen

Recht `articlelist` / `export`. Löscht Lauf und Datei. Antwort `204`.

### `GET /v1/articles/{id}/esd` – Downloads (ESD) eines Artikels

Recht `article` / `read`. Wie der Reiter „ESD“ des Ext-JS-Artikelmoduls (C3c11): `esds` mit je `id`, `variant` (`id`, `number`, `text`, `main`), `file` (Name im ESD-Ordner oder `null`), `fileExists`, `hasSerials`, `added`, `serials` (`total`, `used`, `free`), `orders` (gekaufte Bestellpositionen) und `lowSerials` (höchstens so viele freie Seriennummern wie die Grundeinstellung `esdMinSerials`; dann schickt der Shop bei jedem Kauf die Mail `sNOSERIALS`). Dazu `candidates` (Varianten ohne ESD, höchstens 50, Suche mit `q` in Nummer und Zusatztext), `candidatesTotal`, `settings.minSerials` und `canSave`.

### `POST /v1/articles/{id}/esd` – Variante als Download anlegen

Recht `article` / `save`, mit `X-CSRF-Token`. `{"variantId": 123}`; die Variante muss zum Artikel gehören (`422`, `not_found`), je Variante ein Download (`409`, `code` `esd_exists`). Antwort `201` wie `GET` und zusätzlich `esdId`.

### `PUT /v1/articles/{id}/esd/{esdId}` – Datei und Seriennummern einstellen

Recht `article` / `save`. `file`: Name einer Datei im ESD-Ordner (`not_found`, `invalid`), `null` oder `""` für keine; `hasSerials`: `true`/`false`. Mit Seriennummern wird der Lagerbestand der Variante wie im Ext-JS-Modul auf die Zahl der freien Seriennummern gesetzt. Antwort wie `GET`.

### `DELETE /v1/articles/{id}/esd/{esdId}` – Download entfernen

Recht `article` / `save`. Entfernt den Download und seine freien Seriennummern; vergebene bleiben bei ihren Bestellungen. Haben Kunden den Download gekauft, verlieren sie ihn im Kundenkonto: dann nur mit `?force=1`, sonst `409` mit `code` `has_orders` und `orders`. Antwort wie `GET`.

### `GET /v1/articles/{id}/esd/{esdId}/serials` – Seriennummern

Recht `article` / `read` (Seriennummern sind vertraulich und erscheinen nur hier). Neueste zuerst, `page`, `limit` (1 bis 100, Standard 25), `state` (`free`, `used`), `q` (Seriennummer oder Bestellnummer). `items` mit `id`, `serialNumber`, `used`, `assignedAt` und `order` (`id`, `number`; die Kundin oder den Kunden nennt die Liste nicht). Dazu `total`, `counts` (`total`, `used`, `free`), `canSave` und `canOpenOrders` (`order` / `read`).

### `POST /v1/articles/{id}/esd/{esdId}/serials` – Seriennummern hinzufügen

Recht `article` / `save`. `{"serials": ["…", …]}`, höchstens 5.000. Jede wird getrimmt; leere und doppelte (ohne Unterschied der Groß- und Kleinschreibung) fallen weg, und schon vorhandene (bei irgendeinem Download, wie im Ext-JS-Modul) werden übergangen. Fehler je Eintrag (`serials.3`, Codes `too_long`, `type`, `invalid`) nennen nie die Seriennummer selbst. Antwort: `added`, `skipped`, `counts`. Seriennummern werden nicht protokolliert.

### `POST /v1/articles/{id}/esd/{esdId}/serials/delete` – Freie Seriennummern löschen

Recht `article` / `save`. `{"ids": [1, 2]}` (höchstens 500; vergebene ergeben `422` mit `used`, fremde `not_found`) oder `{"unused": true}` für alle freien. Antwort: `removed`, `counts`.

### `GET /v1/articles/esd-files` – Dateien im ESD-Ordner

Recht `article` / `read`. `files` mit `name`, `size` und `modified`. Der Ordner liegt im privaten Dateisystem des Kerns (Grundeinstellung `esdKey`), nicht im öffentlichen Web-Verzeichnis.

### `POST /v1/articles/esd-files` – Datei in den ESD-Ordner hochladen

Recht `article` / `save`, `multipart/form-data` mit `file` und `mode`: `fail` (Standard; vorhandener Name: `409` mit `code` `exists`), `rename` (`name-1.zip` usw.) oder `overwrite`. Gesperrt wie im Ext-JS-Modul: ausführbare Endungen (`php`, `phtml`, `cgi`, `pl`, `sh`, `com`, `bat`, `py`, `rb` …) und Dateien ohne Endung (`422`, `extension`); Plugins erweitern die Liste über das Ereignis `Shopware_Controllers_Backend_Article_UploadEsdFile_Filter_EsdFileUploadBlacklist`. Ungültige Namen: `name`. Upload-Limit von PHP: `413`. Antwort `201` mit `name` und `renamed`.

### `GET /v1/articles/esd-files/download` – Datei aus dem ESD-Ordner herunterladen

Recht `article` / `read`. `name` wie in der Liste; immer als Anhang (`application/octet-stream`).

### `GET /v1/articles/{id}/statistic` – Umsatz und Verkäufe je Monat

Recht `article` / `read`. Wie der Reiter „Statistik“ des Ext-JS-Moduls: Bestellpositionen des Artikels (`modus` 0) ohne Bestellungen mit Status −1 und 4, nach Bestellzeit. `from`, `to` (`YYYY-MM-DD`, Standard die letzten zwölf Monate bis heute; höchstens 120 Monate, sonst `400`), optional `variantId`. `months` mit `month` (`YYYY-MM`), `gross`, `net`, `quantity` und `orders`, jeder Monat auch ohne Verkauf; dazu `total` und `currency` (Standardwährung). Brutto und netto werden aus dem Steuersatz der Position berechnet (Netto- und steuerfreie Bestellungen speichern Nettopreise) und mit dem Faktor der Bestellung in die Standardwährung umgerechnet; das Ext-JS-Modul addierte die gespeicherten Preise ohne Umrechnung.

### Plugin-Migration

Shopware-5-Plugins an nuevo5 anpassen, wie mit den Befehlen `nuevo5:plugin:migrate:check` und `…:apply` (Ablauf: [`docs/handbuch/plugin-anpassen.md`](../handbuch/plugin-anpassen.md)). Gemeinsame Regeln aller Endpunkte:

- Aus, bis es in `config.php` eingeschaltet wird: `'plugin_migration' => ['enabled' => true]`. Sonst antworten alle Endpunkte mit `404`. Nur in einer Testumgebung einschalten.
- Nur für Administratoren (Rolle mit „Administrator“), angemeldet mit Sitzung; mit Zugangsschlüssel `403`. Die Rechte der Benutzerverwaltung reichen nicht.
- Fehlt das Paket `nikic/php-parser` (Laufzeit-Abhängigkeit des Kerns, in eigenen Installationen trotzdem möglich), antworten die Endpunkte mit `503`.
- Jeder Upload gehört dem Benutzer, der ihn hochgeladen hat; andere sehen ihn nicht (`404`). Uploads werden nach 24 Stunden gelöscht, höchstens 10 je Benutzer (`409`).
- Der hochgeladene Code wird nur gelesen, nie ausgeführt oder eingebunden – erst `activate` führt die angepasste Kopie im Shop aus. Abgelegt wird er unter `var/plugin-migration/jobs/` (einstellbar mit `'plugin_migration' => ['directory' => …]`). Dieses Verzeichnis darf nicht über das Web erreichbar sein: Unter Apache sperrt es die mitgelieferte `.htaccess`; bei nginx muss die Server-Konfiguration `var/` sperren (Beispiel in [`docs/SYSTEMANFORDERUNGEN.md`](../SYSTEMANFORDERUNGEN.md#nginx-var-sperren)), oder das Verzeichnis liegt außerhalb des Web-Verzeichnisses.
- Plugins ohne erkannte Open-Source-Lizenz: Bericht und Änderungen erst nach Bestätigung der schriftlichen Zustimmung des Herstellers (`409` mit `code` `consent_missing`). Bis dahin enthält der Upload eine Vorlage für die Anfrage an den Hersteller zum Kopieren; versendet wird nichts.
- Fehler mit eigenem Grund nennen ihn in `code`: `too_many_jobs`, `consent_missing`, `not_applied`, `plugin_exists`, `already_installed`, `not_installed` (`409`), `invalid_archive` (`422`, z. B. Pfade außerhalb des Archivs, Verknüpfungen, zu groß, keine Plugin-Wurzel), `not_installable`, `namespace_required`, `install_failed` (`422`).

### `GET /v1/plugin-migration/jobs` – Uploads auflisten

Eigene Uploads, neueste zuerst, mit `id`, `createdAt`, `expiresAt`, `plugin` (`name`, `label`, `version`), `consentRequired`, `consentGiven`, `outcome` (`works`, `adaptable`, `blocked`; `null` ohne Zustimmung), `applied`, `installed` und `activated`.

### `POST /v1/plugin-migration/jobs` – Plugin hochladen und prüfen

Mit `X-CSRF-Token`. Die ZIP-Datei als `multipart/form-data` im Feld `plugin`. Grenzen wie bei den Befehlen (20.000 Einträge, 64 MB je Datei, 256 MB insgesamt) und das Upload-Limit von PHP (`upload_max_filesize`, `post_max_size`, sonst `413`). Antwort `201` mit dem Upload wie bei `GET …/{id}`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -H "X-CSRF-Token: $CSRF" -H "Origin: https://shop.example" \
  -F "plugin=@MeinPlugin.zip" https://shop.example/admin-api/v1/plugin-migration/jobs
```

### `GET /v1/plugin-migration/jobs/{id}` – Upload mit Bericht

`plugin` (Name, Format, Version, Bezeichnung, Hersteller, Lizenzen, `openSource`), `consentRequired`, `consentGivenAt`, `consentRequest` (Vorlage, nur solange die Zustimmung fehlt), `report` (Bericht wie `nuevo5:plugin:migrate:check --json`; `null` ohne Zustimmung) `applied` (`at`, `changedFiles`, `report` der angepassten Kopie) oder `null` und `installed` (`at`, `name`, `directory` relativ zum Shop, `activatedAt`) oder `null`.

### `DELETE /v1/plugin-migration/jobs/{id}` – Upload löschen

Mit `X-CSRF-Token`. Löscht den Upload mit allen Dateien. Antwort `204`.

### `POST /v1/plugin-migration/jobs/{id}/consent` – Zustimmung des Herstellers bestätigen

Mit `X-CSRF-Token`, Inhalt `{"confirmed": true}`. Die Bestätigung wird mit Zeitpunkt beim Upload vermerkt. Antwort wie bei `GET …/{id}`.

### `GET /v1/plugin-migration/jobs/{id}/changes` – Änderungen ansehen

Die automatischen Umbauten als Vergleich, ohne etwas zu schreiben: `files` mit `file` (Pfad im Plugin), `rules` (Regel-IDs) und `diff` (unified diff).

### `POST /v1/plugin-migration/jobs/{id}/apply` – angepasste Kopie erstellen

Mit `X-CSRF-Token`. Schreibt eine angepasste Kopie im Arbeitsverzeichnis des Uploads, prüft sie erneut und packt sie als ZIP-Datei. Der hochgeladene Stand bleibt unverändert; eine frühere Kopie wird ersetzt – nicht mehr, sobald sie in den Shop kopiert wurde (`409`, `already_installed`; dann das Plugin neu hochladen). Antwort wie bei `GET …/{id}` mit `applied`.

### `GET /v1/plugin-migration/jobs/{id}/download` – angepasstes Plugin herunterladen

Die angepasste Kopie als ZIP-Datei für den Plugin-Manager (`<Plugin>-nuevo5.zip`). Ordner von Plugins im alten Format (`Frontend/`, `Backend/`, `Core/`) bleiben erhalten. Vorher `apply`, sonst `409` mit `code` `not_applied`.

### `POST /v1/plugin-migration/jobs/{id}/install` – in den Testshop kopieren

Mit `X-CSRF-Token`. Kopiert die angepasste Kopie in den Shop und trägt sie im Plugin-Manager ein, installiert sie aber noch nicht. Ziel: Plugins mit `plugin.xml` nach `custom/plugins/<Name>`, Plugins im alten Format nach `engine/Shopware/Plugins/Community/<Frontend|Backend|Core>/<Name>`. Fehlt bei einem Plugin im alten Format dieser Ordner im Archiv, antwortet der Endpunkt mit `422` und `code` `namespace_required`; dann erneut senden mit dem Inhalt `{"namespace": "Frontend"}` (bzw. `Backend`, `Core`; andere Werte `400`).

- Ein vorhandenes Plugin gleichen Namens – als Verzeichnis in einem der Plugin-Verzeichnisse oder im Plugin-Manager eingetragen – wird nie überschrieben oder aktualisiert: `409` mit `plugin_exists`. Dann das Plugin im Plugin-Manager entfernen oder die Kopie herunterladen.
- Jede Kopie wird nur einmal kopiert (`409`, `already_installed`).
- Vorher `apply`, sonst `409` mit `not_applied`.

Antwort wie bei `GET …/{id}` mit `installed`. Nur für eine Testumgebung gedacht.

### `POST /v1/plugin-migration/jobs/{id}/activate` – im Testshop installieren und aktivieren

Mit `X-CSRF-Token`. Installiert und aktiviert das kopierte Plugin über den Plugin-Manager. **Dabei läuft der Code des Plugins.** Eine eigene Anfrage nach `install`, weil der Shop ein neues Plugin erst ab der nächsten Anfrage kennt. Vorher `install`, sonst `409` mit `not_installed`; scheitert die Installation, `422` mit `install_failed` und der Meldung des Plugin-Managers (die Dateien bleiben im Shop; im Plugin-Manager prüfen oder entfernen). Antwort wie bei `GET …/{id}` mit `installed.activatedAt`.

### DATEV-Export

Export von Rechnungen, Gutschriften und Stornorechnungen als EXTF-Buchungsstapel; fachlich im Handbuch `docs/handbuch/datev-export.md`. Ressource `datev` mit den Rechten `read`, `settings`, `preview`, `export`, `finalize` und `unlock`. Für die Konsole gibt es `nuevo5:datev:export`, `nuevo5:datev:settings`, `nuevo5:datev:status`, `nuevo5:datev:unlock` und `nuevo5:datev:cleanup`.

### `GET /v1/datev/settings` – Einstellungen

Angemeldet, Recht `datev` / `read`. Liefert `settings`, die Vorbelegung beider Kontenrahmen (`defaults.SKR03`, `defaults.SKR04`; je Kontenplatz `account`, `taxKey`, `label`, `source`, `verify`, `note`), `missingSettings` und `missingAccounts`.

### `PUT /v1/datev/settings` – Einstellungen speichern

Mit `X-CSRF-Token`, Recht `datev` / `settings`. Fehlende Felder behalten ihren Wert. `applyChartDefaults: true` füllt leere Konten mit der Vorbelegung des Kontenrahmens, `replaceAccounts: true` ersetzt alle Konten. Fehler als `422` je Feld. Jede Änderung wird mit den geänderten Feldnamen protokolliert.

### `GET /v1/datev/status` – Stand

Angemeldet, Recht `datev` / `read`. Fehlende Angaben und Konten, OSS-Schwelle, offene Läufe und letzter endgültiger Export. Die Startseite zeigt daraus den OSS-Hinweis.

### `GET /v1/datev/oss` – Lieferschwelle für Fernverkäufe (§ 3c Abs. 4 UStG)

Angemeldet, Recht `datev` / `read`. Summen netto in Euro für das Vorjahr und das laufende Jahr aus den Belegen, `status` (`ok`, `warning`, `reached`, `previousYear`, `voluntary`), Prozent, Länder und Länder ohne Steuerregel im Shop. Ändert nichts an der Steuerberechnung.

### `GET /v1/datev/oss/rules` – Steuerregeln je EU-Land mit den mitgelieferten Sätzen vergleichen

Angemeldet, Recht `datev` / `read`. Je EU-Land (außer dem Land des Verkäufers) und Steuergruppe mit dem Regelsatz (`standard`) oder einem ermäßigten Satz (`reduced`) des Verkäuferlandes: mitgelieferter Satz (Quelle und Stand in `source`/`sourceDate`), Regeln des Shops je Kundengruppe (`prefilled`: als Vorschlag angelegt, sonst eigene Regel) und `status` (`ok`, `missing`, `incomplete`, `different`). Für ermäßigte Gruppen nur Vorschläge. `applied` ist `true`, solange alle vorbelegten Regeln aktiv sind („OSS anwenden“).

### `POST /v1/datev/oss/rules/apply` – Mitgelieferten Satz als Steuerregel übernehmen

Mit `X-CSRF-Token`, Recht `datev` / `settings`. Entweder `country`, `taxGroupId` und `rate` (ein mitgelieferter Satz des Landes; für die Regelsatz-Gruppe der Normalsatz) oder `allStandard: true` (Normalsatz für alle Länder). Legt vorbelegte Regeln für Kundengruppen ohne Regel an (aktiv nur, solange OSS angewendet wird) und ändert vorbelegte Regeln mit anderem Satz. Eigene Regeln bleiben immer unverändert. Antwort mit `result` (`created`, `updated`, `own`) und der neuen Übersicht.

### `PUT /v1/datev/oss/rules/applied` – OSS anwenden

Mit `X-CSRF-Token`, Recht `datev` / `settings`. `applied: true` legt fehlende vorbelegte Regeln der Regelsatz-Gruppe an und schaltet alle vorbelegten Regeln ein; `false` schaltet sie aus. Eigene Regeln bleiben unverändert. Ändert die Steuerberechnung des Shops für Bestellungen in andere EU-Länder.

### `GET /v1/datev/exports` – Protokoll der endgültigen Exporte

Angemeldet, Recht `datev` / `read`. Zeitraum, Benutzer, Anzahl Belege und Buchungen, Dateiname, SHA-256, festgeschriebene Belege und gegebenenfalls Aufhebung.

### `POST /v1/datev/exports/{id}/unlock` – Festschreibung aufheben

Mit `X-CSRF-Token`, Recht `datev` / `unlock`. Pflichtfeld `reason`. Die Belege sind danach wieder änderbar und gehen mit dem nächsten Export erneut hinaus; die Steuerberatung muss Bescheid wissen. `409` mit `unlock`, wenn der Export unbekannt oder schon aufgehoben ist.

### `GET /v1/datev/runs` – Läufe

Angemeldet, Recht `datev` / `read`. Die letzten Läufe, neueste zuerst.

### `POST /v1/datev/runs` – Lauf anlegen

Mit `X-CSRF-Token`. `kind` ist `preview` (Recht `preview`), `trial` (Probeexport, Recht `export`) oder `final` (endgültiger Export mit Festschreibung, Recht `finalize`); dazu `from`, `to` und optional `pdfs`, `debtors` und `background`. Der Lauf legt seine Belege fest. Mit `background` (Standard `true`) setzt ihn der gemeinsame Hintergrund-Ausführer fort (Cronjob `Nuevo5BackgroundRuns`, Konsole `nuevo5:runs:work`); `GET …/runs/{id}` zeigt den Fortschritt, `GET /v1/background-runs/status`, ob ein Ausführer arbeitet. Mit `false` ruft das Skript `POST …/step` auf, bis `status` nicht mehr `open` ist. `409` mit `inactive`, `period`, `fiscal_year`, `settings_incomplete`, `period_open` (endgültig nur für abgeschlossene Zeiträume), `final_open`, `busy` oder `no_documents`.

### `GET /v1/datev/runs/{id}` – Lauf

Angemeldet, Recht `datev` / `read`. Fortschritt (`total`, `processed`), Summen je Konto, BU-Schlüssel, Steuerfall und Satz (`summary.accounts`), Zähler je Zustand, Dateien und Meldung.

### `POST /v1/datev/runs/{id}/step` – nächsten Schritt ausführen

Mit `X-CSRF-Token`, Recht der Art des Laufs. `limit` 1–500 (Standard 100). Stattdessen `{"background": true}` übergibt den Lauf (wieder) dem Ausführer, `false` nimmt ihn heraus; dann ohne Schritt. Nach dem letzten Schritt schreibt ein endgültiger Export seine Belege in einer Transaktion fest, aber nur, wenn kein Beleg einen Fehler hat und keiner während des Laufs geändert wurde; sonst `status` `failed` und nichts ist festgeschrieben. `409` mit `closed` oder `busy`.

### `POST /v1/datev/runs/{id}/cancel` – Lauf abbrechen

Mit `X-CSRF-Token`, Recht der Art des Laufs. Dateien werden gelöscht, nichts wird festgeschrieben.

### `GET /v1/datev/runs/{id}/items` – Belege eines Laufs

Angemeldet, Recht `datev` / `read`. `state` (kommagetrennt aus `open`, `ok`, `warning`, `error`, `exported`), `page`, `limit`. Je Beleg Buchungen, Fehler und Warnungen.

### `GET /v1/datev/runs/{id}/download/{file}` – Datei herunterladen

Angemeldet, Recht `datev` / `export`. `extf` (EXTF-Buchungsstapel), `pdfs` (Belegpaket: ZIP mit den Beleg-PDFs und der `document.xml`; weitere Pakete `pdfs_2`, `pdfs_3`, …) oder `debtors` (EXTF „Debitoren/Kreditoren“). `404`, solange der Lauf nicht fertig ist.

### `DELETE /v1/datev/runs/{id}` – Lauf löschen

Mit `X-CSRF-Token`, Recht `datev` / `export`. Protokoll und Festschreibung eines endgültigen Exports bleiben.

## Mitgelieferte Plugins

Endpunkte mitgelieferter Plugins gibt es nur, solange das Plugin installiert und aktiv ist; sonst antwortet jeder Pfad mit 404. Jedes Plugin beschreibt seine Endpunkte in einer eigenen OpenAPI-Datei.

### HQ Enterprise Suche (`HQGmbHEnterpriseSearch`)

Pflege der Elasticsearch-Suche im neuen Backend: Einstellungen je Shop, Synonymgruppen, Relevanz der Felder, Vorschau mit Score und Erklärung, Suchstatistik, Status von Elasticsearch, Neuaufbau des Index und Abgleich des Backlogs in Schritten.

- Pfade: `/v1/plugins/hq-enterprise-search/…`, Routennamen `plugin.hq_enterprise_search.…`
- Rechte: Ressource `hq_enterprise_search` mit `read`, `update`, `create`, `delete` und `index` (Index neu aufbauen, Backlog abgleichen); das Plugin legt sie bei Installation und Update an und entfernt sie bei der Deinstallation.
- Ohne erreichbaren Elasticsearch-Server antworten Vorschau und Index-Aktionen mit 503 und `"code": "es_unavailable"`; `GET …/status` meldet den Grund als Code.
- Zusätzliche Fehlercodes bei 422: `url`, `characters`, `duplicate`.
- Beschreibung aller Endpunkte: [`custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml`](../../custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml)

## Für Plugin-Hersteller

Eigene Endpunkte: [`plugins.md`](./plugins.md).
