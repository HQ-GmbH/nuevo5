# Admin-API: Kategorien

Modul `categories` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/categories.yaml`](./openapi/categories.yaml).

Baum und Suche zur Auswahl von Kategorien, mit denselben Antworten wie `GET /v1/articles/category-tree` und `GET /v1/articles/category-search`, aber mit dem Recht der Kategorien. Wer nur Artikel bearbeiten darf, nutzt weiter die Artikelrouten.

## `GET /v1/categories/tree` – eine Ebene des Kategoriebaums

Angemeldet, Recht `category` / `read`. `parent` (Standard 1, die Wurzel), `offset` (je Antwort höchstens 200 Kategorien) und `blog`: `1` nur Blog-Kategorien und die Kategorien darüber, `0` ohne Blog-Kategorien, ohne Angabe alle. Antwort: `parent`, `items` (`id`, `name`, `active`, `blog`, `childCount`), `total`, `offset`, `limit`. `404`, wenn es `parent` nicht gibt.

## `GET /v1/categories/search` – Kategorien suchen oder auflösen

Angemeldet, Recht `category` / `read`. Genau eines von beiden: `q` (1 bis 100 Zeichen, höchstens 50 Treffer) oder `ids[]` (1 bis 100 IDs, z. B. gespeicherte Werte), dazu `blog` wie beim Baum. Antwort `items` mit den Feldern des Baums sowie `path` (Namen der Kategorien darüber) und `pathIds` (deren IDs, um den Baum an der Stelle zu öffnen). IDs ohne Kategorie fehlen in der Antwort.
