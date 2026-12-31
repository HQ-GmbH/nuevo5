# Admin-API: Wartungsläufe

Modul `maintenance-runs` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/maintenance-runs.yaml`](./openapi/maintenance-runs.yaml). Entscheidungen, Dienste und Vergleich mit dem Ext-JS-Modul: [`../backend/maintenance-runs.md`](../backend/maintenance-runs.md).

Ein Lauf berechnet Daten des Shops neu oder füllt Caches. Er arbeitet im Hintergrund weiter, auch wenn niemand zusieht.

| Art (`kind`) | Wirkung | Angaben |
|---|---|---|
| `seo` | SEO-URLs aller Seiten neu schreiben | `shopId` |
| `sitemap` | Sitemap erzeugen | `shopId` |
| `topseller` | Verkäufe je Artikel neu zählen | – |
| `similar-shown` | „Kunden haben sich ebenfalls angesehen“ | – |
| `also-bought` | „Kunden kauften auch“ | – |
| `http-warmup` | Seiten aufrufen, damit sie im HTTP-Cache liegen | `shopId`, `kinds`, `clearFirst`, `concurrency` |
| `theme-warmup` | CSS und JavaScript der Themes erzeugen | `shopId` (Hauptshop) |
| `categories` | Kategorien reparieren | `orphans` |
| `image-files` | Dateien von Artikelbildern suchen, siehe [`missing-images.md`](./missing-images.md) | – |

Lesen: Recht `performance` / `read`. Starten, anhalten, fortsetzen, abbrechen: `performance` / `update`; für `http-warmup` genügt auch `performance` / `clear`, für `theme-warmup` auch eines der Rechte von [`POST /v1/caches/clear`](./caches.md). Den Suchindex baut [`POST /v1/search-index/rebuild`](./search-settings.md) neu auf.

## `GET /v1/maintenance-runs` – Übersicht

Angemeldet, Recht `performance` / `read`. `data` nennt je Art `lastUpdate` (letzte Berechnung, auch durch den Cronjob; bei `seo`, `topseller` und `similar-shown` die Zeit des ältesten Werts; `null`: nie oder nicht bekannt) und `run`, den neuesten Lauf. `search` nennt den Stand des Suchindex und die Nummer eines offenen Laufs (`runId`).

## `POST /v1/maintenance-runs` – Lauf starten

Angemeldet, Recht der Art; mit Sitzung zusätzlich `X-CSRF-Token`. Antwort `202` mit dem Lauf. Fortschritt: [`GET /v1/background-runs/maintenance/{id}`](./background-runs.md).

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"kind": "http-warmup", "shopId": 1, "kinds": ["category", "product"], "clearFirst": false, "concurrency": 2}
```

- `shopId`: ohne Angabe oder `null` alle aktiven Shops.
- `kinds`: Pflicht bei `http-warmup`, Arten aus `GET /v1/maintenance-runs/page-kinds`. `concurrency`: Seiten gleichzeitig, 1 bis 10, Standard 2.
- `orphans`: Pflicht bei `categories`, die Zahl der Zuordnungen, die die Prüfung gezeigt hat. Stimmt sie nicht mehr, löscht der Server nichts und antwortet `409` mit `code: changed` und der neuen Zahl in `orphans`.
- Je Art gibt es höchstens einen offenen Lauf. Derselbe Auftrag setzt ihn fort, ein anderer erhält `409` mit `code: running` und `runId`. `409` mit `code: busy`: Gerade legt eine andere Anfrage einen Lauf an.

## `GET /v1/maintenance-runs/{id}` – Lauf

Angemeldet, Recht `performance` / `read`. `status`: `open`, `done` oder `cancelled`. `background`: Der Hintergrund arbeitet daran. `total` ist `null`, bis der erste Schritt gezählt hat. `stage` nennt den Abschnitt (`name`, `shopId`, `number` von `count`). `failed` zählt Seiten oder Themes mit Fehler, `removed` gelöschte Zuordnungen, `failedShopIds` Shops, deren Theme einen Fehler hat.

`backgroundError` erklärt, warum ein Lauf stehen blieb. Er lässt sich danach fortsetzen.

| Wert | Bedeutung |
|---|---|
| `shop_address` | für den Shop ist keine gültige Adresse hinterlegt |
| `shop_unreachable` | der Server erreicht den Shop nicht über dessen Adresse (Firewall, DNS) |
| `shop_certificate` | das HTTPS-Zertifikat ist für den Server ungültig |
| `shop_password` | Passwortschutz oder verweigerter Zugriff (`401`, `403`) |
| `shop_maintenance` | Wartungsmodus oder überlastet (`503`) |
| `shop_redirect` | die Startseite leitet zu einer fremden Adresse weiter |
| `shop_error` | die Startseite antwortet mit einem Fehler |
| `sitemap_locked` | die Sitemap wird an anderer Stelle erzeugt |
| `error`, `stalled` | allgemeiner Fehler, Einzelheiten im Log; Hintergrund steht |
| `aborted` | PHP endete mehrmals hintereinander in der Arbeit, meist fehlt Speicher oder Laufzeit |

## `POST /v1/maintenance-runs/{id}/pause` – Lauf anhalten

Angemeldet, Recht der Art; mit Sitzung zusätzlich `X-CSRF-Token`. Der laufende Schritt endet noch. `409` mit `code: closed`, wenn der Lauf schon beendet ist.

## `POST /v1/maintenance-runs/{id}/resume` – Lauf fortsetzen

Wie Anhalten. Setzt auch einen Lauf fort, der mit einem Fehler stehen blieb, und zwar an derselben Stelle.

## `POST /v1/maintenance-runs/{id}/cancel` – Lauf abbrechen

Wie Anhalten. Erledigtes bleibt, der Lauf lässt sich nicht mehr fortsetzen.

## `GET /v1/maintenance-runs/category-check` – Kategorien prüfen

Angemeldet, Recht `performance` / `read`. Ändert nichts; bei vielen Artikeln dauert die Prüfung einige Sekunden. `orphans`: Zuordnungen ohne Artikel oder Kategorie, die die Reparatur löscht, mit den ersten 20 als Beispiel. `index`: fehlende (`missing`) und überzählige (`superfluous`) Einträge, auch in den Kategorien darüber, und Kategorien mit falschem Pfad (`paths`); beides baut sie neu auf. `withoutParent`: Kategorien, deren Oberkategorie es nicht mehr gibt; die Reparatur kann sie nicht einordnen.

## `GET /v1/maintenance-runs/page-kinds` – Arten von Seiten

Angemeldet, Recht `performance` / `read`. Optional `shopId`. Je Art `kind`, `count` (Zahl der Seiten) und `selected` (Auswahl des angemeldeten Benutzers). `cacheActive: false`: Der Shop arbeitet ohne HTTP-Cache, Aufwärmen bewirkt nichts.

## `PUT /v1/maintenance-runs/page-kinds` – Auswahl merken

Angemeldet, Recht `performance` / `update` oder `clear`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"kinds": ["category", "product"]}`. Gilt für den angemeldeten Benutzer, auch im klassischen Modul. Mit Zugangsschlüssel `403`. Arten aus Plugins werden nicht gespeichert.
