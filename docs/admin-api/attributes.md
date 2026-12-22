# Admin-API: Freitextfelder

Modul `attributes` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/attributes.yaml`](./openapi/attributes.yaml).

## `GET /v1/attributes/{table}` – Freitextfelder einer Tabelle

Angemeldet, ohne besonderes Recht: Wie im Ext-JS-Backend darf jeder Backend-Benutzer die Beschreibungen der Freitextfelder lesen, weil jedes Modulformular sie zeigt. `table` ist eine Attribut-Tabelle, z. B. `s_articles_attributes` oder `s_order_attributes`; eine andere Tabelle ergibt `404`. Antwort:

- `fields`: alle Freitextfelder, die in der Freitextfeld-Verwaltung angelegt und „im Backend anzeigen“ markiert sind, sortiert nach Position. Je Feld `name` (Spalte), `type` (`text`, `textarea`, `html`, `boolean`, `integer`, `float`, `select`, `date` als `JJJJ-MM-TT`, `datetime` als `JJJJ-MM-TT hh:mm:ss`, `media`, `entity`), `label`, `help` (Hilfe- und Supporttext als reiner Text), `required` (immer `false`), `scope` (immer `record`), `default`, `readOnly`, `translatable` und je nach Typ `maxLength` oder `options` (`value`, `label`) mit `multiple`.
- Bezeichnungen, Hilfetexte und Auswahltexte kommen in der Sprache des Benutzers, wenn dafür Textbausteine im Namespace `backend/attribute_columns` gepflegt sind, sonst aus der Freitextfeld-Verwaltung.
- Felder, die Datensätze auswählen (`single_selection`, `multi_selection`), seit 21.12.2026: Medien als `media` (der Wert ist die ID des Mediums), andere als `entity` mit `type` aus [`GET /v1/entities`](./shared-records.md) und `key`, dem gespeicherten Wert (`number` bei Artikeln und Varianten, sonst `id`). `multiple` `true`: Der Wert ist eine Liste mit höchstens `maxItems` Einträgen, die Reihenfolge bleibt erhalten. Beim Speichern prüft der Server, ob es die Datensätze gibt (`not_found`) und der Benutzer sie auswählen darf (`forbidden`); `duplicate` und `too_many` bei Listen. Schon gespeicherte Werte bleiben gültig, auch wenn der Datensatz inzwischen fehlt.
- `unsupported`: Auswahlfelder, deren Datensätze keinen Typ in `GET /v1/entities` haben, mit `name`, `label` und `reason` `type`. Sie bleiben dem klassischen Backend vorbehalten.

Die Werte der Freitextfelder lesen und schreiben die Endpunkte der Module mit ihren Datensätzen (C3).
