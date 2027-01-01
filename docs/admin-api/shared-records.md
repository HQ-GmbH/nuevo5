# Admin-API: Datensatzsuche, Übersetzungen, Verwendung

Modul `shared-records` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/shared-records.yaml`](./openapi/shared-records.yaml).

Gemeinsame Endpunkte für alle Module: Datensätze suchen und Namen zu gespeicherten Werten lesen, Übersetzungen je Shop bearbeiten, vor dem Löschen die Verwendung prüfen. Das Recht hängt vom Typ im Pfad ab und wird vor jeder Abfrage geprüft; fehlt es, antwortet die API mit `403`, bei einem unbekannten Typ mit `404`. Eigene Typen und Abläufe: [`../backend/shared-records.md`](../backend/shared-records.md).

## `GET /v1/entities` – Typen, die der Benutzer suchen darf

Angemeldet. `data` mit `type`, `label` (nur bei Inhaltstypen und Typen aus Plugins, sonst `null`; dann hat das neue Backend einen eigenen Text), `keys` (`id`, bei manchen Typen auch `number`), `filters`, `tree` (`true` für Kategorien: auch als Baum) und `plugin`.

Typen des Kerns:

| Typ | Inhalt | Recht | Filter | Schlüssel |
|---|---|---|---|---|
| `article` | Artikel | angemeldet | `active` | id, number |
| `variant` | Varianten | angemeldet | `active`, `articleId` | id, number |
| `category` | Kategorien | angemeldet | `active`, `blog`, `shopId` | id |
| `manufacturer` | Hersteller | angemeldet | – | id |
| `customer-group` | Kundengruppen | angemeldet | – | id, number (Kürzel) |
| `customer-stream` | Customer Streams | angemeldet | – | id |
| `country` | Länder | angemeldet | `active`, `allowShipping`, `areaId` | id, number (ISO) |
| `country-state` | Bundesländer | angemeldet | `active`, `countryId` | id |
| `country-area` | Länderzonen | angemeldet | `active` | id |
| `currency` | Währungen | angemeldet | – | id, number (Kürzel) |
| `locale` | Lokalisierungen | angemeldet | – | id, number (Kürzel) |
| `tax` | Steuersätze | angemeldet | – | id |
| `unit` | Einheiten | angemeldet | – | id |
| `payment-method` | Zahlungsarten | angemeldet | `active` | id |
| `shipping-method` | Versandarten | angemeldet | `active` | id |
| `product-stream` | Product Streams | angemeldet | `type` | id |
| `property-set` | Eigenschaften-Sets | angemeldet | – | id |
| `property-group` | Eigenschaften | angemeldet | – | id |
| `property-value` | Werte von Eigenschaften | angemeldet | `groupId` | id |
| `blog-article` | Blogartikel | angemeldet | `active`, `categoryId` | id |
| `shop-page` | Shopseiten | angemeldet | `active` | id |
| `form` | Formulare | angemeldet | `active` | id |
| `emotion` | Einkaufswelten | angemeldet | `active`, `landingPage`, `master` (übergeordnete Landingpage) | id |
| `premium` | Prämienartikel | angemeldet | `shopId` | id |
| `shop` | Shops | angemeldet | `active`, `main` | id |
| `customer` | Kunden | `customer:read`, `customer:detail` oder `order:read` | `active`, `shopId` | id |
| `voucher` | Gutscheine (ohne Code) | `voucher:read` | `individual` (mit individuellen Codes) | id |
| `media` | Medien | `mediamanager:read` | `albumId`, `type` | id |
| `mail-template` | E-Mail-Vorlagen | `mail:read` oder `maillog:read` | `type` | id |
| `newsletter` | Newsletter | `newslettermanager:read` | – | id |
| `partner` | Partner | `partner:read` | `active` | id |
| `product-export` | Produktexporte | `productfeed:read` | `active` | id |
| `order` | Bestellungen | `order:read` oder `canceledorder:read` | – | id, number |
| `order-position` | Bestellpositionen | `order:read` oder `canceledorder:read` | `orderId` | id |
| `user` | Backend-Benutzer | `usermanager:read` | `active` | id |
| `facet` | Filter der Suche | `config:read` oder `category:read` | `active` | id |
| `sorting` | Sortierungen der Suche | `config:read` oder `category:read` | `active` | id |
| `content-type-<name>` | Einträge eines Inhaltstyps | `custom<name>:read` | – | id |

## `GET /v1/entities/{type}` – Datensätze suchen oder auflösen

Angemeldet, Recht nach der Tabelle oben. Zwei Betriebsarten, die sich ausschließen:

- **Suchen:** `q` (bis 100 Zeichen, leer zeigt die ersten Datensätze), `page`, `limit` (1 bis 100, Standard 25) und `filter[<name>][eq]=<wert>`. Antwort `data` und `meta` (`total`, `page`, `limit`). Treffer mit gleicher Nummer oder gleichem Anfang stehen vorn.
- **Auflösen:** `ids[]` (1 bis 100 gespeicherte Werte). Antwort `data` in der Reihenfolge der Anfrage und `missing` mit den Werten ohne Datensatz.

`key` legt für beide fest, was das Feld speichert: `id` (Standard) oder `number`, z. B. die Bestellnummer. Je Datensatz `id`, `value` (der Wert nach `key`), `label` (nie leer), `description` (Zusatz zur Unterscheidung), `active` (`null`, wenn der Typ keinen Status kennt) und `image` (Pfad der Vorschau).

```bash
curl -b cookies.txt 'https://shop.example/admin-api/v1/entities/article?q=strand&key=number&filter[active][eq]=1'
curl -b cookies.txt 'https://shop.example/admin-api/v1/entities/article?ids[]=17&ids[]=4711'
```

```json
{"data": [{"id": 17, "value": 17, "label": "Strandtuch", "description": "SW10178 · Beispielhersteller", "active": true, "image": null}],
 "missing": [4711]}
