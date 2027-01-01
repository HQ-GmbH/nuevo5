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

## Sortierung nach Hersteller

`Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting`: nach dem Namen, ohne Groß- und Kleinschreibung. Artikel ohne Hersteller stehen in beiden Richtungen am Ende. Heißen zwei Hersteller gleich, bleiben ihre Artikel getrennt beieinander. Innerhalb eines Herstellers gilt das nächste Kriterium, sonst die ID.

## Sortierung nach Lieferzeit

`Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting`. Die Reihenfolge folgt der Anzeige im Shop (`frontend/plugins/index/delivery_informations.tpl`). Ausgewertet wird die Variante, die die Liste zeigt: die Hauptvariante, bei aufgefächerten Varianten jede für sich. Die erste zutreffende Zeile gilt:

| Artikel | zählt als |
|---|---|
| Abverkauf ohne ausreichenden Bestand (nicht bestellbar) | ohne Angabe |
| Erscheinungsdatum in der Zukunft | Tage bis dahin |
| Download (ESD) oder Bestand mindestens so hoch wie die Mindestabnahme | 0 Tage |
| Lieferzeit mit Zahl | erste Zahl in Tagen: „3“ = 3, „2-3“ = 2, „5-7 Werktage“ = 5 |
| Lieferzeit in Wochen, Monaten, Jahren, Stunden | „2-3 Wochen“ = 14, „1 Monat“ = 30, „1 Jahr“ = 365, „24 h“ = 1 (je angefangene 24 Stunden) |
| Lieferzeit ohne brauchbare Zahl: „auf Anfrage“, „sofort“, ein Datum („15.01.“), eine Jahreszahl von 2020 bis 2099 („Mai 2027“, „01/2027“), eine Kalenderwoche („KW 12“, „12. KW“, „Woche 12“) | Text ohne Zahl |
| keine Lieferzeit oder „0“ (zeigt auch der Shop nicht an) | ohne Angabe |

- Aufsteigend: kürzeste zuerst. Absteigend: längste zuerst, sofort Lieferbares danach. In beiden Richtungen folgen dann Texte ohne Zahl und zuletzt Artikel ohne Angabe.
- Hat die Variante keine Lieferzeit, gilt wie in der Anzeige die des Artikels. Übersetzte Lieferzeiten wertet die Sortierung mit der Datenbank und mit Elasticsearch nicht aus, sondern immer den Text der Hauptsprache.
- Einheiten erkennt sie nur direkt hinter der Zahl: h, hr, Std, Stunde, hour; W, Wo, Woche, wk, week; Mon, Monat, month; Jahr, year. Alles andere zählt in Tagen, auch „5 workdays“ oder „3 Wochentage“. Das Feld fasst 11 Zeichen; gekürzte Texte wie „10-14 Woche“ oder „24-48 Stund“ erkennt sie. Mehr als 99.999 Tage zählen als 99.999.
- Der Filter „Sofort lieferbar“ berücksichtigt alle Varianten, die Sortierung nur die gezeigte. Das gilt mit Datenbank und Suchserver.
- Der Ausdruck steht an einer Stelle: `Nuevo5\Components\DeliveryTime\DeliveryTimeKey`. Suche in der Datenbank und Aufbau des Index nutzen beide ihn.

### Laufzeit

Gemessen am 22.12.2026 mit MariaDB 10.11, 20.000 Artikeln und 300 Herstellern in einer Kategorie, erste Seite mit 24 Artikeln, ohne Zwischenspeicher, auf einem Server mit weiterer Last: Name 105 ms, Lagerbestand 100 ms, Hersteller 130 ms, Lieferzeit 190 ms je Richtung. Danach kamen Prüfungen für Einheiten, Jahreszahlen und Kalenderwochen dazu: Der Ausdruck allein braucht für 20.000 Texte jetzt rund 165 statt 115 ms, falls kein Artikel sofort lieferbar ist. Eine eigene Spalte oder ein Index ist dafür nicht nötig. Mit MySQL 8 ist die Laufzeit nicht gemessen; der Ausdruck nutzt nur Funktionen, die es in MySQL 8.0 und MariaDB 10.6 gibt.

### Elasticsearch und OpenSearch

Einrichtung, Versionen und Unterschiede zur Datenbank: [`search-server.md`](./search-server.md).

