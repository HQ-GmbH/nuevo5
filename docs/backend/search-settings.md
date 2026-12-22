# Suche, Filter und Sortierungen

Modul `search-settings` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/search-settings.md`](../admin-api/search-settings.md).

Seiten: Suche (`/search-settings`), Filter (`/search-settings/filters`) und Sortierungen (`/search-settings/sortings`), die beiden letzten mit Detailseiten. Sie ersetzen in den Grundeinstellungen die Formulare `Search` und `CustomSearch`. Das klassische Backend bleibt erreichbar und liest dieselben Daten.

## Aufbau

| Datei | Aufgabe |
|---|---|
| `Nuevo5\AdminApi\Controller\SearchFieldController`, `SearchFacetController`, `SearchSortingController` | Endpunkte |
| `Nuevo5\AdminApi\SearchSettings\FacetDefinition`, `SortingDefinition` | gespeichertes Format lesen und schreiben, ohne Datenbank |
| `…\FacetInput` | Einstellungen eines Filters prüfen |
| `…\ListingElements` | Zeilen, Reihenfolge, Auswahl in Kategorien und Sucheinstellungen |
| `…\ListingPreview` | Filter und Sortierungen wie im Shop erzeugen und zeigen |
| `…\ListingUsages` | Verwendung vor dem Löschen |
| `…\ArticleFields`, `SearchTables` | erlaubte Freitextfelder und Spalten |
| `…\SearchIndexRuns` | Neuaufbau des Suchindex im Hintergrund, Tabelle `s_nuevo5_search_index_runs` (Migration 3204) |
| `…\SearchFormTexts`, `SearchSettingsPages` | Gruppen und Texte im Formular der Suche, Einträge in den Grundeinstellungen |
| `admin-app/src/features/search-settings/` | Seiten |

Bedingungen kombinierter Filter prüft und zeigt der Bedingungseditor der [Product Streams](./product-streams.md).

## Gespeichertes Format

- Filter: `s_search_custom_facet.facet` ist JSON `{"Klasse": {Parameter}}`, bei kombinierten Filtern stehen die Bedingungen darin noch einmal als JSON-Text. Sortierungen: `s_search_custom_sorting.sortings` mit mehreren Klassen; ihre Reihenfolge zählt.
- Klassen, die `FacetDefinition` oder `SortingDefinition` nicht kennt, und unbekannte Parameter bleiben beim Speichern unverändert. Die Oberfläche nennt sie mit dem Klassennamen.
- Kategorien (`facet_ids`, `sorting_ids`) und die Einstellungen `searchFacets` und `searchSortings` wählen mit Listen wie `|1|4|` aus.
- Gespeichert wird über die Doctrine-Modelle, damit Ereignisse der Modelle weiter ausgelöst werden. Reihenfolge und Aufräumen nach dem Löschen laufen direkt in SQL.

## Sicherheit

- Der Suchindexer und die Attribut-Klassen setzen Namen ohne Maskierung in SQL ein. Deshalb kommen Tabellen nur aus `s_search_tables`, Spalten nur aus dem Schema der Datenbank, und jede Spalte wird vor dem Speichern mit einer Abfrage erprobt.
- Klassennamen kommen nie aus einer Anfrage.
- HTML ist in Namen von Sortierungen verboten. Das mitgelieferte Theme maskiert sie jetzt auch bei der Ausgabe, damit Übersetzungen und Namen aus dem klassischen Backend kein HTML einschleusen. Eigene Themes mit überschriebener `action-sorting.tpl` müssen das selbst tun.

## Vergleich mit dem klassischen Backend

- Neue Filter stehen in der Suche erst, wenn sie dort in den Einstellungen gewählt sind. Die Oberfläche zeigt das je Filter an.
- Die Vorschau zeigt vor dem Speichern, was ein Filter anbietet und wie eine Sortierung wirkt.
- Mitgelieferte Filter lassen sich weiter nicht löschen, jetzt auch auf dem Server geprüft.
- Löschen nennt die Verwendungen und räumt Kategorien und Sucheinstellungen auf. Auch die Übersetzungen werden gelöscht. Bisher blieben dort IDs und Texte ohne Filter stehen.
- URL-Parameter eines Filters werden auf reservierte und doppelte Namen geprüft.
- Der Suchindex wird im Hintergrund aufgebaut statt in der Anfrage. Gestartet wird er nur unter „Wartungsläufe“; die Seite „Suche“ zeigt den Stand und führt dorthin. Leere Werte in Feldern, die nur als Ganzes gefunden werden, kommen nicht mehr als leeres Stichwort in den Index.
- Den Variantenfilter wertet auch der Index von Elasticsearch oder OpenSearch aus. Nach einer Änderung muss er neu aufgebaut werden; die Seite weist darauf hin.
- Filter und Sortierungen einer einzelnen Kategorie stehen in der Kategorie, ebenso das Übertragen auf Unterkategorien.
- Die Zufallssortierung für Entwickler (`RandomSorting`) erscheint wie eine aus einem Plugin: Sie bleibt erhalten, lässt sich aber nicht neu wählen.

Ein Plugin mit eigenem Filter braucht nichts zu ändern. Seine Einstellungen ändert es auf seiner eigenen Seite oder im klassischen Backend.

## Tests

`tests/Unit/AdminApi/SearchSettingsTest.php`, `tests/Functional/AdminApi/SearchSettingsApiTest.php`, `admin-app/tests/searchSettings.test.ts`, `admin-app/tests/searchSettingsPages.test.ts`.
