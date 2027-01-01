# Admin-API: Import und Export von Artikeln

Modul `article-import-export` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/article-import-export.yaml`](./openapi/article-import-export.yaml).

Ersetzt den Import/Export des Ext-JS-Backends für Artikel (Roadmap „Import und Export von Artikeln“, zweite Stufe mit neuen Varianten, Konfiguratoren, Eigenschaften und Bildern). Spaltennamen sind die Feldnamen von `GET /v1/articles/import-export/fields`; ein Export lässt sich unverändert wieder importieren. Zugeordnet wird über die Artikelnummer der Variante (`number`). Grenzen sind Grundeinstellungen (Formular „Artikel-Import und -Export“): größte Datei (Standard 20 MB), Zeilen je Import und je Export (Standard je 10 000). Dateien liegen außerhalb des Web-Verzeichnisses in `var/nuevo5/article-import-export/` und werden gelöscht, sobald ihre Zeilen im Lauf stehen, spätestens nach einem Tag (Cronjob `Nuevo5MassEditCleanup`). Formeln in XLSX-Dateien werden nicht berechnet, die Zelle ist ein Fehler (`formula`); Texte, die mit `=`, `+`, `-`, `@` oder Tabulator beginnen, bekommen beim Export ein führendes `'` (Formel-Injection), der Import entfernt es wieder. Läufe liegen in den Tabellen der Massenbearbeitung (Spalte `type`), laufen wie diese im Hintergrund (siehe „Hintergrundverarbeitung der Läufe“; Anlegen mit `"background": true`, Schritte mit `{"background": true}`, Anhalten mit `…/pause`) und werden wie diese nach der Aufbewahrungsfrist gelöscht. Konsole: `bin/console nuevo5:article:import <Datei> [--template=<id>] [--dry-run]` und `bin/console nuevo5:article:export <Datei.csv|.xlsx> [--fields=…] [--main-only]`.

## `GET /v1/articles/import-export/fields` – Felder, Optionen und Grenzen

Angemeldet, Recht `articlelist` / `read`. `fields` (`name`, `group` (`key`, `article`, `variant`, `price`, `legal`, `attribute`), `type`, `clear` (leere Zelle kann das Feld leeren), `createOnly` (nur beim Anlegen gelesen, z. B. `tax`), bei Preisen `customerGroup`, bei Freitextfeldern `label`, `help`, `options`). Preise: `price.<Kundengruppe>` als `19,99` (ab Menge 1) oder Staffel `1:19,99|10:17,99`, ersetzt alle Staffeln der Kundengruppe; `pseudoPrice.<Kundengruppe>` am Preis ab Menge 1. Kategorien als IDs `3|5|7` (fehlende werden zugeordnet, nicht genannte entfernt). Dazu `customerGroups`, `requiredCustomerGroups`, `taxRates`, `limits` (`maxFileSize` in Byte, `maxImportRows`, `maxExportRows`, `maxSelection`), `formats`, `delimiters`, `encodings`, `importOptions`, `exportOptions`, `canImport` (`articlelist` / `import` und `article` / `save`), `canExport` (`articlelist` / `export`).

## `GET /v1/articles/import-templates` – Importvorlagen

Recht `articlelist` / `import`. Vorlagen aller Benutzer nach Name: `id`, `name`, `mapping` (Feld → Spaltenname), `options`, `userName`, `changedAt`.

## `POST /v1/articles/import-templates` – Vorlage speichern

Recht `articlelist` / `import` und `article` / `save`. `name` (bis 100 Zeichen, eindeutig, sonst `422` mit `taken`), `mapping` (mit `number`), `options`. Antwort `201`.

## `PUT /v1/articles/import-templates/{id}` – Vorlage ändern

Rechte wie beim Anlegen, Körper wie dort.

## `DELETE /v1/articles/import-templates/{id}` – Vorlage löschen

Rechte wie beim Anlegen. Antwort `204`.

## `GET /v1/articles/import/example` – Beispieldatei

