# Varianten im Suchindex

## CHANGELOG: Behoben
- **Suchserver: Varianten, Preise und Filter wie mit der Datenbank** (2026-12-22; neu `engine/Shopware/Bundle/ESIndexingBundle/Product/ProductListingLoader.php`, `ProductListingPriceLoader.php`, `engine/Shopware/Bundle/ESIndexingBundle/Struct/ProductListing.php`, `engine/Shopware/Bundle/SearchBundleES/VariantListing.php`, `VariantSelector.php`; geändert `ProductProvider`, `ProductMapping`, `ProductSortingLoader`, `ProductSynchronizer`, `ORMBacklogSubscriber` und die Handler in `engine/Shopware/Bundle/SearchBundleES/`): Listen mit einzeln gezeigten Varianten haben mit OpenSearch oder Elasticsearch dieselben Treffer, Preise, Filterwerte und dieselbe Reihenfolge wie mit der Datenbank. Dasselbe gilt für „Sofort lieferbar“, „Nur verfügbare“, Gewicht und Maße, den Pseudopreis und die Sortierung nach Name, Nummer, Hersteller und Erscheinungsdatum. Ändert sich Preis oder Bestand einer Variante, aktualisiert der Abgleich alle Varianten des Artikels. Den Suchindex nach dem Update einmal neu aufbauen. Verbleibende Unterschiede: `docs/backend/search-server.md`.
  *Search server: listings with variants shown one by one now have the same hits, prices, filter values and order as with the database. Rebuild the search index once after the update.*
- **Suchserver: Änderungen im neuen Backend kommen in den Suchindex** (2026-12-23; `engine/Nuevo5/AdminApi/Http/AdminApiHandler.php`): Preis, Bestand und Zustand von Artikeln und Varianten, die über die Admin-API geändert wurden, fehlten im Index bis zum nächsten Neuaufbau.
  *Search server: products and variants changed through the Admin API are now noted for the search index.*
- **Suchserver: Bewertungen, Freitextfelder und Handsortierung wie mit der Datenbank** (2026-12-23; Handler in `engine/Shopware/Bundle/SearchBundleES/`): Der Bewertungsfilter verliert bei mehr als zehn verschiedenen Durchschnitten keine Werte mehr. Freitextfelder: „ungleich“ vergleicht den ganzen Text und lässt fehlende Werte weg, Ja/Nein-Filter zählen „0“ und leer nicht mit, die Sortierung nutzt den ganzen Text. Artikel ohne feste Position stehen richtig.
  *Search server: ratings, free text fields and manual sorting as with the database.*
- **Suchserver: schneller bei sehr vielen Varianten** (2026-12-23; `engine/Shopware/Bundle/ESIndexingBundle/Product/ProductListingPriceLoader.php`): Die Preise eines Artikels werden je Auswahl nur einmal gruppiert.
  *Search server: faster for products with thousands of variants.*

## CHANGELOG: Hinzugefügt
- **Systemprüfung: alter Suchindex** (2026-12-22; `engine/Nuevo5/Components/SearchServer/SearchServer.php`, `engine/Nuevo5/AdminApi/SystemCheck/Check/ServerChecks.php`, `admin-app/src/features/system-check/i18n.ts`): Meldet einen Suchindex, den eine ältere Version aufgebaut hat.
  *System check: reports a search index built by an older version.*
- **Vergleichstest für Datenbank und Suchserver** (2026-12-22; neu `tests/Functional/Bundle/SearchBundle/SearchServerComparisonTest.php`; geändert `Makefile`, `build/build.xml`): vergleicht Treffer, Reihenfolge, Filterwerte und Seiten auf denselben Daten.
  *Test comparing the results of database and search server on the same data.*

## HANDBUCH: Betreiberinnen und Betreiber
### Suchserver
- Nach dem Update auf diese Version den Suchindex einmal neu aufbauen: `bin/console sw:es:index:populate`, danach `bin/console sw:es:index:cleanup`. Bis dahin läuft der Shop weiter, Listen mit Varianten können aber falsche Preise, Filter und Reihenfolgen zeigen. Die Systemprüfung meldet einen alten Index.
- Auch Shops, die Varianten einzeln in der Liste zeigen, bekommen mit dem Suchserver dieselben Listen wie mit der Datenbank.
- Nach dem Umschalten von „Abverkaufsartikel ohne Bestand nicht anzeigen“ oder der Einstellungen zum günstigsten Preis den Suchindex neu aufbauen.

## HANDBUCH: Entwicklung und Betrieb
### Suchserver
- Das Feld `listing` eines Artikels im Index (`Shopware\Bundle\ESIndexingBundle\Struct\ProductListing`) sagt, für welche Listen die Variante steht. Abfragen dafür baut `Shopware\Bundle\SearchBundleES\VariantListing`.
- Eigene Bedingungen von Plugins gelten auch bei Varianten: Der Shop fragt dann zuerst, welche Variante je Eintrag die erste passende ist (`VariantSelector`).
- Braucht eine neue Version ein weiteres Feld im Index: `ProductMapping::VERSION` erhöhen, dann meldet die Systemprüfung alte Indizes.
