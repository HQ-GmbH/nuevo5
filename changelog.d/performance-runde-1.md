# Performance, erste Runde

## CHANGELOG: Hinzugefügt
- **Messung von Seiten eines Testshops** (2026-12-25; neu `build/performance/`; geändert `.gitignore`): `measure.py` ruft feste Seiten von Storefront, Admin-API, REST-API und klassischem Backend auf und zählt Datenbankabfragen, wiederholte Abfragen, gelesene Zeilen, Speicher, Größen und Bilder. Zwei Stände mit denselben Daten lassen sich vergleichen.
  *Script that counts queries, repeated queries, rows read, memory, sizes and images per page of a test shop and compares two results.*
- **Smarty-Funktion `{imageSize}`** (2026-12-25; neu `engine/Library/Enlight/Template/Plugins/function.imageSize.php`, Test; geändert `engine/Library/Enlight/.php-cs-fixer.php`): schreibt Breite und Höhe eines Vorschaubilds als Attribute, damit der Browser den Platz vor dem Laden freihält.
  *Smarty function that writes width and height of a thumbnail, so the browser reserves its place.*

## CHANGELOG: Geändert
- **Weniger Datenbankabfragen in der Storefront** (2026-12-25; neu `engine/Nuevo5/Components/Dbal/ReferenceRows.php`, Tests; geändert `engine/Nuevo5/Components/Dbal/Connection.php`, `GroupedResult.php`, `engine/Library/Doctrine/Nuevo5/Dbal/Statement.php`, `engine/Library/Enlight/Components/Db/Adapter/Pdo/Mysql.php`, Gateways in `engine/Shopware/Bundle/StoreFrontBundle/Gateway/DBAL/`, `engine/Shopware/Bundle/StoreFrontBundle/Service/Core/ListProductService.php`, `engine/Shopware/Bundle/SearchBundleDBAL/SearchTerm/SearchTermQueryBuilder.php`, `engine/Shopware/Components/Theme/`, `SitePageMenu.php`, `Routing/Generators/RewriteGenerator.php`, `Plugin/RequirementValidator.php`, `engine/Shopware/Core/sAdmin.php`, `engine/Shopware/Models/Shop/Repository.php`, `Category/Repository.php`): Stammdaten wie Steuersätze, Zahlungsarten, Länder, Währungen und Theme-Einstellungen liest eine Seite nur noch einmal. Ändert derselbe Aufruf eine der Tabellen, liest er sie neu; Änderungen anderer Aufrufe sieht er spätestens nach 5 Sekunden.
  *Reference data such as taxes, payment methods, countries and theme settings is read once per page. A write to one of the tables within the request ends this at once; changes by other requests are seen after 5 seconds at the latest.*
- **Bestellungen im Kundenkonto** (2026-12-25; `engine/Shopware/Core/sAdmin.php`): Positionen und Artikel aller Bestellungen einer Seite kommen aus gemeinsamen Abfragen. Die Zahl der Abfragen wächst nicht mehr mit der Zahl der Bestellungen.
  *Items and products of all orders on the page are read together; the number of queries no longer grows with the orders.*
- **Adressen ohne SEO-Eintrag** (2026-12-25; `engine/Shopware/Components/Routing/Matchers/RewriteMatcher.php`): Konto, Kasse, Suche und andere Seiten ohne SEO-Adresse durchsuchen nicht mehr alle SEO-Adressen des Shops.
  *Pages without an SEO address (account, checkout, search) no longer scan all SEO addresses of the shop.*
- **Listen der Admin-API** (2026-12-25; `engine/Nuevo5/AdminApi/Listing/ListDefinition.php`, `ListColumn.php`, `Controller/ArticleController.php`, `CustomerController.php`): Die Datenbank bestimmt zuerst die Zeilen der Seite und liest dann nur deren Daten. Zeilen mit gleichem Sortierwert folgen jetzt der Sortierrichtung, bisher immer der kleinsten ID, auch beim Listenexport.
  *Lists first find the rows of the page and then read only their data. Rows with the same sort value now follow the direction of the sort.*
- **Plugin-SDK: eindeutige Spalten in Listen** (2026-12-25; `engine/Nuevo5/AdminApi/Listing/ListColumn.php`, `ListDefinition.php`, `plugin-sdk/api/php.json`): `ListColumn` hat den neuen Parameter `unique`, `ListDefinition::apply()` den neuen Parameter `$keysFirst`, beide mit Vorgabe am Ende. Bestehende Plugins müssen nichts tun.
  *New optional parameters `unique` and `$keysFirst`; existing plugins need no change.*
