# Admin-API: Artikel

Modul `articles` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/articles.yaml`](./openapi/articles.yaml).

Schritt C3c (Artikel im neuen Backend): C3c1 Artikelübersicht und Löschen, C3c2 Artikel-Detail (Stammdaten der Artikel und ihrer Hauptvariante, Anlegen, Duplizieren), C3c3 Preise (Staffelpreise je Kundengruppe, Preishistorie lesend), C3c4 Kategorien (Baum, Suche, SEO-Kategorie je Shop), C3c5 Bilder (Upload, Auswahl, Reihenfolge, Hauptbild, Alternativtext, Regeln für Varianten). Rechte wie im Ext-JS-Backend: Die Liste ist dort das Modul „Artikel > Übersicht“ mit der ACL-Ressource `articlelist`; das Artikel-Detail verlangt `article` / `read` zum Lesen und `article` / `save` zum Anlegen, Ändern und Duplizieren; Löschen verlangt `article` / `delete` (das Ext-JS-Modul blendete die Schaltflächen ohne dieses Recht aus; der Server prüfte dort nichts). Artikel-IDs sind `s_articles.id`, Varianten-IDs `s_articles_details.id`.

C3c4 Kategorien und C3c5 Bilder werden je für sich gespeichert (`PUT /v1/articles/{id}/categories`, `PUT /v1/articles/{id}/images`), mit demselben Schutz gegen gleichzeitiges Bearbeiten über `changed` wie der Artikel; jede Antwort liefert den neuen Wert. Bilder aus der Medienverwaltung auswählen verlangt zusätzlich `mediamanager` / `read`, hochladen `mediamanager` / `upload`, wie die Medienverwaltung, die das Ext-JS-Modul dafür öffnet.

## `GET /v1/articles` – Artikel (Varianten)

Angemeldet, Recht `articlelist` / `read`. Liste nach dem Listen-Schema; wie in der Artikelübersicht des Ext-JS-Backends ist jede Zeile eine Variante, `filter[mainVariant]=true` zeigt nur Hauptvarianten (einfache Artikel und Standardvarianten). Felder: `id` (Variante), `articleId`, `number`, `name`, `additionalText` (Variantentext; bei Varianten eines Konfigurator-Artikels ohne eigenen Text die Namen ihrer Optionen in der Reihenfolge der Gruppen, ohne Übersetzung), `supplier` (`id`, `name`), `active` (Artikel), `variantActive`, `mainVariant`, `price` und `pseudoPrice` (Brutto der Kundengruppe `EK` ab Menge 1, wie die Spalte „Preis“ dort; ohne Preis `null`), `tax` (`id`, `name`, `rate`), `inStock`, `stockMin`, `lastStock` (Abverkauf der Variante), `highlight`, `ean`, `supplierNumber`, `added` und `releaseDate` (`YYYY-MM-DD`), `changed` (ISO 8601) sowie für die Info-Spalte `configurator`, `hasImage`, `hasCategory`. Standardsortierung `number`.

- Suche (`q`) in Artikelname, Artikelnummer und Hersteller, wie die Schnellsuche dort.
- Filter: die Spalten des Schemas, dazu `categoryId` (`eq`, `in`; Kategorie mit Unterkategorien, über `s_articles_categories_ro`), `priceGroup` (`eq`, `in`; Varianten mit Preisen dieser Kundengruppen, z. B. Händlerpreise), `hasImage`, `hasCategory`, `hasBlockPrices` (Staffelpreise), `belowStockMin` (Bestand unter dem Lagermindestbestand) und `configurator`. Damit lassen sich die mitgelieferten Filter des Ext-JS-Moduls nachbilden, z. B. „Abverkauf, nicht auf Lager“ mit `filter[lastStock]=true&filter[inStock][lte]=0`, „Ohne Kategorie“ mit `filter[hasCategory]=false&filter[mainVariant]=true`.
- Erweiterter Filter (C3c12): `conditions` mit einem Baum des Filterbaukastens als JSON (siehe `GET /v1/articles/filter-fields`), zusätzlich zu Filtern und Suche, z. B. `conditions={"match":"any","conditions":[{"field":"price","operator":"lt","value":10,"parameter":"EK"},{"field":"inStock","operator":"lte","value":0}]}`. Ungültiges JSON `400`, ungültige Bedingungen `422` mit Feldern wie `conditions.conditions.0.field`. Die Abfragesprache und die gespeicherten Filter des Ext-JS-Moduls gibt es in der Admin-API nicht.

## `GET /v1/articles/schema` – Spalten der Artikelliste

Angemeldet, Recht `articlelist` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

## `GET /v1/articles/filter-options` – Auswahl für die Filter der Artikelliste

Angemeldet, Recht `articlelist` / `read`. `suppliers` (`id`, `name`), `taxes` (`id`, `name`, `rate`) und `customerGroups` (`key`, `name`). Gefiltert wird mit `filter[supplierId]`, `filter[taxId]` und `filter[priceGroup]`. `canMassEdit`: Benutzer darf die Massenbearbeitung ausführen (`articlelist` / `doMultiEdit` und `article` / `save`); ohne das blendet die Oberfläche sie aus, `canManageRuns`: Benutzer darf Läufe wiederherstellen und löschen (`articlelist` / `doBackup`); damit bleibt „Läufe“ erreichbar. Die Endpunkte prüfen weiter selbst.

## `GET /v1/articles/category-options` – Kategorien für den Filter suchen

Angemeldet, Recht `articlelist` / `read`. Pflicht `q` (1 bis 100 Zeichen). Bis zu 50 Kategorien, deren Name `q` enthält, nach Name sortiert, je mit `id`, `name`, `active` und `path` (Namen der übergeordneten Kategorien von oben, ohne die Wurzel). Ersetzt den Kategoriebaum des Ext-JS-Moduls.

## `GET /v1/articles/form-options` – Auswahl und Einstellungen für die Artikelseite

Angemeldet, Recht `article` / `read`. `suppliers` (`id`, `name`), `taxes` (`id`, `name`, `rate`), `customerGroups` (`key`, `name`, `taxInput`, `requiresPrices`; nach ID wie die Preis-Reiter des Ext-JS-Moduls, `EK` zuerst), `priceGroups` (`id`, `name`), `units` (`id`, `unit`, `name`), `templates` (`value`, `label`; Einstellung „Artikel > Detailseite > Verfügbare Templates“), `numberSuggestion` (nächste Nummer des Nummernkreises mit Präfix aus den Grundeinstellungen oder `null`), `attributes` (Freitextfelder von `s_articles_attributes` wie bei `GET /v1/attributes/{table}`) und `classicModuleId` (Menüeintrag des klassischen Artikelmoduls für Varianten, Bilder, Kategorien und die übrigen Reiter, sonst `null`).

- `taxInput`: Preise dieser Kundengruppe werden brutto eingegeben und gezeigt, gespeichert wird netto (wie im Ext-JS-Backend).
- `requiresPrices`: Kundengruppen der Shops. Ihre Preise gelten für Kunden anderer Gruppen ohne eigene Preise (Ausweich-Kundengruppe), deshalb sind sie Pflicht.

## `GET /v1/articles/number-check` – Artikelnummer prüfen

Angemeldet, Recht `article` / `read`. `?number=NV10001&variantId=12`. Prüft wie das Ext-JS-Formular während der Eingabe: Muster des Kerns (Parameter `shopware.product.orderNumberRegex`, Standard Buchstaben, Ziffern, `-`, `_` und `.`) und eindeutig über alle Varianten; `variantId` ist die Variante, die ihre Nummer behalten darf. Antwort `{"valid": false, "code": "taken"}`; Codes `required`, `length`, `format`, `taken`. Beim Speichern wird dasselbe geprüft.

## `GET /v1/articles/{id}` – Artikel

Angemeldet, Recht `article` / `read`. Stammdaten des Artikels (`name`, `supplierId`, `supplierName`, `taxId`, `taxRate`, `active`, `highlight`, `description`, `descriptionLong` (HTML), `keywords`, `metaTitle`, `added`, `pseudoSales`, `notification`, `template`, `priceGroupId`, `priceGroupActive`, `hiddenForCustomerGroups` (Kundengruppen-Schlüssel), `configurator`, `variantCount`), die Hauptvariante `mainVariant` (`id`, `number`, `additionalText`, `inStock`, `stockMin`, `lastStock`, `shippingTime`, `releaseDate`, `weight`, `width`, `height`, `length`, `ean`, `supplierNumber`, `purchasePrice`, `unitId`, `purchaseUnit`, `referenceUnit`, `packUnit`, `minPurchase`, `purchaseSteps`, `maxPurchase`, `shippingFree`), `prices`, `attributes` (Freitextfelder der Hauptvariante), `canSave` und `changed` (`YYYY-MM-DD HH:MM:SS`, zum Speichern nötig). `404` bei unbekannter ID.

- `prices`: alle Preiszeilen aller Kundengruppen mit `customerGroupKey`, `from`, `to` (`null` für „beliebig“), `price`, `pseudoPrice` (Streichpreis), `percent` (Rabatt in Prozent) und `regulationPrice` (Preis „vorher“). Beträge so, wie die Kundengruppe sie eingibt: brutto bei `taxInput`, sonst netto. Fehlende Beträge sind `null` (gespeichert als 0).
- `priceWarnings`: Hinweise, keine Fehler: Staffeln, deren Preis nicht unter dem der Staffel davor liegt, mit `customerGroupKey`, `from`, `previousFrom` und `code: not_lower`. Gespeichert wird trotzdem (Entscheidung vom 19.12.2026; das Ext-JS-Raster ließ solche Preise nicht zu).

## `PUT /v1/articles/{id}` – Artikel ändern

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie beim Lesen; nur gesendete Felder ändern sich. `mainVariant` enthält nur die Felder der Hauptvariante (ohne `id`). Pflicht ist `changed` mit dem Wert des letzten Lesens: Wurde der Artikel inzwischen gespeichert, antwortet der Server mit `409` (`code: changed`, aktuelles `changed`), außer bei `"force": true`. Jedes Speichern setzt den Änderungszeitpunkt, auch wenn sich nur Preise, Hauptvariante oder Freitextfelder ändern. Antwort wie `GET /v1/articles/{id}`.

- Gespeichert wird über die Artikel-Ressource der REST-API (`Shopware\Components\Api\Resource\Article`), damit Ereignisse der Modelle, Cache, Preishistorie, Suche, SEO und Plugins wie beim Ext-JS-Backend und der REST-API laufen.
- `supplierName` statt `supplierId` legt einen Hersteller an, wenn es keinen mit diesem Namen gibt. `priceGroupId: null` und `unitId: null` entfernen die Zuordnung.
- `active` gilt auch für die Hauptvariante, `mainVariant.lastStock` auch für den Artikel – wie das Formular des Ext-JS-Moduls.
- `descriptionLong` wird als HTML so gespeichert, wie es kommt (wie im Ext-JS-Backend; Inhalt nur für Benutzer mit `article` / `save`).
- `prices` ersetzt die Preise aller Kundengruppen: Kundengruppen, die fehlen, verlieren ihre Preise. Je Kundengruppe beginnen die Zeilen bei Menge 1 und steigen (`from`); `to` ergibt sich aus der nächsten Zeile und wird beim Speichern nicht gelesen. `price` muss größer als 0 sein, `percent` höchstens 100. Gespeicherte Zeilen mit gleicher Kundengruppe und gleichem `from` bleiben erhalten und werden nur geändert, wenn sich ein Betrag (auf zwei Stellen gerundet) ändert – so sieht die Preishistorie (R7) eine Preisänderung und keinen neuen Preis.
- `422` mit `errors` je Feld (`mainVariant.<Feld>`, `prices.<Index>.<Feld>`, `prices.<Kundengruppe>`, `attributes.<Feld>`); Codes `required`, `type`, `length`, `min`, `max`, `option`, `format`, `taken` (Artikelnummer vergeben), `first` (erste Staffel nicht ab 1), `order` (Mengen steigen nicht), `unknown`.
- `409` mit `code: main_variant_missing`, wenn der Artikel keine Hauptvariante hat.

## `POST /v1/articles` – Artikel anlegen

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `PUT /v1/articles/{id}` ohne `changed`; Pflicht sind `name`, `taxId`, `supplierId` oder `supplierName`, `mainVariant.number` und `prices` (mindestens für die Kundengruppen mit `requiresPrices`). `added` ist ohne Angabe heute. Ist die Artikelnummer der Vorschlag aus `numberSuggestion`, rückt der Nummernkreis weiter (wie im Ext-JS-Backend; er geht nie zurück). Antwort `201` wie `GET /v1/articles/{id}`.

## `POST /v1/articles/{id}/duplicate` – Artikel duplizieren

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Optional `{"number": "NV10002"}`, sonst die nächste Nummer des Nummernkreises. Wie „Duplizieren“ im Ext-JS-Backend: Name mit „-Copy“, Hauptvariante mit Preisen und Freitextfeldern (auch übersetzt), Kategorien, ausgeschlossene Kundengruppen, Zubehör, ähnliche Artikel, Eigenschaften, Bilder (dieselben Medien), Links, Downloads und Übersetzungen des Artikels. Gespeichert wird über die Artikel-Ressource. Artikel mit Varianten (C3c6) erhalten ein eigenes, nicht öffentliches Set mit denselben Gruppen, Optionen, Abhängigkeiten und Aufpreisen und, anders als im Ext-JS-Modul, eine Kopie aller Varianten (Felder, Preise, Optionen, Freitextfelder, Übersetzungen, Regeln der Variantenbilder). Variantennummern, die mit der Quell-Hauptnummer und einem Trennzeichen beginnen, erhalten statt dieses Teils die neue Hauptnummer (`SW10.1` → `SW20.1`), andere und belegte `{neue Hauptnummer}.{n}`. Mehr als 10.000 Varianten: `409` mit Code `too_many`. Antwort `201` mit der Kopie.

## `GET /v1/articles/{id}/price-history` – Preishistorie und niedrigster Preis (nur lesen)

Angemeldet, Recht `article` / `read`. Aus R7 (`s_nuevo5_price_history`) je Kundengruppe der Hauptvariante: `steps` (aktuelle Preisstaffeln mit `from`, `current` und `lowest`, dem niedrigsten Preis der letzten `periodDays` Tage nach § 11 PAngV, wie der Shop ihn ermittelt; `null`, solange die Historie kürzer ist) und `history` (neueste zuerst, höchstens 1000 Zeilen: `from`, `price`, `pseudoPrice`, `validFrom`, `validUntil` (`null` für den aktuellen Preis), `reduction`, `seed` für die Startzeile aus der Installation von R7). Beträge wie bei `prices` brutto bei `taxInput`. Bearbeiten lässt sich die Historie nicht.

## `GET /v1/articles/category-tree` – Kategoriebaum ebenenweise (Kategorien des Artikels)

Angemeldet, Recht `article` / `read`. Die Unterkategorien von `parent` (Standard `1`, die Wurzel) in der Reihenfolge der Kategorieverwaltung, je Antwort höchstens 200 (`total`, weitere mit `offset`), jeweils mit `id`, `name`, `active`, `blog` und `childCount`. So lädt der Baum der Artikelseite weitere Ebenen erst beim Aufklappen, auch bei sehr großen Bäumen. Unbekannte Kategorie `404`.

## `GET /v1/articles/category-search` – Kategorien suchen (Kategorien des Artikels)

Angemeldet, Recht `article` / `read`. `q` (1 bis 100 Zeichen): höchstens 50 Kategorien, deren Name `q` enthält, mit `path` (Namen der übergeordneten Kategorien von oben, ohne Wurzel), `pathIds` (deren IDs), `active`, `blog` und `childCount`.

## `GET /v1/articles/{id}/categories` – Kategorien und SEO-Kategorien eines Artikels

Angemeldet, Recht `article` / `read`. `categories` (zugeordnete Kategorien mit `path` und `pathIds`), `seoCategories` (`shopId`, `categoryId`), `shops` (alle Shops mit `mainId` und `categoryId`, der Hauptkategorie des Shops) und `changed` für das Speichern; `canSave` mit `article` / `save`.

## `PUT /v1/articles/{id}/categories` – Kategorien eines Artikels ersetzen

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"changed": "…", "categories": [5, 7], "seoCategories": [{"shopId": 1, "categoryId": 7}]}`: alle Kategorien, in denen der Artikel stehen soll (nicht die Wurzel), und je Shop höchstens eine SEO-Kategorie. Die SEO-Kategorie muss zugeordnet sein (`not_assigned`) und im Kategoriebaum des Shops liegen (`not_in_shop`); unbekannte Kategorien oder Shops `unknown`. `changed` wie bei `PUT /v1/articles/{id}` (`409` mit `code` `changed`, Überschreiben mit `force`). Gespeichert wird über die Artikel-Ressource und das Artikel-Modell; die Tabelle `s_articles_categories_ro` aktualisiert der Kern selbst. Antwort wie `GET`.

