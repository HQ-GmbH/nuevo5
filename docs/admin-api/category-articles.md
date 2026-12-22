# Admin-API: Artikel, Listing und Duplizieren von Kategorien

Modul `category-articles` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/category-articles.yaml`](./openapi/category-articles.yaml). Stammdaten und Baum: [`categories.md`](./categories.md).

`{id}` ist die ID der Kategorie; die Wurzel des Baums (`1`) ergibt `404`. `articleIds` enthält 1 bis 100 IDs je Anfrage, größere Mengen teilt der Client auf. Ändert gerade jemand anderes den Kategoriebaum, antworten schreibende Routen mit `409`, `code` `busy`.

## `GET /v1/categories/{id}/articles` – zugeordnete Artikel

Angemeldet, Recht `category` / `read`. Liste nach dem Listenschema; Suche in Name, Nummer der Hauptvariante und Hersteller. Nur Artikel, die der Kategorie selbst zugeordnet sind, nicht die ihrer Unterkategorien. Felder: `id`, `name`, `number`, `supplier`, `supplierId`, `active`, `image`.

## `GET /v1/categories/{id}/articles/schema` – Spalten der Liste

Angemeldet, Recht `category` / `read`.

## `GET /v1/categories/{id}/available-articles` – nicht zugeordnete Artikel

Angemeldet, Recht `category` / `read`. Dieselben Felder, zur Auswahl beim Zuordnen.

## `GET /v1/categories/{id}/available-articles/schema` – Spalten der Liste

Angemeldet, Recht `category` / `read`.

## `POST /v1/categories/{id}/articles` – Artikel zuordnen

Angemeldet, Recht `category` / `update`. `articleIds`. Bereits zugeordnete und unbekannte Artikel werden übergangen. Antwort `count`: neu zugeordnete Artikel.

- `409` `has_subcategories`: Artikel gehören in die unterste Ebene des Baums.
- `409` `stream`: Die Kategorie zeigt die Artikel eines Product Streams.
- `409` `blog`: Blog-Kategorien zeigen keine Artikel.

## `POST /v1/categories/{id}/articles/remove` – Artikel aus der Kategorie nehmen

Angemeldet, Recht `category` / `update`. `articleIds`. Geht auch bei Kategorien, denen sich nichts zuordnen lässt. Die Artikel bleiben erhalten. Positionen von Hand entfallen in der Kategorie und in denen darüber, soweit der Artikel dort nicht mehr erscheint. Antwort `count`.

## `GET /v1/categories/{id}/listing` – Sortierungen und Filter der Artikelliste

Angemeldet, Recht `category` / `read`.

| Feld | Inhalt |
|---|---|
| `hideSortings`, `hideFilter` | die Liste zeigt keine Auswahl der Sortierung bzw. keine Filter |
| `sortingIds`, `facetIds` | eigene Auswahl in dieser Reihenfolge; leer gilt die Vorgabe des Shops. Die erste Sortierung ist die voreingestellte. Kann IDs enthalten, die es nicht mehr gibt |
| `sortings`, `facets` | alle Sortierungen und Filter: `id`, `name`, `active`, `inCategories` (Teil der Vorgabe), bei Sortierungen `manual` (richtet sich nach den Positionen von Hand) |
| `defaultSortingIds`, `defaultFacetIds` | Vorgabe des Shops |
| `subcategoryCount` | alle Kategorien darunter |
| `changed` | letzte Änderung der Kategorie |

## `PUT /v1/categories/{id}/listing` – Sortierungen und Filter festlegen

Angemeldet, Recht `category` / `update`. `hideSortings`, `sortingIds`, `hideFilter`, `facetIds`; nur gesendete Felder ändern sich. `changed` ist das der Kategorie, auch aus `GET /v1/categories/{id}`; ist es veraltet, folgt `409` `changed`, außer mit `force`. `422`: `not_found`, `duplicate`, `too_many`, `type`. Antwort wie beim Lesen.

## `POST /v1/categories/{id}/listing/copy` – auf Unterkategorien übertragen

Angemeldet, Recht `category` / `update`. `part`: `sortings` oder `filters`. Alle Kategorien darunter bekommen die gespeicherte Einstellung dieser Kategorie; ihre eigene geht verloren. Antwort `count`: geänderte Kategorien.

## `GET /v1/categories/{id}/manual-sorting` – Reihenfolge von Hand

Angemeldet, Recht `category` / `read`. `page`, `limit` (höchstens 100) und `sortingId` (eine aus `sortings`, sonst die erste). Aktive Artikel, die in der Kategorie erscheinen, auch über Unterkategorien: zuerst die mit fester Position, dahinter die übrigen nach der Sortierung.

- `data`: `id`, `name`, `description` (Nummer und Hersteller), `image`, `price` (brutto, Kundengruppe `EK`), `place` (Platz in der Liste), `position` (von Hand gesetzt, sonst `null`).
- `meta`: `total`, `page`, `limit`, `sortingId`, `fixed` (Anzahl fester Positionen), `usedByDefault` (die voreingestellte Sortierung richtet sich nach den Positionen) und `offered` (mindestens eine Sortierung der Kategorie tut das).
- Hat die Kategorie keine aktive Sortierung, sind `data` und `sortings` leer und `sortingId` ist `null`.

## `PUT /v1/categories/{id}/manual-sorting` – Positionen setzen

Angemeldet, Recht `category` / `update`. `sortingId` und `positions` (1 bis 100 Einträge `{articleId, position}`). Alle Artikel vor der letzten gesetzten Position bekommen ihren Platz ebenfalls fest. Antwort `204`.

- `422` an `positions`: `not_found` (Artikel erscheint nicht in der Kategorie), `max` (Position hinter dem letzten Artikel), `min`, `duplicate`, `type`, `too_many`.
- `409` `no_sorting`: Die Kategorie hat keine aktive Sortierung.

## `POST /v1/categories/{id}/manual-sorting/release` – Positionen einzelner Artikel lösen

Angemeldet, Recht `category` / `update`. `articleIds`. Die Artikel stehen danach hinter denen mit fester Position. Antwort `count`.

## `DELETE /v1/categories/{id}/manual-sorting` – Reihenfolge zurücksetzen

Angemeldet, Recht `category` / `update`. Löst alle Positionen der Kategorie. Antwort `200` mit `count`.

## `POST /v1/categories/{id}/duplicate` – Kategorie duplizieren

Angemeldet, Recht `category` / `create`. Kopiert die Kategorie mit allem darunter.

| Feld | Bedeutung |
|---|---|
| `parentId` | Ziel, `1` für die oberste Ebene; darf auch im kopierten Zweig liegen |
| `name` | Name der Kopie, sonst der bisherige. Gibt es ihn am Ziel schon: `422` `taken` |
| `active` | Kopie im Shop zeigen, sonst wie die Vorlage |
| `copyArticles` | Artikelzuordnungen übernehmen, Standard `true` |
| `copyManualSorting` | Positionen von Hand übernehmen (nur mit `copyArticles`), Standard `false` |

Antwort `id` (die Kopie) und `runId`: `201` ohne `runId`, wenn alles fertig ist, sonst `202`; den Rest erledigt der Lauf `GET /v1/background-runs/category_copy/{runId}`, `result.categoryId` ist die Kopie. Bis zum Ende bleibt die Kopie inaktiv. Weitere Fehler: `422` an `parentId` mit `not_found` oder `too_deep`.
