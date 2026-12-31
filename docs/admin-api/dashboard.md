# Admin-API: Startseite und globale Suche

Modul `dashboard` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/dashboard.yaml`](./openapi/dashboard.yaml). Entscheidungen, Erweiterungspunkte und Vergleich mit den Widgets des klassischen Backends: [`../backend/dashboard.md`](../backend/dashboard.md).

Die Routen brauchen nur eine Anmeldung; das Recht gehört zur Kachel oder zur Treffergruppe, und der Controller prüft es, bevor er etwas liest.

## `GET /v1/dashboard` – Kacheln der Startseite

Alle Kacheln, für die die Rolle das Recht hat, in der Standardreihenfolge: `name`, `plugin` (`null` bei nuevo5), `label` und `hint` (nur bei Kacheln von Plugins), `wide` (zwei Spalten) und `visible` (gehört zur Standardauswahl). `setup` ist nur dabei, solange bei der Einrichtung etwas offen ist; lesen lässt sie sich immer. Die eigene Auswahl und Reihenfolge ist die Benutzereinstellung `nuevo5.home`: `{"tiles": [{"name": "sales", "visible": true}]}`.

## `GET /v1/dashboard/tiles/{name}` – Inhalt einer Kachel

Antwort `{"name": …, "data": …}`. Jede Kachel ist eine eigene Anfrage mit Zeitgrenze je Abfrage. `404` bei unbekannter Kachel und ohne Recht, `503` mit `code: too_slow`, wenn die Abfragen zu lange dauern.

| Kachel | Recht (eines genügt) | `data` |
|---|---|---|
| `todo` | das Recht mindestens einer Aufgabe | `tasks`: `name`, `plugin`, `failed`, `count`, `details`, bei Plugins `label`, `hint`, `action`, `link` |
| `setup` | `config` / `read` | `complete`, `counts` wie bei [`GET /v1/setup-checklist`](./setup-checklist.md), `next` (höchstens drei Schlüssel offener Punkte) |
| `sales` | `widgets` / `swag-sales-widget` | `currency`, `shops` (Anzahl), `today` und `yesterday` mit `turnover`, `orders`, `newCustomers`, `visitors` |
| `last` | `widgets` / `swag-last-orders-widget` | `shops`, `orders` (drei): `id`, `number`, `orderTime`, `customer`, `amount`, `currency`, `shop` |
| `note` | `widgets` / `swag-notice-widget` | `text`, `changed`; nicht mit Zugangsschlüssel (`403`, `code: session_required`) |
| `online` | `widgets` / `swag-visitors-customers-widget` | `visitors`, `currency`, `customers` (höchstens sechs): `id`, `name`, `basket` (`null` ohne Warenkorb) |
| `reviews` | `widgets` / `swag-rating-widget` oder `vote` / `read` | `total`, `reviews` (höchstens fünf): `id`, `article`, `headline`, `author`, `points`, `date` |
| `demand` | `notification` / `read` | `articles` (höchstens fünf, die gefragtesten zuerst): `articleId`, `articleNumber`, `article`, `variant` (`null` ohne), `waiting` (offene Anmeldungen) |
| `oss` | `datev` / `read` | `active` (DATEV-Export eingeschaltet), `oss` wie bei [`GET /v1/datev/status`](./datev.md) |
| `news` | `widgets` / `read` | `items` (höchstens fünf): `title`, `link`, `date` |
| Plugins | nennt das Plugin | `rows` (höchstens zehn) mit `label` und `value`, `empty`, `linkLabel`, `link` |

- Umsatz: Rechnungsbeträge brutto aller Shops, geteilt durch den Währungsfaktor der Bestellung, in der Standardwährung; ohne Bestellungen mit Status −1 und 4. Tage nach der Uhr der Datenbank.
- Aufgaben und Rechte: `ship-orders`, `clarify-orders`, `withdrawals` und `unassigned-withdrawals` (Widerrufe ohne Bestellung; alle `order` / `read`), `low-stock` (`articlelist` / `read`), `reviews` (`vote` / `read`), `merchant-requests` (`widgets` / `swag-merchant-widget`), `webhooks-disabled` (`webhooks` / `read`). Die Anzahl entspricht der Liste, zu der die Oberfläche führt.
- `failed: true` bei einer Aufgabe: Die Abfrage ist fehlgeschlagen oder hat zu lange gedauert; die übrigen Aufgaben stimmen trotzdem.
- `link` von Plugins: `route` mit `params` und `query` (Seite des neuen Backends) oder `controller` und `action` (Menüeintrag).

## `PUT /v1/dashboard/note` – Eigene Notiz speichern

Recht `widgets` / `swag-notice-widget`, nur mit Sitzung, mit `X-CSRF-Token`. Body `text`, `changed` (Wert des letzten Lesens) und bei Bedarf `force`. `409` mit `code: changed`, wenn die Notiz inzwischen geändert wurde, z. B. im klassischen Backend. `422` über 65.535 Bytes (`too_long`) und bei Emojis (`characters`). Antwort wie `data` der Kachel `note`.

## `GET /v1/search` – Globale Suche

`q` mit höchstens 100 Zeichen; unter zwei Zeichen ist die Antwort leer. Antwort `groups`: je Gruppe `name`, `plugin`, `failed` und höchstens fünf `items`, die besten zuerst. Eine Gruppe ohne Recht fehlt.

| Gruppe | Recht | Gesucht wird | `items` |
|---|---|---|---|
| `orders` | `order` / `read` | Anfang von Bestellnummer, Nachname (auch mit Vorname) und Firma der Rechnungsadresse | `id`, `number`, `customer`, `amount`, `currency`, `orderTime`, `status` (`id`, `name`) |
| `articles` | `article` / `read` | Anfang der Artikelnummer jeder Variante, Wörter im Artikelnamen | `id`, `number`, `name`, `inStock`, `active` |
| `customers` | `customer` / `read` | Anfang von Kundennummer, E-Mail-Adresse, Nachname (auch mit Vorname) und Firma | `id`, `number`, `name`, `company`, `email`, `city` |
| `settings` | `config` / `read` | wie [`GET /v1/settings/forms`](./settings.md) | `name`, `label`, `group`, `kind`, `plugin`, `fields` |
| Plugins | nennt das Plugin | bestimmt das Plugin | `label`, `place`, `link` |

Seiten des Menüs sucht die Oberfläche selbst. Die Zeitgrenze liegt bei 1,5 Sekunden je Abfrage; danach steht `failed` auf `true`.
