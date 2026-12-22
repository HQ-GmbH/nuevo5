# Admin-API: Versandarten und Feiertage

Modul `shipping-methods` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/shipping-methods.yaml`](./openapi/shipping-methods.yaml). Entscheidungen und Verhalten des Shops: [`../backend/shipping-methods.md`](../backend/shipping-methods.md).

Rechte wie im Ext-JS-Backend: Ressource `shipping` mit `read`, `create`, `update`, `delete` und `sql_rule` (eigenes SQL sehen und ändern). Die Verwendungen vor dem Löschen liefern `/v1/usages/shipping-method` und `/v1/usages/holiday`, Übersetzungen von Name, Beschreibung und Link der Typ `shipping-method` unter `/v1/translations`.

## `GET /v1/shipping-methods` – Versandarten

Angemeldet, Recht `shipping` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Kommentar, Standard-Sortierung `type,position,name`. Je Versandart unter anderem `type`, `calculation`, `shopId` mit `shopName` (`null` bei vorhandener ID: Shop gelöscht), `customerGroupId` mit `customerGroupName`, `countryCount` und `paymentCount` (0: gilt nirgends), `minCost`, `maxCost`, `hasFactor` und `ownSql`. Die Filter `countryId` und `paymentId` finden Versandarten, bei denen Land oder Zahlungsart gewählt ist; `shopId` und `customerGroupId` finden auch Versandarten ohne Auswahl, weil diese für alle gelten. Exportierbar als CSV und XLSX.

## `GET /v1/shipping-methods/schema` – Spalten der Liste

Angemeldet, Recht `shipping` / `read`.

## `GET /v1/shipping-methods/coverage` – Lücken

Angemeldet, Recht `shipping` / `read`. Aktive Lieferländer und aktive Zahlungsarten ohne aktive Standard-Versandart:

```json
{
  "countries": [{"id": 23, "name": "Österreich", "everywhere": false, "shops": [], "customerGroups": ["Händler"]}],
  "payments": [{"id": 4, "name": "Rechnung"}],
  "fallback": {"id": 12, "name": "Spedition"}
}
```

`everywhere`: in allen Hauptshops und für alle Kundengruppen; sonst nennen `shops` und `customerGroups`, wo die Versandart fehlt. Sind beide leer, fehlt sie nur in einzelnen Verbindungen aus Shop und Kundengruppe. `fallback` ist die Ausweich-Versandart, die in diesen Fällen gilt, `null` ohne eine. Bedingungen wie Gewicht, Lagerbestand oder eigenes SQL zählen nicht mit.

## `GET /v1/shipping-methods/{id}` – Versandart

Angemeldet, Recht `shipping` / `read`. Alle Felder aus der Tabelle unten, dazu `hasBindSql`, `hasCalculationSql`, `sqlEditable`, `shopMissing`, `customerGroupMissing`, `currency` (Währung der Beträge) und `changed`. Ohne das Recht `sql_rule` sind `bindSql` und `calculationSql` immer `null`; `hasBindSql` und `hasCalculationSql` sagen, dass etwas gespeichert ist. `404` bei unbekannter ID.

## `POST /v1/shipping-methods` – Versandart anlegen

Angemeldet, Recht `shipping` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht ist `name`. Ohne weitere Angaben ist sie inaktiv, vom Typ Standard, kostenlos und steht an letzter Stelle. Länder und Zahlungsarten muss man wählen, damit sie gilt.

| Feld | Regel |
|---|---|
| `name`, `comment` | bis 255 Zeichen, keine Emojis (`characters`) |
| `description`, `statusLink` | HTML und Link zur Sendungsverfolgung, bis 65535 Byte; `{$offerPosition.trackingcode}` steht für die Sendungsnummer |
| `active`, `position` | gilt im Shop; Stelle im Bestellabschluss |
| `type` | 0 Standard, 1 Ausweich-Versandart, 2 Aufschlag, 3 Abschlag (Beträge ohne Minus), 4 Aufschlag als eigene Position |
| `calculation` | Einheit der Staffel: 0 Gewicht (3 Nachkommastellen), 1 Preis (2), 2 Artikelanzahl (0), 3 eigene Berechnung (2). Eine neue Einheit braucht auch neue `costs` |
| `costs` | Staffel, siehe unten |
| `shippingFreeFrom` | Warenwert ab 0,01 oder `null` (nie) |
| `taxId` | Steuersatz, `null`: höchster im Warenkorb |
| `surchargeCalculation` | Aufschlag der Zahlungsart: 0 immer, 1 nicht bei versandkostenfreien Artikeln, 2 nie, 3 als eigene Position |
| `countryIds`, `paymentIds` | gilt nur dort und damit; **leer: gilt nirgends** (außer Typ 1) |
| `shopId`, `customerGroupId` | nur Hauptshops (`language_shop`); `null`: alle |
| `categoryIds`, `holidayIds` | gesperrte Kategorien und Feiertage; leer: keine |
| `bindShippingFree` | versandkostenfreie Artikel im Warenkorb: 0 gilt kostenlos, 1 gilt nicht, 2 gilt und wird berechnet |
| `bindInStock`, `bindLastStock` | 0 egal, 1 alle vorrätig, 2 alle über dem Mindestbestand; nur Abverkaufsartikel |
| `timeFrom`, `timeTo` | `"HH:MM"` oder `null`; `from` nach `to` gilt über Mitternacht |
| `weekdayFrom`, `weekdayTo` | 1 Montag bis 7 Sonntag oder `null` |
| `weightFrom`, `weightTo`, `priceFrom`, `priceTo` | Grenzen oder `null`; `below_from`, wenn das Ende vor dem Anfang liegt |
| `bindSql`, `calculationSql` | eigenes SQL, nur mit dem Recht `sql_rule` (`sql_privilege`), siehe unten |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_premium_dispatch_attributes` |