Beide Sortierungen brauchen neue Felder im Index: `manufacturerSortName` und `deliveryTime` (`sortKey`, `releaseDay`). Die Sortierung nach Artikelnummer nutzt `numberSortName`. Nach dem Update den Index einmal neu aufbauen (`bin/console sw:es:index:populate`). Bis dahin gibt es keinen Fehler: Artikel gelten als ohne Angabe, bis sie nach dem Update neu in den Index kommen, z. B. weil sie geändert wurden. Deshalb sortiert das Kriterium Hersteller nach dem Unterfeld `manufacturerSortName.keyword`, das Elasticsearch in einem alten Index selbst anlegt. Bei neuer Installation entstehen die Felder von selbst. Die Tage bis zum Erscheinungsdatum hängen vom aktuellen Datum ab und werden deshalb erst bei der Suche mit einem Painless-Skript berechnet; ist `script.allowed_types` in Elasticsearch auf `none` gesetzt, schlägt die Sortierung nach Lieferzeit fehl. Die HQ Enterprise Suche nutzt diese Felder und Handler des Kerns mit. Name, Nummer und Hersteller sortiert der Index genau wie die Datenbank, auch bei Umlauten und Sonderzeichen.

### HTTP-Cache

Artikellisten liegen im HTTP-Cache. Eine geänderte Lieferzeit, ein geänderter Bestand oder ein erreichtes Erscheinungsdatum verändert die Reihenfolge einer schon gespeicherten Seite erst, wenn sie erneuert wird (siehe [`http-cache.md`](./http-cache.md)), wie bei der Sortierung nach Lagerbestand. Änderungen an der Sortierung selbst erneuern den Cache sofort.

## Suchindex aktuell halten

Grundeinstellung `searchRefreshStrategy`, nur für die Suche in der Datenbank:

| Wert | Bedeutung |
|---|---|
| 3, „Sofort“ (Vorgabe) | geänderte Datensätze werden einzeln neu gelesen, dazu ein ganzer Neuaufbau nach `cacheSearch` (Vorgabe ein Tag) |
| 2, „Per Cronjob“ | nur der Cronjob `Shopware_CronJob_RefreshSearchIndex` baut neu |
| 1, „Von Hand“ | nur der Neuaufbau unter „Wartungsläufe“ oder `bin/console sw:refresh:search:index` |

So arbeitet „Sofort“:

- Beim Speichern merkt `Nuevo5\Components\Search\SearchIndexChanges` in derselben Transaktion vor, welcher Artikel, welche Variante, welcher Hersteller oder welche Kategorie neu zu lesen ist (`s_nuevo5_search_index_changes`). Das gilt für beide Backends, REST-API, Import und Massenbearbeitung. Preise, Bestand, Bilder und Zuordnungen stehen nicht im Index und werden nicht vorgemerkt; aktiv, Kategorie und Hersteller liest die Suche immer aus den Artikeln.
- Jede Suche liest zuerst die vorgemerkten Datensätze, höchstens rund 0,2 Sekunden lang. Den Rest, z. B. nach einem Import, erledigen die nächsten Suchen und jede Minute die [Hintergrundverarbeitung](./background-runs.md) (`SearchIndexUpkeep`).
- Wörter, die der letzte Neuaufbau als Füllwörter entfernt hat, bleiben auch beim einzelnen Lesen draußen (`s_nuevo5_search_filler_words`). Neu berechnet werden sie beim ganzen Neuaufbau.
- Der ganze Neuaufbau läuft bei mehr als 1.000 Artikeln in der Hintergrundverarbeitung. Hat sie in den letzten zehn Minuten nicht gearbeitet, folgt er nach dem Ausliefern der Seite; nur wo der Server das nicht kann (z. B. mod_php) und ohne Cronjob wartet ein Besucher darauf.
- Der ganze Neuaufbau schreibt den Index in einer Transaktion: Besucher finden bis zum Ende den bisherigen Stand, auch wenn der Neuaufbau abbricht. Dann wiederholt ihn der Shop nach zehn Minuten. Nur `sw:refresh:search:index --clear-table` leert den Index vorher; bis zum Ende findet die Suche dann nichts.

Nach dem Wechsel von „Per Cronjob“ oder „Von Hand“ auf „Sofort“ einmal neu aufbauen: Vorher wurde nichts vorgemerkt. Skripte, die Artikel mit eigenem SQL ändern, meldet der Kern nicht; ihre Änderungen findet die Suche nach dem nächsten Neuaufbau.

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

Suchindex: `tests/Functional/Bundle/SearchBundleDBAL/SearchIndexerTest.php`, `SearchIndexChangesTest.php`. `tests/Unit/AdminApi/SearchSettingsTest.php`, `tests/Functional/AdminApi/SearchSettingsApiTest.php`, `admin-app/tests/searchSettings.test.ts`, `admin-app/tests/searchSettingsPages.test.ts`. Sortierungen nach Hersteller und Lieferzeit: `tests/Functional/Components/DeliveryTime/DeliveryTimeKeyTest.php`, `tests/Functional/Bundle/SearchBundle/Sorting/`, `tests/Unit/Bundle/SearchBundleES/SortingHandlerTest.php`, `tests/Unit/Bundle/ESIndexingBundle/Product/ProductSortingLoaderTest.php`.