## `GET /v1/articles/{id}/images` – Bilder eines Artikels

Angemeldet, Recht `article` / `read`. `images` in der Reihenfolge des Shops mit `id`, `mediaId`, `main` (Hauptbild), `position`, `description` (Alternativtext im Shop), `name`, `extension`, `width`, `height`, `url` (öffentliche Adresse), `path` und `previewPath` (Vorschau 140 × 140; beide nur bei lokaler Medienablage, relativ zur Installation), `mappings` (Regeln für Varianten: je Regel die Optionen, die eine Variante alle haben muss) und `variantImages`. `imageWarnings` nennt Bilder ohne Alternativtext (`{"imageId": 4, "code": "missing_alt"}`) – ein Hinweis für die Barrierefreiheit des Shops, kein Fehler. Dazu `configurator`, `configuratorGroups` (Gruppen und Optionen für die Regeln), `canSave`, `canSelectMedia` (`mediamanager` / `read`) und `canUpload` (`mediamanager` / `upload`).

## `PUT /v1/articles/{id}/images` – Bilder eines Artikels ersetzen

Angemeldet, Recht `article` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"changed": "…", "images": [{"id": 4, "main": true, "description": "Flasche von vorn"}, {"mediaId": 17, "description": ""}]}`: alle Bilder in der Reihenfolge des Shops, vorhandene mit `id`, neue mit der `mediaId` eines Bildes der Medienverwaltung (`not_image` bei anderen Medienarten, `duplicate`, wenn der Artikel es schon hat). Höchstens ein `main`; ohne Angabe wird das erste Bild Hauptbild. Nicht gesendete Bilder werden vom Artikel entfernt, das Medium bleibt in der Medienverwaltung. `description` höchstens 255 Zeichen; ein fehlender Alternativtext verhindert das Speichern nicht. `mappings` (nur bei Artikeln mit Varianten, sonst `no_configurator`) ersetzt die Regeln eines Bildes, z. B. `[[12], [15, 21]]`: Varianten mit Option 12 oder mit den Optionen 15 und 21; höchstens eine Option je Gruppe (`same_group`); die Variantenbilder entstehen neu. Ohne `mappings` bleiben die Regeln unverändert. `changed` wie bei `PUT /v1/articles/{id}`. Antwort wie `GET`.

## `GET /v1/articles/media` – Bilder der Medienverwaltung zur Auswahl

Angemeldet, Recht `mediamanager` / `read`. Medien der Art „Bild“, neueste zuerst, mit `q` (Suche im Namen), `albumId` (ein Album; `-1` ist das Album „Artikel“), `limit` (bis 100, Standard 50) und `page`. Antwort `{"data": [...], "meta": {...}, "albums": [...]}`; jedes Medium mit `mediaId`, `name`, `description`, `extension`, `fileSize`, `width`, `height`, `albumId`, `album`, `created`, `url`, `path` und `previewPath` wie bei den Bildern des Artikels, dazu `type` (Art der Medienverwaltung, z. B. `IMAGE`, `PDF`) und `file` (gespeicherter Pfad wie `media/pdf/anleitung.pdf`; diesen Wert erwarten Downloads und Garantie-Label, C3c8/C3c9). Mit `type=any` (C3c8) Dateien jeder Art außer dem Papierkorb (Album `-13`), für die Downloads eines Artikels.

## `POST /v1/articles/media` – Bild in das Album „Artikel“ hochladen

Angemeldet, Recht `mediamanager` / `upload`; mit Sitzung zusätzlich `X-CSRF-Token`. Die Datei als `multipart/form-data` im Feld `file`. Es gelten die Prüfungen der Medienverwaltung des Kerns: erlaubte Dateiarten und gesperrte Endungen (`422` mit Feldfehler `extension`) und das Upload-Limit von PHP (`413`). Angenommen werden nur Bilder (`not_image`, z. B. für SVG oder PDF). Der Inhalt muss zur Endung passen (PHP-Erweiterung fileinfo; sonst `422` mit Feldfehler `content_type`): Bilder jpg, png, gif, webp, avif, bmp, tif; andere Bildendungen werden abgewiesen. Bei `purpose=download` werden diese sowie pdf und zip geprüft, andere Arten nur auf PHP-Inhalt. Die Vorschaubilder erzeugt der Kern mit den Größen des Albums. Antwort `201` mit dem Medium wie bei `GET /v1/articles/media`; dem Artikel zugeordnet wird es erst mit `PUT /v1/articles/{id}/images`. Mit dem Feld `purpose=download` (C3c8) landet die Datei im Album „Dateien“ (`-6`) und darf jede vom Kern erlaubte Art haben; zugeordnet wird sie über `file` mit `PUT /v1/articles/{id}/cross-selling`. Ohne `purpose` oder mit `image` wie oben.

## `DELETE /v1/articles/{id}` – Artikel löschen

Angemeldet, Recht `article` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht den Artikel mit allen Varianten über die Artikel-Ressource der REST-API (Preise, Übersetzungen und die übrigen Daten des Artikels mit), wie das Löschen einer Hauptvariante in der Artikelübersicht. Antwort `204`, `404` bei unbekannter ID.

## `POST /v1/articles/delete` – Zeilen der Artikelliste löschen

Angemeldet, Recht `article` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"variantIds": [1, 2]}`, bis zu 100 Varianten-IDs. Wie „Markierte löschen“ in der Artikelübersicht: Eine Hauptvariante löscht ihren Artikel mit allen Varianten, jede andere Variante nur sich selbst (Varianten-Ressource der REST-API). Antwort `{"deletedArticles": [...], "deletedVariants": [...], "notFound": [...]}`; Varianten, deren Artikel in derselben Anfrage gelöscht wird, erscheinen nicht noch einmal. Unbekannte IDs sind kein Fehler.

