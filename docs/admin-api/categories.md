# Admin-API: Kategorien

Modul `categories` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/categories.yaml`](./openapi/categories.yaml).

Baum und Suche zur Auswahl von Kategorien, mit denselben Antworten wie `GET /v1/articles/category-tree` und `GET /v1/articles/category-search`, aber mit dem Recht der Kategorien. Wer nur Artikel bearbeiten darf, nutzt weiter die Artikelrouten.

## `GET /v1/categories/tree` – eine Ebene des Kategoriebaums

Angemeldet, Recht `category` / `read`. `parent` (Standard 1, die Wurzel), `offset` (je Antwort höchstens 200 Kategorien) und `blog`: `1` nur Blog-Kategorien und die Kategorien darüber, `0` ohne Blog-Kategorien, ohne Angabe alle. Antwort: `parent`, `items` (`id`, `name`, `active`, `blog`, `childCount`), `total`, `offset`, `limit`. `404`, wenn es `parent` nicht gibt.

## `GET /v1/categories/search` – Kategorien suchen oder auflösen

Angemeldet, Recht `category` / `read`. Genau eines von beiden: `q` (1 bis 100 Zeichen, höchstens 50 Treffer) oder `ids[]` (1 bis 100 IDs, z. B. gespeicherte Werte), dazu `blog` wie beim Baum. Antwort `items` mit den Feldern des Baums sowie `path` (Namen der Kategorien darüber) und `pathIds` (deren IDs, um den Baum an der Stelle zu öffnen). IDs ohne Kategorie fehlen in der Antwort.

## `GET /v1/categories/form-options` – Auswahlwerte des Formulars

Angemeldet, Recht `category` / `read`. Antwort: `templates` (Grundeinstellung `categoryTemplates`: `file`, `name`), `boxLayouts` (`extend` übernimmt die Einstellung der Kategorie darüber) und `customerGroups` (`id`, `key`, `name`). Die Freitextfelder beschreibt `GET /v1/attributes/s_categories_attributes`, Product Streams und Bilder liefern die gemeinsamen Endpunkte.

## `GET /v1/categories/{id}` – eine Kategorie

Angemeldet, Recht `category` / `read`. Neben den Feldern aus „Ändern“:

| Feld | Inhalt |
|---|---|
| `parentId`, `path` | Kategorie darüber (`1`: es ist eine Hauptkategorie) und alle Kategorien darüber mit `id` und `name`, die oberste zuerst |
| `changed`, `added` | letzte Änderung (zum Speichern nötig) und Anlage |
| `childCount`, `descendantCount`, `articleCount` | direkte Unterkategorien, alle Kategorien darunter, direkt zugeordnete Artikel |
| `mainCategoryOf` | Shops, deren Navigation mit dieser Kategorie beginnt |
| `emotions` | Einkaufswelten der Kategorie (höchstens 50); `limited`: auf Customer Streams beschränkt |
| `links` | Adresse in jedem aktiven Shop; leer, solange die Kategorie inaktiv ist |
| `runId` | noch laufende Anpassung, siehe „Läufe“ |
| `copyRunId` | Die Kategorie entsteht gerade als Kopie: Lauf der Art `category_copy`, siehe [`category-articles.md`](./category-articles.md) |

Die Wurzel des Baums (`id` 1) ist keine Kategorie: `404`.

## `POST /v1/categories` – anlegen

Angemeldet, Recht `category` / `create`. Pflicht sind `name` und `parentId` (`1`: neue Hauptkategorie), dazu alle Felder aus „Ändern“. Die Kategorie kommt ans Ende. Antwort `201` wie beim Lesen.

Die **erste** Unterkategorie übernimmt die Artikel der Kategorie darüber, weil Artikel zur untersten Ebene gehören. Hat diese Artikel, antwortet der Server zuerst mit `409`, `code` `takes_articles` und `articleCount`; mit `takeOverArticles: true` wird angelegt und übernommen, bei mehr als 100 Artikeln im Hintergrund (`runId`).

## `PUT /v1/categories/{id}` – ändern

Angemeldet, Recht `category` / `update`. Nur gesendete Felder ändern sich. `changed` ist Pflicht (Wert des letzten Lesens); nach einer Änderung durch andere `409` mit `code` `changed`, mit `force: true` wird trotzdem gespeichert.

| Feld | Wert |
|---|---|
| `name` | 1 bis 255 Zeichen |
| `active`, `hideTop`, `blog` | Ja/Nein; `hideTop`: nicht im Hauptmenü |
| `shopIds` | nur in diesen Shops, leer: in allen |
| `mediaId`, `cmsHeadline`, `cmsText` | Bild, Überschrift und Text (HTML) der Kategorieseite |
| `metaTitle`, `metaDescription`, `metaKeywords` | Angaben für Suchmaschinen |
| `streamId` | Product Stream statt der zugeordneten Artikel |
| `productBoxLayout` | `extend`, `basic`, `minimal`, `image`, `list` oder `null` |
| `template` | Datei unter `frontend/listing/`, Endung `.tpl` |
| `external`, `externalTarget` | Link mit `http://` oder `https://` und Ziel, z. B. `_blank` |
| `blockedCustomerGroupIds` | Kundengruppen, die die Kategorie nicht sehen |
| `attributes` | Freitextfelder |