- **Bilder der Storefront** (2026-12-25; Templates in `themes/Frontend/Bare/frontend/{listing,detail,blog,home,content_type,_includes}/` und `widgets/emotion/components/`, `jquery.image-slider.js`, `jquery.product-slider.js`): Bilder unterhalb des sichtbaren Bereichs lädt der Browser erst beim Scrollen, das Hauptbild von Artikel, Blogartikel und Kategoriebanner zuerst. Bilder im Blog halten ihren Platz frei. Template-Blöcke sind unverändert.
  *Images below the visible area load while scrolling, the main image first, and blog images reserve their place. Template blocks are unchanged.*
- **Prüfung des Service-Containers bei jedem Aufruf** (2026-12-25; neu `engine/Nuevo5/Components/DependencyInjection/ContainerCache.php`, Test; geändert `engine/Shopware/Kernel.php`): Statt einer Beschreibung von rund 900 Klassen und Dateien liest der Shop nur noch eine Liste der Dateien aus dem OPcache. Geänderte Dateien erkennt er wie bisher.
  *Every request checks the container against a list of files in the OPcache instead of reading the description of about 900 classes. Changed files are noticed as before.*

## FEATURELISTE: Themes und Frontend
| Bilder: Hauptbild zuerst, Bilder unterhalb des sichtbaren Bereichs beim Scrollen, Platz im Blog freigehalten | umgesetzt | Betreiber, Theme-Anbieter | 2026-12-25 | [Bilder in Themes](docs/handbuch/STICHPUNKTE.md#bilder-in-themes) |

## FEATURELISTE: Entwicklung und CI
| Messung von Seiten eines Testshops: Abfragen, gelesene Zeilen, Speicher und Größen zweier Stände vergleichen | umgesetzt | Entwicklung | 2026-12-25 | [Datenbankabfragen und Messung](docs/handbuch/STICHPUNKTE.md#datenbankabfragen-und-messung) |

## HANDBUCH: Entwicklung und Betrieb
### Bilder in Themes
<a id="bilder-in-themes"></a>
- Artikelboxen (`listing/product-box/*.tpl`) und `blog/box.tpl` nehmen die Variable `imageLoading` an: `{include file="frontend/listing/box_article.tpl" imageLoading="lazy"}`. Ohne die Variable lädt das Bild sofort wie bisher.
- `{imageSize image=$sArticle.media thumbnail=0}` schreibt `width` und `height` des Vorschaubilds. Fehlt die Größe in der Medienverwaltung oder ist es ein SVG, kommt nichts heraus.
- Nur dort verwenden, wo das CSS dem Bild keine Höhe vorgibt. Artikelboxen, Bildergalerie, Slider und Einkaufswelten halten den Platz schon frei; Attribute würden Bilder dort verzerren.
- Eigene Templates, die diese Dateien überschreiben, laufen unverändert weiter und laden ihre Bilder wie bisher.
- Slider: Der Artikel-Slider lädt seine Bilder, sobald der Mauszeiger darauf steht oder er sich bewegt; die Bildergalerie lädt immer das vorige und nächste Bild mit.

### Datenbankabfragen und Messung
<a id="datenbankabfragen-und-messung"></a>
- Stammdaten, die eine Seite mehrfach braucht, mit `Nuevo5\Components\Dbal\ReferenceRows::fetch()` lesen. Das Ergebnis gilt höchstens 5 Sekunden und nur im selben Aufruf. Schreiben über DBAL, Doctrine ORM oder `Shopware()->Db()`, Transaktionen und Sperren beenden es.
- Ergebnisse mit mehr als 1.000 Zeilen werden nicht gemerkt.
- Nicht für Warenkorb, Bestellungen, Kunden, Bestand und Preise verwenden. Änderungen, die ein anderer Aufruf oder eine zweite eigene Datenbankverbindung schreibt, sieht der laufende Aufruf erst nach den 5 Sekunden.
- Eigene Listen der Admin-API: Spalten mit eindeutigem Index bekommen `unique: true`. Bei Listen mit vielen Verknüpfungen `apply($builder, $query, true)` aufrufen, wenn die ID der Haupttabelle der Schlüssel ist.
- Messen: `build/performance/README.md`. Grenzen für die Zahl der Abfragen: `tests/Functional/Performance/QueryCountTest.php`.
