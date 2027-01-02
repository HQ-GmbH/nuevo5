# Admin-API: Filterbaukasten, Massenbearbeitung und Zeilenbearbeitung

Modul `article-mass-edit` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/article-mass-edit.yaml`](./openapi/article-mass-edit.yaml).

Ersetzt Abfragesprache, gespeicherte Filter, „Mehrfachänderung“ und Sicherungen der Artikelübersicht des Ext-JS-Backends. Rechte der Ressource `articlelist` wie dort: lesen `read`; Vorlagen anlegen `createFilters`, ändern `editFilters`, löschen `deleteFilters`; Massenbearbeitung ausführen `doMultiEdit`, wiederherstellen und Läufe löschen `doBackup`. Ausführen und Wiederherstellen verlangen zusätzlich `article` / `save`, wie die Rechte-Abhängigkeiten von `doMultiEdit` im Ext-JS-Backend. Alle schreibenden Endpunkte mit Sitzung zusätzlich mit `X-CSRF-Token`.

Bedingungen sind ein Baum: `{"match": "all" | "any", "conditions": [...]}`; ein Eintrag ist eine Bedingung `{"field", "operator", "value", "parameter"}` oder wieder eine Gruppe. Höchstens 40 Bedingungen, 3 Ebenen, 100 Werte je Auswahl, Texte bis 255 Zeichen. Felder und Vergleiche gibt nur der Server vor (`GET /v1/articles/filter-fields`); er übersetzt sie in Abfragen mit gebundenen Parametern. Vergleiche je Typ: `boolean` `eq`; `integer`, `number` `eq`, `ne`, `lt`, `lte`, `gt`, `gte`, `empty`, `notEmpty`; `text` zusätzlich `contains`, `notContains`, `startsWith`, `endsWith`; `date` (`YYYY-MM-DD`) `eq`, `lt`, `lte`, `gt`, `gte`, `empty`, `notEmpty`; `option` `in`, `notIn`, `empty`, `notEmpty`. Verneinte Vergleiche treffen auch Zeilen ohne Wert. Preise (`price`, `pseudoPrice`) brauchen `parameter` mit der Kundengruppe und vergleichen den Preis ab Menge 1 so, wie die Kundengruppe ihn eingibt (brutto oder netto). Fehlercodes `422`: `type`, `unknown`, `option`, `required`, `length`, `depth`, `min`, `max`, `format`.

## `GET /v1/articles/filter-fields` – Felder des Filterbaukastens

Angemeldet, Recht `articlelist` / `read`. `fields` (`name`, `type`, `group` (`article`, `variant`, `price`, `attribute`), `operators`, bei Freitextfeldern `label`; bei Auswahlfeldern `optionType` (`id` oder `key`) und `options` oder `optionSource` (`suppliers`, `taxes`: aus `GET /v1/articles/filter-options`; `categories`: über `GET /v1/articles/category-options`); bei Preisen `parameter` mit den Kundengruppen), dazu `maxConditions`, `maxDepth`, `maxValues`, `canCreate`, `canEdit`, `canDelete`. Freitextfelder der Artikel (`attr.<Spalte>`) erscheinen, wenn sie im Backend angezeigt werden.

## `GET /v1/articles/filter-templates` – Filtervorlagen

Angemeldet, Recht `articlelist` / `read`. `items` nach Name: eigene Vorlagen und Vorlagen für alle (`id`, `name`, `conditions`, `public`, `own`, `createdAt`, `changedAt`, `canEdit`, `canDelete`); private Vorlagen anderer Benutzer erscheinen nicht. `categoryNames` nennt die Kategorien der Bedingungen (`{"12": "Genuss"}`).

## `POST /v1/articles/filter-templates` – Filtervorlage speichern

Recht `articlelist` / `createFilters`. `{"name", "conditions", "public"}`: Name 1 bis 100 Zeichen, mindestens eine Bedingung (`required`), `public` (Standard `false`) verlangt zusätzlich `editFilters` (sonst `403`). Mit Zugangsschlüssel gibt es keinen Benutzer: nur `public: true` (sonst `422`, Code `user_required`). Höchstens 200 Vorlagen je Benutzer und für alle (`409`, `too_many`). Antwort `201` wie ein Eintrag der Liste.

## `PUT /v1/articles/filter-templates/{id}` – Filtervorlage ändern

Recht `articlelist` / `editFilters`. `name`, `conditions` und `public`, je optional. Private Vorlagen anderer Benutzer sind unbekannt (`404`). Antwort wie ein Eintrag der Liste.

## `DELETE /v1/articles/filter-templates/{id}` – Filtervorlage löschen

Recht `articlelist` / `deleteFilters`. Antwort `204`; `404` wie bei `PUT`.

## `GET /v1/articles/mass-edit/fields` – Änderbare Felder

Angemeldet, Recht `articlelist` / `read`. `fields` (`name`, `scope` (`article`, `variant`, `price`, `attribute`), `type`, `operators`; bei Freitextfeldern `label`, `options`, `maxLength`), `customerGroups` (`key`, `name`, `taxInput`), `requiredCustomerGroups`, `maxOperations`, `maxRows`, `maxSelection`, `maxStep`, `canRun`, `canRestore`, `canDelete`. Felder: `active`, `highlight`, `supplierId`, `categories` (`add`, `remove`; Artikel-Felder ändern sich einmal je Artikel), `variantActive`, `inStock`, `stockMin` (`set`, `add`, `subtract`), `lastStock`, `shippingFree`, `shippingTime`, `releaseDate` (`set`, `clear`), `weight`, `purchasePrice` (`set`, `add`, `subtract`, `percent`, Gewicht auch `clear`), `price` und `pseudoPrice` (je Kundengruppe `customerGroup`; `set`, `add`, `subtract`, `percent`, Pseudopreis auch `clear`) sowie Freitextfelder `attr.<Spalte>` (`set`, `clear`; Zahlen auch `add`, `subtract`, Kommazahlen `percent`). Die rechtlichen Angaben (C3c9) gehören nicht dazu.

## `POST /v1/articles/mass-edit/preview` – Vorschau

Angemeldet, Recht `articlelist` / `read`. Zeilen entweder `{"variantIds": [...]}` (bis 1000 Varianten-IDs) oder `{"conditions": {...}, "mainVariantsOnly": true}` (alle Varianten des Filters; `mainVariantsOnly` nur Hauptvarianten, wie die Liste ohne „Varianten anzeigen“), dazu optional `operations` (bis 20, `{"field", "operator", "value", "customerGroup"}`; je Feld eine Änderung, Preise je Kundengruppe). Antwort `variants`, `articles`, `tooMany` (mehr als 50 000 Zeilen) und `sample`: die ersten 9 Zeilen mit `number`, `name`, `additionalText`, `changes` (`field`, `customerGroup`, `before`, `after`, bei Preisen `rows`) und `errors`. Gespeichert wird nichts.

## `POST /v1/articles/mass-edit/runs` – Massenbearbeitung anlegen

Recht `articlelist` / `doMultiEdit` und `article` / `save`. Körper wie die Vorschau, `operations` Pflicht. Prüft die Änderungen (`422`, auch unbekannte Hersteller und Kategorien mit Code `option` und Texte mit Emojis mit Code `characters`) und hält die Zeilen fest, nach Artikel geordnet, Hauptvariante zuerst; geändert wird noch nichts. Keine Zeile `409` mit `no_rows`, mehr als 50 000 `409` mit `too_many`. Mit `"background": true` arbeitet die Hintergrundverarbeitung den Lauf sofort ab (so macht es das neue Backend, siehe „Hintergrundverarbeitung der Läufe“); ohne bleibt er für Schritte per `…/step`. Antwort `201` mit dem Lauf: `id`, `status` (`open`, `done`, `restoring`, `restored`), `createdAt`, `finishedAt`, `userName`, `source`, `operations`, `total`, `counts` (`open`, `done`, `failed`, `restored`, `unchanged`, `restoreFailed`), `warnings`, `background`, `backgroundError`, `canContinue`, `canRestore`.

## `GET /v1/articles/mass-edit/runs` – Läufe

Angemeldet, Recht `articlelist` / `read`. Die letzten 50 Läufe aller Benutzer, neueste zuerst, wie ein Lauf bei `POST`.

## `GET /v1/articles/mass-edit/runs/{id}` – Ein Lauf

Angemeldet, Recht `articlelist` / `read`. Wie bei `POST`, dazu `failedItems` (`variantId`, `number`, `name`, `restore`, `errors`) und `warningItems` (`variantId`, `number`, `name`, `warnings` mit `customerGroupKey`, `from`, `code` `not_lower`), je bis zu 100.

## `POST /v1/articles/mass-edit/runs/{id}/step` – Nächster Schritt

Recht `articlelist` / `doMultiEdit` und `article` / `save`. `{"limit": 20}` (1 bis 100, Standard 20). Ändert die nächsten offenen Zeilen und speichert jede für sich über die Artikel- bzw. Varianten-Ressource der REST-API (Preise wie `PUT /v1/articles/{id}`: Preishistorie, Cache und Ereignisse des Kerns laufen mit). Je Zeile werden die Werte vor der Änderung gesichert. Regeln wie auf der Artikelseite: `active` des Artikels setzt auch die Hauptvariante, Pflichtpreise der Kundengruppen bleiben Pflicht, Staffelpreise, die nicht niedriger als die vorige Staffel sind, sind ein Hinweis (`warnings`). Preise: `set` ändert den Preis ab Menge 1 (oder legt ihn an), `add`, `subtract` und `percent` ändern alle Staffeln; Beträge wie die Kundengruppe sie eingibt, auf 2 Stellen gerundet. Zeilen ohne Änderung zählen als `unchanged`, abgelehnte als `failed`. Antwort: der Lauf mit `processed`; ist keine Zeile mehr offen, `status` `done`. Abgeschlossene oder wiederhergestellte Läufe `409` mit `closed`; sind Felder, Hersteller oder Kategorien der Änderungen inzwischen gelöscht, `409` mit `operations_invalid`; ein Lauf wird nur von einer Anfrage zugleich bearbeitet (`409`, `busy`). Statt eines Schritts übergibt `{"background": true}` den Lauf der Hintergrundverarbeitung (Fortsetzen nach dem Anhalten); Antwort sofort, ohne `processed`.

## `POST /v1/articles/mass-edit/runs/{id}/pause` – Anhalten

Recht `articlelist` / `doMultiEdit` oder `articlelist` / `doBackup` (in der Anwendung geprüft), mit `X-CSRF-Token`, Körper `{}`. Nimmt den Lauf aus der Hintergrundverarbeitung: Sie beendet den laufenden Schritt und lässt den Lauf dann liegen (`background` `false`). Fortsetzen mit `{"background": true}` bei `…/step` bzw. `…/restore`. Antwort: der Lauf.

## `POST /v1/articles/mass-edit/runs/{id}/restore` – Wiederherstellen (ein Schritt)

Recht `articlelist` / `doBackup` und `article` / `save`. `{"limit": 20}` wie bei `step`. Schreibt die gesicherten Werte der geänderten Zeilen zurück, die zuletzt geänderte zuerst; der Lauf hat danach `status` `restoring` und kann nicht mehr fortgesetzt werden. Hinzugefügte Kategorien werden entfernt, entfernte wieder zugeordnet (mit ihrer SEO-Kategorie), soweit es sie noch gibt. Sind alle Zeilen zurück, `status` `restored`; ein zweites Mal `409` mit `restored`. `{"background": true}` startet bzw. setzt das Wiederherstellen in der Hintergrundverarbeitung fort.

## `DELETE /v1/articles/mass-edit/runs/{id}` – Lauf löschen

Recht `articlelist` / `doBackup`. Löscht den Lauf mit seinen Sicherungen; danach lässt er sich nicht mehr wiederherstellen. Antwort `204`.

## Aufbewahrung der Läufe

Läufe werden mit ihren Sicherungen automatisch gelöscht, wenn ihr Abschluss (`finishedAt`, bei nie abgeschlossenen `createdAt`) länger zurückliegt als die Grundeinstellung `nuevo5MassEditRetentionDays` (Formular „Mehrfachänderung“, Standard 90 Tage, 0 = nie). Betroffen sind die Status `done`, `restored` und `open` (bei Importen auch `checking` und `checked`, siehe „Import und Export von Artikeln“); Läufe mit `restoring` bleiben, ebenso ein Lauf, den gerade eine Anfrage bearbeitet (Sperre wie bei `busy`; er wird beim nächsten Mal erneut geprüft). Es löscht der tägliche Cronjob `Nuevo5MassEditCleanup`; von Hand `bin/console nuevo5:mass-edit:cleanup` (listet nur), `--force` (löscht), `--days=<n>` (andere Frist, `0` löscht nichts). Danach liefern die Endpunkte des Laufs `404`.

## Zeilenbearbeitung und Freitextfelder als Spalten (C3c13)

Ersetzt den Zeileneditor der Artikelübersicht des Ext-JS-Backends (`editSingleArticle`, `ArticleList::saveSingleEntityAction`). `GET /v1/articles/filter-options` liefert dafür `attributeColumns` (Freitextfelder von `s_articles_attributes`, die im Backend angezeigt werden: `name` `attr.<Spalte>`, `column`, `label`, `type`, `editable`, bei Auswahlfeldern `options`, bei Texten ggf. `maxLength`) und `canEditRows`.

`GET /v1/articles?attributes=attr.attr1,attr.attr2` (bis 30 Felder) gibt jeder Zeile `attributes` mit den Werten dieser Freitextfelder (Schlüssel: Spaltenname; Text, Zahl, `true`/`false`, Datum `YYYY-MM-DD`, Datum mit Uhrzeit `YYYY-MM-DD HH:MM:SS`, leer `null`). Jedes dieser Felder ist zugleich eine Spalte des Listen-Schemas (`GET /v1/articles/schema`) zum Sortieren (`sort=-attr.attr1`) und Filtern (`filter[attr.attr1][contains]=…`): Text `eq`, `contains`; langer Text und HTML `contains`; Auswahl `eq`, `in`; Ganzzahlen wie Zahlen, Ja/Nein `eq` (ohne Wert gilt „nein“), Datum `lt` bis `gte`; Kommazahlen nur sortieren (Filtern über den Filterbaukasten). Unbekannte Felder in `attributes` ergeben `400`.

## `PUT /v1/articles/rows/{id}` – Zeile der Artikelliste ändern

Recht `articlelist` / `editSingleArticle` und `article` / `save` (wie im Ext-JS-Backend: der Server prüfte `editSingleArticle`, die Liste zeigte den Editor nur mit `article` / `save`), mit `X-CSRF-Token`. `id` ist die Variante (die `id` der Zeile). Körper `{"changed": …, "force": false, "values": {…}}`: `changed` wie in der Zeile der Liste (ISO 8601) oder wie bei `GET /v1/articles/{id}`; wurde der Artikel inzwischen gespeichert, `409` mit `code` `changed` (und dem gespeicherten `changed`), außer mit `force: true`.

`values` enthält nur die geänderten Werte: `name` und `number` (Pflicht; geprüft wie auf der Artikelseite, Artikelnummer eindeutig), `ean`, `supplierNumber` (`null` leert), `active` und `highlight` des Artikels (`active` setzt wie auf der Artikelseite auch die Hauptvariante), `variantActive`, `lastStock`, `inStock`, `stockMin`, `releaseDate` (`YYYY-MM-DD`, `null` leert), `price` und `pseudoPrice` (brutto der Kundengruppe `EK` ab Menge 1, wie die Liste sie zeigt; gibt `EK` Nettopreise ein, wird umgerechnet; `pseudoPrice: null` entfernt den Pseudopreis) und Freitextfelder `attr.<Spalte>` mit `editable` (`null` leert; die rechtlichen Angaben gehören nicht dazu). Gespeichert wird über die Artikel- bzw. Varianten-Ressource der REST-API wie bei der Massenbearbeitung (Ereignisse, Cache, SEO, Preishistorie); die Änderungszeit des Artikels wird gesetzt, auch wenn sich nur eine andere Variante ändert. Fehler `422` mit `errors`, deren `field` der Name des Werts ist (`unknown`, `type`, `required`, `length`, `min`, `max`, `option`, für die Artikelnummer die Codes der Artikelseite). Antwort `row` (die Zeile wie in der Liste, mit allen Freitextfeldern aus `attributeColumns`), `saved` (`false`, wenn sich nichts geändert hat) und `warnings` (Staffelpreise wie auf der Artikelseite).