```

## `GET /v1/translations/{type}/{id}` – Übersetzungen eines Datensatzes

Angemeldet, Leserecht des Typs. Übersicht für den Übersetzungsdialog: `label`, `canSave`, `fields` und `attributes` (Freitextfelder, die als übersetzbar markiert sind) mit `name`, `type`, `label` und `maxLength`, dazu `shops`: alle Shops außer dem Standardshop mit `translated`.

| Typ | Recht lesen / schreiben |
|---|---|
| `manufacturer` | `supplier:read` / `supplier:update` |
| `category` | `category:read` / `category:update` |
| `property-set`, `property-group`, `property-value` | `property:read` / `property:update` |
| `blog-article` | `blog:read` / `blog:update` |
| `shop-page` | `site:read` / `site:updateSite` |
| `form`, `form-field` | `form:read` / `form:createupdate` |
| `product-stream` | `productstream:read` / `productstream:update` |
| `emotion` | `emotion:read` / `emotion:update` |
| `mail-template` | `mail:read` / `mail:update` |
| `payment-method` | `payment:read` / `payment:update` |
| `shipping-method` | `shipping:read` / `shipping:update` |
| `country`, `country-state`, `unit`, `document-type`, `facet`, `sorting` | `config:read` / `config:update` |
| `content-type-<name>` | `custom<name>:read` / `custom<name>:edit` |

Artikel und Varianten behalten ihre eigenen Endpunkte unter `/v1/articles/{id}/translations`.

## `GET /v1/translations/{type}/{id}/{shopId}` – Übersetzung für einen Shop

Angemeldet, Leserecht des Typs. `values` und `attributes` mit `original` (Wert des Datensatzes), `fallback` (Wert des Shops, auf den dieser Shop zurückfällt) und `value` (eigene Übersetzung oder `null`), dazu `changed`, `shopId` und `canSave`. `404` auch für den Standardshop.

## `PUT /v1/translations/{type}/{id}/{shopId}` – Übersetzung speichern

Angemeldet, Schreibrecht des Typs; mit Sitzung zusätzlich `X-CSRF-Token`.

```json
{"changed": "h:5f1c0e7a9b3d4c21", "values": {"metaTitle": "Example", "description": null}, "attributes": {"attr1": "Note"}}
```

- Nicht gesendete Felder bleiben, `null` oder `""` entfernt die Übersetzung eines Feldes. Gespeicherte Angaben, die der Endpunkt nicht kennt (z. B. von Plugins), bleiben unverändert.
- `changed` ist Pflicht: der Wert der letzten Antwort, ohne Übersetzung `null`. Hat inzwischen jemand anders gespeichert, kommt `409` mit `code` `changed`; `"force": true` speichert trotzdem. Zahlungsarten, Versandarten, Länder und andere Typen, deren Übersetzungen gemeinsam in einem Datensatz liegen, stören sich nicht gegenseitig.
- `409` mit `code` `unreadable`: Der gemeinsame Datensatz ist beschädigt und lässt sich nicht lesen. Er wird nicht überschrieben.
- `422` nennt `values.<feld>` oder `attributes.<feld>` mit `unknown`, `type`, `too_long`, `option` oder `characters` (Zeichen wie Emojis, die die Tabelle nicht speichern kann).

## `GET /v1/usages/{type}` – Verwendung vor dem Löschen

Angemeldet, Recht des Typs wie bei `entities`. `ids[]` (1 bis 100, Pflicht). Typen: `manufacturer`, `category`, `customer-group`, `tax`, `country`, `currency`, `locale`, `unit`, `payment-method`, `shipping-method`, `product-stream`, `property-set`, `property-group`, `property-value`, `shop`, `media`, `emotion` und Typen aus Modulen und Plugins.

Je Datensatz `usages` mit `type`, `count`, `effect` (`blocks` verhindert das Löschen, `removes` entfernt die Verknüpfung mit, `resets` setzt auf Standard oder leer, `breaks` lässt Links ins Leere führen), `label` (nur bei Tabellen, Typen aus Plugins und `plugin-check`, sonst zeigt das neue Backend einen eigenen Text) und `examples` (höchstens fünf; leer, wenn der Benutzer den Typ nicht lesen darf), `forceable` (`false`, sobald eine Verwendung das Löschen verhindert) und `suggestion` (`deactivate`, `reassign` oder `null`). `missing` nennt IDs ohne Datensatz.

Löschende Endpunkte prüfen selbst noch einmal und antworten bei Verwendung mit `409`, `code` `in_use` und denselben Angaben.

Der Typ `plugin-check` ist keine Verwendung: Ein aktives Plugin müsste gefragt werden, ist aber fehlerhaft oder passt nicht zur Version von nuevo5. Dann ist `effect` immer `blocks`, und `label` ist ein ganzer Satz in der Sprache des Benutzers, der das Plugin nennt und sagt, was hilft.