**Staffel:** `[{"from": 0, "to": 9.999, "value": 4.9, "factor": 0}, {"from": 10, "to": null, "value": 9.9, "factor": 1.5}]`. Die Zeile mit dem höchsten `from`, das nicht über dem Wert des Warenkorbs liegt, bestimmt die Kosten: `value` plus `factor` Prozent des Werts. `to` ergibt sich aus der nächsten Zeile und darf fehlen; wird es gesendet, muss es passen. Fehler je Zeile: `starts_late` (beginnt nicht bei 0, bei Artikelanzahl spätestens bei 1), `order` (nicht größer als die Zeile davor), `gap` (Lücke), `overlap` (Überschneidung), `open_end` (die letzte Zeile hat ein Ende), `decimals`.

**Eigenes SQL** wird vor dem Speichern nur lesend und mit einer Zeitgrenze von zwei Sekunden ausprobiert. Mit einem Fehler wird nichts gespeichert (`422`, `sql_` und die Codes aus `test-sql`). Ausprobiert wird auch, wenn eine Versandart mit gespeichertem SQL eingeschaltet wird; ohne das Recht `sql_rule` kommt dann nur `sql_faulty`.

Antwort `201` wie `GET`, `422` mit `errors`.

## `PUT /v1/shipping-methods/{id}` – Versandart ändern

Angemeldet, Recht `shipping` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich; unveränderte Werte werden nicht geprüft. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`.

`409` mit `code: confirm_changes` und `consequences`, bis `confirmed: true` mitkommt:

- `countries_without_shipping`: aktive Lieferländer, die danach in keinem Shop und für keine Kundengruppe mehr eine Versandart haben
- `countries_partly_without_shipping`: aktive Lieferländer, denen sie danach in einzelnen Hauptshops oder für einzelne Kundengruppen fehlt
- `countries_only_fallback`: dort bleibt nur die Ausweich-Versandart
- `payments_without_shipping`: aktive Zahlungsarten ohne Versandart
- `product_exports`: aktive Produktexporte, die den alten Namen verwenden

## `POST /v1/shipping-methods/{id}/duplicate` – Versandart kopieren

Angemeldet, Recht `shipping` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"name": "Express (Kopie)"}`. Übernimmt den gespeicherten Stand mit Kosten, Zuordnungen, Freitextfeldern, Übersetzungen und eigenem SQL. Die Kopie ist inaktiv und steht an letzter Stelle. `201` wie `GET`.

