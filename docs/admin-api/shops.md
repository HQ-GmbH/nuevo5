# Admin-API: Shops

Modul `shops` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/shops.yaml`](./openapi/shops.yaml). Hintergrund: [`../backend/shops.md`](../backend/shops.md).

Rechte der Ressource `config`: `read` zum Lesen, `create`, `update` und `delete` zum Schreiben. Nur die Auswahlliste `GET /v1/shops` steht allen Angemeldeten offen.

### Folgen bestätigen

Was Kunden sofort merken, wird erst nach einer Rückfrage gespeichert: `409` mit `code: confirm_changes` und `consequences`, bis `"confirmed": true` mitkommt. Jede Folge hat `type`, `critical`, `from`, `to`, `count` und `names`.

Folgen mit `critical: true` können Shop oder Backend unter der bisherigen Adresse unerreichbar machen. Dafür muss zusätzlich das Passwort bestätigt sein (`403`, `code: password_required`; `POST /v1/auth/confirm-password`). Mit einem Zugangsschlüssel geht das nicht (`403`, `code: session_required`). Beim Anlegen reicht `confirmed`.

| `type` | `critical` | Bedeutung |
|---|---|---|
| `host`, `base_path`, `base_url` | ja | Domain, Basispfad oder virtueller Pfad ändern sich (`from`, `to`; `from` eines bisherigen Sprachshops: Werte seines Hauptshops) |
| `ssl_on`, `ssl_off` | ja | `https` wird ein- oder ausgeschaltet |
| `aliases_removed` | ja | `names`: Domains, die nicht mehr weiterleiten |
| `current_host` | ja | das Backend wird gerade unter der bisherigen Domain benutzt |
| `base_path_mismatch` | ja, beim Anlegen nein | der neue Basispfad ist nicht der des laufenden Backends |
| `deactivated` | ja | `names`: Sprachshops, die aktiv bleiben; `to`: bei einem Sprachshop der Hauptshop, in dem Kunden landen |
| `default_shop`, `language_shops` | ja | betroffen ist der Standardshop bzw. sind die Sprachshops in `names` |
| `becomes_language_shop`, `becomes_main_shop`, `main_shop` | ja | Art oder Hauptshop ändern sich; `count`: Kunden, die sich in diesem Shop registriert haben |
| `language_shops_moved` | ja | `names`: Sprachshops, die zum neuen Hauptshop umziehen |
| `activated` | nein | der Shop ist danach öffentlich (`to`: Adresse) |
| `category`, `locale`, `currency`, `customer_group`, `template` | nein | `from`, `to`: Namen |
| `customer_scope_on`, `customer_scope_off` | nein | `count`: Kunden anderer Shops |
| `path_outside` | nein | der virtuelle Pfad liegt nicht unter dem Basispfad |
| `hidden_pages` | nein | `names`: SEO-URLs auf derselben Domain, die der virtuelle Pfad verdeckt |

Ist ein Shop vorher und nachher inaktiv und hat er keine aktiven Sprachshops, gibt es nur Folgen für Art und Hauptshop.

### Doppelte Adressen

Zwei aktive Shops mit derselben Adresse lehnt der Server mit `422` ab, auch beim Aktivieren. `errors` nennt das Feld mit `address_taken` (Domain und Pfad), `host_is_alias` oder `alias_taken`, `conflict` den anderen Shop (`id`, `name`, `value`). Groß- und Kleinschreibung der Domain zählt nicht. Ziehen Sprachshops mit um, weil ihr Shop selbst Sprachshop wird, steht der Konflikt an `mainId`.

## `GET /v1/shops` – alle Shops zur Auswahl

Angemeldet, ohne besonderes Recht und ohne Parameter. `data`: Standardshop, danach die Hauptshops nach Position, Sprachshops direkt hinter ihrem Hauptshop. Je Shop `id`, `name`, `default`, `active`, `mainId` (`null` bei einem Hauptshop), `fallbackId`, `locale`, `localeName`, `currency`, `categoryId` und `position`. Host, Pfade, Theme und Mailadressen sind nicht enthalten.

```json
{"data": [
  {"id": 1, "name": "Hauptshop", "default": true, "active": true, "mainId": null, "fallbackId": null, "locale": "de_DE",
   "localeName": "Deutsch (Deutschland)", "currency": "EUR", "categoryId": 3, "position": 0}
]}
```

## `GET /v1/shops/overview` – Liste mit Adressen

Recht `config` / `read`. Liste nach dem Listen-Schema mit `id`, `name`, `mainId`, `mainName`, `host`, `baseUrl`, `url`, `locale`, `currency`, `active`, `default` und `position`. `host` und `url` eines Sprachshops kommen vom Hauptshop. Suche (`q`) in Name, Domain und virtuellem Pfad.

## `GET /v1/shops/overview/schema` – Spalten der Liste

Recht `config` / `read`.

## `GET /v1/shops/form-options` – Auswahllisten des Formulars

Recht `config` / `read`. `defaults` (Werte des Standardshops für einen neuen Shop), `templates`, `pageGroups` (`replaces`: allgemeine Gruppe, die diese ersetzt; `null`: gilt in jedem Shop) und `installation` mit Host, Basispfad und Pfad des laufenden Backends.

## `GET /v1/shops/{id}` – Lesen

Recht `config` / `read`. Alle Felder des Formulars, dazu `attributes` (Freitextfelder), `changed`, `default`, `protected` (bleibt Hauptshop und lässt sich nicht löschen), `url`, `languageShops` und `notices` (nach dem Speichern gefüllt).

Bei einem Sprachshop gelten `host`, `basePath`, `aliases`, `secure`, `templateId`, `documentTemplateId`, `customerScope` und `currencyIds` des Hauptshops. Eigene Reste davon (bis auf `currencyIds`) entfernt das nächste Speichern, wie im klassischen Formular.

## `POST /v1/shops` – Anlegen

Recht `config` / `create`. Mit `mainId` entsteht ein Sprachshop. Pflicht: `name`, `categoryId`, `localeId`, `currencyId`, `customerGroupId`, bei einem Hauptshop auch `host`, `templateId` und `documentTemplateId`. Ohne Angabe: inaktiv, `https`. Antwort `201` wie beim Lesen.

```json
{"name": "English", "mainId": 1, "baseUrl": "/en", "categoryId": 39, "localeId": 2, "currencyId": 1, "customerGroupId": 1}
```

## `PUT /v1/shops/{id}` – Ändern

Recht `config` / `update`. `changed` vom letzten Lesen ist Pflicht (`409`, `code: changed`; `"force": true` überschreibt). Nicht gesendete Felder behalten ihren Wert. `default` ist nicht änderbar.

`notices` in der Antwort: `seo_urls` (SEO-URLs neu erzeugen), `cache_failed` (nicht alle Caches ließen sich leeren).

Eigene Fehlercodes (`422`): `host_format`, `path_format`, `path_reserved` (der Shop nutzt den Pfad selbst), `default_missing` (Standardwährung fehlt in `currencyIds`), `main_only` (Feld gibt es nur bei Hauptshops), `no_main_shop`, `default_main`, `default_active`, `fallback_self`, `fallback_default`. Formate werden nur bei geänderten Werten geprüft.

Wird ein Hauptshop zum Sprachshop, verliert er die Felder des Hauptshops, und seine Sprachshops wechseln zum neuen Hauptshop.

## `DELETE /v1/shops/{id}` – Löschen

Recht `config` / `delete`, bei einem aktiven Shop mit bestätigtem Passwort. Der Standardshop und der Shop mit der ID 1 bleiben (`409`, `code: default_shop`). Bestellungen, Kunden, Widerrufe, Sprachshops und Inhalte, die nur diesem Shop zugeordnet sind, verhindern das Löschen (`409`, `code: in_use`). Einstellungen, Übersetzungen, Textbausteine und weitere Zuordnungen werden nach `?force=1` mit gelöscht.
