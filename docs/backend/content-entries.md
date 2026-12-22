# Inhaltstypen: Einträge

Modul `content-entries` des neuen Backends: Einträge eines Inhaltstyps suchen, anlegen, ändern, übersetzen, löschen und exportieren. Es ersetzt die Module, die das klassische Backend je Inhaltstyp erzeugt. Die Typen selbst verwaltet [`content-types`](content-types.md). Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/content-entries.md`](../admin-api/content-entries.md).

## Seiten

- `/content-entries/{name}`: Liste mit den Spalten, die der Typ für die Übersicht vorsieht. Alle anderen Felder lassen sich über „Spalten“ einblenden.
- `/content-entries/{name}/new`, `/content-entries/{name}/{id}`: Formular in den Gruppen des Typs, Felder aus Plugins, Adressen im Shop.

Der Menüpunkt eines Typs führt auf seine Liste: `GET /v1/menu` nennt den Typ als `contentType`, `contentTypePage` in `module.ts` die Seite dafür. „Einträge öffnen“ in der Verwaltung führt ebenfalls dorthin, sofern die Rolle das Recht `read` des Typs hat.

## Aufbau

| Klasse in `engine/Nuevo5/AdminApi/ContentEntry/` | Aufgabe |
|---|---|
| `EntryTypes` | prüft zuerst das Recht, liest dann Typ und Spalten, übersetzt Bezeichnungen (Textbausteine) |
| `EntryType`, `EntryField` | ein Typ mit seinen Feldern; Umwandlung zwischen API und Tabelle, Prüfung der Eingaben |
| `EntryList`, `EntryCells` | Listenschema und Zellen, auch für den Export |
| `EntryManager` | anlegen, ändern, löschen in einer Transaktion; danach Seiten und Adressen erneuern |
| `EntryRepositories` | das Repository des Typs aus dem Container, damit Dekorierer von Plugins mitwirken |
| `EntryUsages`, `EntryUsageProvider` | wo ein Eintrag ausgewählt ist: andere Einträge, Einkaufswelten, Freitextfelder |

In der Oberfläche liegt alles in `admin-app/src/features/content-entries/`; die Regeln ohne Vue stehen in `contentEntries.ts`.

## Vergleich mit dem Ext-JS-Modul

| Funktion | Neu |
|---|---|
| Liste, Spalten nach `showListing`, neueste zuerst | wie dort, dazu Filter, Spaltenauswahl, Sortierung und Export; statt Nummern stehen die Namen der verknüpften Datensätze da |
| Suche über durchsuchbare Felder | wie dort; Verweise auf Medien, Shops und Einträge sowie Ja/Nein sind ausgenommen, weil ihre Nummern Zufallstreffer brächten |
| Anlegen, ändern, löschen, mehrere löschen | wie dort; vor dem Löschen stehen die Verwendungen, zwei Bearbeiter überschreiben sich nicht unbemerkt |
| Gruppen, Bezeichnung, Hilfe, Pflicht, Grenzen, Auswahl | wie dort, Übersetzungen der Bezeichnungen aus denselben Textbausteinen |
| Übersetzung je Shop | gemeinsamer Übersetzungsdialog |
| SEO-Adresse und Cache | beim Speichern, Übersetzen und Löschen sofort, auch bei Mehrfachaktionen, die mittendrin scheitern |
| Feldarten von Plugins | im klassischen Backend; siehe unten |

## Entscheidungen

- **Recht je Typ.** Die Routen verlangen nur eine Anmeldung, weil die Ressource (`custom<name>`) erst mit der Anfrage feststeht. Jede Methode des Controllers holt den Typ über `EntryTypes::get($name, $recht, $context)`; ohne Recht kommt `403`, bevor etwas gelesen wird. Einen Typ, den es nicht gibt, meldet der Server nur denen mit `404`, die die Inhaltstypen verwalten dürfen. Suche, Übersetzung, Verwendung und Export prüfen dasselbe Recht.
- **Speicherformat unverändert:** Listen als `|a|b|`, Artikel mit ihrer Bestellnummer, alles andere wie im klassischen Modul. Theme, REST-API und klassisches Backend lesen dieselben Werte.
- **Nur gesendete Felder werden geschrieben.** Unbekannte Spalten und Felder von Plugins bleiben unberührt.
- **Nichts wird abgeschnitten.** Listen liegen in Spalten mit 255 Zeichen. Eine zu lange Auswahl lehnt der Server ab, statt sie zu kürzen.
- **Alte Werte bleiben gültig.** Ein gelöschter Artikel oder eine entfernte Auswahl verhindert das Speichern der anderen Felder nicht.
- **Ja/Nein ohne Wert ist Nein.** Einträge, die älter als das Feld sind, haben dort keinen Wert; Liste, Sortierung und Filter behandeln sie wie Nein.
- **Verwendungen sperren nicht.** Der Shop lässt fehlende Einträge weg; der Dialog nennt die Stellen und lässt das Löschen nach der Bestätigung zu.
- **Suche und Filter stehen nicht in der Adresse.** Ein Typ kann Angaben zu Personen enthalten, z. B. ein Team; Adressen landen im Verlauf und in Logs. Aus demselben Grund protokolliert der Export seine Abrufe.
- **Passt die Tabelle nicht zum Typ,** antwortet jeder Endpunkt mit `409`, und die Seite verweist auf die Reparatur in der Verwaltung.

## Eigene Feldarten von Plugins

Ein Plugin meldet eine Feldart mit einer Klasse (`FieldInterface`) an, die Eingabe liefert es als Ext-JS-Baustein. Diesen Baustein kann das neue Backend nicht anzeigen. Die Regel ist deshalb:

| Feld | Verhalten |
|---|---|
| Name einer Feldart des Kerns, auch wenn ein Plugin die Klasse dahinter ersetzt | Eingabe dieser Feldart (`FieldTypes`) |
| anderer Name, oder das Plugin dazu fehlt | steht in `classicFields`; die Seite nennt Feld und Zustand und führt in das klassische Modul |

Der Wert solcher Felder bleibt beim Speichern erhalten. Ist ein Pflichtfeld darunter leer, lässt sich der Eintrag nur im klassischen Backend speichern (`classicRequired`); die Seite sagt das, bevor jemand etwas eingibt.

Weitere Anschlüsse für Plugins:

- Service `shopware.bundle.content_type.<name>` dekorieren (`RepositoryInterface`), um beim Laden, Speichern oder Löschen mitzuwirken.
- Verwendungen eines Eintrags melden: Tag `nuevo5.admin_api.usage_provider` mit dem Typ `content-type-<name>`, für Typen, die erst zur Laufzeit feststehen, `nuevo5.admin_api.usage_provider_source`.
