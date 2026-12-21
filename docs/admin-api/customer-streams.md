# Admin-API: Customer Streams

Modul `customer-streams` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/customer-streams.yaml`](./openapi/customer-streams.yaml).

Seit Schritt C3a6. Rechte der Ressource `customerstream` wie im Ext-JS-Backend: `read` für Liste, Detail, Vorschau und zugeordnete Kunden, `save` für Anlegen, Ändern und Zuordnen, `delete` für Löschen. Anders als im Ext-JS-Backend schreibt kein lesender Aufruf: Ein Stream, dessen Einfrierzeitpunkt vorbei ist, kommt mit `frozen: false`; Cronjob und Indexierung aktualisieren ihn wie bisher.

Bedingungen sind eine Liste von Objekten mit `type` und den Parametern, die `GET /v1/customer-streams/form-options` je Typ nennt, z. B. `{"type": "hasOrderCount", "minimumOrderCount": 2, "operator": ">="}` oder `{"type": "age", "operator": "BETWEEN", "value": {"min": 18, "max": 30}}`. Die Namen entsprechen den Konstruktor-Argumenten der Bedingungsklassen des Kerns. Jeder Typ darf einmal vorkommen, `customerAttribute` einmal je Feld; alle Bedingungen müssen zutreffen. Anders als das Ext-JS-Backend nimmt die Admin-API keine Klassennamen an: nur die 35 Bedingungen des Kerns, jeder Parameter wird geprüft (Fehler mit `conditions.<n>.<parameter>`, z. B. `option`, `type`, `required`, `unknown`, `duplicate`). Gespeichert wird im Format des Ext-JS-Backends, beide Backends, der Cronjob und die Indexierung lesen dieselben Daten. Bedingungen von Plugins nennt die API in `unsupportedConditions` und lässt sie beim Speichern unverändert.

## `GET /v1/customer-streams` – Customer Streams

Angemeldet, Recht `customerstream` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Beschreibung, Standard-Sortierung `name`. Je Stream `id`, `name`, `description`, `static`, `freezeUp`, `frozen` (Einfrierzeitpunkt liegt in der Zukunft), `hasConditions`, `customerCount` (zugeordnete Kunden) und `newsletterCount` (davon mit Newsletter-Anmeldung).

## `GET /v1/customer-streams/schema` – Spalten der Stream-Liste

Angemeldet, Recht `customerstream` / `read`. Spalten, Sortierung, Filter und Suche wie bei `GET /v1/customers/schema`.

## `GET /v1/customer-streams/form-options` – Bedingungen und Auswahl

Angemeldet, Recht `customerstream` / `read`. `conditionTypes` (Typ und Parameter mit Art: `ids`, `strings`, `weekdays`, `devices`, `count`, `amount`, `compare`, `date`, `text`, `accountMode`, `ageOperator`, `ageValue`, `field`, `attributeOperator`, `attributeValue`), Kundengruppen, Shops, Länder, Zahlungsarten (Name in der Sprache des Benutzers), Versandarten, Hersteller, Anreden, Wochentage, Geräte, die Spalten von `s_user_attributes` für `customerAttribute` (`attributeFields`) und die Freitextfelder der Streams (`attributes`, wie `GET /v1/attributes/{table}`).

## `GET /v1/customer-streams/{id}` – Customer Stream

Angemeldet, Recht `customerstream` / `read`. Felder wie in der Liste, dazu `conditions`, `unsupportedConditions` (Klassen, die die API nicht bearbeitet) und `attributes`. `404` bei unbekannter ID.

## `POST /v1/customer-streams` – Customer Stream anlegen

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder: `name` (Pflicht, bis 255 Zeichen), `description` (bis 5000 Zeichen), `static`, `freezeUp` (ISO-8601 mit Zeitzone, nur bei statischen Streams, `static`, und nur in der Zukunft, `past`), `conditions` (bei dynamischen Streams mindestens eine, `required`), `attributes`. HTML-Tags in Name und Beschreibung werden entfernt, wie in den Formularen des Ext-JS-Backends. Gespeichert wird über die Ressource der REST-API. Die Kunden eines dynamischen Streams ordnet die Indexierung zu (`POST /v1/customer-streams/{id}/index`, Cronjob „Customer Stream refresh“ oder „Stream indizieren“ im Ext-JS-Backend), nicht das Speichern. Antwort `201` wie `GET`, `422` mit `errors`.

## `PUT /v1/customer-streams/{id}` – Customer Stream ändern

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `POST`; fehlende Felder behalten ihren Wert, `conditions` ersetzt alle Bedingungen, die die API kennt. Wird ein dynamischer Stream statisch, bleiben die Kunden der letzten Indexierung zugeordnet. Antwort wie `GET`.

## `DELETE /v1/customer-streams/{id}` – Customer Stream löschen

Angemeldet, Recht `customerstream` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht den Stream und die Zuordnungen seiner Kunden, wie im Ext-JS-Backend. Einkaufswelten, Gutscheine und Newsletter, die den Stream nutzen, werden dabei nicht geändert (wie dort). `204`, `404` bei unbekannter ID.

## `POST /v1/customer-streams/preview` – Vorschau

Angemeldet, Recht `customerstream` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Kunden, auf die `conditions` zutreffen (Pflicht, darf leer sein), aus dem Suchindex der Kunden wie die Vorschau des Ext-JS-Backends; es wird nichts gespeichert. Kunden, die noch nicht im Suchindex stehen, fehlen („Kunden analysieren“ im Ext-JS-Backend). Weitere Felder: `page`, `limit` (1 bis 200, Standard 20), `sort` (`number`, `lastname`, `age`, `customerGroup`, `customerSince`, `street`, `zipcode`, `city`, `orderCount`, `totalAmount`, `averageAmount`, `averageProductAmount`, `lastOrder`; mit `-` absteigend). Antwort: `items` mit `id`, `number`, `email`, Anrede, Titel, Name, Firma, Kundengruppe, Alter, Erstanmeldung, Adresse, Bestellanzahl, Umsatz, Durchschnitt je Bestellung und je Artikel, letzte Bestellung, `indexed` und `streams` (zugeordnete Streams); dazu `total`, `page`, `limit`.

## `GET /v1/customer-streams/{id}/customers` – zugeordnete Kunden

Angemeldet, Recht `customerstream` / `read`. Die Kunden der letzten Indexierung (dynamischer Stream) bzw. die gewählten Kunden (statischer Stream). Parameter `page`, `limit` (1 bis 200), `search` (Kundennummer, E-Mail-Adresse, Name; bis 100 Zeichen). Antwort wie bei der Vorschau; Kennzahlen aus dem Suchindex, `null` bei Kunden, die dort noch fehlen (`indexed: false`).

## `POST /v1/customer-streams/{id}/customers` – Kunde zuordnen

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"customerId": 123}`. Nur bei statischen Streams (sonst `409` mit `code: not_static`), wie „Kunde hinzufügen“ im Ext-JS-Backend. Doppeltes Zuordnen ist kein Fehler. `204`; `422` (`customerId` / `option`) bei unbekanntem Kunden.

