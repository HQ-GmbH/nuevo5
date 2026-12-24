# Admin-API: Caches, Performance und Sitemap

Modul `caches` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/caches.yaml`](./openapi/caches.yaml). Entscheidungen, Dienste und Vergleich mit dem Ext-JS-Modul: [`../backend/caches.md`](../backend/caches.md).

Rechte wie im Ext-JS-Backend mit der Ressource `performance`: `read`, `update` und `clear`.

## `GET /v1/caches` – Übersicht der Caches

Angemeldet, Recht `performance` / `read`. Je Speicher `name`, `clearedBy` (Name für das Leeren), `status`, `backend` (Technik, z. B. `File` oder `Redis`), `directory` (Ordner im Shop), `files`, `size` und `freeSpace` (Bytes, gerundet). Status: `ok`, `empty` (noch nichts gespeichert), `off` (in `config.php` ausgeschaltet), `not_writable` (der Shop kann den Ordner nicht leeren), `unavailable` (keine Angaben, z. B. OPcache fehlt). Der Server zählt dafür alle Dateien; bei einem großen HTTP-Cache dauert das einige Sekunden.

## `POST /v1/caches/clear` – Caches leeren

Gemeinsamer Endpunkt für die Schnellaktion der Kopfzeile, die Seite „Caches und Performance“ und jedes Modul, das nach einer Änderung Caches leeren muss, z. B. Plugins, Themes und Textbausteine. Angemeldet; es genügt eines der Rechte `performance` / `clear`, `pluginmanager` / `install` oder `update`, `theme` / `changeTheme`, `configureTheme` oder `configureSystem`, `config` / `update`. Mit Sitzung zusätzlich `X-CSRF-Token`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"caches": ["config", "template", "http"]}
```

| Name | Inhalt | Danach |
|---|---|---|
| `config` | Einstellungen, Textbausteine, Plugin-Konfiguration | wird beim nächsten Aufruf neu gelesen |
| `search` | Suchergebnisse und Stand des Suchindex | der Suchindex wird bei der nächsten Suche oder vom Cronjob neu aufgebaut |
| `router` | Stand der SEO-URLs | die Adressen werden je nach Einstellung neu geschrieben |
| `template` | übersetzte Templates | werden beim nächsten Aufruf neu erzeugt |
| `theme` | CSS und JavaScript der Themes | neue Dateinamen, Erzeugung beim nächsten Seitenaufruf; leert auch `http` |
| `http` | fertige Seiten | jede Seite wird beim ersten Aufruf neu erzeugt |
| `proxy` | erzeugte Klassen und OPcache | wird beim nächsten Aufruf neu erzeugt |

Ohne `caches` gilt die Auswahl der Schnellaktion: `config`, `search`, `template`, `http`, `proxy`. Eine leere Liste ist ein Fehler (`422`, `required`), ein unbekannter Name auch (`option`).

Antwort `200` mit `cleared` und `failed`. Schlägt ein Cache fehl, werden die übrigen trotzdem geleert; Einzelheiten stehen im Log. `409` mit `code: running`, wenn eine andere Anfrage länger als zehn Sekunden Caches leert. Die laufende Anfrage und angemeldete Benutzer und Kunden sind nicht betroffen: Sitzungen und Warenkörbe liegen in der Datenbank.

Hat sich nur ein einzelner Artikel oder eine Kategorie geändert, ist kein Leeren nötig: Die Admin-API erneuert die betroffenen Seiten beim Speichern selbst.

## `GET /v1/performance/mode` – Produktivmodus

Angemeldet, Recht `performance` / `read`. `active` (`true`: Produktivmodus, fertige Seiten kommen aus dem Cache), `available` (`false`: das Plugin `HttpCache` fehlt), `serverEnabled` (`false`: der HTTP-Cache ist in `config.php` ausgeschaltet und kein Cache-Server wie [Varnish](../handbuch/varnish.md) eingetragen, der Produktivmodus wirkt dann nicht).

## `PUT /v1/performance/mode` – Produktivmodus umschalten

