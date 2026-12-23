# Admin-API: Auswertungen und Übersicht

Modul `reports` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/reports.yaml`](./openapi/reports.yaml). Berechnung, Abweichungen vom klassischen Modul und Erweiterungspunkt für Plugins: [`../backend/reports.md`](../backend/reports.md).

Die Routen brauchen nur eine Anmeldung; das Recht gehört zum Bericht, und der Controller prüft es, bevor er etwas liest.

## `GET /v1/reports` – Verzeichnis der Berichte

`groups` mit `name`, `label` und `reports`. Enthalten sind nur Berichte, für die die Rolle das Recht hat, mit Texten in der Sprache des Benutzers. `plugin` ist bei nuevo5 `null`.

| Gruppe | Berichte |
|---|---|
| `overview` | `daily` |
| `turnover` | `month`, `week`, `weekday`, `hour`, `countries`, `payment-methods`, `shipping-methods`, `devices`, `referrer-turnover`, `partners` |
| `customers` | `customer-groups`, `new-customers`, `customer-age` |
| `products` | `products-sold`, `categories`, `manufacturers`, `product-views` |
| `visitors` | `visitors`, `conversion`, `referrers`, `search-terms` |

Nicht im Verzeichnis, sondern nur aus einer Zeile von `referrers` erreichbar: `referrer-urls` und `referrer-search-terms`. Ebenfalls nicht enthalten sind die Auswertungen der [abgebrochenen Bestellungen](./cancelled-orders.md#auswertungen); sie stehen auf deren Seite.

`searchable`: Der Bericht lässt sich mit `q` durchsuchen.

## `GET /v1/reports/{name}` – Werte eines Berichts

Recht `analytics` / `read`; für `daily` genügt auch `overview` / `read`, Auswertungen der abgebrochenen Bestellungen brauchen `canceledorder` / `read`. Plugins nennen eigene Rechte.

| Parameter | Bedeutung |
|---|---|
| `from`, `to` | erster und letzter Tag, z. B. `2026-12-01`; ohne Angabe die letzten 30 Tage |
| `shops[]` | nur diese Shops, höchstens 20; Sprachshops zählen einzeln. Ab zwei Shops kommen Spalten je Shop dazu |
| `amount` | `gross` (Vorgabe) oder `net` |
| `parent` | Wert der Zeile, aus der der Bericht geöffnet wird: Kategorie-ID bei `categories`, Website bei `referrer-urls` und `referrer-search-terms` |
| `q` | nur Zeilen, die diesen Text enthalten, höchstens 100 Zeichen; nur bei Berichten mit `searchable`, sonst ohne Wirkung |
| `sort` | Name einer Spalte, mit `-` absteigend |
| `page`, `limit` | Seite und Zeilen je Seite, höchstens 100 |
| `chart` | `0` lässt das Diagramm weg |

- `columns` beschreibt die Spalten der `rows`; `totals` enthält Werte des ganzen Zeitraums, nicht nur der Seite.
- `chart` ist fertig zum Zeichnen: `categories` mit `series` (Linien, Säulen) oder `shares` (die zehn größten Zeilen und der Rest mit `label: null`). Bei Berichten, die seitenweise gelesen werden (`products-sold`, `product-views`, `basket-articles`, `search-terms`, `referrer-urls`), gibt es das Diagramm nur auf der ersten Seite und in der Reihenfolge des Berichts.
- `drills` nennt Berichte, die sich aus einer Zeile öffnen lassen: `parent` ist der Wert der Zeile unter `key`, sofern sie unter `when` `true` hat.
- `422` mit `code: period_too_long` und `max`: höchstens 731 Tage bei Berichten je Tag, sonst 3.660. `503` mit `code: too_slow`: Eine Abfrage dauerte länger als 20 Sekunden.

## `GET /v1/reports/{name}/export` – Bericht als Datei

Alle Zeilen mit denselben Parametern außer `page`, `limit` und `chart`, dazu `format`: `csv` (Vorgabe) oder `xlsx`. CSV in UTF-8, auf Deutsch mit Semikolon und Dezimalkomma. `422` mit `code: too_many_rows` über 100.000 Zeilen. Exporte von Suchbegriffen und Adressen verweisender Seiten stehen im Backend-Protokoll, ohne die Werte.
