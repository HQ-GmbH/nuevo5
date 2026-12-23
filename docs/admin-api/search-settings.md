# Admin-API: Suche, Filter und Sortierungen

Modul `search-settings` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/search-settings.yaml`](./openapi/search-settings.yaml).

Suchfelder legen fest, wo die Suche nachsieht und wie viel ein Treffer dort zählt. Filter und Sortierungen gelten für Kategorien und Suche gemeinsam. Rechte der Ressource `config`: `read`, `create`, `update`, `delete`; der Neuaufbau des Suchindex braucht `performance` / `update`. Die übrigen Einstellungen der Suche stehen im Formular `Search` der [Grundeinstellungen](./settings.md).

Schreibende Aufrufe brauchen mit Sitzung zusätzlich `X-CSRF-Token`. Nach jeder Änderung an Suchfeldern, Filtern und Sortierungen wird der HTTP-Cache erneuert. `PUT` braucht `changed` aus `GET`; hat inzwischen jemand anderes gespeichert, kommt `409` mit `code: changed`, außer mit `"force": true`. Fehlende Felder behalten ihren Wert.

**Namen in SQL:** Die Suche setzt Tabellen- und Spaltennamen in SQL ein. Die API nimmt deshalb nur Tabellen aus `s_search_tables` und Spalten an, die es in der Datenbank gibt, und bei Freitextfeldern nur Spalten von `s_articles_attributes`.

**Filter aus Plugins:** Kennt die API die Klasse eines Filters oder eines Kriteriums nicht, ist der Typ `unknown`; Definition und Parameter bleiben beim Speichern unverändert. Klassennamen nimmt die API nicht an.

## `GET /v1/search-fields` – Suchfelder

Angemeldet, Recht `config` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name, Tabelle und Spalte. Je Feld `id`, `name`, `relevance` (0: die Suche sieht hier nicht nach), `tableId`, `table`, `field` und `doNotSplit` (Text als Ganzes statt Wort für Wort aufnehmen).

## `GET /v1/search-fields/schema` – Spalten der Liste

Angemeldet, Recht `config` / `read`. Spalten, Sortierung, Filter und Suche.

## `GET /v1/search-fields/form-options` – Tabellen und Spalten

Angemeldet, Recht `config` / `read`. `tables` mit `id`, `table` und `columns` (`name`, `text`: die Spalte enthält Text, `label`: Bezeichnung eines Freitextfelds). IDs und technische Spalten fehlen.

## `GET /v1/search-fields/{id}` – Suchfeld

Angemeldet, Recht `config` / `read`. Wie in der Liste, dazu `changed`. `404` bei unbekannter ID.

## `POST /v1/search-fields` – Suchfeld anlegen

Angemeldet, Recht `config` / `create`. Pflicht: `name` (ohne HTML), `relevance` (0 bis 100000), `tableId`, `field`; dazu `doNotSplit`. `field` mit `option`: Spalte gibt es nicht oder die Suche kann sie nicht verwenden; `taken`: für diese Spalte gibt es schon ein Suchfeld. `201` wie `GET`, dazu `rebuildNeeded`: Die Änderung wirkt erst nach einem Neuaufbau des Suchindex vollständig.

## `PUT /v1/search-fields/{id}` – Suchfeld ändern

Angemeldet, Recht `config` / `update`. Felder und Fehler wie beim Anlegen, Antwort mit `rebuildNeeded`. Eine andere Relevanz wirkt sofort, außer das Feld stand bisher auf 0.

## `DELETE /v1/search-fields/{id}` – Suchfeld löschen

Angemeldet, Recht `config` / `delete`. `204`, `404` bei unbekannter ID.

## `GET /v1/search-index` – Stand des Suchindex

Angemeldet, Recht `config` / `read`. `lastUpdate` (letzter Aufbau oder `null`), `runId` (laufender Neuaufbau oder `null`), `elasticsearch` (der Shop sucht mit Elasticsearch oder OpenSearch, dieser Index wird dann nicht benutzt) und `enterpriseSearch` (das Plugin HQ Enterprise Suche ist aktiv).

## `POST /v1/search-index/rebuild` – Suchindex neu aufbauen

Angemeldet, Recht `performance` / `update`. Läuft im Hintergrund. `202` mit `runId`; ein noch wartender Lauf wird weitergeführt statt doppelt angelegt. Arbeitet gerade einer, folgt ein neuer, weil der laufende geänderte Suchfelder nicht mehr sicher erfasst. Fortschritt: `GET /v1/background-runs/search_index/{runId}`. Während des Aufbaus findet die Suche weniger.

## `GET /v1/search-facets` – Filter

Angemeldet, Recht `config` / `read`. Alle Filter in ihrer Reihenfolge, ohne Seiten. Je Filter `id`, `name` (nur im Backend), `active`, `displayInCategories` (in jeder Kategorie ohne eigene Auswahl; beim Typ `category` ohne Wirkung, der Shop zeigt ihn nie auf Kategorieseiten), `deletable`, `type`, `className` (nur bei `unknown`), `label`, `field`, `mode`, `categoryCount` (Kategorien mit eigener Auswahl, die ihn nennt) und `inSearch` (die Suche mindestens eines Shops zeigt ihn).

## `GET /v1/search-facets/form-options` – Auswahl für die Formulare

Angemeldet, Recht `config` / `read`. `attributeFields` (Freitextfelder mit `modes`, den möglichen Darstellungen), `conditions` (wie bei [Product Streams](./product-streams.md)), `variantGroups`, `streams`, `currencies` und `customerGroups`.

## `GET /v1/search-facets/{id}` – Filter mit Einstellungen

Angemeldet, Recht `config` / `read`. Dazu `changed`, `defaultLabel` (mitgelieferte Beschriftung; bleibt sie unverändert, zeigt sie der Shop in der Sprache des jeweiligen Shops) und `settings` je nach Typ:

| Typ | Einstellungen |
|---|---|
| `manufacturer`, `price`, `shippingFree`, `immediateDelivery`, `voteAverage` | `label` |
| `category` | `label`, `depth` (1 bis 20 Ebenen) |
| `weight`, `length`, `height`, `width` | `label`, `suffix`, `digits` (0 bis 3) |
| `variant` | `groupIds`, `expandGroupIds` (Teil von `groupIds`) |
| `attribute` | `label`, `field`, `mode` (`value_list`, `radio`, `boolean`, `range`), `parameter`, `suffix`, `digits`, `template` |
| `combined` | `label`, `parameter`, `streamId` oder `conditions`, dazu `unsupportedConditions` |
| `property`, `unknown` | keine |

## `POST /v1/search-facets` – Filter anlegen

Angemeldet, Recht `config` / `create`. `type` ist `attribute` oder `combined`; die übrigen Typen gibt es je einmal. Pflicht: `name` und die Einstellungen des Typs. `active` und `displayInCategories` sind sonst `true`. Der Filter kommt ans Ende der Liste. `201` wie `GET`.

Fehler nennen das Feld als `settings.<name>`, Bedingungen als `settings.conditions.<n>.<parameter>`. Besondere Codes: `parameter` (nur Kleinbuchstaben, Ziffern und Unterstrich, mindestens zwei Zeichen, vorn ein Buchstabe), `reserved` (den Namen nutzt der Shop schon in Adressen), `taken` (anderer Filter), `template` (nur `frontend/….tpl`), `html`. Mit `streamId` entfallen eigene Bedingungen.

## `PUT /v1/search-facets/{id}` – Filter ändern

Angemeldet, Recht `config` / `update`. `name`, `active`, `displayInCategories` und einzelne `settings`; der Typ steht fest. Bei `unknown` sind nur die ersten drei möglich. Ein gespeicherter Wert bleibt gültig, auch wenn es z. B. die Variantengruppe nicht mehr gibt.

## `PUT /v1/search-facets/order` – Reihenfolge der Filter

Angemeldet, Recht `config` / `update`. `ids` nennt jeden Filter genau einmal. `204`; `409` mit `code: changed`, wenn inzwischen einer dazukam oder gelöscht wurde.

## `POST /v1/search-facets/preview` – Vorschau eines Filters

Angemeldet, Recht `config` / `read`. Speichert nichts. `shopId` ist Pflicht, `currencyId` und `customerGroupKey` sind möglich. Mit `id` der gespeicherte Filter mit den genannten `settings`, sonst ein neuer vom `type`. Antwort: `facets` mit dem, was Besucher für alle Artikel des Shops sehen (`kind`, `label`, höchstens 20 `values`, `valueCount`, `min`, `max`, `suffix`, `digits`), leer, wenn kein Artikel passt; bei `combined` dazu die ersten Artikel. `available: false`: Der Shop kann den Filter nicht erzeugen, z. B. weil das Plugin fehlt.

## `DELETE /v1/search-facets/{id}` – Filter löschen

Angemeldet, Recht `config` / `delete`. Mitgelieferte Filter lassen sich nur deaktivieren (`409`, `code: not_deletable`). Wird der Filter verwendet, kommt `409` mit `code: in_use`; `?force=1` löscht ihn und nimmt ihn aus Kategorien und Sucheinstellungen heraus. Seine Übersetzungen werden mit gelöscht. `204`.

## `GET /v1/search-sortings` – Sortierungen

Angemeldet, Recht `config` / `read`. Alle Sortierungen in ihrer Reihenfolge, ohne Seiten. Je Sortierung `id`, `label` (Text im Shop), `defaultLabel` (mitgelieferter Text, den der Shop übersetzt), `active`, `displayInCategories`, `criteria`, `categoryCount` und `inSearch`.

Ein Kriterium ist `{"type": "price", "direction": "ASC"}`, bei `attribute` mit `field`. Typen: `price`, `name`, `number`, `popularity`, `releaseDate`, `stock`, `manufacturer`, `deliveryTime`, `searchRanking` (nur `DESC`), `manual`, `attribute`. `unknown` hat nur `key`. Bei `manufacturer` und `deliveryTime` stehen Artikel ohne Angabe in beiden Richtungen am Ende; wie die Lieferzeit gelesen wird: [`../backend/search-settings.md`](../backend/search-settings.md#sortierung-nach-lieferzeit).

## `GET /v1/search-sortings/form-options` – Auswahl für die Formulare

Angemeldet, Recht `config` / `read`. `criteria` (Typen mit Richtungen), `attributeFields`, `currencies` und `customerGroups`.

## `GET /v1/search-sortings/{id}` – Sortierung

Angemeldet, Recht `config` / `read`. Dazu `changed` und `streamCount` (Product Streams mit dieser Sortierung). `404` bei unbekannter ID.

## `POST /v1/search-sortings` – Sortierung anlegen

Angemeldet, Recht `config` / `create`. Pflicht: `label` (ohne HTML und ohne `<`, `>`, `"`, weil der Shop den Text direkt ausgibt) und `criteria` mit 1 bis 20 Einträgen; jeder Typ einmal, `attribute` einmal je Feld. Fehler nennen `criteria.<n>.<feld>`. `201` wie `GET`.

