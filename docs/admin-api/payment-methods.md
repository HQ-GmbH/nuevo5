# Admin-API: Zahlungsarten und Risikomanagement

Modul `payment-methods` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/payment-methods.yaml`](./openapi/payment-methods.yaml). Entscheidungen, Regeln im Shop und eigene Risikoregeln in Plugins: [`../backend/payment-methods.md`](../backend/payment-methods.md).

Rechte wie im Ext-JS-Backend: Ressource `payment` mit `read`, `create`, `update`, `delete` und Ressource `riskmanagement` mit `read`, `save`, `delete`. Die Verwendungen vor dem Löschen liefert `/v1/usages/payment-method`, Übersetzungen von Name und Beschreibung der Typ `payment-method` unter `/v1/translations`.

## `GET /v1/payment-methods` – Zahlungsarten

Angemeldet, Recht `payment` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in angezeigtem und technischem Namen, Standard-Sortierung `-active,position,description`. Je Zahlungsart unter anderem `owner` (`core`: gehört zu nuevo5, `plugin`, `own`: von einem Administrator angelegt), `countryCount` und `shopCount` (0: überall), `shippingMethodCount` (aktive Versandarten, bei denen sie gewählt ist; ohne Versandart kann niemand damit bestellen), `riskRuleCount` und `fallback` (Ausweich-Zahlungsart mindestens eines Shops). Die Filter `countryId` und `shopId` finden auch Zahlungsarten ohne Zuordnung, weil diese überall gelten. Exportierbar als CSV und XLSX.

## `GET /v1/payment-methods/schema` – Spalten der Liste

Angemeldet, Recht `payment` / `read`.

## `GET /v1/payment-methods/{id}` – Zahlungsart

Angemeldet, Recht `payment` / `read`. Alle Felder aus der Tabelle unten, dazu `owner`, `plugin` (Name), `action`, `lockedFields` (Felder, die dem Plugin gehören), `deletable`, `fallbackShops` (Shops, die sie verwenden, wenn keine andere übrig ist), `shippingMethods`, `riskRuleCount`, `currency` (Währung der Aufschläge) und `changed`. `404` bei unbekannter ID.

## `POST /v1/payment-methods` – Zahlungsart anlegen

Angemeldet, Recht `payment` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `description` und `name`. Ohne weitere Angaben ist sie inaktiv, gilt in allen Ländern und Shops und steht an letzter Stelle.

| Feld | Regel |
|---|---|
| `description` | Name im Shop, bis 255 Zeichen |
| `additionalDescription` | Beschreibung im Bestellabschluss, HTML, bis 65535 Byte |
| `name` | technischer Name aus Buchstaben, Ziffern, `_`, `-`, `.`; `taken`, wenn es ihn schon gibt |
| `active`, `position` | angeboten; Stelle im Bestellabschluss |
| `esdActive`, `mobileInactive` | auch bei Warenkörben mit Downloads; nicht auf Smartphones |
| `surcharge`, `debitPercent` | fester Betrag in der Standardwährung; Prozent vom Warenkorb (-100 bis 100). Negativ ist ein Nachlass |
| `countryIds`, `shopIds` | nur dort; leer: überall |
| `countrySurcharges` | feste Beträge je Lieferland: `[{"iso": "AT", "amount": 5}]`, zusätzlich zu `surcharge`; zusammen höchstens 255 Zeichen (`length`) |
| `class`, `template`, `table`, `embedIFrame` | technische Angaben für die Einbindung in den Shop |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_core_paymentmeans_attributes`, darunter `nuevo5_e_invoice_payment_means` (Zahlungscode der E-Rechnung, BT-81) |

Antwort `201` wie `GET`, `422` mit `errors`.

## `PUT /v1/payment-methods/{id}` – Zahlungsart ändern

Angemeldet, Recht `payment` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich; unveränderte Werte werden nicht geprüft. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`.

- Zahlungsarten von Plugins: `name`, `class`, `template`, `table` und `embedIFrame` lassen sich nicht ändern (`422`, `from_plugin`).
- `409` mit `code: confirm_changes` und `consequences`, bis `confirmed: true` mitkommt: `all_countries` und `all_shops`, wenn die letzte Zuordnung entfernt wird (die Zahlungsart gilt dann überall), `product_exports`, wenn aktive Produktexporte den alten technischen Namen verwenden.

## `PUT /v1/payment-methods/order` – Reihenfolge

Angemeldet, Recht `payment` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [5, 3, 4]}` mit allen Zahlungsarten in der neuen Reihenfolge. `204`; `409` mit `code: changed`, wenn eine fehlt oder dazugekommen ist.

