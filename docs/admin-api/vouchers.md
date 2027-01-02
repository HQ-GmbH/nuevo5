# Admin-API: Rabattaktionen und Gutscheine

Modul `vouchers` der [Admin-API](./README.md). „Eintrag“ meint unten jede Art. Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/vouchers.yaml`](./openapi/vouchers.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/vouchers.md`](../backend/vouchers.md).

Rechte wie im Ext-JS-Backend mit der Ressource `voucher`: `read`, `create`, `update`, `delete`, `export` (Listen exportieren) und `generate` (Codes erzeugen und ihren Status ändern). Die Verwendungen vor dem Löschen liefert `/v1/usages/voucher`, den Fortschritt beim Erzeugen `/v1/background-runs/voucher_codes/{id}`.

## `GET /v1/vouchers` – Rabattaktionen und Gutscheine

Angemeldet, Recht `voucher` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Bezeichnung, Code, Bestellnummer, Wert und individuellen Codes, Standard-Sortierung `-id`. Je Eintrag unter anderem `type` (Art: `discount`, `none`), `mode` (`general`: ein Code für alle, `individual`: individuelle Codes), `status` (`active`, `planned`, `expired`, `exhausted`, `no_codes`: noch keine individuellen Codes), `value` mit `percental` und `currency`, `redeemed` (Einlösungen) und `numberOfUnits`. Der Filter `individualCode` findet den Eintrag zu einem Code. Exportierbar als CSV und XLSX mit dem Recht `voucher` / `export`.

## `GET /v1/vouchers/schema` – Spalten der Liste

Angemeldet, Recht `voucher` / `read`.

## `GET /v1/vouchers/form-options` – Steuersätze und Währung

Angemeldet, Recht `voucher` / `read`. `taxes`, `defaultTaxRate` (Satz der Steuer `default` aus den Grundeinstellungen) und `currency` (Währung des Standardshops; andere Shops rechnen um).

## `GET /v1/vouchers/{id}` – Ein Eintrag

Angemeldet, Recht `voucher` / `read`. Alle Felder aus der Tabelle unten, dazu `redeemed`, `status`, `currency`, `codes` (Zahlen `total`, `free`, `reserved`, `redeemed`, `inCart`; `null` bei einem allgemeinen Code), `run` (laufende Erzeugung oder `null`) und `changed`. `404` bei unbekannter ID.

## `POST /v1/vouchers` – Rabattaktion oder Gutschein anlegen

Angemeldet, Recht `voucher` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `description`, `mode`, `orderCode` und `value`, bei einem allgemeinen Code auch `voucherCode` und `numberOfUnits`.

