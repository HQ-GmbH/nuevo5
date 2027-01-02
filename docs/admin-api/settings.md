# Admin-API: Grundeinstellungen

Modul `settings` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/settings.yaml`](./openapi/settings.yaml). Aufbau, eigene Seiten und Texte: [`../backend/settings.md`](../backend/settings.md).

Einstellungen gelten je Shop. Hat ein Shop keinen eigenen Wert, gilt der seines Hauptshops, danach der von Shop 1, danach die Vorgabe.

## `GET /v1/settings/forms` – Alle Bereiche, mit Suche

Angemeldet, Recht `config` / `read`. `data` enthält die Gruppen (`name`, `label`) mit ihren Einträgen in `items`:

- `name`, `label` (in der Sprache des Benutzers), `description` (wofür der Bereich da ist, oder `null`).
- `kind`: `form` hat Felder, siehe unten. `area` hat eine eigene Seite, z. B. Steuern oder Länder. `plugin` ist die Konfiguration eines Plugins, siehe [`plugin-config.md`](./plugin-config.md).
- `plugin`: technischer Name des Plugins, zu dem das Formular gehört, sonst `null`.
- `matches`: gefundene Felder bei einer Suche (`name`, `label`).

Mit `?q=` (höchstens 100 Zeichen) nur Einträge, die alle Wörter enthalten: in Bezeichnung, Beschreibung, Feldern oder technischen Namen. Einträge, die ein Modul mit einem eigenen Recht anmeldet, erscheinen nur mit diesem Recht.

## `GET /v1/settings/forms/{name}` – Ein Formular mit seinen Werten

Angemeldet, Recht `config` / `read`. `{name}` ist der technische Name aus der Liste (oder die ID), optional `?shopId=` (Standard 1). Antwort:

- `name`, `label`, `group`, `kind`, `intro` (Erklärung), `shopId`, `changed` (Stand der eigenen Werte dieses Shops, für das Speichern).
- `groups` und `fields`: Feldbeschreibungen wie bei der [Plugin-Konfiguration](./plugin-config.md), dazu `fallback` (Wert, der ohne eigenen Wert des Shops gilt), `confirm` (Rückfrage vor dem Speichern, mit `confirmValue` nur bei diesem Wert), `followUp` (`seo`: SEO-URLs neu erzeugen) und `preview` (`html`, `rgb`, `product-box`).
- Geheime Werte (Typ `password`) stehen nie in der Antwort: `isSet` sagt, ob es einen gibt, `value` ist dann `"********"`. Zurückgeschickt ändert das nichts.
- `locked`: Werte, die hier nur angezeigt werden, z. B. wann die SEO-URLs zuletzt erzeugt wurden. Ohne das Recht `shipping` / `sql_rule` steht hier auch die SQL-Erweiterung der Versandkosten (`premiumshippiungasketselect`); mit ihm ist sie ein Feld.
- `unsupported`: Elemente, die nur das klassische Backend darstellen kann (Ext-JS-Bausteine von Plugins), ohne Werte.

Formulare von Plugins antworten mit `409` und `"code": "plugin_form"`; der Name des Plugins steht in `plugin`. Unbekannter Name: `404`.

## `PUT /v1/settings/forms/{name}` – Werte speichern

Angemeldet, Recht `config` / `update`, mit `X-CSRF-Token` (bei Sitzung). Optional `?shopId=` (Standard 1). Inhalt:

| Feld | Bedeutung |
|---|---|
| `values` | Felder, die sich ändern sollen; nicht genannte bleiben unverändert. `null` entfernt den eigenen Wert des Shops. |
| `changed` | Stand aus `GET`. Wurde das Formular inzwischen geändert, kommt `409`. |
| `force` | `true` überschreibt trotzdem |
| `refreshPages` | `false` leert den Seiten-Cache nicht; Besucher sehen die Änderung dann später. Standard `true`. |

Werte anderer Shops bleiben erhalten. Pflichtfelder werden nur für Shop 1 geprüft; ein leeres Pflichtfeld bei einem anderen Shop entfernt dessen eigenen Wert. Ist ein Wert ungültig, wird nichts gespeichert (`422`). Fehlercodes: `unknown` (Feld gibt es nicht), `unsupported` (hier nicht änderbar), `scope` (nur bei Shop 1 änderbar), `required`, `type`, `option`, `invalid`, `length`, `min`, `max`, `not_found`, `forbidden`, `duplicate`, `too_many`, `characters` (Emojis lassen sich nicht speichern). Die SQL-Erweiterung der Versandkosten probiert der Server vor dem Speichern aus: `sql_` und der Code aus [`test-sql`](./shipping-methods.md), dazu `sql_condition_fails`, wenn die eigene Bedingung einer aktiven Versandart mit den neuen Spalten nicht mehr läuft. `term` nennt dabei, soweit bekannt, die Stelle im Text oder den Namen der Versandart. Antwort wie bei `GET`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -X PUT -H "Authorization: Bearer $NV5_TOKEN" -H "Content-Type: application/json" \
  -d '{"force": true, "values": {"shopName": "Mein Shop", "mail": "shop@example.org"}}' \
  "https://shop.example/admin-api/v1/settings/forms/MasterData?shopId=1"
```

Beim Speichern laufen dieselben Ereignisse wie im klassischen Backend: `Shopware_Controllers_Backend_Config_Before_Save_Config_Element` und `Shopware_Controllers_Backend_Config_After_Save_Config_Element`.
