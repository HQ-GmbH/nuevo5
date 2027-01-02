# Admin-API: Abgebrochene Bestellungen

Modul `cancelled-orders` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/cancelled-orders.yaml`](./openapi/cancelled-orders.yaml). Vergleich mit dem klassischen Modul „Abbruch-Analyse“: [`../backend/cancelled-orders.md`](../backend/cancelled-orders.md).

Gemeint sind Bestellungen mit Status −1, die im Bestellabschluss nicht abgeschlossen wurden. Wird eine davon doch noch bestellt, umgewandelt oder gelöscht, antworten alle Routen mit ihrer ID mit `404`. Schreibende Anfragen brauchen mit Sitzung zusätzlich `X-CSRF-Token`.

## `GET /v1/orders/cancelled` – Liste

Recht `canceledorder` / `read`. Listenschema wie `GET /v1/orders` (`limit`, `page`, `sort`, `filter[…]`, `q`), auch für den [Listenexport](./list-exports.md) mit Recht `canceledorder` / `export`. Spalten: `id`, `orderTime`, `invoiceAmount`, `paymentId`, `payment`, `shopId` (Sprachshop), `customerId`, `email`, `lastname`, `firstname`, `company`, `transactionId`, `deviceType`, `contact`. Name und Firma kommen aus der Standard-Rechnungsadresse des Kundenkontos, weil solche Bestellungen keine eigenen Adressen haben.

`contact` nennt, was der Kunde schon bekommen hat: `none`, `question`, `voucher` oder `both`. `questionSent` und `voucherSent` sagen dasselbe als Ja/Nein, damit Exporte lesbar sind.

## `GET /v1/orders/cancelled/schema` – Spalten der Liste

Recht `canceledorder` / `read`. Aufbau wie `GET /v1/orders/schema`.

## `GET /v1/orders/cancelled/{id}` – Einzelne Bestellung

Recht `canceledorder` / `read`. Wie eine Zeile der Liste, dazu `items` (Positionen), `shipping`, `net` (Preise der Positionen sind Nettopreise), `comment`, `customerComment` und:

- `running`: in der letzten Stunde begonnen; der Kunde bestellt vielleicht noch.
- `possibleContacts`: E-Mails, die noch gesendet werden können.
- `otherContactedOrders`: andere abgebrochene Bestellungen der letzten 90 Tage, zu denen der Kunde schon eine E-Mail bekommen hat.

## `POST /v1/orders/cancelled/{id}/convert` – In eine Bestellung umwandeln

Rechte `order` / `update` und `canceledorder` / `read`. Optional `refreshInStock: true` (Lagerbestand um die Mengen verringern). Die Bestellung bekommt die nächste Nummer des Nummernkreises „Bestellungen“ und den Status „In Bearbeitung (Wartet)“, Adressen aus dem Kundenkonto, falls sie keine hat. Antwort `id` und `number`.

- `409` mit `code: customer_missing` ohne Kundenkonto, Rechnungsadresse oder Land.
- `409` mit `code: negative_amount`, wenn die Summe der Bestellung unter 0 liegt.
- `409` mit `code: not_enough_stock` und `numbers`, wenn ein Abverkaufsartikel unter null fiele (nur mit `refreshInStock`). Mehrere Positionen derselben Variante zählen zusammen.
- Die Verbindung zur Sitzung des Besuchers wird gelöst. Ein individueller Gutscheincode der Bestellung gilt danach als eingelöst.

## `DELETE /v1/orders/cancelled/{id}` – Löschen

Recht `canceledorder` / `delete`. Löscht die Bestellung mit Positionen und Lieferscheinen. `409` mit `code: accounting_documents`, wenn sie Belege hat, die aufbewahrt werden müssen.

## `POST /v1/orders/cancelled/delete` – Mehrere löschen

Recht `canceledorder` / `delete`. `ids` mit 1 bis 100 IDs. Antwort `deleted` (Anzahl) und `kept` (IDs, die nicht mehr abgebrochen sind oder Belege haben).

## `GET /v1/orders/cancelled/{id}/vouchers` – Passende Gutscheine

Recht `canceledorder` / `update`. Gutscheine mit individuellen Codes, die heute für Shop, Kundengruppe und Customer Streams des Kunden gelten und noch einen freien Code haben. `free: false`: Der Kunde hat schon einen nicht eingelösten Code, er wird erneut gesendet.

## `POST /v1/orders/cancelled/{id}/contact/preview` – Vorschau der E-Mail

Recht `canceledorder` / `update`. `type` (`question` oder `voucher`), bei `voucher` auch `voucherId`. Antwort mit Empfänger, Absender, Betreff, `text` und `html` in der Sprache des Shops, mit einem Beispielcode. `fixedDetails` nennt Beträge, Fristen und Daten, die fest im Text der Vorlage stehen und sich nicht nach dem Gutschein richten (höchstens 5). Nichts wird gesendet, gespeichert oder reserviert. Ein Fehler in der Vorlage steht in `error`, die Texte sind dann `null`.

## `POST /v1/orders/cancelled/{id}/contact` – Rückfrage oder Gutschein senden

Recht `canceledorder` / `update`. Wie die Vorschau, dazu `consent: true`: Bestätigung, dass der Kunde Werbung per E-Mail zugestimmt hat; ohne sie `422`. Empfänger ist immer die Adresse des Kundenkontos.

- Jede Art geht je Bestellung nur einmal hinaus, nach einem Gutschein keine Rückfrage mehr: `409` mit `code: already_sent`.
- `409` mit `code: customer_missing`, `voucher_unavailable`, `template_missing` oder `shop_missing`.
- `502` mit `code: send_failed`: Der Mailserver hat abgelehnt. Die E-Mail lässt sich erneut senden, mit demselben Code. Der Grund steht ohne Adresse im Core-Log.

## Auswertungen

Berichte des Moduls [`reports`](./reports.md) mit Recht `canceledorder` / `read`: `cancelled-orders-daily`, `cancelled-orders-monthly`, `cancelled-payment-methods`, `baskets-daily`, `baskets-monthly`, `basket-articles`, `exit-pages`. Sie stehen nicht im Verzeichnis der Berichte.
