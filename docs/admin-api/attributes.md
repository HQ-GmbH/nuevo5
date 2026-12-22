# Admin-API: Freitextfelder

Modul `attributes` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/attributes.yaml`](./openapi/attributes.yaml).

## `GET /v1/attributes/{table}` – Freitextfelder einer Tabelle

Angemeldet, ohne besonderes Recht: Wie im Ext-JS-Backend darf jeder Backend-Benutzer die Beschreibungen der Freitextfelder lesen, weil jedes Modulformular sie zeigt. `table` ist eine Attribut-Tabelle, z. B. `s_articles_attributes` oder `s_order_attributes`; eine andere Tabelle ergibt `404`. Antwort:

- `fields`: alle Freitextfelder, die in der Freitextfeld-Verwaltung angelegt und „im Backend anzeigen“ markiert sind, sortiert nach Position. Je Feld `name` (Spalte), `type` (`text`, `textarea`, `html`, `boolean`, `integer`, `float`, `select`, `date` als `JJJJ-MM-TT`, `datetime` als `JJJJ-MM-TT hh:mm:ss`, `media`, `entity`), `label`, `help` (Hilfe- und Supporttext als reiner Text), `required` (immer `false`), `scope` (immer `record`), `default`, `readOnly`, `translatable` und je nach Typ `maxLength` oder `options` (`value`, `label`) mit `multiple`.
- Bezeichnungen, Hilfetexte und Auswahltexte kommen in der Sprache des Benutzers, wenn dafür Textbausteine im Namespace `backend/attribute_columns` gepflegt sind, sonst aus der Freitextfeld-Verwaltung.
- Felder, die Datensätze auswählen (`single_selection`, `multi_selection`), seit 21.12.2026: Medien als `media` (der Wert ist die ID des Mediums), andere als `entity` mit `type` aus [`GET /v1/entities`](./shared-records.md) und `key`, dem gespeicherten Wert (`number` bei Artikeln und Varianten, sonst `id`). `multiple` `true`: Der Wert ist eine Liste mit höchstens `maxItems` Einträgen, die Reihenfolge bleibt erhalten. Beim Speichern prüft der Server, ob es die Datensätze gibt (`not_found`) und der Benutzer sie auswählen darf (`forbidden`); `duplicate` und `too_many` bei Listen. Schon gespeicherte Werte bleiben gültig, auch wenn der Datensatz inzwischen fehlt.
- `unsupported`: Auswahlfelder, deren Datensätze keinen Typ in `GET /v1/entities` haben, mit `name`, `label` und `reason` `type`. Sie bleiben dem klassischen Backend vorbehalten.

Die Werte der Freitextfelder lesen und schreiben die Endpunkte der Module mit ihren Datensätzen (C3).

# Freitextfelder verwalten

Rechte: `attributes:read` zum Ansehen, `attributes:update` für alle Änderungen, wie im klassischen Modul. Aufbau und Entscheidungen: [`../backend/attributes.md`](../backend/attributes.md).

Ein Feld hat eine Art (`kind`): `own` wurde in der Freitextfeld-Verwaltung angelegt, `core` gibt es in jedem Shop (z. B. `attr1`), `system` gehört einem Plugin oder dem Shop. `permissions` sagt, was geht: `system`-Felder sind ganz gesperrt, `core`-Felder lassen sich einrichten und im Typ ändern, aber nicht umbenennen oder löschen.

Alle Änderungen laufen nacheinander. Antworten `409` mit `code`:

| `code` | Bedeutung |
|---|---|
| `confirmation_required` | Gespeicherte Werte gehen verloren. `impact` nennt die Zahlen; Anfrage mit dem Namen des Feldes als `confirm` wiederholen. |
| `in_use` | Streams, Filter, Sortierungen, Suchfelder oder Vorlagen nennen das Feld (`usages`); Umbenennen und Löschen sind nicht möglich. |
| `field_locked` | Das Feld gehört einem Plugin oder dem Shop. |
| `table_busy` | Die Tabelle war länger als 10 Sekunden belegt. Es wurde nichts geändert. |
| `schema_failed` | Die Datenbank hat die Änderung abgelehnt, der Grund steht im Log. Schon geänderte Tabellen wurden zurückgesetzt; nur beim Löschen kann eine zweite Tabelle das Feld schon verloren haben, dann erneut löschen. |
| `undo_failed` | Die Änderung ist gescheitert und ließ sich nicht ganz zurücknehmen. Feld neu laden und prüfen, Grund im Log. |
| `changed` | Das Feld wurde inzwischen geändert (siehe README). |

`notices` in den Antworten: `modelsGenerated` `false` heißt, dass die Modelle nicht geschrieben werden konnten (Dateirechte, siehe Log). `searchIndexRebuild` `true` heißt, dass Elasticsearch einen neuen Index braucht (`sw:es:index:populate` bzw. `sw:es:backend:index:populate`).

## `GET /v1/attribute-tables` – Bereiche mit Freitextfeldern

Je Tabelle `name`, `label`, `group` (Gruppe der Seite), `ownFields`, `visibleFields` und `sharedWith`: Tabellen, die immer dieselben Felder haben, weil Werte zwischen ihnen kopiert werden, z. B. Warenkorb und Bestellpositionen.

## `GET /v1/attribute-options` – Auswahlmöglichkeiten der Einstellungen

`types` (mit `allowsDefault`), `entities` (Datensätze für Auswahlfelder; `type` `null`: nur im klassischen Backend auszufüllen), `locales` (Sprachen des Backends) und `reservedNames`.

## `GET /v1/attribute-tables/{table}/fields` – Felder einer Tabelle

Alle Felder mit Einstellungen, auch die in Formularen ausgeblendeten, sortiert wie dort. `nextPosition` ist der Platz hinter dem letzten Feld.

## `POST /v1/attribute-tables/{table}/fields` – Feld anlegen

Pflicht: `name` und `label`. Der Name besteht aus Kleinbuchstaben, Ziffern und `_`, beginnt mit einem Buchstaben und hat 2 bis 64 Zeichen. Fehlercodes am Namen: `invalid`, `reserved`, `taken`, `similar` (unterscheidet sich von einem Feld oder vom Datensatz im Modell, z. B. `articleDetail`, nur durch Unterstriche; die Modelle könnten die Felder nicht trennen), `too_long`. `characters` bei Texten: Zeichen wie Emojis kann die Tabelle nicht speichern. `duplicate` bei Auswahlwerten: unterscheidet sich nur durch Groß- und Kleinschreibung oder Akzente; vorhandene Paare bleiben erlaubt.

Vorgabewerte (`defaultValue`) gibt es bei `integer`, `float`, `boolean`, `date` und `datetime`. Die Datenbank trägt sie beim Anlegen auch in vorhandene Datensätze ein; spätere Änderungen gelten nur für neue.

## `GET /v1/attribute-tables/{table}/fields/{name}` – Ein Feld

Wie in der Liste, dazu `translations` (Texte je Sprache des Backends) und `changed`.

## `PUT /v1/attribute-tables/{table}/fields/{name}` – Feld ändern

Nicht gesendete Einstellungen bleiben. Ein neuer `name` nimmt Werte, Übersetzungen und Texte mit. Ein neuer `type` wandelt die Werte um: Was nicht passt, wird geleert statt falsch umgewandelt; dafür ist `confirm` nötig. Das gilt auch, wenn nur eine Tabelle mit denselben Feldern bisher einen anderen Typ hatte.

## `DELETE /v1/attribute-tables/{table}/fields/{name}` – Feld löschen

Mit `?confirm=<Name>`. Löscht das Feld in allen Tabellen, die es teilen, mit Werten, Übersetzungen und Texten. Nicht umkehrbar.

## `GET /v1/attribute-tables/{table}/fields/{name}/impact` – Auswirkungen vorab

Zahlen vor dem Leeren, Löschen oder einem Typwechsel (`type`, `entity`): `values` gefüllte Datensätze, `lost` geleerte, `shortened` gekürzte und `unfit` weiter gespeicherte, aber nicht mehr passende Werte; `options` nennt, wie oft jeder Auswahlwert vorkommt, `usages`, wer das Feld nennt. „Nein“ bei Ja/Nein-Feldern zählt als leer.

## `POST /v1/attribute-tables/{table}/fields/{name}/reset` – Werte leeren

Body: `confirm` mit dem Namen des Feldes. Leert das Feld bei allen Datensätzen dieser Tabelle samt Übersetzungen. Tabellen, die das Feld teilen, behalten ihre Werte.

## `POST /v1/attribute-models/generate` – Modelle neu erzeugen

Reparatur, z. B. nach falschen Dateirechten. Jede Änderung an einem Feld macht das selbst.
