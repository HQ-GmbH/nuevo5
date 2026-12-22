# Admin-API: Banner und Partnerprogramm

Modul `banners-partners` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/banners-partners.yaml`](./openapi/banners-partners.yaml). Entscheidungen und Vergleich mit den Ext-JS-Modulen: [`../backend/banners-partners.md`](../backend/banners-partners.md).

Rechte wie im Ext-JS-Backend: Ressource `banner` mit `read`, `create`, `update`, `delete`; Ressource `partner` mit `read`, `create`, `update`, `delete`, `statistic`. Schreibende Aufrufe mit Sitzung brauchen zusätzlich `X-CSRF-Token`.

## `GET /v1/banners` – Banner

Recht `banner` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Beschreibung, Kategorie und Link, Standard-Sortierung `-id`. Je Banner `image` (Vorschau oder `null`, wenn das Bild fehlt), `category` mit `categoryPath`, `status` (`active`, `planned`, `expired`), `views` und `clicks` seit Beginn. Exportierbar als CSV und XLSX.

## `GET /v1/banners/schema` – Spalten der Bannerliste

Recht `banner` / `read`.

## `GET /v1/banners/{id}` – Banner

Recht `banner` / `read`. Alle Felder aus der Tabelle unten, dazu `status`, `imageMedium`, `imageProblem` (`missing`: Bild fehlt, `no_thumbnails`: keine Vorschaubilder, weil das Album keine erzeugt oder das Bild eine Vektorgrafik (SVG) ist; in beiden Fällen zeigt der Shop nichts), `otherBanners` (weitere Banner der Kategorie) und `changed`. `404` bei unbekannter ID.

## `POST /v1/banners` – Banner anlegen

Recht `banner` / `create`. Pflicht sind `description`, `categoryId` und `image`.

| Feld | Regel |
|---|---|
| `description` | bis 60 Zeichen; der Shop gibt sie als Alternativtext aus |
| `categoryId` | vorhandene Kategorie, auch Hauptkategorie (Startseite) oder Blog |
| `image` | Pfad eines Bildes der Medienverwaltung; `not_found`, `not_image` |
| `link` | bis 255 Zeichen: Adresse mit `http` oder `https` oder Pfad im Shop, sonst `invalid` (auch `www.` ohne `https://`); `null` ohne Link |
| `linkTarget` | `_parent` (selbes Fenster, Standard) oder `_blank` (neues Fenster) |
| `validFrom`, `validTo` | `YYYY-MM-DD hh:mm:ss` oder `null`; `before_start`, wenn das Ende nicht nach dem Anfang liegt |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_emarketing_banners_attributes` |

Antwort `201` wie `GET`, `422` mit `errors`.

## `PUT /v1/banners/{id}` – Banner ändern

Recht `banner` / `update`. Nur gesendete Felder ändern sich. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`. Gespeicherte Werte, die heute nicht mehr erlaubt wären, bleiben gültig, bis sie sich ändern.

## `DELETE /v1/banners/{id}` – Banner löschen

Recht `banner` / `delete`. Einblendungen, Klicks und Freitextfelder werden mit gelöscht, das Bild bleibt. `204`, `404` bei unbekannter ID.

## `POST /v1/banners/delete` – mehrere Banner löschen

Recht `banner` / `delete`. Body `{"ids": [1, 2]}` mit bis zu 100 IDs. Antwort: `deleted` und `notFound`.

## `GET /v1/banners/{id}/statistic` – Einblendungen und Klicks

Recht `banner` / `read`. `from` und `to` (`YYYY-MM-DD`, beide Tage zählen mit), sonst die letzten 30 Tage; höchstens 366 Tage. Antwort: Summen und `days` mit jedem Tag. Einblendungen zählt der Shop nur, wenn er die Seite neu erzeugt, nicht bei Seiten aus dem HTTP-Cache.

## `GET /v1/partners` – Partner

