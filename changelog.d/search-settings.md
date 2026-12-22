# Suche, Filter und Sortierungen

## CHANGELOG: Hinzugefügt
- **Sortierung nach Hersteller und Lieferzeit** (2026-12-22; neu `engine/Shopware/Bundle/SearchBundle/Sorting/ManufacturerSorting.php`, `DeliveryTimeSorting.php`, ihre Handler in `SearchBundleDBAL/SortingHandler/` und `SearchBundleES/SortingHandler/`, `engine/Shopware/Bundle/ESIndexingBundle/Product/ProductSortingLoader.php`, `engine/Nuevo5/Components/DeliveryTime/DeliveryTimeKey.php`, `themes/Backend/ExtJs/backend/config/view/custom_search/sorting/classes/manufacturer_sorting.js`, `delivery_time_sorting.js`; geändert `engine/Shopware/Bundle/ESIndexingBundle/Product/ProductMapping.php`, `ProductProvider.php`, `Struct/Product.php`, `engine/Nuevo5/AdminApi/SearchSettings/SortingDefinition.php`, `themes/Backend/ExtJs/backend/config/view/custom_search/sorting/sorting_selection.js`, `snippets/backend/custom_search/translation.ini`, `service-aliases.xml` und die `services.xml` der drei Bundles): Zwei neue Kriterien für eigene Sortierungen in Kategorien, Suche und Product Streams. Die Lieferzeit folgt der Anzeige im Shop: sofort lieferbar zuerst, dann nach der ersten Zahl der Lieferzeit. Artikel ohne Angabe stehen immer am Ende. Vorhandene Sortierungen bleiben unverändert, neue kommen nicht von selbst dazu. Mit Elasticsearch oder OpenSearch den Index einmal neu aufbauen.
  *Sorting by manufacturer and delivery time: two new criteria for custom sortings in categories, search and product streams. The delivery time follows what the shop shows: available immediately first, then by the first number of the delivery time. Products without one always come last. Existing sortings stay as they are. With Elasticsearch or OpenSearch rebuild the index once.*

## FEATURELISTE: Backend
| Sortierung nach Hersteller und nach Lieferzeit in Artikellisten, Suche und Product Streams | umgesetzt | Betreiber | 2026-12-22 | [Suche, Filter und Sortierungen](docs/handbuch/STICHPUNKTE.md#suche-filter-und-sortierungen) |

## HANDBUCH: Betreiberinnen und Betreiber
### Suche, Filter und Sortierungen
- Sortierung nach Hersteller: lege eine Sortierung mit dem Kriterium „Hersteller“ an. Am besten folgt ein zweites, z. B. der Artikelname. Artikel ohne Hersteller stehen immer am Ende.
- Sortierung nach Lieferzeit: Kriterium „Lieferzeit“. Zuerst kommen sofort lieferbare Artikel und Downloads, dann zählt die erste Zahl der Lieferzeit in Tagen („2-3“ = 2). „2 Wochen“ zählt als 14 Tage, „1 Monat“ als 30, „1 Jahr“ als 365, „24 h“ als 1. Noch nicht erschienene Artikel zählen mit den Tagen bis zum Erscheinungsdatum.
- Am Ende stehen in beiden Richtungen Texte ohne Zahl („auf Anfrage“, „KW 12“, ein Datum, „Mai 2027“), danach Artikel ohne Lieferzeit und ausverkaufte Abverkaufsartikel.
- Beide Kriterien gelten auch in Product Streams, die eine solche Sortierung verwenden. In der Suche erscheint eine neue Sortierung erst, wenn du sie auf der Seite „Suche“ auswählst.
- Mit Elasticsearch oder OpenSearch: nach dem Update den Index einmal neu aufbauen, sonst ordnen die neuen Kriterien nur Artikel, die seitdem geändert wurden.

## HANDBUCH: Plugin-Anbieter
### Sortierungen nach Hersteller und Lieferzeit
- Klassen: `Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting` und `DeliveryTimeSorting`, Richtung wie bei den anderen Sortierungen.
- Reihenfolge der Lieferzeit im Einzelnen: `docs/backend/search-settings.md`, Abschnitt „Sortierung nach Lieferzeit“.
- Plugins, die `Shopware\Bundle\ESIndexingBundle\Product\ProductProvider` ersetzen: Das neue letzte Argument des Konstruktors ist optional. Ohne es fehlen die Felder `manufacturerSortName` und `deliveryTime` im Index, und die beiden Kriterien ordnen nichts.