Unbekannte Felder und ungültige Werte: `422` je Feld. Ein Wert, den die Kategorie schon hat, bleibt immer gültig, etwa ein gelöschtes Bild. Einstellungen der Artikelliste (Sortierungen, Filter) ändert dieser Endpunkt nicht. Nach einem neuen Namen werden auch die SEO-Adressen der Unterkategorien neu geschrieben, bei großen Zweigen im Hintergrund (`runId`). Übersetzungen: `/v1/translations/category/{id}`.

## `PUT /v1/categories/{id}/position` – verschieben und sortieren

Angemeldet, Recht `category` / `update`. `parentId` (`1`: oberste Ebene) und `previousId` (Kategorie davor, `null`: ganz vorn). Alles darunter wandert mit. Antwort: `id`, `parentId`, `runId`.

- `422`: `own_branch` (Ziel ist die Kategorie selbst oder liegt darunter), `too_deep` (Pfad über 255 Zeichen), `not_found`.
- `409` `main_category`: Hauptkategorien von Shops (`shops`) bekommen keine andere Kategorie darüber; sortieren geht. `409` `busy`: Gerade ändert jemand anderes den Baum.

## `POST /v1/categories/{id}/rebuild` – Zuordnungen reparieren

Angemeldet, Recht `category` / `update`. Berechnet für die Kategorie und alles darunter die Pfade, die angezeigten Artikel und die SEO-Adressen neu, z. B. nach einem Import direkt in die Datenbank; `id` 1 steht für den ganzen Baum. Läufe des Zweigs, die nach einem Fehler angehalten wurden, gehen damit weiter. Antwort `202` mit `runId`.

## `DELETE /v1/categories/{id}` – löschen

Angemeldet, Recht `category` / `delete`. Löscht die Kategorie mit allen Unterkategorien, ihren Übersetzungen und Zuordnungen; Artikel bleiben. Ohne `?force=1` antwortet der Server mit `409`, `code` `in_use` und den Folgen (wie `GET /v1/usages/category`). Hauptkategorien von Shops und Kategorien mit Blogartikeln oder Produktexporten lassen sich nicht löschen (`forceable` `false`). Antwort `204`.

## Läufe

`runId` gehört zu `GET /v1/background-runs/category_tree/{id}` (Recht `category` / `read`). Baum, Name und Pfade stimmen sofort; der Lauf ergänzt die in den Kategorien angezeigten Artikel und die SEO-Adressen.
