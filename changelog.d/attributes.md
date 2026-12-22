# Freitextfeld-Verwaltung

## CHANGELOG: Hinzugefügt
- **Freitextfeld-Verwaltung im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/FreeText/`, `engine/Nuevo5/AdminApi/Controller/FreeTextFieldController.php`, `admin-app/src/features/attributes/`, `docs/backend/attributes.md`): Felder anlegen, ändern, umbenennen, leeren und löschen, mit Auswahlmöglichkeiten, Vorgabewert, Texten je Sprache und Vorschau.
  - Vor Typwechsel, Leeren und Löschen nennt die Seite die Zahl der betroffenen Werte; gehen Werte verloren, ist der Name des Feldes einzugeben.
  - Modelle und Metadaten-Cache werden nach jeder Änderung automatisch erneuert.
  - Felder von Plugins und vom Shop sind gesperrt. Felder, die Streams, Filter, Sortierungen, Suchfelder oder Vorlagen nennen, lassen sich nicht umbenennen oder löschen.
  *New backend: management of the free text fields (preview) with preview of the field, effects before every loss of values and Admin API.*

## FEATURELISTE: Backend
| Freitextfeld-Verwaltung im neuen Backend (Vorschau): Bereiche nach Thema, Name aus der Bezeichnung, Auswahlmöglichkeiten, Vorgabewert, Texte je Sprache, Vorschau; Zahl der betroffenen Werte und Bestätigung vor Typwechsel, Leeren und Löschen | umgesetzt | Betreiber | 2026-12-22 | [Freitextfelder](docs/handbuch/STICHPUNKTE.md#freitextfelder-verwalten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Freitextfelder verwalten
<a id="freitextfelder-verwalten"></a>
- Was: eigene Felder für Artikel, Kunden, Bestellungen und viele andere Datensätze, z. B. „Material“ oder „Pflegehinweis“.
- Wo: neues Backend, „Freitextfelder (Vorschau)“ unter „Einstellungen“. Das klassische Modul bleibt erreichbar.
- Anlegen: Bereich wählen, „Neues Feld“, Bezeichnung eingeben, Art der Eingabe wählen, speichern. Danach steht das Feld im Formular des Datensatzes. Damit der Shop den Wert zeigt, muss das Theme das Feld ausgeben.
- Technischer Name: entsteht aus der Bezeichnung und heißt so in Theme, Import und Export. Nach einer Umbenennung müssen Theme, Plugins und Importdateien angepasst werden.
- Drei Gruppen: eigene Felder (alles änderbar), vorbereitete Felder wie `attr1` (einrichten ja, umbenennen und löschen nein) und Felder von Plugins oder vom Shop (nur ansehen).
- Auswahlliste: Die Bezeichnung sieht man, der gespeicherte Wert steht in der Datenbank. Die Bezeichnung lässt sich jederzeit ändern, der Wert sollte bleiben.
- Vorgabewert: gibt es bei Zahlen, Ja/Nein und Datum. Beim Anlegen erhalten ihn auch alle vorhandenen Datensätze, spätere Änderungen gelten nur für neue.
- Art ändern: Die Seite zeigt vorher, wie viele Werte nicht passen. Solche Werte werden geleert. Das lässt sich nicht rückgängig machen, deshalb vorher eine Datensicherung anlegen.
- Nicht mehr gebraucht: „In Formularen anzeigen“ ausschalten statt löschen, dann bleiben die Werte erhalten.
- Löschen und Umbenennen gehen nicht, solange ein Product Stream, Customer Stream, Filter, eine Sortierung, ein Suchfeld oder eine gespeicherte Vorlage das Feld nennt. Die Seite nennt sie.
- Gemeinsame Felder: Warenkorb und Bestellpositionen sowie einige andere Bereiche haben immer dieselben Felder. Anlegen und Löschen gilt für alle, „Werte leeren“ nur für den geöffneten Bereich.
- Große Shops: Änderungen an Artikeln oder Bestellungen möglichst in ruhigen Zeiten vornehmen, weil die Datenbank die Tabelle dabei umbaut.
- Mit Elasticsearch: Nach Änderungen an Feldern im Suchindex nennt die Seite den Befehl für den Neuaufbau.
- „Modelle neu erzeugen“: nur nötig, wenn ein Modul ein Feld nicht kennt, z. B. weil dem Webserver Schreibrechte fehlten.
- In den Formularen des neuen Backends stehen alle Felder, die „In Formularen anzeigen“ haben, in der eingestellten Reihenfolge und in der Sprache des Benutzers. Einige Arten von Datensätzen kann nur das klassische Backend auswählen; das Formular nennt diese Felder.
- Rechte: Ressource `attributes` mit `read` und `update`. Die Beschreibung der Felder darf jeder angemeldete Backend-Benutzer lesen, die Werte gehören zu den Datensätzen und deren Rechten.
- Über die Admin-API: `docs/admin-api/attributes.md`.

## HANDBUCH: Plugin-Anbieter
### Freitextfelder im neuen Backend
<!-- ersetzt -->
- Was: Die Admin-API beschreibt die Freitextfelder einer Tabelle, z. B. Artikel oder Bestellungen (Stand 17.12.2026, Schritt C2c). Die Formulare der Module im neuen Backend zeigen sie, sobald die Module umgestellt sind (C3).
- Welche Felder: alle, die in der Freitextfeld-Verwaltung angelegt und „im Backend anzeigen“ markiert sind, in der dort eingestellten Reihenfolge. „Nur lesbar“ markierte Felder werden angezeigt, aber nicht bearbeitet.
- Sprache: Bezeichnungen und Hilfetexte in der Sprache des Benutzers, wenn dafür Textbausteine gepflegt sind (Namespace `backend/attribute_columns`), sonst wie in der Freitextfeld-Verwaltung angegeben.
- Verwaltung: „Freitextfelder verwalten“ im Kapitel Betreiberinnen und Betreiber. Nur im klassischen Backend auszufüllen sind Auswahlfelder, deren Datensätze das neue Backend noch nicht suchen kann; das Formular nennt sie.
- Rechte: wie im klassischen Backend darf jeder angemeldete Backend-Benutzer die Beschreibungen lesen; die Werte gehören zu den Datensätzen und deren Rechten.
- Über die Admin-API: `GET /admin-api/v1/attributes/{tabelle}`, z. B. `s_articles_attributes`. Einzelheiten: `docs/admin-api/attributes.md`.
