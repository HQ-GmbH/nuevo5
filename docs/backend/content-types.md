# Inhaltstypen (Verwaltung)

Modul `content-types` des neuen Backends: Inhaltstypen anlegen, ändern und löschen. Die Einträge selbst gehören zum Modul [`content-entries`](content-entries.md); „Einträge öffnen“ führt dorthin. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/content-types.md`](../admin-api/content-types.md).

## Begriffe

| Begriff | Bedeutung |
|---|---|
| Inhaltstyp | Vorlage für gleichartige Inhalte, z. B. „FAQ“ mit „Frage“ und „Antwort“ (`s_content_types`) |
| Eintrag | ein Datensatz des Typs, z. B. eine einzelne Frage |
| Technischer Name | bildet Tabelle (`s_custom_<name>`), Controller (`Custom<Name>`) und Recht (`custom<name>`); steht nach dem Anlegen fest |
| Eigener Typ (`own`) | im Backend angelegt, änderbar |
| Typ aus einem Plugin (`plugin`) | kommt aus dessen `contenttypes.xml`; nur ansehen, auch am Server |

## Seiten

- `/content-types`: eigene Typen und die der Plugins getrennt, mit Zahl der Felder und Einträge; mehrere löschen.
- `/content-types/new`, `/content-types/types/{name}`: Name und Menü, Felder, Anzeige im Shop, Suchmaschinen, Vorschau des Formulars, Adressen je Shop, Reparatur, Löschen.

## Aufbau

| Klasse in `engine/Nuevo5/AdminApi/ContentType/` | Aufgabe |
|---|---|
| `TypeInput`, `ReservedNames` | prüfen Eingaben und Namen, ohne Datenbank |
| `TypeDefinition` | liest und schreibt die Festlegung (`config`, JSON); unbekannte Angaben und Feldgruppen bleiben erhalten |
| `FieldTypes`, `FieldType` | Arten der Eingabe: Shop, Plugins, Verweise auf andere Typen |
| `ValueConversion` | je Wechsel der Art: was verloren geht oder gekürzt wird |
| `TypeSchema`, `TablePlan`, `FieldColumn` | Unterschied zwischen Tabelle und Festlegung, Umbau der Tabelle |
| `TypeRegistration` | Menüpunkt, Rechte und Textbausteine eines Typs |
| `TypeAddresses`, `TypeUsages`, `EntryTranslations` | Adressen, Verwendungen, übersetzte Werte |
| `TypeStore`, `TypeManager` | Festlegungen in der Datenbank, Ablauf aus allen Teilen |

`engine/Nuevo5/AdminApi/Schema/SchemaChange.php` führt die Schritte einer Strukturänderung mit ihrem Rückweg aus, auch für die Freitextfelder. In der Oberfläche liegt alles in `admin-app/src/features/content-types/`; die Auswahlmöglichkeiten nutzen `FieldOptions.vue` der Freitextfelder.

## Vergleich mit dem Ext-JS-Modul

| Funktion | Neu |
|---|---|
| Liste, anlegen, ändern, löschen, mehrere löschen | wie dort; jede Löschung nennt Einträge, Übersetzungen und Verwendungen |
| Name des Typs und der Felder | technischer Name wird vorgeschlagen und geprüft (reservierte Wörter, vorhandene Tabellen, höchstens 50 bzw. 64 Zeichen) |
| Menüsymbol | Auswahl aus 41 Symbolen; „Andere CSS-Klasse“ nimmt jede weitere Klasse, das neue Backend zeigt dafür ein allgemeines Symbol |
| Menüpunkt: Ort und Position | neu; bisher nur in der Festlegung |
| Felder: alle Arten, Pflicht, übersetzbar, Liste, Suche, Hilfetexte, Grenzen, Auswahl | wie dort; Arten mit Erklärung |
| Titel, Text und Bild für den Shop | nur passende Felder wählbar, Vorschlag beim Einschalten |
| SEO: Adresse, Meta-Felder, Robots | wie dort, mit Beispieladresse und Warnung bei gleichen oder belegten Adressen |
| Adresse der Übersicht je Shop | als Link |
| Änderung an den Feldern | zeigt vorher Spalten und Zahl der betroffenen Werte |
| Mehrere Feldgruppen, `custom` | bleiben beim Speichern erhalten, nicht einstellbar (wie dort) |

## Entscheidungen

- **Kein Zurückrollen durch die Datenbank.** Strukturänderungen bestätigen offene Transaktionen. Geänderte Spalten entstehen deshalb als neue Spalten neben den alten und werden dort gefüllt; erst die letzte Anweisung entfernt die alten und benennt um. Scheitert vorher etwas, geht `SchemaChange` jeden Schritt zurück.
- **Löschen** benennt die Tabelle zuerst um und entfernt sie am Ende. Bricht es dazwischen ab, holt die Reparatur sie zurück.
- **Verlust von Werten** braucht die Bestätigung genau dieser Zahlen (`confirm`), den Namen des Typs und das Passwort.
- **Eine Änderung zur Zeit** über `ShopLock`; auf andere Zugriffe wartet sie höchstens 10 Sekunden (`table_busy`).
- **Unpassende Werte werden geleert,** nicht umgedeutet, wie bei den Freitextfeldern. Übersetzte Werte entfallener Felder werden entfernt.
- **Nur der eigene Typ wird geschrieben.** Der Abgleich des Kerns läuft über alle Typen und entfernt Tabellen, die er nicht kennt. Die Admin-API nutzt ihn deshalb nicht.
- **Technische Namen stehen fest.** Theme, API, Rechte und Übersetzungen verwenden sie. Ein neuer Name wäre ein neues Feld.
- **Verweise im Kreis sind möglich,** auch auf den eigenen Typ, z. B. „verwandte Fragen“. Beim Laden lässt `TypeResolver` einen Eintrag weg, der gerade selbst geladen wird; sonst fände der Shop kein Ende.
- **Namen der Arten sind reserviert.** Ein Typ `product` brächte ein eigenes `product-field` mit und verdrängte die Artikelauswahl in allen Typen.
- **Rechte:** Zum neuen Typ gehört ein eigenes Recht. Die Seite weist nach dem Anlegen auf die Rollen hin.
- **Adressen:** Die Übersicht wird beim Speichern geschrieben, die der Einträge folgen beim Neuaufbau der SEO-URLs (Lauf „SEO-URLs“ der [Wartungsläufe](./maintenance-runs.md)); die Seite verlinkt ihn.

## Reparatur

Die Seite vergleicht bei jedem Öffnen Tabelle und Festlegung. Fehlt die Tabelle oder passt eine Spalte nicht, nennt sie die Abweichung und bietet „Reparieren“ an:

- Unterbrochenes Löschen: Die Tabelle kommt mit allen Einträgen zurück.
- Fehlende Tabelle: Sie entsteht leer. Zuerst eine Sicherung einspielen, falls es eine gibt.
- Abweichende Spalten: Die Tabelle wird angeglichen. Gehen dabei Werte verloren, gilt dieselbe Rückfrage wie beim Ändern.

Meldet die Seite, dass der Cache nicht geleert werden konnte, zuerst den Cache leeren und erst danach Plugins installieren oder aktualisieren: Der Abgleich des Kerns kennt den neuen Typ sonst noch nicht und könnte seine Tabelle entfernen.

## Anschluss für andere Module

- Felder und Arten: `TypeStore`, `TypeDefinition` und `FieldTypes`; die Umsetzung in Formularfelder steht in `previewField()` (`contentTypes.ts`).
- Menüpunkt: `menuId` in `GET /v1/content-types`, der Typ als `contentType` in `GET /v1/menu`; Symbol: `menuIcon()` (`menuIcons.ts`).
- Auswahl von Einträgen in anderen Formularen: Entitätstyp `content-type-<name>` (`_` wird zu `-`).
- Recht: `custom<name>` mit `read`, `create`, `edit`, `delete`.
