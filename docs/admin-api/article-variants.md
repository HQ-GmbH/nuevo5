# Admin-API: Varianten und Konfigurator

Modul `article-variants` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/article-variants.yaml`](./openapi/article-variants.yaml).

Alle Endpunkte mit Sitzung und schreibender Methode zusätzlich mit `X-CSRF-Token`. Gruppen und Optionen gelten für alle Artikel; ihre Reihenfolge ist die globale Position des Shops (wie im Ext-JS-Modul). Gespeichert wird über die Doctrine-Modelle (Konfigurator) und die Varianten- bzw. Artikel-Ressource der REST-API (Varianten). Erzeugen, Löschen in Mengen, neue Nummern und „Stammdaten übernehmen“ laufen in Schritten (`offset`, `limit` bis 100); die Antwort nennt den nächsten `offset` und `finished`.

## `GET /v1/articles/configurator/groups` – Konfigurator-Gruppen

Angemeldet, Recht `article` / `read`. `{"groups": [{"id", "name", "description", "position", "options": [{"id", "groupId", "name", "position"}]}]}`.

## `POST /v1/articles/configurator/groups` – Gruppe anlegen

Angemeldet, Recht `article` / `save`. `{"name": "Farbe", "description": null}`; der Name darf noch nicht vorkommen (`422`, `code: taken`). Antwort `201` mit der Gruppe.

## `PUT /v1/articles/configurator/groups/{id}` – Gruppe umbenennen

Angemeldet, Recht `article` / `save`. Felder wie beim Anlegen, nur die gesendeten ändern sich. Die Änderung gilt für alle Artikel.

## `DELETE /v1/articles/configurator/groups/{id}` – Gruppe löschen

Angemeldet, Recht `article` / `delete`. Nur unbenutzte Gruppen: Nutzen Varianten oder Konfigurator-Sets sie, antwortet die API `409` (`code: in_use`, `numbers` mit bis zu zehn Variantennummern, `sets`). Antwort `204`.

## `POST /v1/articles/configurator/groups/{id}/options` – Option anlegen

Angemeldet, Recht `article` / `save`. `{"name": "Rot"}`; der Name darf in der Gruppe noch nicht vorkommen. Antwort `201` mit der Option.

## `PUT /v1/articles/configurator/options/{id}` – Option umbenennen

Angemeldet, Recht `article` / `save`. `{"name": "Dunkelrot"}`; gilt für alle Artikel.

## `DELETE /v1/articles/configurator/options/{id}` – Option löschen

Angemeldet, Recht `article` / `delete`. Wie beim Löschen einer Gruppe nur unbenutzte Optionen (`409`, `code: in_use`). Antwort `204`.

## `GET /v1/articles/configurator/sets` – Gespeicherte Konfiguratoren

Angemeldet, Recht `article` / `read`. Öffentliche Sets („Konfigurator speichern“) mit `id`, `name`, `type` und den Gruppen und Optionen.

## `GET /v1/articles/{id}/configurator` – Konfigurator eines Artikels

Angemeldet, Recht `article` / `read`. `set` (`null` ohne Konfigurator; sonst `id`, `name`, `type` 0 Standard, 1 Auswahl, 2 Bild, `public`), `groups` (ausgewählte Gruppen und Optionen in ihrer Reihenfolge), `dependencies` (`parentId`, `childId`: Kombinationen mit beiden Optionen werden nicht erzeugt), `priceVariations` (`options`, `variation`, `isGross`: Aufpreis für Varianten mit allen genannten Optionen), `taxRate`, `mainVariantId`, `variantCount`, `canSave`, `canDelete`.

## `PUT /v1/articles/{id}/configurator` – Konfigurator speichern

Angemeldet, Recht `article` / `save`. Nur gesendete Felder ändern sich: `type`, `name`, `public` (als gespeicherten Konfigurator anbieten), `groups` (`[{"id": 5, "options": [11, 12]}]`, bis 20 Gruppen; die Reihenfolge der Liste ist die Reihenfolge im Shop), `dependencies` und `priceVariations` (bis je 500, nur ausgewählte Optionen; Regeln mit abgewählten Optionen fallen weg). Ohne Set legt die API eines an („Set-“ und die Nummer); ein Set, das mehrere Artikel nutzen, wird vorher kopiert. Varianten ändern sich nicht; sie entstehen mit `POST /v1/articles/{id}/variants/generate`. Fehler `422` mit `groups.0.options.1` usw. (`unknown`, `option`, `duplicate`, `empty`, `same`, `max`).

## `POST /v1/articles/{id}/configurator/load-set` – Gespeicherten Konfigurator laden

Angemeldet, Recht `article` / `save`. `{"setId": 3}` (öffentliches Set). Der Artikel erhält eine Kopie mit Gruppen, Optionen und Art (Name des Sets, „-“ und die Nummer, nicht öffentlich), ohne Abhängigkeiten und Aufpreise, wie im Ext-JS-Modul. Nur ohne Varianten außer der Hauptvariante (`409`, `code: variants_exist`).

## `GET /v1/articles/{id}/variants` – Varianten eines Artikels

Angemeldet, Recht `article` / `read`. Listenschema wie `GET /v1/articles` (`limit`, `page`, `sort`, `filter`, `q`); Spalten `id`, `number`, `additionalText`, `active`, `mainVariant`, `inStock`, `price`, `ean`, `weight`, `shippingTime`, Filter `optionId` (`eq`, `in`). Je Zeile außerdem `options` (Gruppe und Option), `optionText`, `pseudoPrice` und `priceRows`. `price` ist die erste Staffel der Kundengruppe „EK“ so, wie sie eingegeben wird (`meta.priceGroup`, `meta.taxInput`). Standardsortierung: Hauptvariante zuerst, dann nach ID.

## `GET /v1/articles/{id}/variants/generation` – Vorschau für das Erzeugen

Angemeldet, Recht `article` / `read`. `combinations` (Kreuzprodukt des gespeicherten Konfigurators), `excluded` (durch Abhängigkeiten ausgeschlossen), `existing` (schon vorhanden), `otherVariants`, `outdatedVariants` (Varianten mit Optionen außerhalb des Konfigurators), `mainVariantOutdated`, `confirmAbove` (250: darüber braucht der erste Schritt `confirmed`), `maxCombinations` (10.000: darüber lehnt die API ab) und `tooMany`.

## `POST /v1/articles/{id}/variants/generate` – Varianten erzeugen (ein Schritt)

Angemeldet, Recht `article` / `save`. `{"mode": "merge", "offset": 0, "limit": 50, "confirmed": true, "numberPattern": "{mainDetail.number}.{n}", "copy": {"stock": true, "settings": true, "basePrice": true, "purchasePrice": true, "attributes": true}}`. `replace` („Überschreiben“) verlangt einen Artikel ohne weitere Varianten (`409`, `code: variants_exist`; vorher mit `POST /v1/articles/{id}/variants/delete` und `scope: all` löschen); die erste Kombination erhält die Hauptvariante. `merge` („Zusammenführen“) erzeugt nur fehlende Kombinationen (`409` mit `outdated_variants` oder `main_variant_outdated`, wenn Varianten Optionen außerhalb des Konfigurators haben). Weitere Konflikte: `no_configurator`, `no_options`, `too_many`, `confirm`. Neue Varianten erhalten die Preise der Hauptvariante plus Aufpreise (netto, mindestens 0,01), sind aktiv und übernehmen die in `copy` gewählten Daten. Belegte Nummern werden übersprungen. Antwort `{"offset", "total", "finished", "created": [IDs], "mainVariant", "skipped", "errors"}`. Bilder je Variante entstehen nach den Bildregeln des Artikels (C3c5), wie nach dem Speichern der Bilder.

## `POST /v1/articles/{id}/variants/delete` – Varianten löschen

Angemeldet, Recht `article` / `delete`. `{"variantIds": [...]}` (bis 100) oder `{"scope": "all" | "outdated", "limit": 50}` für die nächsten Varianten; wiederholen, solange `remaining` größer 0 ist. Löscht über die Varianten-Ressource; die Hauptvariante nie (`refused`). Antwort `{"deleted", "notFound", "refused", "remaining"}`.

## `DELETE /v1/articles/{id}/variants/{variantId}` – Eine Variante löschen

Angemeldet, Recht `article` / `delete`. Über die Varianten-Ressource; die Hauptvariante antwortet `409` (`code: main_variant`). Anders als im Ext-JS-Modul bleiben ihre Optionen im Konfigurator. Antwort `204`.

## `GET /v1/articles/{id}/variants/{variantId}` – Eine Variante

Angemeldet, Recht `article` / `read`. Alle Felder einer Variante wie `mainVariant` in `GET /v1/articles/{id}`, dazu `active`, `options`, `prices` (alle Staffeln aller Kundengruppen), `priceWarnings`, `attributes`, `articleChanged` und `canSave`.

## `PUT /v1/articles/{id}/variants/{variantId}` – Variante ändern

Angemeldet, Recht `article` / `save`. Felder wie `mainVariant` bei `PUT /v1/articles/{id}` (gleiche Prüfungen, auch der Nummer), dazu `active`, `prices` (wie beim Artikel: vollständige Liste, Staffeln je Kundengruppe, Pflichtpreise, Hinweise bei nicht günstigeren Staffeln) und `attributes`. Die Hauptvariante speichert die API über die Artikel-Ressource und setzt die Änderungszeit des Artikels; Antwort wie `GET`.

## `POST /v1/articles/{id}/variants/batch` – Mehrere Varianten ändern

Angemeldet, Recht `article` / `save`. `{"variants": [{"id": 7, "inStock": 5, "active": false}]}`, bis 100 Zeilen; Felder `number`, `additionalText`, `active`, `inStock`, `stockMin`, `ean`, `weight`, `shippingTime`, `supplierNumber`, `purchasePrice`, `lastStock`, `shippingFree`. Erst werden alle Zeilen geprüft (Fehler `variants.0.number`); bei einem Fehler speichert die API nichts. Antwort `{"variants": [IDs], "articleChanged"}`.

## `POST /v1/articles/{id}/variants/{variantId}/main` – Hauptvariante festlegen

Angemeldet, Recht `article` / `save`. Wie „Standard“ im Variantenfenster des Ext-JS-Moduls: Die Arten der Varianten tauschen, der Artikel zeigt auf die neue Hauptvariante, die Übersetzungen werden getauscht und die Änderungszeit des Artikels gesetzt. Antwort `{"mainVariantId", "articleChanged"}`.

## `POST /v1/articles/{id}/variants/numbers` – Bestellnummern neu erzeugen (ein Schritt)

Angemeldet, Recht `article` / `save`. `{"pattern": "{mainDetail.number}.{n}", "offset": 0, "limit": 50}`; Befehle `{mainDetail.number}`, `{n}` (ab 1 je Variante außer der Hauptvariante, nach ID) und `{options.name}` (Optionen mit Bindestrich statt Leerzeichen). Belegte oder ungültige Nummern stehen in `errors`; die Variante behält dann ihre Nummer. Antwort `{"offset", "total", "finished", "changed", "errors"}`.

## `POST /v1/articles/{id}/variants/apply-main-data` – Stammdaten übernehmen (ein Schritt)

Angemeldet, Recht `article` / `save`. `{"fields": ["settings", "stock", "prices", "basePrice", "purchasePrice", "attributes"], "translations": false, "variantIds": null, "offset": 0}`. Die Varianten erhalten die gewählten Daten der Hauptvariante wie „Stammdaten übernehmen“ im Ext-JS-Modul; Preise werden je Kundengruppe und Staffel abgeglichen, damit die Preishistorie (R7) nur Änderungen sieht. Mit `translations` ersetzen die Übersetzungen des Artikels die der Varianten (ohne Name, Beschreibungen, Keywords und Meta-Titel). Antwort `{"offset", "total", "processed", "finished"}`.

## `POST /v1/articles/stock` – Bestand um eine Menge ändern

Angemeldet, Recht `article` / `save`. Für angebundene Systeme: `{"number": "SW10001", "quantity": -3, "minimum": 0}`. Pflicht ist `quantity` (positiv oder negativ, nicht 0) und entweder `number` (Artikelnummer der Variante) oder `variantId`. Der Shop rechnet mit dem aktuellen Bestand, Bestellungen, die gleichzeitig eingehen, gehen also nicht verloren. Mit `minimum` lehnt er ab, was den Bestand unter diesen Wert senken würde (`409`, `code: stock_limit`, `stock` mit dem aktuellen Bestand); ohne `minimum` kann er negativ werden. Antwort: `variantId`, `number`, `before`, `after`. `404` bei unbekannter Variante.

Ohne `bookingKey` zählt jeder Aufruf, auch ein wiederholter.

**Mit `bookingKey`** bucht der Shop nur einmal, auch bei gleichzeitigen Aufrufen. Bleibt die Antwort aus, schick dieselbe Anfrage einfach noch einmal: `{"number": "SW10001", "quantity": -3, "bookingKey": "delivery-4711-1"}`.

- Der Schlüssel hat 1 bis 128 sichtbare ASCII-Zeichen ohne Leerzeichen, benennt genau diese Buchung und ist bei der Wiederholung derselbe. Personenbezogene Daten gehören nicht hinein.
- Die Antwort enthält dann zusätzlich `repeated`. Bei `true` hat die Anfrage nichts geändert; `before` und `after` sind die Werte der ersten Buchung.
- `409` mit `code: booking_key_used`: Mit dem Schlüssel wurde schon eine andere Variante oder Menge gebucht (`variantId`, `quantity`). Nach `stock_limit` bleibt der Schlüssel frei.
- Jedes Zugriffstoken und jeder Benutzer hat eigene Schlüssel. Wechselst Du das Token, kennt der Shop die Schlüssel des alten nicht mehr. Er merkt sie sich mindestens 90 Tage.
