# Admin-API: Blog

Modul `blog` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/blog.yaml`](./openapi/blog.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/blog.md`](../backend/blog.md).

Rechte der Ressource `blog`: `read`, `create`, `update`, `delete` und `comments`. Kommentare enthalten Namen und E-Mail-Adressen von Besuchern; alle Endpunkte dafür brauchen `comments`, auch zum Lesen. Übersetzungen laufen über [`/v1/translations/blog-article/…`](./shared-records.md) und die Verwendungen vor dem Löschen über `/v1/usages/blog-article`. Kategorien und Autoren liefert `form-options`, dafür braucht niemand das Recht, Kategorien oder Benutzer zu lesen.

## `GET /v1/blog/articles` – Blogartikel

Angemeldet, Recht `blog` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Titel, Kurzbeschreibung und Tags, Standard-Sortierung `-displayDate`. Je Artikel `id`, `title`, `active`, `planned` (aktiv, aber `displayDate` liegt noch in der Zukunft), `displayDate`, `categoryId` mit `category` (Pfad der Kategorie), `authorId` mit `author`, `views`, `pendingComments`, `comments`, `shopIds` mit `shops` (leer: alle Shops). Filter unter anderem: `branchId` (Kategorie mit allen Unterkategorien), `categoryId`, `active`, `planned`, `displayDate`, `authorId`, `pendingComments`, `tag`, `shopId` (auch Artikel ohne Shopauswahl). Exportierbar als CSV und XLSX.

## `GET /v1/blog/articles/schema` – Spalten der Blogartikel

Angemeldet, Recht `blog` / `read`.

## `GET /v1/blog/form-options` – Auswahlwerte

Angemeldet, Recht `blog` / `read`. `categories` (Blogkategorien und die Kategorien darüber mit `id`, `parentId`, `name`, `path`, `active`, `blog`), `authors` (Benutzer des Backends, nur `id` und `name`), `templates` aus der Einstellung `blogdetailtemplates` (leere `id`: Vorlage des Themes) und `metaDescriptionLength` (Einstellung `metaDescriptionLength`, höchstens 150).

## `GET /v1/blog/articles/{id}` – Blogartikel

Angemeldet, Recht `blog` / `read`. Felder wie in der Liste, dazu `categoryActive`, `shortDescription`, `description` (HTML wie gespeichert), `template`, `metaTitle`, `metaKeywords`, `metaDescription`, `tags`, `mediaIds` (Bilder in der Reihenfolge des Shops) mit `media` (Angaben der Medienverwaltung zu vorhandenen Dateien, ohne feste Reihenfolge), `previewMediaId` (das Bild für Listen), `articleIds`, `attributes` (Freitextfelder), `addresses` (Adresse je Shop, der den Artikel zeigt; leer, solange ihn niemand sehen kann) und `changed`. `404` bei unbekannter ID.

## `POST /v1/blog/articles` – Blogartikel anlegen

Angemeldet, Recht `blog` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `title`, `shortDescription` und `categoryId`.

| Feld | Regel |
|---|---|
| `title`, `metaTitle` | bis 255 Zeichen |
| `shortDescription` | bis 20.000 Zeichen |
| `description` | HTML, bis 1.000.000 Zeichen; Zeichen oberhalb von U+FFFF wie Emojis werden zu HTML-Entitäten, weil die Spalte sie nicht speichern kann |
| `active` | Standard `false` |
| `displayDate` | `JJJJ-MM-TT HH:MM`, wahlweise mit Sekunden, Zeit des Servers; Standard jetzt |
| `categoryId` | eine Blogkategorie (`no_blog`, `not_found`) |
| `authorId` | Benutzer des Backends oder `null` |
| `template` | eine Vorlage aus `form-options` |
| `shopIds` | leer: alle Shops |
| `metaDescription` | bis 150 Zeichen |
| `metaKeywords` | bis 5000 Zeichen |
| `tags` | bis 100, je bis 255 Zeichen; Leerzeichen am Rand und Wiederholungen fallen weg, ein Komma trennt |
| `mediaIds` | bis 200 Bilder in der gewünschten Reihenfolge (`not_image`) |
| `previewMediaId` | eines der Bilder; ohne Angabe bleibt das bisherige, sonst das erste |
| `articleIds` | bis 200 Artikel |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_blog_attributes` |

In allen anderen Texten sind Emojis ein Fehler (`characters`). Antwort `201` wie `GET`, `422` mit `errors`. Die SEO-URL entsteht sofort, wenn der Artikel sichtbar ist.

## `PUT /v1/blog/articles/{id}` – Blogartikel ändern

Angemeldet, Recht `blog` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich; ein gespeicherter Wert wird immer wieder angenommen. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn inzwischen jemand anderes gespeichert hat, außer mit `force: true`. Aufrufe der Seite und Kommentare zählen nicht als Änderung. Mit einer anderen `categoryId` werden auch die Seiten der bisherigen Kategorie erneuert, und die alte Adresse leitet auf die neue weiter.

## `POST /v1/blog/articles/{id}/duplicate` – Blogartikel kopieren

Angemeldet, Recht `blog` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"title": "…"}`. Kopiert Bilder, Tags, Artikel, Freitextfelder und Übersetzungen, ohne den übersetzten Titel. Die Kopie ist inaktiv und hat weder Kommentare noch Aufrufe. Antwort `201` wie `GET`.