## Eigenschaften, Cross-Selling, Links, Downloads und rechtliche Angaben (C3c7 bis C3c9)

Gemeinsam für die schreibenden Endpunkte dieses Abschnitts: Recht `article` / `save`, mit Sitzung zusätzlich `X-CSRF-Token`; Pflicht ist `changed` wie bei `PUT /v1/articles/{id}` (`409` mit `code: changed`, außer bei `"force": true`). Jedes Speichern setzt den Änderungszeitpunkt des Artikels; die Antwort enthält das neue `changed`. Gespeichert wird über die Artikel-Ressource der REST-API. `422` mit `errors` je Feld.

## `GET /v1/articles/property-groups` – Eigenschaftengruppen

Angemeldet, Recht `article` / `read`. `groups` (Eigenschaftengruppen, im Ext-JS-Modul „Set“) nach Position mit `id`, `name`, `sortMode` (`0` alphanumerisch, `1` numerisch, `3` nach Position, wie der Shop die Werte sortiert) und `options` (Eigenschaften der Gruppe in der Reihenfolge der Gruppe: `id`, `name`, `filterable`).

## `GET /v1/articles/property-values` – Werte einer Eigenschaft

Angemeldet, Recht `article` / `read`. `?optionId=4&groupId=1&q=rot&limit=50`. Werte der Eigenschaft `optionId`, deren Text `q` enthält, sortiert wie im Shop nach dem `sortMode` der Gruppe `groupId`. Antwort `{"data": [{"id": 12, "value": "rot"}], "total": 1}`; `limit` 1 bis 200, Standard 50.