| Feld | Regel |
|---|---|
| `description` | Bezeichnung im Backend, bis 255 Zeichen |
| `type` | Art: `discount` (Rabattaktion, Standard beim Anlegen) oder `none` (nicht festgelegt), siehe [`../backend/vouchers.md`](../backend/vouchers.md#arten); ein anderer Wert ergibt `422` mit `option` |
| `mode` | `general` oder `individual` |
| `voucherCode` | bis 100 Zeichen, ohne `\`; `taken`, wenn ein anderer Eintrag oder ein individueller Code ihn hat (Groß- und Kleinschreibung zählt nicht) |
| `orderCode` | Nummer der Position in Warenkorb und Bestellung, bis 100 Zeichen; `taken` bei einem anderen Eintrag, `article`, wenn ein Artikel sie hat, `in_cart`, solange der Code in einem Warenkorb liegt |
| `numberOfUnits`, `perCustomer` | Einlösungen insgesamt und je Kundenkonto ab 1, nur bei einem allgemeinen Code |
| `percental`, `value` | Prozent (über 0 bis 100) oder Betrag |
| `minimumCharge` | Mindestbestellwert; bei einem Betrag und der Art `none` mindestens so hoch (`below_value`). Standard beim Anlegen: der Betrag, bei Prozent 0. Mit diesem Standard wird eine Rabattaktion kaum gekürzt, weil ihr Code in kleineren Warenkörben nicht gilt; dafür einen kleineren Wert senden |
| `shippingFree` | ohne Versandkosten |
| `validFrom`, `validTo` | `YYYY-MM-DD` oder `null`, beide Tage zählen mit; `before_start`, wenn das Ende vor dem Anfang liegt |
| `tax` | `default`, `auto`, `none` oder die ID eines Steuersatzes als Text |
| `shopId`, `customerGroupId`, `customerStreamIds` | gilt nur dort bzw. nur für diese Kundschaft |
| `manufacturerId`, `articleNumbers` | ein passender Artikel muss im Warenkorb liegen, bis 500 Artikelnummern |
| `strict` | Rabatt und Mindestbestellwert nur auf die passenden Artikel |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_emarketing_vouchers_attributes` |

Antwort `201` wie `GET`, `422` mit `errors`, `409` mit `code: busy`, wenn gerade Codes erzeugt werden und die Wartezeit von 10 Sekunden nicht reicht.

## `PUT /v1/vouchers/{id}` – Eintrag ändern

Angemeldet, Recht `voucher` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`. Gespeicherte Verweise auf gelöschte Artikel, Steuersätze usw. bleiben gültig, neue müssen vorhanden sein. `mode` lässt sich nur ändern, solange es keine individuellen Codes gibt (`has_codes`).

## `DELETE /v1/vouchers/{id}` – Eintrag löschen

Angemeldet, Recht `voucher` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `409` mit `code: in_use` und den Verwendungen bei eingelösten oder vergebenen Codes, Codes in Warenkörben, laufender Erzeugung und Newslettern, die noch nicht versendet sind. Freie Codes werden mit `?force=1` mit gelöscht; dasselbe gilt für den Eintrag der Geburtstags-E-Mail (`voucher-birthday-mail`). Bestellungen behalten ihre Position. `204`, `404` bei unbekannter ID.

## `POST /v1/vouchers/delete` – mehrere Einträge löschen

Angemeldet, Recht `voucher` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2]}` mit bis zu 100 IDs, wahlweise `force`. Jeder Eintrag wird einzeln geprüft und gelöscht. Antwort: `deleted`, `notFound` und `inUse` (`id`, `description`, `forceable`).

## `GET /v1/vouchers/{id}/codes` – individuelle Codes

Angemeldet, Recht `voucher` / `read`. Suche (`q`) in Code, Kundennummer und Name. Je Code `state` (`free`, `reserved`: einer Kundin oder einem Kunden zugeordnet oder mit einem Newsletter versendet, `redeemed`), `inCart` und die Angaben zur Kundin oder zum Kunden. Export mit dem Recht `voucher` / `export`; er gilt als Export mit personenbezogenen Daten und wird protokolliert.

## `GET /v1/vouchers/{id}/codes/schema` – Spalten der Codeliste

Angemeldet, Recht `voucher` / `read`.

## `PUT /v1/vouchers/{id}/codes/{codeId}` – Status eines Codes ändern

Angemeldet, Recht `voucher` / `generate`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"redeemed": true}` markiert den Code als eingelöst, `false` macht ihn wieder einlösbar. Ein zurückgenommener Code bleibt vergeben, er wird also nie ersetzt oder neu verteilt. Antwort: der Code.

## `POST /v1/vouchers/{id}/codes/runs` – Codes erzeugen

Angemeldet, Recht `voucher` / `generate`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"mode": "append", "count": 500, "pattern": "SOMMER-%s%s%s%s%d%d%d%d"}`:

- `mode`: `append` ergänzt Codes, `replace` ersetzt die freien. Eingelöste und vergebene Codes sowie Codes in Warenkörben bleiben immer.
- `count`: 1 bis 1.000.000 neue Codes.
- `pattern`: `%s` Zufallsbuchstabe, `%d` Zufallsziffer, sonst Buchstaben ohne Umlaute, Ziffern und `. _ + # * ! : / -`; höchstens 100 Zeichen je Code. `null`: zehn Zeichen ohne 0, O, 1 und I. `422` mit `invalid` oder mit `too_simple`, wenn es je Code des Eintrags weniger als 10.000 Möglichkeiten gibt.

Bis 5.000 Codes (neue und zu entfernende zusammen) ist der Lauf mit der Antwort fertig, sonst arbeitet die Hintergrundverarbeitung weiter (`background: true`). Antwort `201` mit dem Lauf. Ist er weder fertig noch im Hintergrund, nennt `backgroundError` den Grund, z. B. `codes_exhausted`. `409`: `run_active` (es läuft schon eine Erzeugung), `not_individual`, `busy`.

## `POST /v1/vouchers/{id}/codes/runs/{runId}/cancel` – Erzeugen abbrechen

Angemeldet, Recht `voucher` / `generate`; mit Sitzung zusätzlich `X-CSRF-Token`. Endgültig; bereits erzeugte Codes bleiben. `409` mit `code: closed`, wenn der Lauf schon fertig ist.

## `POST /v1/vouchers/{id}/codes/runs/{runId}/resume` – Erzeugen fortsetzen

Angemeldet, Recht `voucher` / `generate`; mit Sitzung zusätzlich `X-CSRF-Token`. Setzt einen nach einem Fehler angehaltenen Lauf an derselben Stelle fort. `409` mit `code: closed`, wenn er schon fertig ist.