Recht `articlelist` / `import`. `?format=csv|xlsx`, optional `?template=<id>`: die Spalten der Vorlage, sonst Standardspalten mit dem Preis jeder Kundengruppe der Shops, dazu zwei Beispielzeilen (ein Preis, Staffelpreise).

## `POST /v1/articles/import/uploads` – Datei hochladen

Recht `articlelist` / `import` und `article` / `save`. `multipart/form-data` mit dem Feld `file` (`.csv`, `.txt` oder `.xlsx`). Zu groß `413` (`size`), anderes Format `422` (`format`), unlesbar `422` mit `file_<Grund>` (`encoding`, `empty`, `columns`, `format`). Antwort `201`: `fileId`, `name`, `format`, erkannte `options` (`delimiter`, `encoding`), `headers`, `sample` (erste 5 Zeilen) und ein Vorschlag für `mapping` (Spalten, die wie ein Feld heißen). Die Datei gehört nur dem hochladenden Benutzer.

## `POST /v1/articles/import/uploads/{fileId}` – Datei neu lesen

Recht wie beim Hochladen. `{"delimiter": ";", "encoding": "Windows-1252"}`; Antwort wie beim Hochladen.

## `GET /v1/articles/import/runs` – Importe

Recht `articlelist` / `import`. Die letzten 50 Importe: `id`, `status` (`checking`, `checked`, `open`, `done`, `restoring`, `restored`), `createdAt`, `finishedAt`, `userName`, `file`, `format`, `mapping`, `options`, `total`, `plans` (Zeilen je Testergebnis `new`, `change`, `unchanged`, `error`, `skip`, `pending`), `counts` (je Zustand `open`, `changed`, `created`, `unchanged`, `skipped`, `failed`, `restored`, `restoreFailed`), `warnings`, `background`, `backgroundError`, `canCheck`, `canRun`, `canRestore`.

## `POST /v1/articles/import/runs` – Import anlegen

Recht `articlelist` / `import` und `article` / `save`. `fileId`, `mapping` (Feld → Spaltenname, `number` Pflicht; unbekannte Spalte `422` mit `column`, doppelte `column_duplicate`) und `options`: `delimiter`, `encoding`, `decimal` (`,` oder `.`), `emptyCells` (`keep` lässt das Feld, `clear` leert es), `create` (neue Artikel anlegen), `update` (bestehende ändern), `backup` (Werte vorher sichern), Standard wie in `importOptions`. Übernimmt die Zeilen und löscht die Datei; eine Artikelnummer zum zweiten Mal ist ein Fehler (`duplicate`), mehr Zeilen als erlaubt `422` mit `file_rows`. Mit `"background": true` beginnt der Testlauf sofort im Hintergrund. Antwort `201` mit dem Lauf im Status `checking`.

Neue Varianten und Konfiguratoren (zweite Stufe): Felder `mainNumber` (Nummer der Hauptvariante) und `configurator` (`Farbe: Rot|Größe: XL`, je Gruppe eine Option), beide nur beim Anlegen. Eine unbekannte Nummer ohne `mainNumber` (oder mit der eigenen) legt einen Artikel an, mit `configurator` samt eigenem Konfigurator; mit `mainNumber` einer anderen Variante entsteht eine weitere Variante dieses Artikels (Hauptvariante im Shop oder in einer früheren Zeile der Datei). Fehlercodes je Zeile: `configurator` (Format), `main_unknown`, `configurator_none` (Artikel ohne Konfigurator), `configurator_shared` (Set mehrerer Artikel), `configurator_groups` (nicht genau eine Option je Gruppe), `configurator_taken` (Kombination vergeben), bei bestehenden Varianten `configurator_change` (andere Optionen) und `main_number` (anderer Artikel); Warnung `variant_article` (Artikelfelder in der Zeile einer neuen Variante). Ohne Preise erhält die neue Variante die der Hauptvariante, ohne `variantActive` ist sie inaktiv. Die Zeilen eines Imports (`…/rows`) nennen bei neuen Varianten `articleId` des Artikels.