## `DELETE /v1/customer-streams/{id}/customers/{customerId}` – Zuordnung entfernen

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur bei statischen Streams (`409`, `not_static`). `204`, `404` wenn der Kunde nicht zugeordnet ist.

## `GET /v1/customer-streams/index-state` – Stand der Kundenanalyse

Angemeldet, Recht `customerstream` / `read`. `customerCount` (alle Kunden), `notIndexedCount` (heute noch nicht analysiert) und `lastIndexTime` (älteste Analyse im Suchindex, die „Letzte Analyse“ des Ext-JS-Backends; `null` bei leerem Index).

## `POST /v1/customer-streams/search-index` – Kunden analysieren (ein Schritt)

Angemeldet, Recht `customerstream` / `search_index`; mit Sitzung zusätzlich `X-CSRF-Token`. Baut den Suchindex der Kunden für die nächsten 250 Kunden nach `lastId` neu auf (Standard 0), mit `"full": true` alle Kunden, sonst nur die heute noch nicht analysierten. Antwort: `processed`, `lastId` (für den nächsten Schritt), `finished`. Der letzte Schritt entfernt Einträge gelöschter Kunden. Die Kunden werden nach ID sortiert abgearbeitet.

## `POST /v1/customer-streams/{id}/index` – Stream indizieren (ein Schritt)

Angemeldet, Recht `customerstream` / `save`; mit Sitzung zusätzlich `X-CSRF-Token`. Ordnet einem dynamischen Stream die Kunden zu, auf die seine gespeicherten Bedingungen zutreffen, 250 ab `offset` (Standard 0); der erste Schritt entfernt die alten Zuordnungen. Grundlage ist der Suchindex, deshalb vorher die Kunden analysieren. Antwort: `indexed` (`false` bei statischen und eingefrorenen Streams, die nicht indiziert werden; ein abgelaufener Einfrierzeitpunkt wird vorher zurückgesetzt, wie im Ext-JS-Backend), `total`, `offset` (für den nächsten Schritt), `finished`. `404` bei unbekannter ID.

## `GET /v1/customer-streams/chart` – Bestellungen je Monat

Angemeldet, Recht `customerstream` / `charts`. Parameter `months` (1 bis 120, Standard 12, bis einschließlich des laufenden Monats) und `streamId` (nur die Kunden des Streams, sonst alle). Je Monat `month` (`YYYY-MM`), `orderCount`, `minAmount` und `maxAmount` (kleinster und größter Rechnungsbetrag), `averageProductAmount` (Durchschnittspreis eines Artikels); Beträge in der Standardwährung, ohne Bestellungen mit Status `-1` („Abgebrochen“), wie im Ext-JS-Backend.

## `GET /v1/customer-streams/chart/amount-per-stream` – Umsatz je Stream

Angemeldet, Recht `customerstream` / `charts`. Parameter `months` wie oben. Antwort: `streams` (`id`, `name`) und je Monat `unassigned` (Umsatz der Kunden ohne Stream) und `streams` (Umsatz je Stream-ID). Ein Kunde in mehreren Streams zählt für jeden. Beträge wie oben.
