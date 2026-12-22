# Admin-API: Inhaltstypen (Verwaltung)

Modul `content-types` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/content-types.yaml`](./openapi/content-types.yaml). Aufbau und Entscheidungen: [`../backend/content-types.md`](../backend/content-types.md).

Ein Inhaltstyp (z. B. „FAQ“) legt fest, welche Felder seine Einträge haben und wie der Shop sie zeigt. Diese Endpunkte verwalten nur die Typen, nicht die Einträge. Rechte wie im klassischen Modul: `contenttypemanager:read` zum Ansehen, `contenttypemanager:edit` zum Anlegen und Ändern, `contenttypemanager:delete` zum Löschen.

`origin` sagt, woher der Typ kommt: `own` wurde im Backend angelegt, `plugin` gehört einem Plugin (`plugin` nennt es) und lässt sich nur ansehen; auch der Server lehnt Änderungen ab.

## Verlust von Werten

Jede Änderung an den Feldern ändert die Tabelle der Einträge. Die Vorschau (`…/change-preview`, `…/delete-preview`) nennt vorher neue, geänderte und entfallende Spalten mit der Zahl der betroffenen Werte. Gehen Werte verloren (`losesData`), braucht die Änderung zwei Dinge:

1. `confirm` aus der Vorschau. Der Wert gilt nur für genau diese Zahlen: Kommt inzwischen ein Eintrag dazu, ist eine neue Vorschau nötig.
2. Eine frische Bestätigung des Passworts (`POST /v1/auth/confirm-password`), sonst `403` mit `code` `password_required`.

Das Löschen eines Typs braucht immer beides.

## Antworten `409`

| `code` | Bedeutung |
|---|---|
| `confirmation_required` | Werte gehen verloren. `impact` hat denselben Aufbau wie die Vorschau. |
| `plugin_type` | Der Typ gehört einem Plugin (`plugin`). |
| `in_use` | Andere Inhaltstypen verweisen auf den Typ (`usages`); Löschen ist nicht möglich. |
| `table_missing` | Die Tabelle der Einträge fehlt; erst reparieren. |
| `table_busy` | Die Tabelle war länger als 10 Sekunden belegt. Es wurde nichts geändert. |
| `schema_failed` | Die Datenbank hat die Änderung abgelehnt, der Grund steht im Log. Alles ist wie vorher. |
| `undo_failed` | Die Änderung ist gescheitert und ließ sich nicht ganz zurücknehmen. `table` des Typs zeigt, was abweicht; `…/repair` behebt es. |
| `changed` | Der Typ wurde inzwischen geändert (siehe README). |

## Hinweise in `notices`

Der Typ ist gespeichert, aber etwas bleibt zu tun: `cachesCleared` `false`: Cache leeren, sonst kennt der Shop die Änderung nicht. `addressesWritten` `false`: Die Adresse der Übersicht fehlt. `addressRunNeeded` `true`: Die Adressen vorhandener Einträge ändern sich erst beim Neuaufbau der SEO-URLs ([Wartungsläufe](./maintenance-runs.md), `kind: seo`). `cleanedUp` `false`: Texte, Übersetzungen oder die alte Tabelle sind übrig, Grund im Log.

## `GET /v1/content-types` – Alle Inhaltstypen

Eigene und die der Plugins, nach Namen sortiert, ohne Seiten. `entries` ist `null`, wenn die Tabelle fehlt. `tableState`: `ok`, `missing` oder `differs` (Spalten passen nicht zur Festlegung).

## `GET /v1/content-type-options` – Auswahlmöglichkeiten

`fieldTypes` mit `kind` (Art der Eingabe), `target` (wohin ein Feld verweist) und `multiple`; auch Arten aus Plugins (`kind` `other`) und je Inhaltstyp `<name>-field` (ein Eintrag) und `<name>-grid` (mehrere). Dazu `menuParents`, `robots`, `reservedFieldNames`, `reservedNames` und `defaults`.

## `GET /v1/content-types/{name}` – Ein Inhaltstyp

Alle Einstellungen, dazu `table` (Zustand der Tabelle und Abweichungen), `addresses` (Übersicht je aktivem Shop), `menuId` (Menüpunkt der Einträge) und `changed`.

## `POST /v1/content-type-preview` – Vorschau eines neuen Typs

Gleiche Prüfung wie beim Anlegen, ändert nichts. `urlExample` ist die Adresse eines Eintrags, gebildet aus dem neuesten Eintrag oder aus Beispielwerten. `warnings`: `same_address` (die Vorlage nutzt `$item` nicht, alle Einträge bekämen dieselbe Adresse), `address_taken` (eine andere Seite hat die Adresse der Übersicht).

## `POST /v1/content-types` – Inhaltstyp anlegen

Pflicht: `name`, `label` und mindestens ein Feld. Der technische Name (höchstens 50 Zeichen, Kleinbuchstaben, Ziffern, `_`) steht danach fest, ebenso die Namen der Felder. Zeigt der Shop den Typ (`showInFrontend`), sind auch `titleField`, `descriptionField` und `imageField` Pflicht. Angelegt werden Tabelle, Menüpunkt, Rechte (`custom<name>`) und die Adresse der Übersicht.

Fehlercodes neben den üblichen: `invalid`, `reserved` (Wort der Datenbank, Name aus dem Shop oder einer Art der Eingabe, z. B. `product` wegen `product-field`), `taken`, `table_exists` (eine Tabelle dieses Namens enthält Einträge), `duplicate`, `unsuitable` (Feld passt nicht, z. B. ein Text als Bild), `syntax` (Adressvorlage), `order` (`min` größer als `max`), `entries_empty` (ein Datum kann erst Pflicht werden, wenn alle Einträge eines haben), `too_large`.

## `POST /v1/content-types/{name}/change-preview` – Vorschau einer Änderung

Gleicher Inhalt wie beim Speichern. `added`, `changed`, `removed` nennen die Spalten mit SQL-Typ. In `changed`: `lost` (Werte, die nicht passen und geleert werden), `shortened` (verlieren einen Teil), `toFill` (Einträge ohne Wert in einem neuen Pflichtfeld). `choices` zeigt gespeicherte Werte, die nicht mehr in der Auswahlliste stehen; sie bleiben erhalten. `translations` zählt Übersetzungen, die entfallen; beim Wechsel zu einer Textart bleiben sie.

## `PUT /v1/content-types/{name}` – Inhaltstyp ändern

Nicht gesendete Einstellungen bleiben. `fields` ersetzt die ganze Liste; ein fehlendes Feld wird mit seinen Werten gelöscht. Einstellungen, die die Schnittstelle nicht kennt (z. B. `custom` oder mehrere Feldgruppen), bleiben erhalten.

## `POST /v1/content-types/{name}/repair` – Tabelle reparieren

Gleicht Tabelle, Menüpunkt und Rechte mit der Festlegung ab: Eine fehlende Tabelle wird zurückgeholt (nach einem abgebrochenen Löschen) oder leer angelegt, fehlende Spalten kommen dazu, unbekannte entfallen. Enthalten sie Werte, gilt der Schutz von oben.

## `GET /v1/content-types/{name}/delete-preview` – Vorschau des Löschens

Zahl der Einträge und Übersetzungen und `usages`: Inhaltstypen (`blocks`), Einkaufswelten und Freitextfelder (`breaks`), Rollen (`removes`).

## `DELETE /v1/content-types/{name}` – Inhaltstyp löschen

`confirm` als Query-Parameter. Löscht Typ, Tabelle mit allen Einträgen, Menüpunkt, Rechte, Texte, Übersetzungen und Adressen.