Eigenschaften: `propertyGroup` (Name einer bestehenden Eigenschaftengruppe, sonst `property_group_unknown`) und `properties` (`Farbe: Rot|Farbe: Blau|Material: Baumwolle`, Format-Fehler `properties`), Artikelfelder aus der ersten Zeile des Artikels. `properties` ersetzt alle Werte (Änderung `properties` mit `before`/`after` als Text); fehlende Eigenschaften und Werte werden in der Gruppe angelegt. Die Sicherung der Zeile enthält die Werte von vorher, `…/restore` stellt sie wieder her.

Bilder: `images`, Einträge getrennt durch `|` (höchstens 50), Reihenfolge = Position, das erste ist das Vorschaubild; Artikelfeld aus der ersten Zeile des Artikels. Ein Eintrag ist der Pfad eines Mediums (`media/image/schuh.jpg`, wie der Export schreibt) oder sein Dateiname (`schuh.jpg`); Fehler `image_unknown`, `image_ambiguous` (mehrere Medien mit diesem Dateinamen), `image_not_image`, `images` (leerer Eintrag, zu viele). Die Liste ersetzt die Bilder des Artikels (entfernte bleiben in der Medienverwaltung); die vorherigen liegen in der Sicherung (`images`). http/https-Adressen nur mit der Grundeinstellung „Bilder von Internetadressen laden“ (`nuevo5ArticleImportImageUrls`, Standard aus; sonst `image_url_disabled`, ungültige Adresse `image_url`). Heruntergeladen wird beim Speichern im Hintergrund: nur öffentliche Adressen nach Namensauflösung und Port 80, 443 oder über 1023 (`image_host`), höchstens 3 Weiterleitungen (`image_redirects`), 20 Sekunden, Upload-Grenze (`image_size`), echter Dateityp wie beim Upload (`image_type`), sonst `image_download`. Ein heruntergeladenes Bild kommt ins Album „Artikel“ (Beschreibung = Adresse) und wird für dieselbe Adresse wiederverwendet.

Grundpreis und Maße: `unit` (Maßeinheit als Kürzel oder Name, z. B. `l` oder `Liter`), `purchaseUnit` (Inhalt, bis 4 Nachkommastellen), `referenceUnit` (Grundeinheit, bis 3), `width`, `height`, `length` (cm, bis 3) und `additionalText` (Zusatz zum Namen der Variante), alles Felder der Variante, die eine leere Zelle mit `emptyCells` `clear` leert. Maßeinheiten: gleiche Schreibweise zuerst, dann ohne Rücksicht auf Groß- und Kleinschreibung; `unit_unknown` (keine passt, der Import legt keine an), `unit_ambiguous` (mehrere passen; hat die Variante schon eine davon, behält sie diese). Der Export schreibt das Kürzel, bei mehrfach vergebenem Kürzel den Namen. Änderungen stehen als `unit` mit `before`/`after` als Text. Ist nach dem Import nur ein Teil von Maßeinheit, Inhalt und Grundeinheit gefüllt, nennt `warnings` jedes fehlende Feld mit `base_price`; geprüft wird nur, wenn die Zeile eines der drei Felder enthält, gespeichert wird wie auf der Artikelseite trotzdem.

## `GET /v1/articles/import/runs/{id}` – Ein Import

Recht `articlelist` / `import`. Wie in der Liste.

## `GET /v1/articles/import/runs/{id}/rows` – Zeilen eines Imports

Recht `articlelist` / `import`. 50 je Seite (`?page=`), `?filter=` ein Testergebnis, ein Zustand oder `warning`. `items` mit `line` (Zeile der Datei), `number`, `name`, `variantId`, `articleId`, `plan`, `state`, `changes` (`field`, `before`, `after`), `errors` (`field`, `code`), `warnings`; dazu `total`, `page`, `limit`.

## `POST /v1/articles/import/runs/{id}/check` – Testlauf (ein Schritt)

