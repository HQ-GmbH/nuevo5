# Admin-API: Product Streams

Modul `product-streams` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/product-streams.yaml`](./openapi/product-streams.yaml).

Ein Product Stream ist eine Auswahl von Artikeln, entweder nach Bedingungen (`type: condition`) oder von Hand (`type: selection`). Rechte der Ressource `productstream`: `read`, `create`, `update`, `delete`.

Bedingungen sind eine Liste von Objekten mit `type` und den Parametern, die `GET /v1/product-streams/form-options` je Typ nennt, z. B. `{"type": "price", "minPrice": 10, "maxPrice": null}` oder `{"type": "property", "groupId": 3, "valueIds": [12, 15]}`. Alle Bedingungen müssen zutreffen. Jeder Typ darf einmal vorkommen, `property` einmal je Eigenschaft und `productAttribute` einmal je Freitextfeld. Jeder Parameter wird geprüft; Fehler nennen ihn als `conditions.<n>.<parameter>` mit `required`, `type`, `min`, `max`, `range`, `length`, `option`, `unknown`, `not_found`, `duplicate` oder `too_many`. Klassennamen nimmt die API nicht an. Gespeichert wird im bisherigen Format, beide Backends und der Shop lesen dieselben Daten.

Bedingungen, die die API nicht kennt (z. B. aus Plugins), nennt `unsupportedConditions` mit ihrem gespeicherten Schlüssel. Sie gelten weiter und bleiben beim Speichern erhalten, bis jemand sie ausdrücklich entfernt.

## `GET /v1/product-streams` – Product Streams

Angemeldet, Recht `productstream` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Beschreibung, Filter `type`. Je Stream `id`, `name`, `description`, `type`, `sorting` (Name der Sortierung, `null` bei einer älteren eigenen), `productCount` (nur bei `selection`, sonst `null`) und `categoryCount`.

## `GET /v1/product-streams/schema` – Spalten der Liste

Angemeldet, Recht `productstream` / `read`. Spalten, Sortierung, Filter und Suche.

## `GET /v1/product-streams/form-options` – Bedingungen und Auswahl

Angemeldet, Recht `productstream` / `read`. `conditions` (`types` mit Parametern und ihrer Art, `attributeFields` mit den Freitextfeldern der Artikel), `sortings` (ohne die von Hand sortierten, die zu einer Kategorie gehören), `currencies` und `customerGroups` für die Vorschau und `attributes` (Freitextfelder der Streams).

## `GET /v1/product-streams/{id}` – Product Stream

Angemeldet, Recht `productstream` / `read`. `id`, `changed`, `name`, `description`, `type`, `sortingId` (`null`: ältere eigene Sortierung), `conditions`, `unsupportedConditions`, `attributes`. `404` bei unbekannter ID.

## `POST /v1/product-streams` – Product Stream anlegen

Angemeldet, Recht `productstream` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `type`, `name` (bis 255 Zeichen, ohne HTML, sonst `html`), `sortingId` und bei `condition` mindestens eine Bedingung. Dazu `description` (bis 20000 Zeichen) und `attributes`. Artikel einer Auswahl von Hand kommen danach über `POST /v1/product-streams/{id}/products` dazu. `201` wie `GET`, `422` mit `errors`.

## `PUT /v1/product-streams/{id}` – Product Stream ändern

Angemeldet, Recht `productstream` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. `changed` aus `GET` ist Pflicht; hat inzwischen jemand anderes gespeichert, kommt `409` mit `code: changed`, außer mit `"force": true`. Fehlende Felder behalten ihren Wert. `conditions` ersetzt alle Bedingungen, die die API kennt; `unsupportedConditions` nennt die übrigen, die bleiben sollen (fehlt das Feld: alle). Die Art lässt sich nicht ändern. Ohne neue `sortingId` bleibt eine ältere eigene Sortierung erhalten. Danach werden die Seiten der Kategorien und Einkaufswelten mit diesem Stream im HTTP-Cache erneuert.

## `DELETE /v1/product-streams/{id}` – Product Stream löschen

Angemeldet, Recht `productstream` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Wird der Stream verwendet, kommt `409` mit `code: in_use`, den Verwendungen und `forceable`. Bei `forceable: true` (z. B. nur Cross-Selling) löscht `?force=1` ihn trotzdem; eine Kategorie muss vorher einen anderen Stream bekommen, auch wenn sie ihn nur in einer Übersetzung nutzt. Verweist eine Plugin-Tabelle auf den Stream, fehlen die Verwendungen in der Antwort. Die Artikel bleiben bestehen. `204`, `404` bei unbekannter ID.

## `POST /v1/product-streams/{id}/duplicate` – Product Stream duplizieren

Angemeldet, Recht `productstream` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"name": "…"}`. Kopiert Bedingungen oder Artikel, Sortierung, Beschreibung und Freitextfelder, auch Bedingungen aus Plugins. Übersetzungen von Name und Beschreibung und die Zuordnung zu Kategorien werden nicht kopiert. `201` wie `GET`.

## `POST /v1/product-streams/preview` – Vorschau

Angemeldet, Recht `productstream` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Artikel, die die Suche des Shops zu `conditions` findet; es wird nichts gespeichert. Pflicht: `conditions`, `shopId`. Dazu `currencyId` (sonst die des Shops), `customerGroupKey` (sonst `EK`), `sortingId`, `page` und `limit` (bis 100). Mit `streamId` gelten auch dessen Bedingungen, die die API nicht kennt (`unsupportedConditions` wie bei `PUT`), und ohne `sortingId` seine gespeicherte Sortierung. Antwort: `items` (`id`, `number`, `name`, `stock`, `price`), `total`, `currency`, `page`, `limit`.

## `GET /v1/product-streams/{id}/products` – Artikel einer Auswahl

Angemeldet, Recht `productstream` / `read`. Liste nach den Regeln unter „Listen“ mit `id`, `number`, `name`, `manufacturer`, `active`, `stock`; exportierbar. `409` mit `code: not_selection` bei einem Stream nach Bedingungen.

## `GET /v1/product-streams/{id}/products/schema` – Spalten der Artikelliste

Angemeldet, Recht `productstream` / `read`. Spalten, Sortierung, Filter und Suche.

## `POST /v1/product-streams/{id}/products` – Artikel hinzufügen

Angemeldet, Recht `productstream` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"articleIds": [1, 2]}`, höchstens 500. Schon enthaltene Artikel sind kein Fehler. Antwort `{"added": 2}`; `422` bei unbekannten Artikeln, `409` (`not_selection`) wie oben.

## `DELETE /v1/product-streams/{id}/products/{articleId}` – Artikel entfernen

Angemeldet, Recht `productstream` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Entfernt nur die Zuordnung, nicht den Artikel. `204`, `404` wenn der Artikel nicht im Stream ist, `409` (`not_selection`) wie oben.
