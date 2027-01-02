# Admin-API

Die Admin-API ist die Schnittstelle des neuen nuevo5-Backends. Alles, was das neue Backend kann, geht auch über die Admin-API. Architektur: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md). Maschinenlesbare Beschreibung: [`openapi.yaml`](./openapi.yaml) (OpenAPI 3.1), erzeugt mit `php tools/admin-api/openapi.php` aus den Teilen je Modul in [`openapi/`](./openapi/).

Stand: 17.12.2026, Schritt C1a. Seither kommen Bereiche mit den Modulwellen hinzu; jeder Endpunkt wird im selben Pull Request auf der Seite seines Moduls (Abschnitt [„Endpunkte“](#endpunkte)) und in `openapi/<modul>.yaml` beschrieben. Aufbau eines Moduls: [`../backend/README.md`](../backend/README.md).

Die bisherige REST-API unter `/api/` bleibt unverändert bestehen.

Im Release-Archiv liegen nur die Seiten dieses Ordners. Links auf die OpenAPI-Dateien, `docs/backend/`, `docs/plugins/`, `docs/handbuch/` und `plugin-sdk/` führen dort ins Leere; Du findest alles im Repository beim Tag des Releases.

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
| 422 | Werte passen nicht zur Feldbeschreibung, oder ein Query-Parameter ist eine Liste statt eines Textes oder kein gültiges UTF-8; `errors` nennt je Feld `field` und `code` |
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

### Liste statt Text, ungültiges UTF-8

Liest ein Endpunkt einen Query-Parameter als Text und die Anfrage enthält eine Liste (`limit[]=5`), antwortet er mit `422`, dem Namen des Parameters und dem Code `type`. Endpunkte, die den Wert selbst prüfen, antworten mit ihrem eigenen Fehler, meist `400`. Beides gilt für alle Endpunkte, auch für die von Plugins, und steht deshalb nicht bei jedem einzeln in `openapi.yaml`.

Ist ein Wert oder ein Name innerhalb eines Array-Parameters kein gültiges UTF-8 (`q=%ff`), antwortet jeder Endpunkt mit `422`, dem Namen des Parameters und dem Code `invalid`. Steuerzeichen sind erlaubt und finden in der Regel nichts. Emojis sind in Suchen und Filtern ebenfalls erlaubt; in Spalten, die keine speichern können, finden sie nichts.

```json
{"type": "about:blank", "title": "Unprocessable Content", "status": 422, "detail": "Some values are not valid.",
 "errors": [{"field": "limit", "code": "type"}]}
```

### Codes je Feld

Bei `422` steht in `errors` je Feld ein Code: `unknown` (Feld gibt es nicht), `unsupported` (nur im Ext-JS-Backend bearbeitbar), `scope` (Feld gilt für alle Shops und ist nur mit Shop 1 schreibbar), `type` (falscher JSON-Typ, oder eine Liste statt eines Textes in der Adresse), `required`, `length`, `min`, `max`, `option` (keine der Auswahlmöglichkeiten), `invalid` (Wert nicht lesbar, z. B. kein gültiges UTF-8 in der Adresse). Gespeichert wird dann nichts.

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

Je Modul eine Seite mit allen Endpunkten:

<!-- Beginn der Liste, erzeugt mit "php tools/admin-api/openapi.php": nicht von Hand ändern -->

| Modul | Seite |
|---|---|
| Anmeldung, Benutzer und Menü | [`core.md`](./core.md) |
| Benutzereinstellungen | [`user-settings.md`](./user-settings.md) |
| Zugangsschlüssel | [`integration-tokens.md`](./integration-tokens.md) |
| Rechtliche Produktinformationen (GPSR) | [`gpsr.md`](./gpsr.md) |
| Plugin-Migration | [`plugin-migration.md`](./plugin-migration.md) |
| Freitextfelder | [`attributes.md`](./attributes.md) |
| Kunden | [`customers.md`](./customers.md) |
| Customer Streams | [`customer-streams.md`](./customer-streams.md) |
| Artikel | [`articles.md`](./articles.md) |
| Varianten und Konfigurator | [`article-variants.md`](./article-variants.md) |
| Import und Export von Artikeln | [`article-import-export.md`](./article-import-export.md) |
| Filterbaukasten, Massenbearbeitung und Zeilenbearbeitung | [`article-mass-edit.md`](./article-mass-edit.md) |
| Hintergrundverarbeitung der Läufe | [`background-runs.md`](./background-runs.md) |
| Listenexport | [`list-exports.md`](./list-exports.md) |
| Bestellungen | [`orders.md`](./orders.md) |
| Plugins und Plugin-Konfiguration | [`plugin-config.md`](./plugin-config.md) |
| DATEV-Export | [`datev.md`](./datev.md) |
| Datensatzsuche, Übersetzungen, Verwendung | [`shared-records.md`](./shared-records.md) |
| Medien | [`media.md`](./media.md) |
| Hersteller und Prämienartikel | [`manufacturers.md`](./manufacturers.md) |
| Kategorien | [`categories.md`](./categories.md) |
| Artikel, Listing und Duplizieren von Kategorien | [`category-articles.md`](./category-articles.md) |
| Eigenschaften | [`properties.md`](./properties.md) |
| Grundeinstellungen | [`settings.md`](./settings.md) |
| Steuern, Kundengruppen, Preisgruppen | [`taxes-customer-groups.md`](./taxes-customer-groups.md) |
| Länder, Zonen, Währungen, Lokalisierungen, Einheiten, Nummernkreise | [`countries-currencies.md`](./countries-currencies.md) |
| Shops | [`shops.md`](./shops.md) |
| Shopseiten und Seitengruppen | [`shop-pages.md`](./shop-pages.md) |
| Zahlungsarten und Risikomanagement | [`payment-methods.md`](./payment-methods.md) |
| Versandarten und Feiertage | [`shipping-methods.md`](./shipping-methods.md) |
| Suche, Filter und Sortierungen | [`search-settings.md`](./search-settings.md) |
| PDF-Belege | [`document-settings.md`](./document-settings.md) |
| Product Streams | [`product-streams.md`](./product-streams.md) |
| Caches, Performance und Sitemap | [`caches.md`](./caches.md) |
| Wartungsläufe | [`maintenance-runs.md`](./maintenance-runs.md) |
| Benutzer, Rollen und Rechte | [`users-roles.md`](./users-roles.md) |
| Textbausteine | [`snippets.md`](./snippets.md) |
| Plugin-Verwaltung | [`plugin-management.md`](./plugin-management.md) |
| Theme-Manager | [`shop-themes.md`](./shop-themes.md) |
| Formulare | [`forms.md`](./forms.md) |
| Systeminfo, Protokolle, Cronjobs | [`system-info.md`](./system-info.md) |
| Systemprüfung | [`system-check.md`](./system-check.md) |
| Fehlende Bilder | [`missing-images.md`](./missing-images.md) |
| Nicht gefundene Seiten | [`not-found-pages.md`](./not-found-pages.md) |
| E-Mail-Vorlagen | [`mail-templates.md`](./mail-templates.md) |
| E-Mail-Protokoll | [`mail-log.md`](./mail-log.md) |
| Bewertungen | [`reviews.md`](./reviews.md) |
| Benachrichtigungen bei Verfügbarkeit | [`stock-notifications.md`](./stock-notifications.md) |
| Blog | [`blog.md`](./blog.md) |
| Inhaltstypen (Verwaltung) | [`content-types.md`](./content-types.md) |
| Inhaltstypen (Einträge) | [`content-entries.md`](./content-entries.md) |
| Banner und Partnerprogramm | [`banners-partners.md`](./banners-partners.md) |
| Rabattaktionen und Gutscheine | [`vouchers.md`](./vouchers.md) |
| Newsletter | [`newsletters.md`](./newsletters.md) |
| Produktexporte | [`product-exports.md`](./product-exports.md) |
| Auswertungen und Übersicht | [`reports.md`](./reports.md) |
| Abgebrochene Bestellungen | [`cancelled-orders.md`](./cancelled-orders.md) |
| Startseite und globale Suche | [`dashboard.md`](./dashboard.md) |
| Einrichtung | [`setup-checklist.md`](./setup-checklist.md) |
| Prüfbericht zum Umstieg | [`migration-report.md`](./migration-report.md) |
| Einkaufswelten und Templates | [`emotions.md`](./emotions.md) |
| Freie Flächen einer Einkaufswelt füllen | [`emotion-autofill.md`](./emotion-autofill.md) |
| Vorschau einer Einkaufswelt | [`emotion-preview.md`](./emotion-preview.md) |
| Vorlagen, Export und Import von Einkaufswelten | [`emotion-transfer.md`](./emotion-transfer.md) |
| Erweiterungen des Backends | [`plugin-sdk-server.md`](./plugin-sdk-server.md) |
| Webhooks | [`webhooks.md`](./webhooks.md) |
| Updates | [`software-updates.md`](./software-updates.md) |

<!-- Ende der Liste -->

Alle Endpunkte einer Installation zeigt `bin/console nuevo5:admin-api:routes`.

## Mitgelieferte Plugins

Endpunkte mitgelieferter Plugins gibt es nur, solange das Plugin installiert und aktiv ist; sonst antwortet jeder Pfad mit 404. Jedes Plugin beschreibt seine Endpunkte in einer eigenen OpenAPI-Datei.

### HQ Enterprise Suche (`HQGmbHEnterpriseSearch`)

Pflege der Elasticsearch-Suche im neuen Backend: Einstellungen je Shop, Synonymgruppen, Relevanz der Felder, Vorschau mit Score und Erklärung, Suchstatistik, Status von Elasticsearch, Neuaufbau des Index und Abgleich des Backlogs in Schritten.

- Pfade: `/v1/plugins/hq-enterprise-search/…`, Routennamen `plugin.hq_enterprise_search.…`
- Rechte: Ressource `hq_enterprise_search` mit `read`, `update`, `create`, `delete` und `index` (Index neu aufbauen, Backlog abgleichen); das Plugin legt sie bei Installation und Update an und entfernt sie bei der Deinstallation.
- Ohne erreichbaren Elasticsearch-Server antworten Vorschau und Index-Aktionen mit 503 und `"code": "es_unavailable"`; `GET …/status` meldet den Grund als Code.
- Zusätzliche Fehlercodes bei 422: `url`, `characters`, `duplicate`.
- Suchstatistik: eine Zeile je Shop und Suchbegriff, Filter `shopId`, `noResults` und `lastSearchDate`, Export über [`list-exports.md`](./list-exports.md).
- Beschreibung aller Endpunkte: [`custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml`](../../custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml)

## Für Plugin-Hersteller

Eigene Endpunkte: [`plugins.md`](./plugins.md).
