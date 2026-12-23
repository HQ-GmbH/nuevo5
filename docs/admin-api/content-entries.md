# Admin-API: Inhaltstypen (Einträge)

Modul `content-entries` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/content-entries.yaml`](./openapi/content-entries.yaml). Aufbau und Entscheidungen: [`../backend/content-entries.md`](../backend/content-entries.md). Die Typen selbst: [`content-types.md`](./content-types.md).

`{name}` ist der technische Name des Inhaltstyps, z. B. `faq`.

## Rechte

Jeder Inhaltstyp hat eine eigene Ressource: `custom` und der technische Name in Kleinbuchstaben, z. B. `customfaq`, mit `read`, `create`, `edit` und `delete`. Der Server prüft das Recht in jedem Endpunkt, bevor er etwas liest. Ohne Recht kommt `403`, auch bei einem Typ, den es nicht gibt; nur wer die Inhaltstypen verwalten darf (`contenttypemanager`, `read`), bekommt dann `404`. Dasselbe Recht gilt für die Suche (`/v1/entities/content-type-<name>`), die Übersetzungen (`/v1/translations/content-type-<name>/…`), die Verwendung (`/v1/usages/content-type-<name>`) und den Export der Liste.

## Werte

| Art des Feldes | Wert in der API | In der Tabelle |
|---|---|---|
| Text, langer Text, formatierter Text, Quelltext | Text, `""` ohne Wert | unverändert |
| Zahl | ganze Zahl oder `null` | Zahl |
| Ja/Nein | `true`, `false` | `1`, `0` |
| Datum | `JJJJ-MM-TT` oder `null` | Datum |
| Auswahl | Wert der Auswahl als Text oder `null` | Text |
| Medium, mehrere Medien | ID, Liste von IDs | `7`, `\|7\|3\|` |
| Artikel, mehrere Artikel | Bestellnummer, Liste von Bestellnummern | `NV10001`, `\|NV10001\|NV10002\|` |
| Shop, Eintrag eines Inhaltstyps, auch mehrere | ID, Liste von IDs | `5`, `\|5\|9\|` |

Fehler eines Feldes heißen `values.<Feld>`. Codes außer den üblichen (siehe README):

| `code` | Bedeutung |
|---|---|
| `unknown` | Der Typ hat kein solches Feld. |
| `readOnly` | Das Feld kann nur das klassische Backend füllen (`classicFields`). |
| `classicRequired` | Ein Pflichtfeld aus `classicFields` ist leer; der Eintrag lässt sich nur im klassischen Backend speichern. |
| `length`, `too_many` | Der Wert oder die Liste passt nicht in die Spalte. Es wird nie etwas abgeschnitten. |
| `characters` | Die Tabelle kann diese Zeichen nicht speichern, z. B. Emojis. |
| `not_found`, `forbidden` | Den ausgewählten Datensatz gibt es nicht, oder das Recht dafür fehlt. |

Schon gespeicherte Werte bleiben gültig, auch wenn der Datensatz oder die Auswahl nicht mehr existiert.

## Antworten `409`

| `code` | Bedeutung |
|---|---|
| `table_missing`, `table_differs` | Die Tabelle der Einträge fehlt oder passt nicht zum Typ; erst in der Verwaltung der Inhaltstypen reparieren. |
| `changed` | Der Eintrag wurde inzwischen geändert (siehe README). |
| `in_use` | Der Eintrag ist an anderer Stelle ausgewählt (`usages`). |

## `GET /v1/content-entries/{name}/form` – Felder des Formulars

Gruppen und Felder in der Reihenfolge des Typs, mit Bezeichnung und Hilfe in der Sprache des Benutzers (Textbausteine des klassischen Moduls). `fields` sind Eingabefelder wie bei Einstellungen (`ConfigField`). `classicFields` sind Felder, die nur das klassische Backend füllen kann, z. B. von Plugins; `known` `false`: Das Plugin dazu fehlt.

## `GET /v1/content-entries/{name}/schema` – Spalten der Liste

Spalten für Sortierung, Filter und Suche. Felder heißen `field.<Feld>`. Sortieren geht nach kurzem Text, Zahl, Ja/Nein, Datum und Auswahl.

## `GET /v1/content-entries/{name}` – Liste der Einträge

Liste nach dem Listenschema, neueste zuerst. Verknüpfte Datensätze und Auswahlen stehen mit ihrem Namen da, formatierter Text ohne Formatierung und gekürzt; der Export enthält den ganzen Text. Ohne das Recht auf den verknüpften Datensatz bleibt seine Nummer stehen. Die Suche (`q`) geht über die Felder, die der Typ als durchsuchbar festlegt; Verweise auf Medien, Shops und Einträge sowie Ja/Nein sind ausgenommen.

## `GET /v1/content-entries/{name}/{id}` – Ein Eintrag

`classicFilled` nennt die Felder aus `classicFields`, die einen Wert haben. `addresses` ist leer, wenn der Shop den Typ nicht zeigt.

## `POST /v1/content-entries/{name}` – Eintrag anlegen

`{"values": {"question": "Wie lange dauert der Versand?", "topic": "shipping"}}`. Fehlende Felder bleiben leer. Danach sind die Seiten des Shops und die SEO-Adresse aktuell.

## `PUT /v1/content-entries/{name}/{id}` – Eintrag ändern

`{"values": {…}, "changed": "…"}`. Nur gesendete Felder ändern sich. Werte aus `classicFields` bleiben, wie sie sind.

## `DELETE /v1/content-entries/{name}/{id}` – Eintrag löschen

Löscht auch Übersetzungen und SEO-Adressen. Wird der Eintrag an anderer Stelle ausgewählt (Einträge anderer Typen, Einkaufswelten, Freitextfelder), kommt `409` mit `in_use`; `force=1` löscht trotzdem. Der Shop lässt fehlende Einträge dort weg.

## `POST /v1/content-entries/{name}/delete` – Mehrere Einträge löschen

`{"ids": [3, 4], "force": false}`, höchstens 100. Jeder Eintrag wird für sich gelöscht; `inUse` nennt die, die noch ausgewählt sind und deshalb bleiben.