Recht `partner` / `read`. Suche (`q`) in Firma, Tracking-Code und Ansprechpartner, Standard-Sortierung `company`. `monthTurnover` und `yearTurnover` sind der Netto-Umsatz seit Beginn des Monats und des Jahres (siehe Statistik). Exportierbar; der Export gilt als Export mit personenbezogenen Daten und wird protokolliert.

## `GET /v1/partners/schema` – Spalten der Partnerliste

Recht `partner` / `read`.

## `GET /v1/partners/{id}` – Partner

Recht `partner` / `read`. Alle Felder aus der Tabelle unten, dazu `date` (angelegt am), `orderCount` (Bestellungen mit dem Code), `links` (Adresse für den Partner je aktivem Shop) und `changed`. `404` bei unbekannter ID.

## `POST /v1/partners` – Partner anlegen

Recht `partner` / `create`. Pflicht sind `company` und `trackingCode`.

| Feld | Regel |
|---|---|
| `trackingCode` | bis 255 Zeichen; `taken` bei einem anderen Partner, `newsletter_prefix` am Anfang `sCampaign` (jeweils ohne Rücksicht auf Groß- und Kleinschreibung) |
| `percent` | Provision, 0 bis 100 |
| `cookieLifeTime` | Sekunden; 0: bis der Browser geschlossen wird |
| `customerId` | Kundenkonto, in dem der Partner seine Statistik sieht. Braucht ein Recht zum Auswählen von Kunden (`forbidden`); `not_found`, `guest` bei einem Gast, `taken`, wenn das Konto schon zu einem Partner gehört |
| `active` | Standard `true` |
| `company`, `contact`, `street`, `city`, `country`, `web` | bis 255 Zeichen |
| `zipCode`, `phone`, `fax`, `email`, `profile` | bis 15, 50, 50, 100 und 60.000 Zeichen |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_emarketing_partner_attributes` |

Antwort `201` wie `GET`, `422` mit `errors`, `409` mit `code: busy`, wenn gerade ein anderer Partner gespeichert wird.

## `PUT /v1/partners/{id}` – Partner ändern

Recht `partner` / `update`. Wie bei Bannern mit `changed` und `force`. Mit einem neuen `trackingCode` zählen Bestellungen mit dem bisherigen Code nicht mehr für den Partner (`orderCount` nennt ihre Zahl).

## `DELETE /v1/partners/{id}` – Partner löschen

Recht `partner` / `delete`. `409` mit `code: in_use` und den Verwendungen, wenn es Bestellungen oder geworbene Kunden gibt; mit `?force=1` wird trotzdem gelöscht. Bestellungen behalten den Code. `204`, `404` bei unbekannter ID.

## `GET /v1/partners/{id}/statistic` – Umsatz und Provision

Recht `partner` / `statistic`. `from`, `to` und `interval` (`month`, Standard, oder `week` mit Beginn am Montag); ohne Angaben die letzten zwölf Monate, höchstens zehn Jahre nach Monat und zwei nach Woche. Antwort: `orders`, `turnover`, `commission`, `percent`, `currency` und `steps` mit jedem Monat oder jeder Woche.

Umsatz: Rechnungsbetrag netto ohne Versandkosten, geteilt durch den Währungsfaktor der Bestellung, ohne die Bestellstatus -1 (abgebrochen) und 4 (storniert). Provision: Umsatz mal aktueller Satz des Partners.

## `GET /v1/partners/{id}/orders` – Bestellungen des Partners

Recht `partner` / `statistic`. Suche (`q`) in der Bestellnummer, Filter unter anderem `orderTime`. `customerId`, `customerNumber` und `customer` nur mit einem Recht zum Ansehen von Kunden oder Bestellungen, sonst `null`. Exportierbar als Export mit personenbezogenen Daten.

## `GET /v1/partners/{id}/orders/schema` – Spalten der Bestellungen

Recht `partner` / `statistic`.
