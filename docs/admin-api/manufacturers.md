# Admin-API: Hersteller und Prämienartikel

Modul `manufacturers` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/manufacturers.yaml`](./openapi/manufacturers.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/manufacturers.md`](../backend/manufacturers.md).

Rechte wie im Ext-JS-Backend: Hersteller mit der Ressource `supplier` (`read`, `create`, `update`, `delete`), Prämienartikel mit `premium` (dieselben Rechte). Übersetzungen der Hersteller laufen über [`/v1/translations/manufacturer/…`](./shared-records.md), die Verwendungen vor dem Löschen über `/v1/usages/manufacturer`.

## `GET /v1/manufacturers` – Hersteller

Angemeldet, Recht `supplier` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Beschreibung, Standard-Sortierung `name`. Je Hersteller `id`, `name`, `articles` (Zahl der Artikel, auch inaktive), `link`, `hasLogo`, `logo` (Pfade für die Vorschau, `null` ohne Logo oder wenn die Datei in der Medienverwaltung fehlt), `description` (reiner Text, gekürzt), `gpsrMissing` (fehlende Pflichtangaben: `address`, `email`, `responsiblePerson`) und `changed`. Filter unter anderem `hasArticles`, `hasLogo`, `gpsrIncomplete`. Exportierbar als CSV und XLSX.

## `GET /v1/manufacturers/schema` – Spalten der Herstellerliste

Angemeldet, Recht `supplier` / `read`.

## `GET /v1/manufacturers/{id}` – Hersteller

Angemeldet, Recht `supplier` / `read`. Stammdaten (`name`, `link`, `description` als HTML), `metaTitle`, `metaDescription`, `metaKeywords`, `logo` (gespeicherter Pfad) mit `logoMedium` (Datei der Medienverwaltung), `articles`, `gpsr` (Herstellerangaben, siehe unten) mit `gpsrMissing` und `gpsrActive` (Anzeige im Shop eingeschaltet), `attributes` (Freitextfelder ohne die Felder aus `gpsr`), `shopPages` (Adresse der Herstellerseite je aktivem Shop) und `changed`. `404` bei unbekannter ID.

## `POST /v1/manufacturers` – Hersteller anlegen

Angemeldet, Recht `supplier` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht ist `name` (bis 100 Zeichen). Weitere Felder:

| Feld | Regel |
|---|---|
| `link` | vollständige Adresse mit `https://` oder `http://`, bis 100 Zeichen (Spaltenbreite) |
| `description` | HTML, wird unverändert gespeichert |
| `metaTitle`, `metaDescription` | bis 255 Zeichen |
| `metaKeywords` | bis 5000 Zeichen |
| `logo` | Pfad eines Bildes aus der Medienverwaltung (`not_found`, `not_image`), `null` entfernt das Logo |
| `gpsr` | `tradeName`, `address`, `email`, `outsideEu`, `responsibleName`, `responsibleAddress`, `responsibleEmail`; `email` und `responsibleEmail` sind E-Mail-Adressen oder Webadressen |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_articles_supplier_attributes`; die Felder aus `gpsr` sind hier `unknown` |

Antwort `201` wie `GET`, `422` mit `errors`. Die SEO-URL entsteht sofort.

## `PUT /v1/manufacturers/{id}` – Hersteller ändern

Angemeldet, Recht `supplier` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich, auch innerhalb von `gpsr` und `attributes`; ein alter Wert, der heute nicht mehr zulässig wäre, verhindert deshalb kein Speichern. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`. Gespeichert wird über die Ressource der REST-API. Danach werden die Seiten der Artikel, die Startseiten, Herstellerseiten und Einkaufswelten mit Hersteller-Slider im HTTP-Cache und die SEO-URLs erneuert.

## `DELETE /v1/manufacturers/{id}` – Hersteller löschen

Angemeldet, Recht `supplier` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `409` mit `code: in_use` und den Verwendungen, solange Artikel, Gutscheine, Product Streams oder Customer Streams den Hersteller nutzen. Steht er nur in Produktexporten oder im Hersteller-Slider einer Einkaufswelt, löscht `?force=1` ihn; die Zuordnung zu Produktexporten wird mit gelöscht, der Slider lässt ihn aus. Übersetzungen und Freitextfelder werden mit gelöscht. `204`, `404` bei unbekannter ID.

## `POST /v1/manufacturers/delete` – mehrere Hersteller löschen

Angemeldet, Recht `supplier` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2]}` mit bis zu 100 IDs, wahlweise `force`. Jeder Hersteller wird einzeln geprüft und gelöscht. Antwort: `deleted`, `notFound` und `inUse` (`id`, `name`, `forceable`).

## `GET /v1/premiums` – Prämienartikel

Angemeldet, Recht `premium` / `read`. Suche (`q`) in Artikelname, Artikelnummer und Exportnummer, Standard-Sortierung `startPrice`. Je Eintrag `id`, `number`, `exportNumber` (Nummer der Position in Warenkorb und Bestellung), `articleId`, `name`, `active`, `shopId` (0 = alle Shops), `shop`, `startPrice` (Mindestbestellwert), `currency`, `orphaned` (den Artikel gibt es nicht mehr) und `duplicate` (gleiche Nummer im selben Shop). Nach `orphaned` und `duplicate` lässt sich filtern. Exportierbar.

## `GET /v1/premiums/schema` – Spalten der Prämienliste

Angemeldet, Recht `premium` / `read`.

## `GET /v1/premiums/form-options` – Shops mit Währung

Angemeldet, Recht `premium` / `read`. Der erste Eintrag (`id` 0, `name` `null`) steht für alle Shops und nennt die Währung des Standardshops.

## `GET /v1/premiums/{id}` – Prämienartikel

Angemeldet, Recht `premium` / `read`. Felder wie in der Liste, dazu `changed` (Prüfsumme des Eintrags, unverändert zurückschicken).

## `POST /v1/premiums` – Prämienartikel anlegen

Angemeldet, Recht `premium` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `number`, `shopId`, `startPrice` (0 bis 9999999,99). Die Nummer einer Variante wird durch die der Hauptvariante ersetzt, weil Shop und Warenkorb damit vergleichen; Kundinnen und Kunden wählen die Variante wie bisher im Warenkorb. Ohne `exportNumber` gilt die Artikelnummer. `422`: `number` / `not_found` (Artikel unbekannt) oder `taken` (schon Prämie in diesem Shop), `shopId` / `not_found`. Antwort `201` wie `GET`.

## `PUT /v1/premiums/{id}` – Prämienartikel ändern

Angemeldet, Recht `premium` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich; `changed` und `force` wie bei den Herstellern. Verwaiste und doppelte Einträge bleiben bearbeitbar, solange Nummer und Shop gleich bleiben.

## `DELETE /v1/premiums/{id}` – Prämienartikel löschen

Angemeldet, Recht `premium` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Der Artikel selbst bleibt. `204`, `404` bei unbekannter ID.

## `POST /v1/premiums/delete` – mehrere Prämienartikel löschen

Angemeldet, Recht `premium` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2]}` mit bis zu 100 IDs. Antwort: `deleted`, `notFound`.
