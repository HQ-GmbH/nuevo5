# Admin-API: Textbausteine

Modul `snippets` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/snippets.yaml`](./openapi/snippets.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/snippets.md`](../backend/snippets.md).

Rechte wie im Ext-JS-Backend mit der Ressource `snippet`: `read`, `create`, `update` und `delete`. Der Import braucht `create` und `update`.

Ein Textbaustein hat `namespace` (meist der Pfad der Vorlage) und `name` und je Shop und Sprache (`shopId`, `localeId`) höchstens einen Text. Fehlt er, zeigt der Shop den Text aus der Rückfallkette (`inherited`), zuletzt den Haupttext (Shop 1, Sprache 1). Beim Ändern gehört zu jedem Text `changed` aus dem letzten Lesen: `409` mit `code: changed`, wenn jemand anderes ihn inzwischen geändert hat, außer mit `force: true`. Gespeicherte Texte gelten als eigene Texte (`customized`), Updates überschreiben sie nicht.

Schreibende Endpunkte leeren den Template-Cache und bei Texten für den Shop auch den HTTP-Cache. `cachesCleared: false` heißt: gespeichert, aber der Shop zeigt den Text erst nach dem Leeren.

Codes bei `422`: `template` (Smarty kann den Text nicht übersetzen; `templateErrors` nennt `field`, `line` und `message`, das Problem hat dann `code: template_error`), `blocked` (der Text enthält einen Befehl, der auf Shopseiten nicht erlaubt ist, siehe [`mail-templates.md`](../backend/mail-templates.md#weitere-texte); Angaben wie bei `template`), `characters` (Zeichen, die die Tabelle nicht speichert, z. B. Emojis), `length` (über 100.000 Zeichen), `nested` (ein Textbaustein im Text hat keinen Namen oder führt wieder zu diesem Text), `required`, `format`, `taken`, `duplicate`, `not_found`.

## `GET /v1/snippets` – Texte eines Shops und einer Sprache

Angemeldet, Recht `snippet` / `read`. Liste nach den Regeln unter „Listen“. `shop` und `locale` wählen Shop und Sprache (Standard: Haupttext), `namespace` begrenzt auf einen Bereich mit allem darunter. Die Suche (`q`) findet den sichtbaren Text, Namespace und Name. Filter `empty` (Shop zeigt nichts), `translated` (eigener Text dieser Auswahl vorhanden) und `customized` (vom Shop geändert). Je Zeile `text` (was der Shop zeigt), `own`, `inherited`, `source` (woher der Text kommt) und `changed`. Exportierbar als CSV und XLSX.

## `GET /v1/snippets/schema` – Spalten der Liste

Angemeldet, Recht `snippet` / `read`.

## `GET /v1/snippets/options` – Shops und Sprachen

Angemeldet, Recht `snippet` / `read`. `sets` mit `shopId`, `localeId`, `shop`, `locale`, `language` und `shopLanguage` (`false`: nicht die Sprache des Shops, sondern Texte für alle Shops und Benutzer mit dieser Sprache), dazu `base` (Haupttext) und `maxText`.

## `GET /v1/snippets/namespaces` – Bereiche

Angemeldet, Recht `snippet` / `read`. Alle Namespaces mit der Zahl ihrer Textbausteine, für den Baum.

## `GET /v1/snippets/variants` – ein Textbaustein in allen Sprachen

Angemeldet, Recht `snippet` / `read`. `namespace` und `name` sind Pflicht. Je Shop und Sprache `own`, `inherited`, `inheritedFrom`, `customized` und `changed`. `404` bei unbekanntem Textbaustein.

## `PUT /v1/snippets/values` – Texte speichern

Angemeldet, Recht `snippet` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `items` mit bis zu 500 Texten (`namespace`, `name`, `shopId`, `localeId`, `text`, `changed`), wahlweise `force`. Es werden alle gespeichert oder keiner. `text: null` entfernt den eigenen Text, danach gilt wieder der Text aus der Rückfallkette; der Haupttext lässt sich so nicht entfernen. Ein leerer Text außerhalb des Haupttextes wird wie `null` behandelt. Antwort: `saved`, `removed`, `unchanged` und `cachesCleared`. Fehler nennen das Feld als `items.<Nummer>.text`.

## `POST /v1/snippets` – Textbaustein anlegen

Angemeldet, Recht `snippet` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. `namespace`, `name`, `shopId`, `localeId` und `text`. `201`, `422` mit `taken`, wenn es den Textbaustein für diese Auswahl schon gibt.

## `POST /v1/snippets/check` – Text prüfen

Angemeldet, Recht `snippet` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Prüft `text` zu `namespace` und `name`, ohne zu speichern. Antwort: `errors` mit `line` und `message`.

## `POST /v1/snippets/rename` – Namespace oder Name ändern

Angemeldet, Recht `snippet` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `namespace`, `name`, `newNamespace` und `newName`; gilt für alle Shops und Sprachen.

## `POST /v1/snippets/delete` – Textbausteine löschen

Angemeldet, Recht `snippet` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `items` mit bis zu 100 Paaren aus `namespace` und `name`. Gelöscht wird in allen Shops und Sprachen; Unbekanntes wird übergangen. Mitgelieferte Texte schreibt erst das nächste Update wieder, bis dahin bleibt ihre Stelle im Shop meist leer. Antwort: `deleted` und `cachesCleared`.

## `POST /v1/snippets/namespaces/delete` – Bereich löschen

Angemeldet, Recht `snippet` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `namespace` ist der genaue Name, mit `below: true` gehört alles darunter dazu. `expected` ist die bestätigte Zahl der Textbausteine; weicht sie ab, antwortet der Endpunkt mit `409` und `code: changed` und löscht nichts.

## `GET /v1/snippets/export` – Datei zum Übersetzen

Angemeldet, Recht `snippet` / `read`. `format` `csv` (UTF-8 mit BOM, Strichpunkt) oder `xlsx`, `sets[]` wie `1-2` (Shop und Sprache, Standard: alle), `namespace` für einen Bereich, `customized=1` nur mit geänderten Texten. Spalten: `namespace`, `name` und je Auswahl `value-<Sprache>-<Shop>` und `dirty-<Sprache>-<Shop>` (vom Shop geändert, nur zur Ansicht; der Import wertet sie nicht aus). Zellen, die eine Tabellenkalkulation als Formel lesen würde, sind geschützt; der Import entfernt den Schutz wieder.

## `GET /v1/snippets/imports` – letzte Importe

Angemeldet, Recht `snippet` / `create`. Bis zu 50, neueste zuerst.

## `POST /v1/snippets/imports` – Datei hochladen und vergleichen

Angemeldet, Rechte `snippet` / `create` und `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `multipart/form-data` mit `file` (CSV, TXT oder XLSX, bis 20 MB). Die Datei wird nur mit dem Shop verglichen, gespeichert wird noch nichts. Antwort `201` mit dem Import; große Dateien vergleicht die Hintergrundverarbeitung weiter (`status: checking`). `422` mit `format`, `encoding`, `columns`, `no_texts`, `rows` oder `empty`, `413` mit `size`.

## `GET /v1/snippets/imports/{id}` – Import

Angemeldet, Recht `snippet` / `create`. `status` (`checking`, `checked`, `open`, `done`), `counts` (`new`, `change`, `unchanged`, `rejected`, `open`, `saved`, `failed`), `ignored` (Spalten ohne passenden Shop) und `background`. Den Fortschritt liefert auch `/v1/background-runs/snippet_import/{id}`.

## `GET /v1/snippets/imports/{id}/rows` – Texte der Vorschau

Angemeldet, Recht `snippet` / `create`. `filter` mit `new`, `change`, `unchanged`, `rejected` oder `failed`, dazu `page`. Je Text `line`, `before`, `text`, `plan` und `problem`. Codes nur hier: `formula`, `truncated` (Text für eine Excel-Zelle zu lang und deshalb in der Datei abgeschnitten), `key_required`, `key_length`, `key_characters`, `key_format` und `changed` (nach der Vorschau geändert, deshalb nicht gespeichert).

## `POST /v1/snippets/imports/{id}/start` – Import speichern

Angemeldet, Rechte `snippet` / `create` und `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Bestätigt die Vorschau oder setzt einen angehaltenen Import fort. `409` mit `closed`, wenn er abgeschlossen ist.

## `POST /v1/snippets/imports/{id}/pause` – Import anhalten

Angemeldet, Rechte `snippet` / `create` und `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Schon gespeicherte Texte bleiben, der Shop zeigt sie.

## `DELETE /v1/snippets/imports/{id}` – Import entfernen

Angemeldet, Rechte `snippet` / `create` und `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Entfernt die Vorschau, nicht die gespeicherten Texte. `204`.