## `GET /v1/articles/{id}/properties` – Eigenschaften eines Artikels

Angemeldet, Recht `article` / `read`. `groupId` (zugeordnete Gruppe oder `null`), `values` (zugeordnete Werte mit `id`, `optionId`, `value`, je Eigenschaft sortiert wie im Shop), `canSave`, `changed`.

## `PUT /v1/articles/{id}/properties` – Eigenschaften ändern

`{"changed": "…", "groupId": 1, "values": [{"optionId": 4, "id": 12}, {"optionId": 5, "value": "Baumwolle"}]}`. `values` ersetzt alle Werte; ein Eintrag mit `value` statt `id` nimmt den vorhandenen Wert der Eigenschaft mit diesem Text oder legt ihn an (wie „Neuen Wert anlegen“ im Ext-JS-Modul, hier erst beim Speichern). `groupId: null` entfernt Gruppe und Werte. Codes: `required`, `type`, `too_long` (über 255 Zeichen), `not_found` (Gruppe oder Wert), `not_in_group` (Eigenschaft gehört nicht zur Gruppe), `no_group` (Werte ohne Gruppe), `too_many` (über 1000 Werte), `unknown`. Antwort wie `GET`.

## `GET /v1/articles/{id}/cross-selling` – Cross-Selling, Links und Downloads

