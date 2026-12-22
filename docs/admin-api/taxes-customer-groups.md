# Admin-API: Steuern, Kundengruppen, Preisgruppen

Modul `taxes-customer-groups` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/taxes-customer-groups.yaml`](./openapi/taxes-customer-groups.yaml). Hintergrund: [`../backend/taxes-customer-groups.md`](../backend/taxes-customer-groups.md).

Für alle drei Bereiche gilt:

- Rechte der Ressource `config`: `read` zum Lesen, `create`, `update` und `delete` zum Schreiben. Ausnahme: Kunden verschieben braucht `customer` / `update`.
- `PUT` verlangt `changed` vom letzten Lesen. Hat jemand anderes inzwischen gespeichert, kommt `409` mit `code: changed`; `"force": true` überschreibt. Nicht gesendete Felder behalten ihren Wert.
- `DELETE` antwortet mit `409` und `code: in_use`, solange der Eintrag verwendet wird (siehe „Verwendung vor dem Löschen“). Wird nur etwas mit gelöscht, bestätigt `?force=1` das.
- Nach dem Speichern wird der HTTP-Cache geleert. Ein Suchindex (Elasticsearch/OpenSearch) braucht nach geänderten Regeln, Kunden- oder Preisgruppen einen neuen Aufbau.

## `GET /v1/taxes` – Steuersätze

Recht `config` / `read`. Liste nach dem Listen-Schema mit `id`, `name`, `rate`, `articleCount`, `ruleCount`, `activeRuleCount`.

## `GET /v1/taxes/schema` – Spalten der Steuersätze

Recht `config` / `read`.

## `POST /v1/taxes` – Steuersatz anlegen

Recht `config` / `create`. Pflicht: `name` (höchstens 30 Zeichen), `rate` (0 bis 100, höchstens zwei Nachkommastellen). Antwort `201` wie beim Lesen.

## `GET /v1/taxes/{id}` – Steuersatz mit Regeln

Recht `config` / `read`. Dazu `articleCount`, `sameRate` (andere Steuersätze mit demselben Wert; Importe, die über den Prozentsatz zuordnen, können sie nicht unterscheiden) und `rules`. Eine Regel nennt Kundengruppe, Zone, Land und Bundesland mit ID und Name, `ossSuggestion` (gehört zur OSS-Vorbelegung) und `issue`:

| `issue` | Bedeutung |
|---|---|
| `never` | Zone, Land und Bundesland passen nicht zusammen, die Regel gilt nie |
| `incomplete` | Zone oder Land fehlt, eine Regel für die ganze Zone gewinnt deshalb |
| `duplicate` | eine andere aktive Regel hat dieselben Bedingungen, der Zufall entscheidet |

## `PUT /v1/taxes/{id}` – Steuersatz ändern

Recht `config` / `update`. Ändert nur Name und Satz, nie die Regeln.

## `DELETE /v1/taxes/{id}` – Steuersatz löschen

Recht `config` / `delete`. Gesperrt, solange Artikel, Versandarten, Gutscheine oder Bestellungen den Satz verwenden. Regeln werden mit gelöscht.

## `GET /v1/taxes/{id}/resolve` – Welcher Satz gilt?

Recht `config` / `read`. Parameter `customerGroupId` (Pflicht), `countryId`, `stateId`. Dieselbe Auswahl wie im Shop. Antwort: `rate`, `ruleId` (`null`: der Satz selbst gilt), `matchingRuleIds` (alle passenden Regeln, die geltende zuerst), `ambiguous`, `countryTaxFree`, `countryTaxFreeWithVatId` (Einstellungen des Landes).

## `POST /v1/taxes/{id}/rules` – Steuerregel anlegen

Recht `config` / `update`. Pflicht: `name`, `rate`, `customerGroupId`; `active` ist ohne Angabe `true`. Vom Bundesland, Land und der Zone genügt die genaueste Angabe, den Rest ergänzt der Server. `422` mit `duplicate_rule`, wenn eine aktive Regel dieselben Bedingungen hat.

## `PUT /v1/taxes/{id}/rules/{ruleId}` – Steuerregel ändern

Recht `config` / `update`. Die Regel behält ihre ID.

## `DELETE /v1/taxes/{id}/rules/{ruleId}` – Steuerregel löschen

Recht `config` / `update`.

## `GET /v1/customer-groups` – Kundengruppen

Recht `config` / `read`. Liste nach dem Listen-Schema mit `id`, `key`, `name`, `showGross`, `discount` (0, wenn ausgeschaltet), `minimumOrder`, `customerCount`.

## `GET /v1/customer-groups/schema` – Spalten der Kundengruppen

Recht `config` / `read`.

## `POST /v1/customer-groups` – Kundengruppe anlegen

Recht `config` / `create`. Pflicht: `key` (1 bis 15 Zeichen: Buchstabe zuerst, dann Buchstaben, Ziffern, `_`, `-`; eindeutig ohne Unterschied der Groß- und Kleinschreibung) und `name`. Hat der Shop eine OSS-Vorbelegung, bekommt die neue Gruppe dieselben Regeln.

## `GET /v1/customer-groups/{id}` – Kundengruppe

Recht `config` / `read`.

| Feld | Bedeutung |
|---|---|
| `showGross` | Preise im Shop mit Steuer |
| `enterGross` | Artikelpreise im Backend mit Steuer eingeben (gespeichert wird immer ohne) |
| `discountActive`, `discount` | Rabatt in Prozent auf alle Artikel |
| `minimumOrder`, `minimumOrderSurcharge` | Mindestbestellwert; Zuschlag darunter, 0 = keine Bestellung möglich |
| `basketDiscounts` | Rabatt ab Warenwert: `from`, `discount` |
| `attributes` | Freitextfelder aus `s_core_customergroups_attributes` |
| `default` | Standardgruppe, nicht löschbar |
| `keyLocked`, `keyUsages` | ob und wo das Kürzel verwendet wird |
| `customerCount`, `pendingCustomerCount` | Kunden der Gruppe und solche, die auf ihre Freischaltung warten |
| `taxRules` | aktive Steuerregeln der Gruppe und die höchste Zahl bei einer anderen |

## `PUT /v1/customer-groups/{id}` – Kundengruppe ändern

Recht `config` / `update`. Ein verwendetes Kürzel lässt sich nicht ändern (`422`, `key_in_use`).

## `DELETE /v1/customer-groups/{id}` – Kundengruppe löschen

Recht `config` / `delete`. Die Standardgruppe bleibt (`409`, `default_group`). Gesperrt, solange Kunden, Shops, Versandarten, Gutscheine, Produktexporte, Risikoregeln, Customer Streams oder nicht versendete Newsletter die Gruppe verwenden. Preise, Steuerregeln, Preisgruppen-Rabatte und Ausschlüsse der Gruppe werden mit gelöscht.

## `POST /v1/customer-groups/{id}/customers/move` – Kunden verschieben

Recht `customer` / `update`. Ein Schritt mit bis zu 50 Kunden: `targetId`, `afterId`. Mit `lastId` als `afterId` wiederholen, bis `finished` wahr ist. `failed` nennt Kunden, deren Daten der Shop ablehnt oder deren Shop abgeschaltet ist; sie bleiben in ihrer Gruppe.

## `GET /v1/price-groups` – Preisgruppen

Recht `config` / `read`. Liste nach dem Listen-Schema mit `id`, `name`, `discountCount`, `highestDiscount`, `articleCount`.

## `GET /v1/price-groups/schema` – Spalten der Preisgruppen

Recht `config` / `read`.

## `POST /v1/price-groups` – Preisgruppe anlegen

Recht `config` / `create`. Pflicht: `name`. `discounts`: Liste aus `customerGroupId`, `from` (ganze Stückzahl ab 1), `discount` (Prozent).

## `GET /v1/price-groups/{id}` – Preisgruppe

Recht `config` / `read`.

## `PUT /v1/price-groups/{id}` – Preisgruppe ändern

Recht `config` / `update`. `discounts` ersetzt alle Staffeln; Zeilen mit gleicher Kundengruppe und Stückzahl behalten ihre ID.

## `DELETE /v1/price-groups/{id}` – Preisgruppe löschen

Recht `config` / `delete`. Gesperrt, solange die Preisgruppe bei Artikeln eingeschaltet ist. Bei Artikeln, die sie ausgeschaltet haben, wird die Angabe geleert.