## `DELETE /v1/blog/articles/{id}` – Blogartikel löschen

Angemeldet, Recht `blog` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Kommentare, Tags, Übersetzungen und Freitextfelder werden mit gelöscht, Bilder und Artikel bleiben. `409` mit `code: in_use` und den Verwendungen (`effect` `breaks`), wenn Texte oder Einstellungen auf den Artikel verlinken; `?force=1` löscht trotzdem. `204`, `404` bei unbekannter ID.

## `POST /v1/blog/articles/delete` – mehrere Blogartikel löschen

Angemeldet, Recht `blog` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `ids` (1 bis 100), wahlweise `force`. Jeder Artikel wird einzeln gelöscht. Antwort: `deleted`, `notFound` und `inUse` (`id`, `name`, `forceable`) für Artikel, auf die etwas verlinkt.

## `GET /v1/articles/{id}/blog-articles` – Blogartikel eines Artikels

Angemeldet, Rechte `blog` / `read` und `article` / `read`. Dieselbe Zuordnung wie `articleIds` am Blogartikel, von der Seite des Artikels. `blogArticles` (neueste zuerst) mit `id`, `title`, `active`, `planned`, `displayDate` und `category`; `shops` mit den Namen der aktiven Shops, die Blogartikel auf der Artikelseite zeigen (leer: nirgends eingeschaltet); `canSave` und `changed`. `404` bei unbekanntem Artikel.

## `PUT /v1/articles/{id}/blog-articles` – Blogartikel eines Artikels zuordnen

Angemeldet, Rechte `blog` / `update` und `article` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Der Artikel selbst ändert sich nicht, deshalb braucht es `article` / `save` nicht.

```json
{ "changed": "h:0123456789abcdef", "blogArticleIds": [12, 15] }
```

`blogArticleIds` ersetzt die Zuordnung (höchstens 200, die Reihenfolge ist ohne Bedeutung). `changed` stammt aus dem letzten Lesen dieses Endpunkts, nicht aus dem Artikel; hat inzwischen jemand die Zuordnung geändert, auch am Blogartikel, kommt `409` mit `code: "changed"`, `force: true` speichert trotzdem. `422` je Feld mit `required`, `type`, `too_many`, `not_found`, `unknown` oder `full` (ein Blogartikel hat schon 200 Artikel). Danach sind die Seiten des Artikels und der geänderten Blogartikel erneuert. Antwort wie beim Lesen.

## `GET /v1/blog/comments` – Kommentare

Angemeldet, Recht `blog` / `comments`. Kommentare aller Blogartikel, neueste zuerst: `id`, `blogId`, `blogTitle`, `name`, `headline`, `comment`, `created`, `active`, `points` (0 bis 10, zwei je Stern), `shopId`, `shop`. Suche (`q`) in Name, Zusammenfassung, Text und E-Mail-Adresse; die Adresse selbst steht nicht in der Liste und nicht im Export. Filter: `blogId`, `active`, `shopId`, `created`, `points`. Der Export gilt als Export mit personenbezogenen Daten.

## `GET /v1/blog/comments/schema` – Spalten der Kommentare

Angemeldet, Recht `blog` / `comments`.

## `GET /v1/blog/comments/{id}` – Kommentar

Angemeldet, Recht `blog` / `comments`. Felder der Liste, dazu `email` und `changed`.

## `PUT /v1/blog/comments/{id}` – Kommentar freigeben oder zuordnen

Angemeldet, Recht `blog` / `comments`; mit Sitzung zusätzlich `X-CSRF-Token`. `active` und `shopId` (`null`: in allen Shops), dazu `changed` und wahlweise `force`. Den Text des Besuchers kann niemand ändern (`unknown`).

## `POST /v1/blog/comments/status` – mehrere Kommentare freigeben oder ausblenden

Angemeldet, Recht `blog` / `comments`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `ids` (1 bis 100) und `active`. Antwort `updated` mit den vorhandenen IDs.

## `POST /v1/blog/comments/delete` – Kommentare löschen

Angemeldet, Recht `blog` / `comments`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `ids` (1 bis 100). Antwort `deleted` mit den gelöschten IDs.