Angemeldet, Recht `article` / `read`. `accessories` (Zubehör) und `similar` (ähnliche Artikel) mit `id`, `number`, `name`, `active` und `mutual` (der andere Artikel hat diesen Artikel ebenfalls zugeordnet), `streams` (Product Streams mit `id`, `name`, `description`), `links` (`id`, `name`, `link`, `newWindow`, `webLink`: `false` bei älteren Links mit anderem Schema als `http`/`https`), `downloads` (`id`, `name`, `file`, `url`), `canSave`, `canSearchMedia` (Recht `mediamanager` / `read`), `canUploadMedia` (`mediamanager` / `upload`), `changed`.

## `PUT /v1/articles/{id}/cross-selling` – Cross-Selling, Links und Downloads ändern

Jeder gesendete Teil ersetzt seine Liste: `accessories` und `similar` (`[{"id": 7, "mutual": true}]`), `streams` (`[{"id": 3}]`), `links` (`[{"id": 1, "name": "Hersteller", "link": "https://…", "newWindow": true}]`, ohne `id` neu) und `downloads` (`[{"id": 2, "name": "Anleitung", "file": "media/pdf/anleitung.pdf"}]`, ohne `id` neu).

- `mutual: true` ordnet den anderen Artikel ebenfalls zu (wie „Gegenseitig zuordnen“ im Ext-JS-Modul); `mutual: false` bei einem Eintrag, der bleibt, entfernt diese Zuordnung beim anderen Artikel. Ein entfernter Eintrag lässt die Zuordnung des anderen Artikels unverändert (wie dort).
- Links nur mit `http` oder `https` (Code `web_link`; Entscheidung vom 19.12.2026). `javascript:`, `data:` und relative Pfade werden abgelehnt.
- Downloads: Ein neuer oder geänderter Download muss eine Datei der Medienverwaltung nennen (Suche mit `GET /v1/articles/media?type=any`, Upload mit `POST /v1/articles/media` und `purpose=download`, siehe C3c5; dort zählt `file`); unveränderte Downloads bleiben, wie sie sind. Ohne Namen gilt der Name der Datei.
- Codes: `required`, `type`, `too_long`, `too_many` (über 500), `not_found`, `self` (der Artikel selbst), `web_link`, `unknown`.

