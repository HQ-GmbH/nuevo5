# Admin-API: Länder, Zonen, Währungen, Lokalisierungen, Einheiten, Nummernkreise

Modul `countries-currencies` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/countries-currencies.yaml`](./openapi/countries-currencies.yaml). Hintergrund: [`../backend/countries-currencies.md`](../backend/countries-currencies.md).

Für alle Bereiche gilt:

- Rechte der Ressource `config`: `read` zum Lesen, `create`, `update` und `delete` zum Schreiben.
- `PUT` verlangt `changed` vom letzten Lesen. Hat jemand anderes inzwischen gespeichert, kommt `409` mit `code: changed`; `"force": true` überschreibt. Nicht gesendete Felder behalten ihren Wert.
- Codes und Pflichtangaben werden nur bei neuen und geänderten Werten geprüft. Alte Einträge mit fehlenden oder ungewöhnlichen Codes bleiben speicherbar.
- `DELETE` antwortet mit `409` und `code: in_use`, solange der Eintrag verwendet wird. Wird nur etwas mit gelöscht, bestätigt `?force=1` das.
- Nach dem Speichern wird der HTTP-Cache geleert (nicht bei Nummernkreisen).

### Folgen bestätigen

Länder, Zonen und Währungen werden an manchen Stellen über ihren Code oder Namen gefunden statt über die ID. Ändert sich dieser, antwortet `PUT` mit `409`, `code: confirm_changes` und `consequences`. Mit `"confirmed": true` wird gespeichert. Jede Folge hat `type`, `count`, `examples` (Namen, höchstens fünf) und `effect`:

| `effect` | Bedeutung |
|---|---|
| `adjusted` | wird beim Speichern mit geändert |
| `check` | bitte prüfen, der Shop kann es nicht selbst entscheiden |
| `info` | bleibt, wie es ist |

| `type` | Bedeutung |
|---|---|
| `risk_rules` | Risikoregeln nennen den alten Code oder Namen |
| `risk_rules_check` | Risikoregeln mit einem Muster oder mit dem neuen Code oder Namen |
| `payment_surcharges` | Länderaufschläge von Zahlungsarten |
| `seller_country` | das Land ist das Land des Verkäufers in den Einstellungen der E-Rechnung |
| `leaves_eu`, `joins_eu` | der Code gehört nicht mehr bzw. neu zur EU (E-Rechnung, OSS) |
| `oss_rules` | OSS-Regeln des Landes behalten ihren Satz |
| `product_exports` | aktive Produktexporte berechnen in ihrer Vorlage Versandkosten für den alten Code (`shippingcost`) |
| `orders` | Bestellungen mit diesem Land; neue Belege nennen den neuen Code |
| `tax_rules` | Steuerregeln des Landes ziehen in die neue Zone um |
| `zone_tax_rules` | Steuerregeln für die ganze alte oder neue Zone |
| `zone_risk_rules` | Risikoregeln für die alte oder neue Zone |
| `zone_inactive` | Risikoregeln für eine Zone, die abgeschaltet wird; sie greifen dann nicht mehr |

## `GET /v1/countries` – Länder

Recht `config` / `read`. Liste nach dem Listen-Schema mit `id`, `name`, `isoName`, `iso`, `iso3`, `areaId`, `areaName`, `active`, `allowShipping`, `taxFree`, `taxFreeUstId`, `position`, `stateCount` und `shippingMethodCount` (aktive Versandarten, die in das Land liefern).

## `GET /v1/countries/schema` – Spalten der Liste

Recht `config` / `read`.

## `POST /v1/countries` – Anlegen

Recht `config` / `create`. Pflicht: `name`, `iso` (zwei Großbuchstaben), `iso3` (drei), `areaId`. Ohne Angabe: aktiv, Lieferung erlaubt, mit Steuer. Antwort `201` wie beim Lesen.

## `GET /v1/countries/{id}` – Lesen

Recht `config` / `read`. Dazu `attributes` (Freitextfelder), `states` (Bundesländer mit eigenem `changed`), `euMember` und `usage` mit `shippingMethods`, `paymentMethods` und `taxRules`. Ein neues Land hat keine Versandart, bis es dort ausgewählt ist.

## `PUT /v1/countries/{id}` – Ändern

Recht `config` / `update`. Neuer ISO-Code oder neue Zone: siehe „Folgen bestätigen“. Eigene Fehlercodes: `format`, `taken`, `needs_display` und `no_states` (Bundesland als Pflichtangabe braucht die Anzeige und mindestens ein aktives Bundesland), `last_active` (letztes aktives Land).

## `DELETE /v1/countries/{id}` – Löschen

Recht `config` / `delete`. Gesperrt, solange Bestellungen, Kunden, Risikoregeln oder Customer Streams das Land verwenden, und beim letzten aktiven Land (`code: last_active`). Bundesländer, Steuerregeln, Länderaufschläge und die Auswahl bei Versand- und Zahlungsarten werden mit gelöscht.

## `POST /v1/countries/batch` – Mehrere Länder ändern

Recht `config` / `update`. `ids` (höchstens 500) und `set` mit `active`, `allowShipping` oder `areaId`; alle oder keines. Folgen einer neuen Zone: siehe „Folgen bestätigen“. Antwort: `updated`.

## `POST /v1/countries/{id}/states` – Bundesland anlegen

Recht `config` / `update`. Pflicht: `name`, `shortCode` (je Land eindeutig).

## `PUT /v1/countries/{id}/states/{stateId}` – Bundesland ändern

Recht `config` / `update`. Das Bundesland behält seine ID. `409` mit `code: last_state`, wenn das Land ein Bundesland verlangt und dies das letzte aktive ist.

## `DELETE /v1/countries/{id}/states/{stateId}` – Bundesland löschen

Recht `config` / `update`. Gesperrt, solange Bestellungen oder Kunden es verwenden, und mit `last_state` wie beim Ändern. Steuerregeln werden mit gelöscht.

## `GET /v1/country-areas` – Zonen

Recht `config` / `read`. Liste mit `id`, `name`, `active`, `countryCount`, `activeCountryCount`, `taxRuleCount` (Regeln für die ganze Zone).

## `GET /v1/country-areas/schema` – Spalten der Liste

Recht `config` / `read`.

## `POST /v1/country-areas` – Anlegen

Recht `config` / `create`. Pflicht: `name` (eindeutig). Antwort `201` wie beim Lesen.

## `GET /v1/country-areas/{id}` – Lesen

Recht `config` / `read`. Dazu `countries` und `taxRuleCount`.

## `PUT /v1/country-areas/{id}` – Ändern

Recht `config` / `update`. Neuer Name oder Abschalten, wenn Risikoregeln die Zone nennen: siehe „Folgen bestätigen“.

## `DELETE /v1/country-areas/{id}` – Löschen

Recht `config` / `delete`. Gesperrt, solange Länder in der Zone sind oder Risikoregeln sie nennen. Steuerregeln für die ganze Zone werden mit gelöscht.

## `GET /v1/currencies` – Währungen

Recht `config` / `read`. Liste mit `id`, `name`, `code`, `symbol`, `symbolPosition`, `factor`, `position`, `standard`, `shopCount`.

## `GET /v1/currencies/schema` – Spalten der Liste

Recht `config` / `read`.

## `POST /v1/currencies` – Anlegen

Recht `config` / `create`. Pflicht: `name`, `code` (drei Großbuchstaben), `symbol`, `factor` (größer als 0). `symbolPosition`: `0` wie in der Sprache üblich, `16` rechts, `32` links. Antwort `201` wie beim Lesen.

## `GET /v1/currencies/{id}` – Lesen

Recht `config` / `read`. Dazu `standard`, `codeLocked` (es gibt Bestellungen) und `shops`.

## `PUT /v1/currencies/{id}` – Ändern

Recht `config` / `update`. Fehlercodes: `code_in_use`, `default_factor` (der Kurs der Standardwährung ist 1). Nennen Risikoregeln die Währung: siehe „Folgen bestätigen“.

## `DELETE /v1/currencies/{id}` – Löschen

Recht `config` / `delete`. Gesperrt, solange Bestellungen, Shops, Produktexporte oder Risikoregeln sie verwenden; die Standardwährung immer (`code: default_currency`).

## `GET /v1/locales` – Lokalisierungen

Recht `config` / `read`. Liste mit `id`, `code`, `language`, `territory`, `shopCount`, `userCount`. Filter `used`: von einem Shop oder Benutzer verwendet.

## `GET /v1/locales/schema` – Spalten der Liste

Recht `config` / `read`.

## `POST /v1/locales` – Anlegen

Recht `config` / `create`. Pflicht: `code` (z. B. `de_AT`), `language`, `territory`. Antwort `201` wie beim Lesen.

## `GET /v1/locales/{id}` – Lesen

Recht `config` / `read`. Dazu `base` (Deutsch oder Englisch), `codeLocked`, `shops`, `userCount`, `snippetCount`.

## `PUT /v1/locales/{id}` – Ändern

Recht `config` / `update`. Der Code steht fest, sobald die Lokalisierung verwendet wird (`code_in_use`).

## `DELETE /v1/locales/{id}` – Löschen

Recht `config` / `delete`. Gesperrt, solange Shops, Benutzer oder die Sprachauswahl des Backends sie verwenden; Deutsch und Englisch immer (`code: base_locale`). Textbausteine werden mit gelöscht.

## `GET /v1/units` – Preiseinheiten

Recht `config` / `read`. Liste mit `id`, `name`, `unit`, `articleCount`.

## `GET /v1/units/schema` – Spalten der Liste

Recht `config` / `read`.

## `POST /v1/units` – Anlegen

Recht `config` / `create`. Pflicht: `name`, `unit` (Kurzform). Antwort `201` wie beim Lesen.

## `GET /v1/units/{id}` – Lesen

Recht `config` / `read`. Dazu `articleCount`.

## `PUT /v1/units/{id}` – Ändern

Recht `config` / `update`. Der Suchindex bekommt die Änderung über den Rückstand.

## `DELETE /v1/units/{id}` – Löschen

Recht `config` / `delete`. Gesperrt, solange Artikel sie verwenden.

## `GET /v1/number-ranges` – Nummernkreise

Recht `config` / `read`. Liste mit `id`, `name`, `description`, `number` (zuletzt vergebene Nummer), `next`, `kind` (`customers`, `orders`, `articles`, `documents`, `unused`, `unknown`), `documentTypes` und `accounting` (Belege, die aufbewahrt werden müssen). Nutzt eine Belegart die Nummern der Bestellungen, steht sie dort unter `documentTypes`.

## `GET /v1/number-ranges/schema` – Spalten der Liste

Recht `config` / `read`.

## `POST /v1/number-ranges` – Anlegen

Recht `config` / `create`. Kritische Aktion: verlangt das Passwort (`403`, `code: password_required`), mit einem Zugriffstoken nicht möglich. Pflicht: `name` (höchstens 25 Zeichen), `description`, `number`. Antwort `201` wie beim Lesen.

## `GET /v1/number-ranges/{id}` – Lesen

Recht `config` / `read`. Dazu `deletable` und `check` für den gespeicherten Wert.

## `PUT /v1/number-ranges/{id}` – Ändern

Recht `config` / `update`. Nur `description`. Der Name steht fest, weil Shop, Belegarten und Plugins den Nummernkreis darüber finden.

## `DELETE /v1/number-ranges/{id}` – Löschen

Recht `config` / `delete`. Kritische Aktion wie beim Anlegen. `409` mit `code: range_in_use` für Nummernkreise, die der Shop oder eine Belegart braucht.

## `GET /v1/number-ranges/missing` – Fehlende Nummernkreise

Recht `config` / `read`. Nummernkreise, die eine Belegart braucht und die es nicht gibt; bis dahin lässt sich ein solcher Beleg nicht erstellen. Ohne `doc_3` bekommt die Stornorechnung die Nummer der Rechnung.

## `GET /v1/number-ranges/{id}/check` – Vorschau für einen Wert

Recht `config` / `read`. Parameter `number` (ohne Angabe der gespeicherte Wert). Antwort: `next`, `nextLabel` (mit Präfix bei Artikeln), `highest`, `issuedAbove`, `nextTaken`, `complete` (`false`: nicht alle vergebenen Nummern sind bekannt, bei Nummernkreisen von Plugins und Nummern mit Buchstaben) und `decision` (`allowed`, `confirm`, `refused`). Es wird nichts gespeichert oder reserviert.

## `PUT /v1/number-ranges/{id}/number` – Nummer setzen

Recht `config` / `update`. Kritische Aktion mit Passwort, wird protokolliert. `number` ist die neue zuletzt vergebene Nummer, `expected` der gelesene Wert.

| `409` mit `code` | Bedeutung |
|---|---|
| `number_changed` | der Shop hat inzwischen eine Nummer vergeben; `number` nennt den neuen Stand. Lässt sich nicht übergehen |
| `numbers_issued` | es gibt Rechnungen, Gutschriften oder andere aufzubewahrende Belege mit höheren Nummern; der Wert ist nicht möglich |
| `confirm_lower` | es gibt höhere Nummern (Bestellungen, Kunden, Lieferscheine; beim Erhöhen auch Belege), oder beim Senken sind nicht alle vergebenen Nummern bekannt; `"confirmed": true` speichert trotzdem |

Die beiden letzten enthalten `check` wie die Vorschau.