## `PUT /v1/shipping-methods/order` – Reihenfolge

Angemeldet, Recht `shipping` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [9, 12, 10]}` mit allen Versandarten in der neuen Reihenfolge. `204`; `409` mit `code: changed`, wenn eine fehlt oder dazugekommen ist.

## `DELETE /v1/shipping-methods/{id}` – Versandart löschen

Angemeldet, Recht `shipping` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `409` mit `code: in_use` und den Verwendungen; mit `?force=1` nur, wenn keine davon das Löschen verhindert. `409` mit `code: confirm_changes` wie beim Ändern, bis `?confirmed=1` mitkommt. Kosten, Zuordnungen, Freitextfelder und Übersetzungen werden mit gelöscht. `204`, `404` bei unbekannter ID.

## `POST /v1/shipping-methods/batch-delete` – mehrere löschen

Angemeldet, Recht `shipping` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [12, 13], "confirmed": true}`, bis 100 IDs. Löscht alle oder keine; Antworten wie beim Löschen einer einzelnen. Versandarten mit Verwendungen lassen sich hier nicht löschen.

## `POST /v1/shipping-methods/test-sql` – eigenes SQL ausprobieren

Angemeldet, Recht `shipping` / `sql_rule`; mit Sitzung zusätzlich `X-CSRF-Token`. Speichert nichts. Body `{"kind": "condition", "sql": "b.weight < 30", "id": 9}`; `kind` ist `condition` (Bedingung) oder `calculation` (eigener Wert), `id` darf fehlen.

Antwort `problem` (`null` ohne Fehler, sonst `code` und `term`, die Stelle), `samples` mit dem Ergebnis für einen Gast und eine angemeldete Person (`applies` oder `value`) und `exportProblem`, wenn der Text nur in Produktexporten scheitert.

Codes: `not_allowed`, `quotes`, `parentheses`, `syntax`, `unknown_column`, `unknown_table`, `unknown_function`, `ambiguous`, `several_rows`, `several_columns`, `aggregate`, `parameters`, `timeout`, `not_numeric`, `other`.

## `GET /v1/holidays` – Feiertage

Angemeldet, Recht `shipping` / `read`. Alle Feiertage nach ihrem nächsten Termin: `id`, `name`, `rule`, `date`, `shippingMethodCount` (Versandarten, die an dem Tag nicht gelten) und `changed`.

| `rule` | Bedeutung |
|---|---|
| `{"type": "fixed", "month": 12, "day": 25}` | jedes Jahr am selben Tag; `leap_day` beim 29. Februar, `day` bei einem Tag, den es nicht gibt |
| `{"type": "easter", "offset": 1}` | Tage nach Ostersonntag, -200 bis 200 |
| `{"type": "other"}` | eigene Formel, nur in Antworten; sie bleibt erhalten, solange keine andere Regel kommt |

## `GET /v1/holidays/{id}` – Feiertag

Angemeldet, Recht `shipping` / `read`. Ein Eintrag wie in der Liste, `404` bei unbekannter ID.

## `POST /v1/holidays` – Feiertag anlegen

Angemeldet, Recht `shipping` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `name` (bis 255 Zeichen, keine Emojis: `characters`) und `rule`. Das Datum rechnet der Server aus. `201` wie `GET`.

## `PUT /v1/holidays/{id}` – Feiertag ändern

Angemeldet, Recht `shipping` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `name` und `rule`, beide optional; `changed` ist Pflicht wie bei Versandarten.

## `DELETE /v1/holidays/{id}` – Feiertag löschen

Angemeldet, Recht `shipping` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Solange Versandarten ihn verwenden, `409` mit `code: in_use`; mit `?force=1` werden die Zuordnungen mit gelöscht, die Versandarten gelten dann auch an diesem Tag. `204`, `404` bei unbekannter ID.
