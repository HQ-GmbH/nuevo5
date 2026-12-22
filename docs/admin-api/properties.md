# Admin-API: Eigenschaften

Modul `properties` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/properties.yaml`](./openapi/properties.yaml).

| Begriff im Backend | Beispiel | Endpunkte | Tabelle | Klassisches Modul |
|---|---|---|---|---|
| Set | „Kissen“ | `property-sets` | `s_filter` | Set |
| Eigenschaft | „Farbe“ | `property-groups` | `s_filter_options` | Gruppe |
| Wert | „rot“ | `property-values` | `s_filter_values` | Option |

Ein Artikel hat ein Set. Das Set legt fest, welche Eigenschaften er haben kann und in welcher Reihenfolge der Shop sie zeigt. Eine Eigenschaft kann in mehreren Sets stehen; ihre Werte gelten für alle. Welche Werte ein Artikel hat, ändert `PUT /v1/articles/{id}/properties` ([`articles.md`](./articles.md)). Namen in anderen Sprachen: `/v1/translations/{type}/{id}` mit `property-set`, `property-group` und `property-value` ([`shared-records.md`](./shared-records.md)).

Rechte der Ressource `property`: `read`, `create`, `update`, `delete`. Die Reihenfolge und die Zuordnung zu Sets brauchen `update`.

Gemeinsam für alle drei:

- `PUT` verlangt `changed` aus der letzten Antwort (`409` mit `changed`, wenn inzwischen jemand anderes gespeichert hat; `"force": true` überschreibt). Fehlende Felder behalten ihren Wert.
- `DELETE` ohne `force=1` antwortet mit `409` und `code: in_use`, wenn der Datensatz verwendet wird, und nennt die Verwendungen. Mit `force=1` wird gelöscht, außer ein Product Stream filtert nach dem Wert (`forceable: false`).
- Gelöscht werden auch Freitextfelder und Übersetzungen.
- Nach dem Speichern wird der HTTP-Cache erneuert, wenn Artikel betroffen sind. Bei eingeschaltetem Elasticsearch kommen die Eigenschaft und die betroffenen Artikel in den Backlog, bei einem Wert nur die Artikel mit diesem Wert.

## `GET /v1/property-sets` – Sets

Angemeldet, Recht `property` / `read`. Liste nach den Regeln unter „Listen“, Suche (`q`) im Namen, Standard-Sortierung `position,name`. Je Set `id`, `name`, `position`, `comparable`, `sortMode`, `groupCount` (Eigenschaften) und `articleCount`.

`sortMode` bestimmt, wie der Shop die Werte innerhalb jeder Eigenschaft sortiert: `0` alphanumerisch, `1` als Zahl, `3` in der eigenen Reihenfolge der Werte.

## `GET /v1/property-sets/schema` – Spalten der Set-Liste

Angemeldet, Recht `property` / `read`.

## `GET /v1/property-sets/{id}` – Set

Angemeldet, Recht `property` / `read`. Wie in der Liste, dazu `groups` (Eigenschaften in ihrer Reihenfolge mit `valueCount`, `articleCount` – Artikel dieses Sets mit einem Wert der Eigenschaft – und den ersten 8 Werten als `examples`), `attributes` und `changed`.

## `POST /v1/property-sets` – Set anlegen

Angemeldet, Recht `property` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. `name` (Pflicht, bis 255 Zeichen), `position` (sonst am Ende), `comparable` (Standard `true`), `sortMode` (Standard `0`), `groupIds` (Eigenschaften in ihrer Reihenfolge, höchstens 500), `attributes`. Antwort `201` wie `GET`.

## `PUT /v1/property-sets/{id}` – Set ändern

Angemeldet, Recht `property` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `POST`. `groupIds` ersetzt Zuordnung und Reihenfolge; ohne `groupIds` bleiben beide. Wird eine Eigenschaft entfernt, behalten Artikel ihre Werte; der Shop zeigt sie nicht mehr.

## `DELETE /v1/property-sets/{id}` – Set löschen

Angemeldet, Recht `property` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Die Artikel des Sets haben danach kein Set (`resets`). `204`.

## `GET /v1/property-groups` – Eigenschaften

Angemeldet, Recht `property` / `read`. Suche (`q`) im Namen, Standard-Sortierung `name`. Je Eigenschaft `id`, `name`, `filterable` (Filter in Listen des Shops), `slider`, `sliderUnit`, `sliderDigits`, `sliderStep` (Schieberegler, siehe unten), `valueCount` und `setCount`.

## `GET /v1/property-groups/schema` – Spalten der Eigenschaften-Liste

Angemeldet, Recht `property` / `read`.

## `GET /v1/property-groups/{id}` – Eigenschaft

Angemeldet, Recht `property` / `read`. Wie in der Liste, statt `setCount` die `sets` (`id`, `name`, `sortMode`), dazu `attributes` und `changed`.

## `POST /v1/property-groups` – Eigenschaft anlegen

Angemeldet, Recht `property` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. `name` (Pflicht), `filterable` (Standard `true`), `slider` (Standard `false`), `sliderUnit` (bis 30 Zeichen, ohne `<` und `>`), `sliderDigits` (0 bis 4), `sliderStep` (größer 0, höchstens so viele Nachkommastellen wie `sliderDigits`, sonst `422` `decimals`; `null` = automatisch), `attributes`. Antwort `201` wie `GET`.

## `PUT /v1/property-groups/{id}` – Eigenschaft ändern

Angemeldet, Recht `property` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `POST`.

## `DELETE /v1/property-groups/{id}` – Eigenschaft löschen

Angemeldet, Recht `property` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht auch alle Werte der Eigenschaft und entfernt sie aus Sets und Artikeln. `204`.

## `GET /v1/property-values` – Werte

Angemeldet, Recht `property` / `read`. Alle Werte, die einer Eigenschaft mit `filter[groupId]=4`. Suche (`q`) im Wert, Standard-Sortierung `group,position`. Je Wert `id`, `groupId`, `group` (Name der Eigenschaft), `value`, `position` (gespeicherte Zahl), `place` (Platz in der Reihenfolge der Eigenschaft ab 1, auch bei gleichen oder lückenhaften Positionen), `articleCount`, `mediaId`, `mediaName`, `mediaPath` und `previewPath` (`null` ohne Bild), `manualNumber` (von Hand eingetragene Zahl), `number` (Zahl, die der Schieberegler nutzt), `numberReason` und `numberSuggestion`.

## `GET /v1/property-values/schema` – Spalten der Werte-Liste

Angemeldet, Recht `property` / `read`.

## `GET /v1/property-values/{id}` – Wert

Angemeldet, Recht `property` / `read`. Wie in der Liste, dazu `attributes` und `changed`.

## `POST /v1/property-values` – Wert anlegen

Angemeldet, Recht `property` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. `groupId` und `value` (beide Pflicht), `mediaId` (Bild aus der Medienverwaltung oder `null`), `manualNumber` (Zahl für den Schieberegler, höchstens 4 Nachkommastellen, oder `null`), `attributes`. Der Wert kommt ans Ende der Reihenfolge. Je Eigenschaft gibt es jeden Text nur einmal, ohne Unterschied zwischen Groß- und Kleinschreibung (`422`, `value` / `taken`). Antwort `201` wie `GET`.

## `PUT /v1/property-values/{id}` – Wert ändern

Angemeldet, Recht `property` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `value`, `mediaId`, `manualNumber`, `attributes`. Ein neuer Text ohne `manualNumber` entfernt die bisher eingetragene Zahl, weil sie zum alten Text gehörte. Die Eigenschaft eines Werts lässt sich nicht ändern.

## `DELETE /v1/property-values/{id}` – Wert löschen

Angemeldet, Recht `property` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Entfernt den Wert auch bei den Artikeln. `204`.

## `GET /v1/property-groups/{id}/values/order` – Reihenfolge der Werte

Angemeldet, Recht `property` / `read`. `data` (`id`, `value`) in der gespeicherten Reihenfolge, höchstens die ersten 1000; `total` zählt alle; `changed`. Der Shop nutzt diese Reihenfolge nur in Sets mit `sortMode` `3`.

## `PUT /v1/property-groups/{id}/values/order` – Reihenfolge ändern

Angemeldet, Recht `property` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Neben `changed` genau eines von:

| Feld | Bedeutung |
|---|---|
| `{"valueIds": [12, 9, 10]}` | neue Reihenfolge, jeder Wert der Eigenschaft genau einmal |
| `{"sort": "alphanumeric"}` | alle alphanumerisch sortieren; `"numeric"` als Zahl (Komma oder Punkt) |
| `{"move": {"valueId": 12, "to": 3}}` | einen Wert auf den dritten Platz schieben |

Antwort wie `GET`.

## `GET /v1/property-groups/{id}/values/numbers` – Zahlen für den Schieberegler

Angemeldet, Recht `property` / `read`. Auch bei ausgeschaltetem Schieberegler, um vorher zu prüfen, ob er passt.

| Feld | Bedeutung |
|---|---|
| `withNumber`, `withoutNumber` | Zahl der Werte mit und ohne Zahl |
| `range` | `min`, `max`, `step` über alle Werte; `null`, solange es keine zwei verschiedenen Zahlen gibt |
| `data` | Werte ohne Zahl, höchstens 1000: `id`, `value`, `articleCount`, `reason`, `suggestion` |
| `changed` | für `PUT` |

`reason`: `none` (der Text ist keine einzelne Zahl), `ambiguous` („1.500“ kann 1500 oder 1,5 sein), `unit` (andere Einheit als eingestellt oder, ohne eingestellte Einheit, als bei anderen Werten). `suggestion` ist ein Vorschlag, den jemand bestätigen muss; der Shop nutzt ihn nicht. Regeln: [`../backend/properties.md`](../backend/properties.md#schieberegler-im-filter).

## `PUT /v1/property-groups/{id}/values/numbers` – Zahlen eintragen

Angemeldet, Recht `property` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `changed` und `numbers` mit 1 bis 1000 Einträgen, z. B. `{"valueId": 12, "number": 1500}`; `null` liest wieder den Text. Nicht genannte Werte bleiben. Antwort wie `GET`. Fehler je Zeile, z. B. `numbers.0.number` / `decimals` oder `numbers.0.valueId` / `option` (Wert einer anderen Eigenschaft).