Angemeldet, Recht `performance` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"active": true}` oder `{"active": false}`. Aktiviert oder deaktiviert das Plugin `HttpCache` über die Plugin-Verwaltung und leert danach Einstellungen und HTTP-Cache. Antwort wie `GET`; `409` mit `code: plugin_missing`, wenn das Plugin fehlt.

## `GET /v1/performance/checks` – Prüfungen des Servers

Angemeldet, Recht `performance` / `read`. `php` (`ok` ab 8.4, `warning` mit 8.3), `opcache` und `apcu` (`ok` oder `error`), je mit `value` (Version oder `null`).

## `GET /v1/performance/settings` – Performance-Einstellungen

Angemeldet, Recht `performance` / `read`. `shopId` wählt den Shop (Standard: 1). Felder wie bei [`GET /v1/settings/forms/{name}`](./settings.md), aber aus mehreren Formularen zusammengestellt: `groups`, `fields` (mit `value`, `fallback`, `inherited`, `readOnly`) und `changed`. Dazu:

- `httpCache`: Regeln des HTTP-Caches, `null` ohne das Plugin. `cacheTimes` nennt je Seite (`page`, `modul/controller` oder `modul/controller/action`) die Cachezeit in Sekunden; `cacheExceptions` nennt Kennzeichen (`tags`), mit denen ein Besucher die Seite nicht aus dem Cache erhält. `defaults` sind die mitgelieferten Regeln. Eine gespeicherte Zeile, die nicht dem Format entspricht, erscheint mit `seconds: null` und muss vor dem Speichern der Liste berichtigt werden.
- `lastRuns`: letzte Berechnung von SEO-URLs (`seo`), Suchindex (`search`) und Sitemap (`sitemap`).

## `PUT /v1/performance/settings` – Performance-Einstellungen speichern

Angemeldet, Recht `performance` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `shopId` wie oben.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{
  "changed": "h:0123456789abcdef",
  "values": {"routercache": 86400, "topSellerRefreshStrategy": 2, "minifyHtml": null},
  "cacheTimes": [{"page": "frontend/detail", "seconds": 3600}]
}
```

Nur gesendete Felder ändern sich, alles oder nichts. `null` entfernt den eigenen Wert des Shops. Werte anderer Shops bleiben erhalten. `cacheTimes` und `cacheExceptions` ersetzen jeweils die ganze Liste und gelten für alle Shops; sie sind wie andere globale Felder nur mit Shop 1 änderbar (sonst `scope`). Die Ereignisse beim Speichern von Einstellungen werden ausgelöst. Danach leert der Server den Cache der Einstellungen und, außer mit `refreshPages: false`, den HTTP-Cache.

`409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`. `422` mit `errors`, bei Regeln z. B. `cacheTimes.2.page` mit `invalid` oder `duplicate`.

## `GET /v1/sitemap/shops` – Sitemap je Shop

Angemeldet, Recht `performance` / `read`. Je aktivem Shop `url` (Adresse für Suchmaschinen), `files` (Zahl der erzeugten Dateien) und `generatedAt` (`null`: noch nicht erzeugt).

## `GET /v1/sitemap/custom-urls` – eigene Adressen

Angemeldet, Recht `performance` / `read`. `items` mit `url`, `priority` (0,0 bis 1,0), `changeFrequency`, `lastModified`, `shopId` (`null`: alle Shops) und `locked` (Eintrag eines Plugins, nur lesbar), dazu `changed`.

## `PUT /v1/sitemap/custom-urls` – eigene Adressen speichern

Angemeldet, Recht `performance` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body mit `changed` und `items`, der ganzen Liste ohne die gesperrten Einträge (höchstens 1000). `url` ist eine vollständige Adresse bis 512 Zeichen, je Shop nur einmal; `priority` hat eine Nachkommastelle; `changeFrequency` ist `always`, `hourly`, `daily`, `weekly`, `monthly`, `yearly` oder `never`; `lastModified: null` setzt den heutigen Zeitpunkt. Gespeichert wird alles oder nichts. Die Sitemap enthält die Änderung, sobald sie neu erzeugt wurde. `409` mit `code: changed` wie oben.

## `GET /v1/sitemap/exclusions` – Ausschlüsse

Angemeldet, Recht `performance` / `read`. `items` mit `type` (`article`, `category`, `manufacturer`, `blog-article`, `landing-page`, `shop-page` oder `other` bei einer Ressource eines Plugins), `resource` (gespeicherter Name), `all` (alle Seiten dieser Art), `recordIds`, `shopId` und `locked`. Einzeln gespeicherte Datensätze derselben Art und desselben Shops erscheinen als ein Eintrag mit bis zu 500 IDs.

## `PUT /v1/sitemap/exclusions` – Ausschlüsse speichern

Angemeldet, Recht `performance` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body mit `changed` und `items`, der ganzen Liste ohne die gesperrten Einträge, die unverändert bleiben. Entweder `all: true` mit leerer `recordIds` oder bis zu 500 IDs. `409` mit `code: changed` wie oben.