## `DELETE /v1/payment-methods/{id}` – Zahlungsart löschen

Angemeldet, Recht `payment` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur selbst angelegte Zahlungsarten, sonst `409` mit `code: protected`. `409` mit `code: in_use` und den Verwendungen, solange Bestellungen, Kunden, Customer Streams, aktive Produktexporte oder die Grundeinstellung für die Ausweich-Zahlungsart sie brauchen. Zuordnungen zu Versandarten, Risikoregeln, Übersetzungen und gespeicherte Zahlungsdaten von Kunden werden mit `?force=1` mit gelöscht. `204`, `404` bei unbekannter ID.

## `GET /v1/risk-rules` – Zahlungsarten mit Risikoregeln

Angemeldet, Recht `riskmanagement` / `read`. Alle Zahlungsarten mit der Zahl ihrer Regeln (`ruleCount`). Exportierbar als CSV und XLSX.

## `GET /v1/risk-rules/schema` – Spalten der Liste

Angemeldet, Recht `riskmanagement` / `read`.

## `GET /v1/risk-rules/catalog` – wählbare Regeln

Angemeldet, Recht `riskmanagement` / `read`. `rules` mit `name`, `group`, `kind` (Art des Werts) und bei Regeln von Plugins `label` und `sentence` auf Deutsch und Englisch; `options` mit den Datensätzen und Freitextfeldern, die die Werte nennen; `currency`.

| `kind` | Wert |
|---|---|
| `none` | keiner |
| `amount`, `integer` | Betrag in der Standardwährung mit Punkt oder Komma; ganze Zahl ab 0 |
| `customer_group`, `shop`, `currency`, `zone` | Kürzel, ID, ISO-Code oder Name aus `options` |
| `country`, `countries` | ISO-Code; mehrere mit `\|` getrennt |
| `category` | ID der Kategorie |
| `zip` | Postleitzahl, `-1` für eine leere |
| `text` | Text, bis 255 Zeichen |
| `pattern` | regulärer Ausdruck ohne Begrenzer (`/` als `\/`); der Shop vergleicht in Kleinbuchstaben |
| `article_attribute`, `customer_attribute` | `Feld\|Wert`, z. B. `attr1\|2` |

## `GET /v1/risk-rules/{paymentId}` – Risikoregeln einer Zahlungsart

Angemeldet, Recht `riskmanagement` / `read`. Eine zutreffende Regel sperrt die Zahlungsart; bei zwei Bedingungen (`first`, `second`) müssen beide zutreffen. Je Bedingung `rule`, `value`, `label` (Name des Datensatzes), `known` (`false`: Regel eines Plugins ohne Beschreibung) und `issue`:

- `matches_all`: trifft auf alle zu, z. B. ein leerer Suchtext
- `invalid`: Der Wert ist nicht lesbar
- `missing`: Den Datensatz gibt es nicht mehr
- `several_countries`: eine „ist nicht“-Regel mit mehreren Ländern, sie trifft im Shop immer zu
- `not_runnable`: Weder der Shop noch ein aktives Plugin kennt die Regel, der Bestellabschluss bricht mit einem Fehler ab

`first` ist `null`, wenn die erste Bedingung fehlt; solche Regeln beachtet der Shop nicht.

## `PUT /v1/risk-rules/{paymentId}` – Risikoregeln speichern

Angemeldet, Recht `riskmanagement` / `save`; wer Regeln weglässt, braucht auch `riskmanagement` / `delete` (`403`). Mit Sitzung zusätzlich `X-CSRF-Token`. Body: `rules` (vollständige Liste, vorhandene mit `id`), `changed` und wahlweise `force`. Unveränderte Bedingungen bleiben genau, wie sie sind, auch unbekannte von Plugins; neue und geänderte müssen im Katalog stehen (`option`) und einen passenden Wert haben (`required`, `format`, `not_found`, `pattern`, `length`). Alles oder nichts. Antwort wie `GET`.