## `GET /v1/articles/{id}/cross-selling/article-options` – Artikel für Zubehör und ähnliche Artikel suchen

Angemeldet, Recht `article` / `read`. `?q=SW100&limit=20`. Artikel, deren Nummer (Hauptvariante) oder Name `q` enthält, ohne den Artikel selbst; genaue Nummer zuerst. `data` mit `id`, `number`, `name`, `active`; ohne `q` leer. `limit` 1 bis 50.

## `GET /v1/articles/cross-selling/stream-options` – Product Streams suchen

Angemeldet, Recht `article` / `read`. `?q=Sommer&limit=20`. Product Streams nach Name, `data` mit `id`, `name`, `description`.

## `GET /v1/articles/{id}/legal` – Rechtliche Angaben

Angemeldet, Recht `article` / `read`. `values` der Hauptvariante: `identifier` (Produktkennung, GPSR Art. 19 Buchst. c), `warnings` (Warn- und Sicherheitshinweise, Buchst. d), `guaranteeYears` (Haltbarkeitsgarantie in Jahren), `guaranteeLabel` (Bildpfad des Garantie-Labels), dazu `guaranteeLabelUrl`, `hints` (`label_without_years`, `years_without_label`), `manufacturer` (`id`, `name` und die Angaben am Hersteller: `tradeName` (Name, Handelsname oder Handelsmarke; leer = `name`), `address`, `email`, `outsideEu`, `responsibleName`, `responsibleAddress`, `responsibleEmail`; `null` ohne Hersteller), `missing` (fehlende Pflichtangaben wie bei `GET /v1/legal/gpsr/articles`, hier auch für inaktive Artikel), `settings` (`gpsrActive`, `guaranteeLabelActive`: Anzeige im Shop eingeschaltet), `manufacturerModuleId` (Menüeintrag des Herstellermoduls im klassischen Backend; die Oberfläche nutzt ihn nicht mehr), `canSave`, `canSearchMedia`, `canUploadMedia` (wie beim Cross-Selling), `changed`.

## `PUT /v1/articles/{id}/legal` – Rechtliche Angaben ändern

Gesendete Felder von `values` ändern sich, `null` oder `""` leert ein Feld. `guaranteeYears` wie `5`, `3,5` oder `3.5` (Code `years_format`); 2 oder weniger wird gespeichert und in `warnings` gemeldet (`[{"field": "guaranteeYears", "code": "years_min"}]`, auch bei `GET`), weil die gesetzliche Gewährleistung schon 2 Jahre beträgt; `guaranteeLabel` muss ein Bild der Medienverwaltung sein (`not_found`, `image`); Längen `too_long`. Fehlende Herstellerangaben verhindern das Speichern nicht. Die Herstellerangaben selbst werden am Hersteller gepflegt ([`PUT /v1/manufacturers/{id}`](./manufacturers.md)). Antwort wie `GET`.

## `GET /v1/articles/{id}/translations` – Übersetzungen: Shops und Felder

Angemeldet, Recht `article` / `read` (C3c10). `shops`: alle Shops außer dem Standard-Shop (dessen Texte sind das Original), Hauptshops zuerst, danach ihre Sprachshops, je mit `id`, `name`, `locale`, `mainId`, `fallbackId` und `fallbackName` (Ersatz-Shop für fehlende Übersetzungen), `active` und `translated` (es gibt eine Übersetzung des Artikels). `attributes`: die Freitextfelder von `s_articles_attributes`, die als übersetzbar markiert sind und Text enthalten (Feldbeschreibung wie `GET /v1/attributes/{table}`). Dazu `configurator` (Artikel mit Varianten), `variants` (Zahl der Varianten ohne Hauptvariante), `canSave`, `changed`.

## `GET /v1/articles/{id}/translations/{shopId}` – Übersetzung für einen Shop

`values` mit den Feldern `name`, `description` (Kurzbeschreibung, im Shop Meta-Beschreibung), `descriptionLong` (HTML), `keywords`, `metaTitle`, `additionalText`, `packUnit`, `shippingTime` (die letzten drei für die Hauptvariante), `attributes` (je übersetzbarem Freitextfeld), `links` und `downloads` (`id` und Bezeichnung), `images` (Bilder des Artikels in der Reihenfolge des Shops mit `id`, `file`, `main` und dem Titel, Übersetzungstyp `articleimage`); jedes Feld mit `original` und `value` (`null` = nicht übersetzt, der Shop zeigt das Original oder die Übersetzung des Ersatz-Shops). Unbekannter Shop oder Standard-Shop: `404`.

## `PUT /v1/articles/{id}/translations/{shopId}` – Übersetzung ändern

Recht `article` / `save`, mit `changed` wie `PUT /v1/articles/{id}` (`409` mit `code` `changed`, außer mit `force`). `values` und `attributes` als Objekt (Feldname → Text), `links`, `downloads` und `images` (Bild-Titel) als Liste `[{"id": …, "value": …}]`. Nur gesendete Felder ändern sich; `null` oder `""` entfernt die Übersetzung eines Felds. Andere Inhalte der gespeicherten Übersetzung (zum Beispiel von Plugins) bleiben erhalten. Gespeichert über die Übersetzungskomponente des Kerns (wie das Übersetzungsfenster des klassischen Moduls, mit der Suchtabelle `s_articles_translations`); die Zeit der Änderung des Artikels wird gesetzt. Fehlercodes `unknown`, `type`, `too_long`, `characters` (Zeichen wie Emojis), `not_found`. Antwort wie `GET`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -X PUT -H "X-CSRF-Token: $CSRF" -H "Origin: https://shop.example" -H "Content-Type: application/json" \
  -d '{"changed":"2026-12-19 10:00:00","values":{"name":"Sun hat","metaTitle":null}}' \
  https://shop.example/admin-api/v1/articles/42/translations/2
