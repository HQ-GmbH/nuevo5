# Freitextfelder

## CHANGELOG: Geändert
- **Freitextfeld-Verwaltung im neuen Backend ohne Vorschau** (2026-12-31; `admin-app/src/features/attributes/`): Der Menüeintrag „Freitextfeld-Verwaltung“ öffnet die neue Seite, die klassische erreichst du über den Link in der Kopfzeile.
  *Management of the free text fields in the new backend is no preview any more: the menu entry opens the new page.*

## FEATURELISTE: Backend
<!-- ersetzt: Freitextfeld-Verwaltung im neuen Backend (Vorschau) -->
| Freitextfeld-Verwaltung im neuen Backend: Bereiche nach Thema, Name aus der Bezeichnung, Auswahlmöglichkeiten, Vorgabewert, Texte je Sprache, Vorschau; Zahl der betroffenen Werte und Bestätigung vor Typwechsel, Leeren und Löschen | umgesetzt | Betreiber | 2026-12-31 | [Freitextfelder](docs/handbuch/STICHPUNKTE.md#freitextfelder-verwalten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Freitextfelder verwalten
<!-- ersetzt -->
<a id="freitextfelder-verwalten"></a>
- Was: eigene Felder für Artikel, Kunden, Bestellungen und viele andere Datensätze, z. B. „Material“ oder „Pflegehinweis“.
- Wo: neues Backend, „Freitextfeld-Verwaltung“ unter „Einstellungen“ > „Alle Einstellungen“. Das klassische Modul öffnet der Link in der Kopfzeile.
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