Recht `articlelist` / `import` und `article` / `save`. `{"limit": 25}` (1 bis 200). Prüft die nächsten Zeilen mit den Prüfungen von Artikelseite und Massenbearbeitung (Pflichtfelder, Pflichtpreise, Staffeln, rechtliche Angaben, Freitextfelder), ohne zu speichern. Fehlercodes je Feld wie dort, dazu `formula`, `number`, `integer`, `boolean`, `date`, `prices`, `ids`, `supplier_unknown`, `tax_unknown`, `tax_change`, `option` (unbekannte Kategorie), `main_variant` (Artikel- und rechtliche Felder nur in der Zeile der Hauptvariante), `unit_unknown`, `unit_ambiguous`. Nach der letzten Zeile `status` `checked`. `{"background": true}` setzt den Testlauf im Hintergrund fort.

## `POST /v1/articles/import/runs/{id}/pause` – Anhalten

Recht `articlelist` / `import`, mit `X-CSRF-Token`, Körper `{}`. Nimmt Testlauf, Import oder Wiederherstellen aus der Hintergrundverarbeitung wie bei der Massenbearbeitung. Antwort: der Lauf.

## `POST /v1/articles/import/runs/{id}/step` – Import (ein Schritt)

Recht `articlelist` / `import` und `article` / `save`. Erst nach dem Testlauf (sonst `409` mit `not_checked`). `{"limit": 25}`. Speichert die nächsten Zeilen über die Artikel- und Varianten-Ressource der REST-API: bestehende Varianten wie die Massenbearbeitung (mit Sicherung), neue Artikel wie die Artikelseite (inaktiv, wenn `active` fehlt). Jede Zeile wird erneut geprüft; Zeilen mit Fehlern scheitern, von ihnen wird nichts gespeichert. Nach der letzten Zeile `status` `done`. `{"background": true}` bestätigt den Import nach dem Testlauf und lässt ihn im Hintergrund laufen.

## `POST /v1/articles/import/runs/{id}/restore` – Wiederherstellen (ein Schritt)

Recht `articlelist` / `import` und `article` / `save`. Wie bei der Massenbearbeitung, letzte Zeile zuerst; angelegte Artikel bleiben. Danach `status` `restored`. `{"background": true}` im Hintergrund.

## `DELETE /v1/articles/import/runs/{id}` – Import löschen

Recht `articlelist` / `import`. Löscht den Lauf mit seinen Sicherungen. Antwort `204`.

## `GET /v1/articles/export/runs` – Exporte

Recht `articlelist` / `export`. Die letzten 50 Exporte: `id`, `status` (`open`, `done`), `createdAt`, `finishedAt`, `userName`, `source`, `fields`, `options`, `total`, `done`, `fileReady`, `background`, `backgroundError`.

## `POST /v1/articles/export/runs` – Export anlegen

Recht `articlelist` / `export`. Zeilen wie bei der Massenbearbeitung: `conditions` (Filter der Artikelübersicht) mit `mainVariantsOnly` oder `variantIds` (bis 1000); `fields` (Standard alle außer Freitextfeldern, `number` immer zuerst) und `options` (`format` `csv` oder `xlsx`, `delimiter`, `encoding`, `decimal`). Mehr Zeilen als erlaubt `409` mit `too_many`, keine `409` mit `no_rows`. Mit `"background": true` schreibt die Hintergrundverarbeitung die Datei. Antwort `201`.

## `GET /v1/articles/export/runs/{id}` – Ein Export

Recht `articlelist` / `export`. Wie in der Liste.

## `POST /v1/articles/export/runs/{id}/step` – Export (ein Schritt)

Recht `articlelist` / `export`. `{"limit": 200}` (1 bis 500). Der letzte Schritt schreibt die Datei (`status` `done`, `fileReady`). `{"background": true}` im Hintergrund.

## `POST /v1/articles/export/runs/{id}/pause` – Anhalten

Recht `articlelist` / `export`, mit `X-CSRF-Token`, Körper `{}`. Nimmt den Export aus der Hintergrundverarbeitung. Antwort: der Lauf.

## `GET /v1/articles/export/runs/{id}/download` – Datei herunterladen

Recht `articlelist` / `export`. Die Datei als Anhang; nach einem Tag gelöscht (`409` mit `no_file`).

## `DELETE /v1/articles/export/runs/{id}` – Export löschen

Recht `articlelist` / `export`. Löscht Lauf und Datei. Antwort `204`.
