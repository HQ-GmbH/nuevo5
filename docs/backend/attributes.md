# Freitextfelder

Modul `attributes` des neuen Backends: Feldbeschreibung für die Formulare der anderen Module und die Verwaltung der Felder. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/attributes.md`](../admin-api/attributes.md).

## Begriffe

| Begriff | Bedeutung |
|---|---|
| Bereich | Tabelle mit Freitextfeldern, z. B. `s_articles_attributes` |
| Technischer Name | Spalte der Tabelle, zugleich Name in Theme, Import und Export |
| Eigenes Feld (`own`) | in der Verwaltung angelegt, voll änderbar |
| Vorbereitetes Feld (`core`) | gibt es in jedem Shop, z. B. `attr1`; einrichtbar, Name und Bestand fest |
| Gesperrtes Feld (`system`) | gehört einem Plugin oder dem Shop; nur ansehen |
| Gemeinsame Felder (`sharedWith`) | Der Shop kopiert Werte zwischen diesen Tabellen (z. B. Warenkorb und Bestellpositionen), deshalb haben sie immer dieselben Felder. |

## Seiten

- `/attributes`: Bereiche nach Thema mit Suche und Zahl der Felder.
- `/attributes/{tabelle}`: eigene, vorbereitete und gesperrte Felder getrennt; „Modelle neu erzeugen“ zur Reparatur.
- `/attributes/{tabelle}/new`, `/attributes/{tabelle}/fields/{name}`: Bezeichnung, Name, Art, Auswahlmöglichkeiten, Vorgabewert, Hilfetexte, Verhalten, Texte je Sprache, Vorschau, Leeren und Löschen.

## Aufbau

| Klasse in `engine/Nuevo5/AdminApi/FreeText/` | Aufgabe |
|---|---|
| `FieldTables` | feste Liste der Gruppen, gemeinsame Tabellen; nur Tabellen, die der Shop als Attribut-Tabellen kennt |
| `FieldInput` | prüft Eingaben, ohne Datenbank |
| `FieldConversion` | je Typwechsel: was verloren geht, gekürzt wird oder nicht mehr passt, ohne Datenbank |
| `FieldSchema` | ändert Spalten, mit Sperre und Rückbau |
| `FieldTexts`, `FieldValueTranslations` | Texte je Backend-Sprache, übersetzte Werte |
| `FieldUsages` | wer das Feld nennt: Streams, Filter, Sortierungen, Suchfelder, gespeicherte Vorlagen |
| `ModelRefresh` | Modelle, Proxies und Metadaten-Cache |
| `FieldManager` | Ablauf aus allen Teilen |

## Vergleich mit dem Ext-JS-Modul

| Funktion | Neu |
|---|---|
| Tabelle wählen, Felder anlegen, ändern, löschen | wie dort, Tabellen mit verständlichen Namen und nach Thema |
| Name des Feldes | wird aus der Bezeichnung vorgeschlagen, reservierte und verwechselbare Namen werden abgelehnt |
| Typ ändern | nennt vorher die Zahl der betroffenen Werte und verlangt bei Verlust den Namen des Feldes |
| Auswahlwerte | sortierbar, mit Zahl der Datensätze je Wert |
| Entität bei Einfach- und Mehrfachauswahl | wie dort, mit Hinweis, wenn nur das klassische Backend sie ausfüllen kann |
| Vorgabewert | im Formular bei Zahl, Ja/Nein, Datum |
| Texte je Sprache | auf derselben Seite statt in den Textbausteinen |
| Werte leeren | mit Zahl der Werte und Namen des Feldes, samt übersetzter Werte |
| Modelle erzeugen | automatisch nach jeder Änderung, von Hand nur zur Reparatur |

## Entscheidungen

- **Kein Zurückrollen durch die Datenbank.** Änderungen an Spalten bestätigen offene Transaktionen. `FieldSchema` merkt sich deshalb zu jedem Schritt den Rückweg und geht ihn bei einem Fehler. Nur gelöschte Spalten kommen nicht zurück; schlägt bei gemeinsamen Feldern die zweite Tabelle fehl, erneut löschen.
- **Große Tabellen:** Eine Spaltenänderung wartet höchstens 10 Sekunden auf andere Zugriffe, damit sich keine Anfragen des Shops stauen. Danach meldet sie `table_busy`, geändert ist nichts. Die Änderung selbst dauert je nach Tabelle länger und kann Schreibzugriffe so lange aufhalten.
- **Eine Änderung zur Zeit** über `ShopLock`.
- **Unpassende Werte werden geleert,** nicht umgedeutet: Aus „12 cm“ wird bei „Ganze Zahl“ kein `12`. Übersetzte Werte wandelt ein Typwechsel nicht um.
- **Umbenennen und Löschen sind gesperrt,** solange ein Stream, Filter, eine Sortierung, ein Suchfeld oder eine Vorlage das Feld nennt, auch ein gespeicherter Filter der klassischen Artikelübersicht. Theme, E-Mail-Vorlagen, Produktexporte, Plugins und Importdateien kennt der Shop nicht; der Dialog weist darauf hin.
- **Leeren gilt nur für den gewählten Bereich.** Das Leeren am Warenkorb soll keine Bestellungen verändern.
- **Elasticsearch:** Bei Feldern, die im Index stehen, zeigt die Seite den nötigen Befehl. Der Index wird nicht selbst neu aufgebaut, weil das bei großen Shops lange dauert.
- **Abweichende Typen:** Hat ein Bereich mit denselben Feldern einen anderen Typ, z. B. durch ein Plugin, erhält er beim Speichern den Typ des geöffneten Bereichs. Gehen dabei Werte verloren, gilt dieselbe Rückfrage wie beim Typwechsel.
- **Namen aus den Modellen:** Die erzeugten Modelle enthalten den Datensatz selbst, z. B. `articleDetail` und `articleDetailId`. Ein gleich lautendes Feld (`article_detail`) wird abgelehnt, weil PHP das Modell sonst nicht mehr laden kann.
- **Texte je Sprache** stehen als Textbausteine in `backend/attribute_columns`, wie im klassischen Modul. Weil dort Englisch der Ersatz für fehlende Sprachen ist, erhalten die anderen Sprachen den Text des Feldes, sobald es einen englischen gibt; die Seite zeigt solche Kopien nicht als eigene Texte.