## `PUT /v1/search-sortings/{id}` – Sortierung ändern

Angemeldet, Recht `config` / `update`. `criteria` ersetzt alle Kriterien. Fehlt darin ein gespeichertes vom Typ `unknown`, bleibt es am Ende erhalten; entfernen lässt es sich nur mit seinem `key` in `removeUnsupported`. Product Streams mit dieser Sortierung folgen der Änderung.

## `PUT /v1/search-sortings/order` – Reihenfolge der Sortierungen

Angemeldet, Recht `config` / `update`. Wie bei den Filtern.

## `POST /v1/search-sortings/preview` – Vorschau einer Sortierung

Angemeldet, Recht `config` / `read`. Speichert nichts. `shopId` und `criteria` sind Pflicht, `id`, `removeUnsupported`, `currencyId` und `customerGroupKey` möglich. Mit `term` wie in der Suche nach diesem Text; nur dort zählt `searchRanking`. Antwort: die ersten zehn Artikel in `items`, `total` und `currency`.

## `DELETE /v1/search-sortings/{id}` – Sortierung löschen

Angemeldet, Recht `config` / `delete`. Wird sie verwendet, kommt `409` mit `code: in_use`. Die Standardsortierung der Kategorien (Grundeinstellung) und die Sortierung automatisch gefüllter Einkaufswelten müssen vorher gewechselt werden. Sonst löscht `?force=1` sie und nimmt sie aus Kategorien und Sucheinstellungen heraus; Product Streams behalten die Reihenfolge als eigene. Übersetzungen werden mit gelöscht. `204`.
