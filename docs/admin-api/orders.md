# Admin-API: Bestellungen

Modul `orders` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/orders.yaml`](./openapi/orders.yaml).

Schritt C3b (Bestellungen im neuen Backend). Rechte der Ressource `order` wie im Ext-JS-Bestellmodul. Bestellungen ohne Bestellnummer und mit Status `-1` („Abgebrochen“, Modul „Abbruch-Analyse“) gehören wie dort nicht zur Liste und sind über diese Endpunkte nicht erreichbar.

## `GET /v1/orders` – Bestellungen

Angemeldet, Recht `order` / `read`. Liste nach dem Listen-Schema mit `id`, `number`, `orderTime` (`YYYY-MM-DD HH:MM:SS`, Zeit des Shops), `invoiceAmount`, `currency`, `transactionId`, `payment`, `dispatch` und `shop` (`id`, `name`, Namen in der Sprache des Benutzers), `customer` (`id`, `deleted`, `number`, `email`, `company`, `firstname`, `lastname`; Name und Firma aus der Rechnungsadresse der Bestellung), `orderStatus` und `paymentStatus` (`id`, `name`) sowie den drei Kommentaren `comment`, `customerComment`, `internalComment` und `changed` (für `PUT /v1/orders/{id}/status`). Standardsortierung `-orderTime`. Zusätzliche Filter `openWithdrawal` (Widerruf eingegangen und nicht als bearbeitet markiert, Bestellung weder storniert noch gutgeschrieben) und `processedWithdrawal` (die übrigen Bestellungen mit Widerruf). Filter wie im Ext-JS-Modul: `orderTime` (`gte`, `lt` …), `orderStatusId`, `paymentStatusId`, `paymentId`, `dispatchId`, `customerGroupKey`, `shopId`, `partnerId`, `billingCountryId`, `shippingCountryId`, `customerId`, auf den Positionen `articleNumber` (nur `contains`) und `supplierId` (`eq`, `in`). Suche (`q`) in Bestellnummer, Transaktions-ID, den Kommentaren, Kundennummer, E-Mail-Adresse, Name, Firma, Straße, Postleitzahl und Ort der Rechnungs- und Lieferadresse sowie in Dokumentnummern.

## `GET /v1/orders/schema` – Spalten der Bestellliste

Angemeldet, Recht `order` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

## `GET /v1/orders/filter-options` – Auswahl für die Filter der Bestellliste

Angemeldet, Recht `order` / `read`. `orderStates` (ohne `-1`) und `paymentStates`, `payments` und `dispatches` (mit `active`), `shops`, `countries`, `customerGroups` (`key`, `name`), `suppliers` und `partners` (Partner, die in Bestellungen vorkommen; `id` ist der Partnercode). Namen in der Sprache des Benutzers.

## `GET /v1/orders/{id}/positions` – Positionen einer Bestellung

Angemeldet, Recht `order` / `read`. `items` mit `id`, `articleId`, `variantId`, `number`, `name`, `quantity`, `price`, `total` (Preis mal Menge), `taxId`, `taxRate`, `mode` (0 Artikel, 1 Prämie, 2 Gutschein- oder Rabattcode, 3 Rabatt, 4 Zahlungsart-Auf- oder -Abschlag), `voucherType` (Art des Eintrags hinter dem Code, beim Anlegen der Bestellung gespeichert: `discount` Rabattaktion, sonst `null`), `status` (`id`, `name`), `inStock` (aktueller Lagerbestand der Variante, `null` wenn es sie nicht mehr gibt) und `attributes` (Freitextfelder von `s_order_details_attributes`). `404` bei unbekannter Bestellung.

## `GET /v1/orders/position-options` – Auswahl für das Positionsformular

Angemeldet, Recht `order` / `read`. `statuses` (Positionsstatus, `id` und `name`), `taxes` (`id`, `name`, `rate`) und `attributes` (Freitextfelder der Positionen mit Beschriftungen in der Sprache des Benutzers, `fields` und `unsupported` wie bei `GET /v1/attributes/{table}`).

## `GET /v1/orders/{id}/product-search` – Artikel für eine neue Position suchen

Angemeldet, Recht `order` / `update`. Parameter `search` (2 bis 100 Zeichen), `quantity` (Standard 1) und `limit` (1 bis 50, Standard 20). Sucht Varianten, deren Nummer, Artikelname oder Hersteller den Suchbegriff enthält; eine genau passende Nummer steht vorn. `items` mit `variantId`, `articleId`, `number`, `name` (mit Zusatztext oder den Konfigurator-Optionen), `supplier`, `active`, `inStock`, `taxId`, `taxRate` (nach der Steuerregel des Shops für die Lieferadresse) und `price`: Preis der Kundengruppe des Kunden (sonst `EK`) für die Menge, brutto, wenn die Kundengruppe Bruttopreise zeigt; `null` ohne Preis.

## `POST /v1/orders/{id}/positions` – Position hinzufügen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `changed` (wie bei `PUT /v1/orders/{id}`, mit `force`), `articleNumber`, `articleName` (je höchstens 255 Zeichen), `quantity` (0 bis 1.000.000), `price` (−1.000.000 bis 1.000.000) und `taxId`; dazu `statusId` (Standard 0) und `attributes`. Gespeichert wird wie im Ext-JS-Modul über das Modell der Position: Der Lagerbestand des Artikels sinkt, die Beträge der Bestellung werden neu berechnet. Der Steuersatz kommt aus der Steuerregel des Shops für die Lieferadresse; EAN, Einheit und Verpackungseinheit kommen aus dem Artikel mit dieser Nummer, übersetzt in die Sprache der Bestellung. Eine Nummer ohne Artikel ergibt eine freie Position. Der Preis wird gespeichert wie gesendet; den Preis für die Menge (auch Staffelpreise) liefert die Artikelsuche. Antwort: `items` wie bei `GET`, `order` mit `changed`, `invoiceAmount`, `invoiceAmountNet`, `invoiceShipping`, `invoiceShippingNet`, `invoiceShippingTaxRate`, `proportionalTaxCalculation` und `shippingTaxes` (wie bei `GET /v1/orders/{id}`) sowie `id` der neuen Position.

## `PUT /v1/orders/{id}/positions/{positionId}` – Position ändern

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie beim Hinzufügen, nur `changed` ist Pflicht; geändert werden nur die gesendeten Felder. Die Summe der Bestellung wird nur neu berechnet, wenn sich Artikel, Menge, Preis oder Steuersatz wirklich ändern; mit derselben `taxId` bleibt der Steuersatz vom Kauf. `404`, wenn die Position nicht zu dieser Bestellung gehört. Lagerbestand und Beträge wie beim Hinzufügen; Antwort ohne `id`.

## `POST /v1/orders/{id}/positions/delete` – Positionen löschen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `{"changed": …, "ids": [1, 2]}` mit höchstens 100 Positionen dieser Bestellung (sonst `422`, Feld `ids`, `code: option`; dann wird nichts gelöscht). Der Lagerbestand wird zurückgebucht, die Beträge werden neu berechnet. Antwort wie beim Ändern.

## `GET /v1/orders/{id}/documents` – Dokumente einer Bestellung

Angemeldet, Recht `order` / `read`. `items` mit `id`, `date`, `type` (`id`, `key`, `name` in der Sprache des Benutzers), `number`, `amount` und `accounting` (Buchungsbeleg: alle Dokumentarten außer dem Lieferschein; solche Dokumente bleiben unverändert erhalten, siehe unten) und `referenceNumber` (Rechnung, auf die sich eine Gutschrift oder Stornorechnung bezieht; leer bei Dokumenten von vor dem 31.12.2026) und `openAmount` (was von einer Rechnung noch storniert oder gutgeschrieben werden kann; `null` bei anderen Dokumentarten und wenn es nicht bekannt ist), neueste zuerst. `404` bei unbekannter Bestellung.

## `GET /v1/orders/{id}/documents/numbers` – Nummern für das Dokumentformular

Angemeldet, Recht `order` / `read`. `types`: je Dokumentart (`id`) die Nummer, die das nächste Dokument beim Erzeugen aus seinem Nummernkreis bekommt (`nextNumber`, aus `s_order_number` wie in der Dokumentkomponente des Kerns). Nur gelesen, nichts wird reserviert: Ein zwischenzeitlich erzeugtes Dokument kann die Nummer bekommen. `kept`: Die Bestellung hat schon ein Dokument dieser Art (ein neu erzeugter Lieferschein behält dessen Nummer). Bei Gutschrift und Stornorechnung steht hier immer die nächste Nummer, denn zu einer Rechnung sind mehrere möglich. `null`, wenn der Nummernkreis fehlt. `invoices`: die Rechnungen der Bestellung (`id`, `number`, `date`), neueste zuerst, als Auswahl für den Bezug einer Gutschrift oder Stornorechnung. `404` bei unbekannter Bestellung.

## `GET /v1/orders/{id}/corrections` – Was von den Rechnungen noch offen ist

Angemeldet, Recht `order` / `read`. `invoices`: die Rechnungen der Bestellung, neueste zuerst, mit ihren Positionen, wie sie berechnet wurden, und was davon nach den Stornorechnungen und Gutschriften noch offen ist (`openQuantity`, `openAmount`). `net`: Beträge der Positionen ohne Steuer. `corrections`: die Belege dazu. `state` gehört zu den gezeigten Beträgen und geht bei den Aufrufen unten wieder mit. `derived`: ältere Rechnung ohne gespeicherte Positionen, sie stammen aus der Bestellung mit noch genau gleichem Betrag. `problem`: `whole_only` (Positionen ergeben nicht genau den Betrag; möglich ist nur ein Beleg über die ganze Rechnung, siehe `POST /v1/orders/{id}/documents`), `positions_unknown` (ältere Rechnung, die Bestellung hat inzwischen einen anderen Betrag) `positions_changed` (Prüfsumme der Rechnung stimmt nicht) und `corrections_changed` (Prüfsumme einer Stornorechnung oder Gutschrift dazu stimmt nicht); bei den drei letzten geht nichts, bis die Ursache behoben ist. `types`: Stornorechnung und Gutschrift mit der nächsten Nummer. `withdrawals`: noch nicht bearbeitete Widerrufe mit den Mengen je Rechnung, ohne das, was seit ihrem Eingang schon storniert oder gutgeschrieben wurde; freie Angaben stehen nur als Text in `scope`.

## `POST /v1/orders/{id}/corrections/proposal` – Beträge berechnen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `invoiceId` und `state`. Dazu `everything` (alles noch Offene) oder `positions`: je Position der Rechnung (`position`) bei Artikeln `quantity`, bei Gutscheinen, Rabatten, Zuschlägen und Versandkosten `amount` mit dem Vorzeichen der Rechnung. Gutscheine, Rabatte und Zuschläge ohne `amount` werden nach dem Warenwert verteilt, Versandkosten ohne `amount` bleiben. Antwort: `positions`, `net`, `gross`, `taxes`, `left` (danach noch offen). Gespeichert wird nichts.

## `POST /v1/orders/{id}/corrections/preview` – Vorschau eines Teilbelegs

Wie das Erstellen, Antwort als PDF. Keine Nummer, nichts gespeichert.

## `POST /v1/orders/{id}/corrections` – Rechnung ganz oder teilweise stornieren oder gutschreiben

Wie die Berechnung, zusätzlich Pflicht `typeId` (Stornorechnung oder Gutschrift), wahlweise `displayDate` und `comment`. Jeder Beleg bekommt eine eigene Nummer und nennt die Rechnung. Alle zusammen sind nie mehr als die Rechnung; der letzte übernimmt Rundungsreste. Lagerbestand, Zahlungsstatus und Erstattung ändern sich nicht. Antwort `201` wie beim Erzeugen eines Dokuments. Fehler: `409` mit `code` `correction_changed` (seit `state` ist ein weiterer Beleg entstanden, auch nach einem Doppelklick) oder `correction_nothing_left`; `422` mit `correction_exceeds` (`position` nennt die Position), `correction_not_positive`, `correction_positions_unknown`, `correction_positions_changed`, `correction_corrections_changed`, `correction_whole_only` oder `correction_unknown_invoice`.

## `GET /v1/orders/{id}/documents/history` – Protokoll der Dokumente

Angemeldet, Recht `order` / `read`. `items`: höchstens 500 Einträge, neueste zuerst, mit `documentId`, `number`, `typeId`, `typeName`, `action` (`created`, `recreated`, `sent`, `downloaded`, `exported`, `deleted`), `origin` (`user`, `token`, `plugin`, `shop`, `console`), `userName`, `reference` (z. B. `DATEV 5`; `xml` für die Datei der E-Rechnung) und `createdAt`. Einträge bleiben, wenn das Dokument oder das Benutzerkonto gelöscht wird. `files`: je Dokument (`documentId`) `state` mit dem Vergleich zwischen Datei und Prüfsumme: `ok`, `changed`, `missing` oder `unknown` (ohne Prüfsumme, etwa von vor dem 31.12.2026). `404` bei unbekannter Bestellung. Aufbau: [`../backend/documents.md`](../backend/documents.md).

## `GET /v1/orders/document-options` – Auswahl für das Dokumentformular

Angemeldet, Recht `order` / `read`. `types` (Dokumentarten mit `id`, `key`, `name` in der Sprache des Benutzers und `accounting`) und `vouchers` (Einzelgutscheine mit freien Codes: `id`, `description`, `code`, `value`, `percental`, `minimumCharge`), wie die Auswahllisten des Ext-JS-Moduls.

## `POST /v1/orders/{id}/documents` – Dokument erzeugen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `typeId`. Optionen wie im Reiter „Dokumente“ des Ext-JS-Moduls: `taxFree` (Netto-Beleg), `invoiceNumber` (Bezug einer Gutschrift oder Stornorechnung: Nummer einer Rechnung dieser Bestellung, sonst `422` mit `code: option`; bei anderen Dokumentarten `422` mit `code: readOnly`, denn die eigene Nummer kommt immer aus dem Nummernkreis), `displayDate` und `deliveryDate` (`YYYY-MM-DD`; ohne `displayDate` das heutige Datum), `comment` (Dokumentkommentar, höchstens 5.000 Zeichen), `voucherId` (Einzelgutschein aus `GET /v1/orders/document-options`; ein freier Code wird wie dort dem Kunden zugeordnet) und `overwrite`. Erzeugt wird über die Dokumentkomponente des Kerns (`Shopware_Components_Document`, Ereignisse `Shopware_Models_Order_Document_Filter_Config` und `Shopware_Components_Document_*` wie bisher); Nummer, Betrag und PDF-Datei wie dort. Abweichungen vom Ext-JS-Modul:

- Hat die Bestellung schon ein Dokument dieser Art, wird ein Buchungsbeleg (Rechnung, Gutschrift, Stornorechnung, eigene Dokumentart) nicht neu erzeugt: `409` mit `code: accounting_document_exists` und den Nummern in `documents`. Dieselbe Regel gilt seit 31.12.2026 im Kern und damit auch im klassischen Backend und für Plugins. Ein Lieferschein wird nur mit `"overwrite": true` neu erzeugt, sonst `409` mit `code: document_exists` (das Ext-JS-Modul fragte vorher nach).
- Eine Stornorechnung bekommt eine eigene Nummer aus ihrem Nummernkreis (seit 31.12.2026 immer) und nennt die Rechnung, die sie storniert (`invoiceNumber`); ohne Angabe die neueste Rechnung der Bestellung. Hat die Bestellung keine Rechnung, folgt `422` mit `code: correction_invoice_missing`.
- Ein Beleg mit einem Betrag unter 0, etwa mit `taxFree` bei einem großen Gutschein ohne Steuer, wird nicht erzeugt: `422` mit `code: correction_negative_amount`.
- Der Kommentar ist reiner Text: Zeilenumbrüche bleiben erhalten, HTML wird nicht übernommen (die Vorlagen geben den Kommentar als HTML aus).

Antwort `201` mit `document` (das neue Dokument wie bei `GET`) und `items` (alle Dokumente der Bestellung).

## `GET /v1/orders/{id}/documents/preview` – Vorschau

Angemeldet, Recht `order` / `update` (wie beim Erzeugen). Die Optionen wie beim Erzeugen als Parameter (`typeId` Pflicht, `taxFree` als `1`/`0`), ohne `voucherId` und `overwrite`. Antwort: die PDF-Datei (`application/pdf`, zum Anzeigen im Browser). Es wird nichts gespeichert und keine Nummer vergeben; wie im Ext-JS-Modul ohne Gutschein, weil der Kern dabei einen Gutscheincode zuordnen würde.

## `GET /v1/orders/{id}/documents/{documentId}/file` – Dokument öffnen

Angemeldet, Recht `order` / `read`. Die PDF-Datei des Dokuments, mit `download=1` als Download. Dateiname ist die Dokumentnummer, gefiltert über `Shopware_Controllers_Order_OpenPdf_FilterName` wie im Ext-JS-Modul. `404`, wenn das Dokument nicht zu dieser Bestellung gehört oder die Datei fehlt.

## `DELETE /v1/orders/{id}/documents/{documentId}` – Lieferschein löschen

Angemeldet, Recht `order` / `deleteDocument` (wie im Ext-JS-Modul); mit Sitzung zusätzlich `X-CSRF-Token`. Löscht einen Lieferschein mit seiner PDF-Datei. Buchungsbelege (alle anderen Dokumentarten) bleiben erhalten: `409` mit `code: accounting_document` (GoBD, § 147 AO, § 14b UStG). Das Ext-JS-Modul löschte jede Dokumentart. Eine Rechnung wird stattdessen mit einer Stornorechnung oder Gutschrift ausgeglichen. Antwort `204`.

## `GET /v1/orders/{id}/documents/{documentId}/e-invoice` – Status der E-Rechnung eines Belegs

Angemeldet, Recht `order` / `read`. E-Rechnungen (XRechnung 3.0 oder EN 16931, CII) entstehen zusammen mit der PDF von Rechnungen, Gutschriften und Stornorechnungen, wenn die Einstellung „E-Rechnung erstellen“ an ist (Roadmap R3). Antwort: `status` (`created` oder `failed`), `format` (`xrechnung`, `en16931`), `number`, `messages` (Gründe, warum keine E-Rechnung erstellt werden konnte, z. B. fehlende Einstellungen, oder warum die ZUGFeRD-PDF nicht erstellt werden konnte), `downloadable` und `pdf` (`zugferd`: XML in die PDF eingebettet; `failed`: Einbetten fehlgeschlagen, PDF ohne XML; leer: ZUGFeRD aus oder XRechnung). `404`, wenn der Beleg nicht zur Bestellung gehört oder keine E-Rechnung hat.

## `GET /v1/orders/{id}/documents/{documentId}/e-invoice/xml` – E-Rechnung herunterladen

Angemeldet, Recht `order` / `read`. Die XML-Datei der E-Rechnung (`application/xml`, als Anhang). `404`, wenn es keine E-Rechnung gibt oder sie nicht erstellt werden konnte.

## `GET /v1/orders/{id}` – Bestellung

Angemeldet, Recht `order` / `read`. Die Angaben des Reiters „Übersicht“ im Ext-JS-Modul: `number`, `orderTime`, `changed` (beim Ändern zurückschicken), Beträge (`invoiceAmount`, `invoiceAmountNet`, `invoiceShipping`, `invoiceShippingNet`, `invoiceShippingTaxRate`), `proportionalTaxCalculation`, `shippingTaxes` (Versandkosten je Steuersatz wie auf den Belegen: `taxRate`, `gross`, `net`, `tax`; leer bei Bestellungen aus der Zeit vor dieser Speicherung), `currency`, `currencyFactor`, `net`, `taxFree`, `transactionId`, `clearedDate` („bezahlt am“, `YYYY-MM-DD`), `trackingCode`, die drei Kommentare, `referer`, `remoteAddress`, `deviceType`, `partnerId`, `shop`, `languageShop`, `payment`, `dispatch`, `orderStatus`, `paymentStatus`, `customer` (`id`, `deleted`, `number`, `email`, `customerGroup`), `billingAddress` und `shippingAddress` (mit `countryId`, `stateId` und den Freitextfeldern der Adresse in `attributes`) sowie `attributes` (Freitextfelder von `s_order_attributes`, beschrieben unter `GET /v1/attributes/s_order_attributes`). Die IP-Adresse wird wie im Ext-JS-Modul gekürzt: IPv4 ohne den letzten Teil, IPv6 auf die ersten 48 Bit. `404` bei unbekannter Bestellung.

## `PUT /v1/orders/{id}` – Bestellung ändern

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Ändert nur die gesendeten Felder: `clearedDate` (`YYYY-MM-DD` oder `null`), `trackingCode` (höchstens 255 Zeichen), `invoiceShipping`, `invoiceShippingNet` (0 bis 1.000.000), `invoiceShippingTaxRate` (0 bis 100), `comment`, `customerComment`, `internalComment` (je höchstens 65.535 Zeichen) und `attributes`. `changed` ist Pflicht: der Wert des letzten Lesens. Wurde die Bestellung inzwischen gespeichert, antwortet die API mit `409` (`code: changed`, dazu der aktuelle Wert), außer `force` ist `true`. Ändern sich die Versandkosten, werden ihre Steuer je Steuersatz (`shippingTaxes`) und die Gesamtbeträge neu berechnet; kommt nur der Brutto- oder nur der Nettobetrag, folgt der andere. Bei anteiliger Steuerberechnung ist der Steuersatz der Versandkosten nicht änderbar, mit mehreren Zeilen in `shippingTaxes` auch der Nettobetrag nicht (`422`, `code: readOnly`). Bestellungen ohne `shippingTaxes` rechnen wie bisher: Brutto und netto hängen nicht voneinander ab. Seit C3b4 außerdem `shopId`, `paymentId` und `dispatchId` (alle Shops, Zahlungs- und Versandarten, auch inaktive, wie im Ext-JS-Modul; die Beträge werden dabei nicht neu berechnet) sowie `billingAddress` und `shippingAddress`: die Adresse immer vollständig wie bei den Kundenadressen (`salutation`, `title`, `company`, `department`, `firstname`, `lastname`, `street`, `additionalAddressLine1`, `additionalAddressLine2`, `zipcode`, `city`, `countryId`, `stateId`, `phone`, nur in der Rechnungsadresse `vatId`, dazu `attributes`); nicht gesendete Textfelder werden geleert. Pflichtfelder, Längen, Anrede, Land und Bundesland werden nach den Grundeinstellungen des Shops geprüft (Fehler mit Präfix, z. B. `billingAddress.firstname`). Die Adresse im Kundenkonto bleibt unverändert. Hat die Bestellung die Adresse nicht (etwa aus einem Import), antwortet die API mit `422`, `code: missing`. Unbekannte Felder werden abgelehnt (`422`, `code: unknown`); Bestell- und Zahlungsstatus ändert `PUT /v1/orders/{id}/status`. Antwort: die gespeicherte Bestellung wie bei `GET`.

## `GET /v1/orders/{id}/history` – Statusverlauf

Angemeldet, Recht `order` / `read`. `items` mit `id`, `date`, `user` (Name des Backend-Benutzers; `null` bei Änderungen ohne Benutzer, etwa durch den Shop oder ein Plugin), `previousOrderStatus`, `orderStatus`, `previousPaymentStatus`, `paymentStatus` (je `id` und `name` oder `null`) und `comment`, neueste zuerst. `404` bei unbekannter Bestellung.

## `GET /v1/orders/{id}/withdrawals` – Widerrufe einer Bestellung

Angemeldet, Recht `order` / `read`. Widerrufserklärungen, die über die Widerrufsfunktion der Storefront (§ 356a BGB, Roadmap R1) eingegangen sind und dieser Bestellung zugeordnet wurden, neueste zuerst: `items` mit `id`, `receivedAt` (Zeitpunkt des Eingangs, `YYYY-MM-DD HH:MM:SS`), `name`, `email` (Adresse für die Eingangsbestätigung), `orderNumber` (wie eingegeben), `scope` (Freitext zum widerrufenen Teil, sonst leer), `positions` (im Kundenkonto gewählte Positionen mit `id`, `number`, `name`, `quantity`, sonst leer) `receiptSentAt` (`null`, wenn die Eingangsbestätigung nicht versendet werden konnte) sowie `processedAt` und `processedBy` (wann und von wem als bearbeitet markiert, sonst `null`). `assignedAt` und `assignedBy` nennen, wann und von wem ein Widerruf von Hand zugeordnet wurde (`null`, wenn die Bestellung beim Eingang gefunden wurde). Erklärungen ohne Bestellung stehen unter `GET /v1/orders/withdrawals`. `404` bei unbekannter Bestellung.

## `PUT /v1/orders/{id}/withdrawals/{withdrawalId}` – Widerruf als bearbeitet markieren

Angemeldet mit CSRF-Token, Recht `order` / `update`. Body `{"processed": true}`, mit `false` ist der Widerruf wieder offen. Speichert Zeitpunkt und Name; zweimal markieren behält die ersten Angaben. Bestell- und Zahlungsstatus bleiben unverändert. Antwort: der Widerruf wie in der Liste. `404`, wenn der Widerruf nicht zu dieser Bestellung gehört, `422` bei ungültigem Body.

## `POST /v1/orders/{id}/withdrawals/{withdrawalId}/unassign` – Zuordnung eines Widerrufs aufheben

Angemeldet mit CSRF-Token, Recht `order` / `update`. Nur für Widerrufe, die von Hand zugeordnet wurden, sonst `404`. Der Widerruf steht danach wieder unter `GET /v1/orders/withdrawals`, der interne Kommentar der Bestellung erhält einen Vermerk. Antwort: der Widerruf.

## `GET /v1/orders/withdrawals/schema` – Spalten der Widerrufe ohne Bestellung

Angemeldet, Recht `order` / `read`. Listenschema.

## `GET /v1/orders/withdrawals` – Widerrufe ohne Bestellung

Angemeldet, Recht `order` / `read`. Erklärungen, zu denen beim Eingang keine Bestellung passte (z. B. vertippte Bestellnummer) oder deren Bestellung später gelöscht wurde. Standardliste mit `limit`, `page` oder `after`, `sort` (Standard `-receivedAt`), `filter` (`processed`, `receivedAt`, `shopId`, `orderNumber`, `name`, `email`, `scope`) und `q` (Bestellnummer, Name, E-Mail-Adresse, Umfang). Zeilen mit `id`, `receivedAt`, `orderNumber` (wie eingegeben), `name`, `email`, `scope`, `positions`, `shopId`, `shop`, `receiptSentAt`, `processed`, `processedAt`, `processedBy`. Der Export braucht zusätzlich `order` / `export`.

## `PUT /v1/orders/withdrawals/{id}` – Widerruf ohne Bestellung als bearbeitet markieren

Angemeldet mit CSRF-Token, Recht `order` / `update`. Body `{"processed": true}`, mit `false` ist der Widerruf wieder offen. `404`, wenn er zu einer Bestellung gehört.

## `GET /v1/orders/withdrawals/{id}/suggestions` – Mögliche Bestellungen

Angemeldet, Recht `order` / `read`. `items` mit höchstens 10 Bestellungen, die die angegebene Nummer haben oder deren Kunde die angegebene E-Mail-Adresse hat oder beim Widerruf angemeldet war: `id`, `number`, `orderTime`, `customer`, `email`, `numberMatches`, `emailMatches`. Gleiche Bestellnummer zuerst, dann die neuesten.

## `POST /v1/orders/withdrawals/{id}/assign` – Widerruf einer Bestellung zuordnen

Angemeldet mit CSRF-Token, Recht `order` / `update`. Body `{"orderId": 123}`. Die Angaben des Kunden bleiben unverändert; gespeichert werden Bestellung, Zeitpunkt und Name. Der interne Kommentar der Bestellung erhält einen Vermerk, eine E-Mail geht nicht hinaus. `409` mit `code: already_assigned`, wenn der Widerruf schon zu einer Bestellung gehört; `422` (`orderId`, `not_found`) bei unbekannter Bestellung oder abgebrochenem Bestellvorgang.

## `PUT /v1/orders/{id}/status` – Bestell- und Zahlungsstatus ändern

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `orderStatusId` und/oder `paymentStatusId` (IDs aus `GET /v1/orders/filter-options`), dazu `changed` und `force` wie bei `PUT /v1/orders/{id}`. Status −1 („Abgebrochen“) lässt sich hier nicht setzen (`422`, `code: option`). Gespeichert wird über Doctrine wie im Ext-JS-Modul, der Statusverlauf hält den angemeldeten Benutzer fest. Antwort: `changed`, `orderStatus`, `paymentStatus` und `mail`, der Entwurf der Statusmail (wie bei `GET /v1/orders/{id}/mail`) für den neuen Bestellstatus oder, wenn sich nur der Zahlungsstatus geändert hat, für den neuen Zahlungsstatus; `null`, wenn der Shop dafür keine Vorlage hat. `mailError` ist `true`, wenn die Vorlage nicht gefüllt werden konnte; der Status ist trotzdem gespeichert. Die Mail wird erst mit `POST /v1/orders/{id}/mail` gesendet.

## `GET /v1/orders/form-options` – Auswahl für die Adressformulare

Angemeldet, Recht `order` / `read`. `salutations` (Anreden der Einstellung `shopsalutations` mit Bezeichnung in der Sprache des Benutzers), `countries` mit `states` und `stateRequired`, `settings` (Anrede und Telefon Pflicht, Adresszusätze anzeigen und Pflicht) und `attributes` mit den Freitextfeldern von `billingAddress` und `shippingAddress` (`fields`, `unsupported` wie bei `GET /v1/attributes/{table}`). Shops, Zahlungs- und Versandarten liefert `GET /v1/orders/filter-options`.

## `GET /v1/orders/mail-templates` – Mail-Vorlagen für Bestellungen

Angemeldet, Recht `order` / `read`. `items` mit `name` und `label`: zuerst die Standardvorlage `sORDERDOCUMENTS`, dann alle Vorlagen mit dem Mailtyp „Dokument“ (4; Dokumentarten `document_<key>` und eigene Vorlagen von Betreibern oder Plugins unter beliebigem Namen) und „Status“ (3; `sORDERSTATEMAIL<id>`). Das ist die Auswahl des Mail-Fensters im Ext-JS-Modul (Filter `mailtype` 4) einschließlich der Statusvorlagen, die es beim Statuswechsel verwendete. Zusätzlich, abweichend vom Ext-JS-Modul, die im Mail-Modul selbst angelegten Vorlagen (Mailtyp „Benutzer“, 1); sie werden mit den Bestellvariablen gerendert. Systemvorlagen (2, z. B. Registrierung oder Newsletter) gehören nicht zu Bestellungen und werden nicht angeboten. `GET` und `POST /v1/orders/{id}/mail` akzeptieren genau diese Namen.

## `GET /v1/orders/{id}/mail` – Mail-Entwurf

Angemeldet, Recht `order` / `update`. Füllt die Vorlage aus dem Parameter `template` (Standard `sORDERDOCUMENTS`) für die Bestellung über `sOrder::createStatusMail`, wie das Mail-Fenster des Ext-JS-Moduls (die Ereignisse `Shopware_Controllers_Backend_OrderState_Notify` und `_Filter` werden ausgelöst). Antwort: `template`, `to`, `from`, `subject`, `bodyText`, `bodyHtml`, `isHtml`. `400` für eine Vorlage außerhalb der Liste, `404`, wenn sich aus ihr keine Mail erzeugen lässt.

## `POST /v1/orders/{id}/mail` – Mail senden

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `template`, `subject` (eine Zeile, höchstens 255 Zeichen), `isHtml`, `bodyText` (Pflicht ohne `isHtml`), `bodyHtml` (Pflicht mit `isHtml`; ein `bodyText` wird dann als Textfassung mitgesendet) und `attachments` (IDs von Dokumenten dieser Bestellung, höchstens 20). Empfänger und Absender kommen aus der Vorlage: der Kunde der Bestellung und der Absender des Shops. Anders als im Ext-JS-Modul lassen sie sich nicht ändern, und Anhänge werden über die ID des Dokuments der Bestellung gewählt. Der Filter `Shopware_Controllers_Order_SendMail_Prepare` läuft wie dort (als `subject` erhalten Plugins den Controller der Admin-API), gesendet wird über `sOrder::sendStatusMail` mit Blindkopie (BCC) an die Adresse der Einstellung „Bestellstatus - Änderungen CC-Adresse“ (`orderstatemailack`), falls gesetzt. Antwort `204`.

## `DELETE /v1/orders/{id}` – Bestellung löschen

Angemeldet, Recht `order` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht wie das Ext-JS-Backend über Doctrine: Positionen, Adressen, Lieferscheine und Statusverlauf werden mit gelöscht, der Lagerbestand der Positionen wird zurückgebucht. Anders als dort werden auch die PDF-Dateien der Lieferscheine gelöscht. Hat die Bestellung ein anderes Dokument (Rechnung, Gutschrift, Stornorechnung oder eine eigene Dokumentart), wird sie nicht gelöscht, weil Buchungsbelege aufbewahrt werden müssen (GoBD, § 147 AO, § 14b UStG): Antwort `409` mit `code: accounting_documents` und den Dokumentnummern in `documents`; die Bestellung ist stattdessen zu stornieren. Entsteht gerade ein Beleg für die Bestellung, wartet das Löschen darauf; dauert das länger als 15 Sekunden, folgt `409` mit `code: order_busy`. Antwort `204`, `404` bei unbekannter Bestellung.

## `POST /v1/orders/batch` – Stapelverarbeitung

Angemeldet, Recht `order` / `update` (wie `batchProcess` im Ext-JS-Modul); mit Sitzung zusätzlich `X-CSRF-Token`. `orderIds` (1 bis 50 Bestellungen je Anfrage; das neue Backend schickt eine Bestellung je Anfrage und zeigt so den Fortschritt), dazu mindestens eines von `orderStatusId`, `paymentStatusId`, `document` (`typeId`, `overwrite`), `mail: true`; sonst `400`. Je Bestellung in dieser Reihenfolge: Status ändern (über Doctrine mit Statusverlauf, wie `PUT /v1/orders/{id}/status`, ohne Prüfung von `changed`), Dokument mit den Standardwerten erzeugen (Datum heute, ohne Kommentar und Gutschein), Mail-Entwurf. Antwort `items` mit einem Ergebnis je Bestellung: `ok`, `orderStatus`, `paymentStatus`, `document` (`id`, `number`), `documentSkipped`, `mail` (Entwurf wie `GET /v1/orders/{id}/mail`), `mailSkipped`, `mailError`, `attachments`, `error` (`status`, `code`, `detail`). Ein Fehler einer Bestellung hält die anderen nicht auf.

- Vorhandene Dokumente der Art bleiben: Buchungsbelege immer (`documentSkipped: accounting_document_exists`, GoBD), Lieferscheine ohne `overwrite` (`document_exists`). Das Ext-JS-Modul überschrieb im Modus „alle neu erzeugen“ auch Rechnungen.
- Stornorechnung: mit eigener Nummer und Bezug auf die neueste Rechnung der Bestellung; ohne Rechnung `error.code: invoice_missing`. Das Ext-JS-Modul fragte die Nummer einmal für alle Bestellungen ab.
- Mail: Vorlage des neuen Status, sonst `document_<key>` der Dokumentart, sonst `sORDERDOCUMENTS`. Hat sich der Status nicht geändert, wurde kein Dokument erzeugt und hängt keines an, gibt es keine Mail, wenn ein Status gewählt war, ein Anhang verlangt ist oder die Bestellung kein Dokument der Art hat; dann steht in `mailSkipped` `nothing_changed`. Hat die Bestellung schon mehrere Stornorechnungen oder Gutschriften, hängt keine an. Gesendet wird mit `POST /v1/orders/{id}/mail` (mit `attachments` aus dem Ergebnis, wenn `attachDocument: true`); so gelten dieselben Prüfungen und Ereignisse wie bei einer einzelnen Bestellung.
- Abgebrochene Bestellungen (Status −1) und Bestellungen ohne Nummer: `error.code: not_found`.

## `POST /v1/orders/batch/runs` – Stapel im Hintergrund anlegen

Angemeldet, Recht `order` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie `POST /v1/orders/batch`, aber bis 5000 Bestellungen, und zusätzlich `sendMail: true` (Mails aus den Vorlagen sofort senden; ohne `sendMail` merkt sich der Lauf nur, für welche Bestellungen eine Mail zu schreiben ist). Antwort `201` mit dem Lauf; abgearbeitet wird er von der [Hintergrundverarbeitung](background-runs.md), unabhängig vom Browser. `409` mit `code: orders_in_run` (dazu `runId`, `orders`), wenn ein offener Lauf eine der Bestellungen schon enthält, z. B. nach einem Doppelklick.

- Ergebnis je Bestellung wie beim sofortigen Stapel: gleiche Reihenfolge, gleiche Ereignisse, Nummernkreise, E-Rechnung und Mailtexte.
- Das Recht wird vor jeder Bestellung neu gelesen. Ist der Benutzer (oder der Zugangsschlüssel) gesperrt oder fehlt das Recht, hält der Lauf an (`backgroundError`: `user_locked`, `privilege_missing`). Weitere Gründe: `order_batch_invalid` (Status oder Dokumentart gelöscht), `mail_server` (drei Mails hintereinander mit Fehler), `error`, `stalled`.
- Nach einem Abbruch wird nichts wiederholt, was schon geschehen sein kann: Eine Mail, deren Versand begonnen hatte, und ein Dokument, das angelegt, aber nicht sicher fertig ist, stehen als `unclear` im Ergebnis.

## `GET /v1/orders/batch/runs` – Läufe

Angemeldet, Recht `order` / `read`. Die neuesten Läufe (`limit`, Standard 20, höchstens 100): `status` (`open`, `done`, `cancelled`), `total`, `processed`, Zähler je Zustand (`states`) und Mail (`mails`), `operations` mit Namen, `mergeParts`, `background`, `backgroundError`.

## `GET /v1/orders/batch/runs/{id}` – Ein Lauf

Angemeldet, Recht `order` / `read`. Aufbau wie in der Liste. `status: open` mit `background: false`: angehalten, der Grund steht in `backgroundError` (leer: von Hand).

## `GET /v1/orders/batch/runs/{id}/items` – Ergebnis je Bestellung

Angemeldet, Recht `order` / `read`. Seitenweise (`page`, `limit` bis 200), mit `state` gefiltert (z. B. `state=warning,failed,unclear`). Zustände: `open`, `done`, `warning` (erledigt, nur die Mail wurde nicht gesendet), `failed`, `unclear` (bitte prüfen). `mailState`: `none`, `no_template`, `nothing_changed` (Status schon gesetzt, kein neues Dokument), `draft`, `sent`, `failed` (sicher nicht gesendet), `unclear` (vielleicht gesendet).

## `POST /v1/orders/batch/runs/{id}/pause` – Lauf anhalten

Angemeldet, Recht `order` / `update`. Wirkt nach der gerade bearbeiteten Bestellung. `409` mit `code: closed`, wenn der Lauf beendet ist.

## `POST /v1/orders/batch/runs/{id}/resume` – Lauf fortsetzen

Angemeldet, Recht `order` / `update`. Setzt einen angehaltenen Lauf fort; ab jetzt gelten die Rechte des Benutzers, der ihn fortsetzt.

## `POST /v1/orders/batch/runs/{id}/cancel` – Lauf abbrechen

Angemeldet, Recht `order` / `update`. Endgültig, nach der gerade bearbeiteten Bestellung; die übrigen bleiben unverändert. War der Ausführer vorher mitten in einer Bestellung unterbrochen worden, steht sie danach als `unclear` oder `failed` (`interrupted`) im Ergebnis.

## `PUT /v1/orders/batch/runs/{id}/orders/{orderId}/mail-state` – Mail als gesendet vermerken

Angemeldet, Recht `order` / `update`. `{"mailState": "sent"}`, nachdem die Mail von Hand gesendet wurde (`POST /v1/orders/{id}/mail`) oder feststeht, dass eine unklare Mail angekommen ist. Sendet nichts. `409` mit `code: mail_state`, wenn es nichts zu vermerken gibt.

## `GET /v1/orders/batch/runs/{id}/merged` – Dokumente des Laufs als ein PDF

Angemeldet, Recht `order` / `read`. Wie `GET /v1/orders/documents/merged`, mit allen Bestellungen, deren Dokument fertig ist (auch bei unklarer E-Mail), je Teil 200 Bestellungen (`part`, Anzahl in `mergeParts`), mit `download=1` als Anhang.

## `DELETE /v1/orders/batch/runs/{id}` – Ergebnisse löschen

Angemeldet, Recht `order` / `update`. Nur beendete Läufe (sonst `409` mit `code: open`). Bestellungen, Dokumente und Mails bleiben.

## `GET /v1/orders/documents/merged` – Dokumente mehrerer Bestellungen als ein PDF

Angemeldet, Recht `order` / `read`. `orderIds` (durch Komma getrennt, höchstens 200) und `typeId`; mit `download=1` als Anhang. Die Dokumente der Art in der Reihenfolge der IDs, wie „Ein Dokument für alle“ im Stapelfenster des Ext-JS-Moduls (`mergeDocuments`). `404`, wenn keine der Bestellungen ein solches Dokument hat.

Abgebrochene Bestellungen (Status −1) haben ein eigenes Modul: [`cancelled-orders.md`](./cancelled-orders.md).