```

## `GET /v1/articles/{id}/translations/{shopId}/variants` – Variantentexte eines Shops

Listen-Schema (`limit`, `page`, `sort` nach `id`, `number`, `additionalText`, Suche `q` in Nummer und Zusatztext), ohne Hauptvariante (ihre Texte stehen in der Übersetzung des Artikels). Je Variante `id`, `number`, `optionText`, `fields` (`additionalText`, `packUnit`, `shippingTime`, je mit `original` und `value`) und `attributes` (die übersetzbaren Freitextfelder aus `GET …/translations` mit dem Wert der Variante als `original`, gespeichert in der Übersetzung der Variante wie im Variantenfenster des klassischen Moduls).

## `PUT /v1/articles/{id}/translations/{shopId}/variants` – Variantentexte ändern

Recht `article` / `save`, mit `changed`. `variants`: höchstens 100 Einträge `{"id": …, "values": {…}, "attributes": {…}}` mit Varianten des Artikels außer der Hauptvariante (sonst `not_found`); Regeln wie beim Artikel. Antwort `changed` und `saved` (Zahl der Varianten).

## `GET /v1/articles/{id}/translations/{shopId}/configurator` – Konfigurator-Gruppen und -Optionen eines Shops

Recht `article` / `read`. `groups`: die Gruppen des Konfigurators des Artikels in der Reihenfolge des Shops, je mit `id`, `articles` (Zahl der Artikel, die die Gruppe nutzen), `fields` (`name`, `description`, je mit `original` und `value`) und `options` (nur die Optionen des Artikels, je `id` und `fields.name`). Gruppen und Optionen gelten für alle Artikel: Eine Übersetzung ändert sie in jedem Artikel, der sie nutzt (Übersetzungstypen `configuratorgroup` und `configuratoroption` wie im Konfigurator des klassischen Moduls). Ohne Konfigurator ist `groups` leer. Dazu `changed`, `shopId`, `canSave`.

## `PUT /v1/articles/{id}/translations/{shopId}/configurator` – Konfigurator-Übersetzungen ändern

Recht `article` / `save` (wie das Bearbeiten der Gruppen im Konfigurator), mit `changed`. `groups` `[{"id": …, "values": {"name": …, "description": …}}]` und `options` `[{"id": …, "values": {"name": …}}]`, je höchstens 1000, nur Gruppen und Optionen des Artikels (sonst `not_found`); Regeln wie beim Artikel, andere Inhalte der gespeicherten Übersetzung bleiben. Die Zeit der Änderung des Artikels wird gesetzt; den Cache anderer Artikel mit diesen Gruppen leert das Speichern wie im klassischen Modul nicht. Antwort wie `GET`.

## `GET /v1/articles/{id}/seo` – SEO-Adressen und Meta-Angaben je Shop

Recht `article` / `read`. Je aktivem Shop (Standard-Shop zuerst): `id`, `name`, `default`, `mainId`, `locale`, `fallbackName`, `inShop` (der Artikel ist einer Kategorie des Shops zugeordnet; sonst zeigt der Shop die Fehlerseite), `urls` (höchstens 10 SEO-Adressen aus `s_core_rewrite_urls`, die gültige mit `main` zuerst, je mit `path` und vollständiger `url`; nur lesen, erzeugt werden sie wie bisher von der SEO-Aktualisierung des Kerns) und `texts` (`name`, `metaTitle`, `description`, `keywords`, je mit `value` und `source`: `translation`, `fallback` oder `original`). Dazu `active` (Artikel aktiv) und `canPreview`.

## `POST /v1/articles/{id}/preview` – Vorschau im Shop

Recht `article` / `read`, nur mit Sitzung und `X-CSRF-Token` (mit Zugangsschlüssel `403`). Body `{"shopId": …}` (aktiver Shop, sonst `422` mit `not_found`) oder `{}` für den Standard-Shop. Antwort `url` (`{Shop-URL}/articlepreview?articleId=…&token=…&__shop=…`), `expiresIn` (60 Sekunden), `shop` (`id`, `name`), `active`, `inShop`. Der Link gilt einmal und nur für diesen Artikel und Shop; gespeichert wird nur der SHA-256-Hash des Tokens mit Backend-Benutzer, Artikel und Shop. Beim Einlösen prüft der Shop erneut, ob der Benutzer aktiv ist und das Recht hat. Jeder Schritt (Link ausgegeben, gezeigt, abgewiesen mit Grund) steht im Backend-Log (`s_core_log`, Schlüssel `Article preview`, mit Artikel, Shop und Backend-Benutzer, nie dem Token) und im Core-Log. Aktive Artikel: Weiterleitung auf die Artikelseite. Inaktive Artikel: Der Shop zeigt die Seite nur in dieser einen Antwort (nicht zwischengespeichert, `noindex`), mit der Hauptvariante, auch wenn sie inaktiv ist (das Backend setzt „Aktiv“ des Artikels auch an ihr); andere inaktive Artikel oder Varianten bleiben verborgen. Niemand wird angemeldet. Ungültiger Link: `403`.

## `GET /v1/articles/{id}/esd` – Downloads (ESD) eines Artikels

Recht `article` / `read`. Wie der Reiter „ESD“ des Ext-JS-Artikelmoduls (C3c11): `esds` mit je `id`, `variant` (`id`, `number`, `text`, `main`), `file` (Name im ESD-Ordner oder `null`), `fileExists`, `hasSerials`, `added`, `serials` (`total`, `used`, `free`), `orders` (gekaufte Bestellpositionen) und `lowSerials` (höchstens so viele freie Seriennummern wie die Grundeinstellung `esdMinSerials`; dann schickt der Shop bei jedem Kauf die Mail `sNOSERIALS`). Dazu `candidates` (Varianten ohne ESD, höchstens 50, Suche mit `q` in Nummer und Zusatztext), `candidatesTotal`, `settings.minSerials` und `canSave`.

## `POST /v1/articles/{id}/esd` – Variante als Download anlegen

Recht `article` / `save`, mit `X-CSRF-Token`. `{"variantId": 123}`; die Variante muss zum Artikel gehören (`422`, `not_found`), je Variante ein Download (`409`, `code` `esd_exists`). Antwort `201` wie `GET` und zusätzlich `esdId`.

## `PUT /v1/articles/{id}/esd/{esdId}` – Datei und Seriennummern einstellen

Recht `article` / `save`. `file`: Name einer Datei im ESD-Ordner (`not_found`, `invalid`), `null` oder `""` für keine; `hasSerials`: `true`/`false`. Mit Seriennummern wird der Lagerbestand der Variante wie im Ext-JS-Modul auf die Zahl der freien Seriennummern gesetzt. Antwort wie `GET`.

## `DELETE /v1/articles/{id}/esd/{esdId}` – Download entfernen

Recht `article` / `save`. Entfernt den Download und seine freien Seriennummern; vergebene bleiben bei ihren Bestellungen. Haben Kunden den Download gekauft, verlieren sie ihn im Kundenkonto: dann nur mit `?force=1`, sonst `409` mit `code` `has_orders` und `orders`. Antwort wie `GET`.

## `GET /v1/articles/{id}/esd/{esdId}/serials` – Seriennummern

Recht `article` / `read` (Seriennummern sind vertraulich und erscheinen nur hier). Neueste zuerst, `page`, `limit` (1 bis 100, Standard 25), `state` (`free`, `used`), `q` (Seriennummer oder Bestellnummer). `items` mit `id`, `serialNumber`, `used`, `assignedAt` und `order` (`id`, `number`; die Kundin oder den Kunden nennt die Liste nicht). Dazu `total`, `counts` (`total`, `used`, `free`), `canSave` und `canOpenOrders` (`order` / `read`).

## `POST /v1/articles/{id}/esd/{esdId}/serials` – Seriennummern hinzufügen

Recht `article` / `save`. `{"serials": ["…", …]}`, höchstens 5.000. Jede wird getrimmt; leere und doppelte (ohne Unterschied der Groß- und Kleinschreibung) fallen weg, und schon vorhandene (bei irgendeinem Download, wie im Ext-JS-Modul) werden übergangen. Fehler je Eintrag (`serials.3`, Codes `too_long`, `type`, `invalid`) nennen nie die Seriennummer selbst. Antwort: `added`, `skipped`, `counts`. Seriennummern werden nicht protokolliert.

## `POST /v1/articles/{id}/esd/{esdId}/serials/delete` – Freie Seriennummern löschen

Recht `article` / `save`. `{"ids": [1, 2]}` (höchstens 500; vergebene ergeben `422` mit `used`, fremde `not_found`) oder `{"unused": true}` für alle freien. Antwort: `removed`, `counts`.

## `GET /v1/articles/esd-files` – Dateien im ESD-Ordner

Recht `article` / `read`. `files` mit `name`, `size` und `modified`. Der Ordner liegt im privaten Dateisystem des Kerns (Grundeinstellung `esdKey`), nicht im öffentlichen Web-Verzeichnis.

## `POST /v1/articles/esd-files` – Datei in den ESD-Ordner hochladen

Recht `article` / `save`, `multipart/form-data` mit `file` und `mode`: `fail` (Standard; vorhandener Name: `409` mit `code` `exists`), `rename` (`name-1.zip` usw.) oder `overwrite`. Gesperrt wie im Ext-JS-Modul: ausführbare Endungen (`php`, `phtml`, `cgi`, `pl`, `sh`, `com`, `bat`, `py`, `rb` …) und Dateien ohne Endung (`422`, `extension`); Plugins erweitern die Liste über das Ereignis `Shopware_Controllers_Backend_Article_UploadEsdFile_Filter_EsdFileUploadBlacklist`. Ungültige Namen: `name`. Upload-Limit von PHP: `413`. Antwort `201` mit `name` und `renamed`.

## `GET /v1/articles/esd-files/download` – Datei aus dem ESD-Ordner herunterladen

Recht `article` / `read`. `name` wie in der Liste; immer als Anhang (`application/octet-stream`). `400`, wenn `name` kein Dateiname ist, z. B. mit Ordner oder Steuerzeichen.

## `GET /v1/articles/{id}/statistic` – Umsatz und Verkäufe je Monat

Recht `article` / `read`. Wie der Reiter „Statistik“ des Ext-JS-Moduls: Bestellpositionen des Artikels (`modus` 0) ohne Bestellungen mit Status −1 und 4, nach Bestellzeit. `from`, `to` (`YYYY-MM-DD`, Standard die letzten zwölf Monate bis heute; höchstens 120 Monate, sonst `400`), optional `variantId`. `months` mit `month` (`YYYY-MM`), `gross`, `net`, `quantity` und `orders`, jeder Monat auch ohne Verkauf; dazu `total` und `currency` (Standardwährung). Brutto und netto werden aus dem Steuersatz der Position berechnet (Netto- und steuerfreie Bestellungen speichern Nettopreise) und mit dem Faktor der Bestellung in die Standardwährung umgerechnet; das Ext-JS-Modul addierte die gespeicherten Preise ohne Umrechnung.
