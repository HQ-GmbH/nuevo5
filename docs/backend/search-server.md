# Suchserver: OpenSearch und Elasticsearch

Suche und Artikellisten laufen ab Werk über die Datenbank. Bei vielen Artikeln, Varianten und Filtern kann ein Suchserver das übernehmen. Auch das mitgelieferte Plugin [HQ Enterprise Suche](../handbuch/enterprise-suche.md) braucht einen.

| Server | Stand |
|---|---|
| OpenSearch 3 | empfohlen; geprüft am 22.12.2026 mit 3.10.1 |
| Elasticsearch 7 | funktioniert weiter mit denselben Aufrufen, bekommt aber keine Sicherheitsupdates mehr; nicht erneut mit einem echten Server geprüft |
| andere Versionen von OpenSearch | nicht geprüft |
| Elasticsearch ab 8 und vor 7 | nicht unterstützt |

## Einrichten

Beispiel für einen einzelnen Server, der auf derselben Maschine wie der Shop läuft.

1. OpenSearch 3 nach der Anleitung des Herstellers installieren. Java bringt das Paket mit.
2. `opensearch.yml`:

   *MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

   ```yaml
   discovery.type: single-node
   network.host: 127.0.0.1
   http.port: 9200
   ```

3. Speicher in `jvm.options`: `-Xms` und `-Xmx` gleich groß. 1 GB genügt zum Testen und für kleine Kataloge. Nicht mehr als die Hälfte des Arbeitsspeichers der Maschine vergeben, und neben Datenbank und PHP genug frei lassen. Bei großen Katalogen den Verbrauch beim Neuaufbau beobachten und danach festlegen.
4. `config.php` des Shops:

   *MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

   ```php
   'es' => [
       'enabled' => true,
       'prefix' => 'meinshop',
       'number_of_replicas' => 0,
       'client' => ['hosts' => ['127.0.0.1:9200']],
   ],
   ```

   - `prefix`: je Shop-Installation ein eigener Wert, wenn sich mehrere einen Server teilen. Sonst überschreiben sie sich gegenseitig.
   - `number_of_replicas`: 0 bei nur einem Server. Mit der Vorgabe 1 bleibt der Index „gelb“, weil es für die Kopie keinen zweiten Server gibt.
   - `max_result_window`: So viele Artikel einer Liste lassen sich durchblättern, ab Werk 10.000. Seiten dahinter sind leer. Nach einer Änderung den Cache leeren und den Index neu aufbauen; ein höherer Wert braucht mehr Speicher.
5. Cache leeren und Index aufbauen:

   *MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

   ```bash
   bin/console sw:cache:clear
   bin/console sw:es:index:populate
   bin/console sw:es:index:cleanup
   ```

6. Cronjob für laufende Änderungen: `bin/console sw:es:backlog:sync`, zum Beispiel alle fünf Minuten.

> [!WARNING]
> Der Suchserver darf nie aus dem Internet erreichbar sein. Ohne Anmeldung kann jeder, der ihn erreicht, alle Daten lesen und löschen. Lass ihn nur auf `127.0.0.1` hören. Läuft er auf einer eigenen Maschine: Anmeldung und TLS einschalten und den Port in der Firewall nur für den Shop öffnen.

### Suche im klassischen Backend

Artikel, Kunden und Bestellungen im klassischen Backend können einen eigenen Index nutzen: `'backend' => ['enabled' => true, 'write_backlog' => true]` im Abschnitt `es`, danach `bin/console sw:es:backend:index:populate`. Änderungen übernimmt `bin/console sw:es:backend:backlog:sync`.

## Von Elasticsearch 7 umziehen

Der Index lässt sich jederzeit aus der Datenbank neu bauen; es ist nichts zu übertragen.

1. OpenSearch neben Elasticsearch auf einem anderen Port starten.
2. In `config.php` die Adresse ändern und Cache leeren. Bis zum Ende des Aufbaus findet die Suche nichts, deshalb eine ruhige Zeit oder den Wartungsmodus wählen.
3. Index aufbauen, dann Elasticsearch abschalten.

Nach jedem Wechsel oder Versionssprung des Servers den Cache leeren: Der Shop merkt sich die Version beim Aufbau des Containers.

## Version

OpenSearch zählt seine Versionen selbst und spricht die Schnittstelle von Elasticsearch 7.10. Verglichen mit Elasticsearch wäre „3.10.1“ älter als 7. Deshalb rechnet nur eine Stelle um:

| Klasse, Parameter | Aufgabe |
|---|---|
| `Nuevo5\Components\SearchServer\SearchServerVersion` | wertet `version.distribution` und `version.number` aus; `asElasticsearch()` ergibt für OpenSearch `7.10.2` |
| `Nuevo5\Components\SearchServer\SearchServer` | Dienst: Version und Plugins des Servers, mit Zeitgrenze von 5 Sekunden |
| `shopware.es.version` | Version zum Vergleichen mit Elasticsearch, beim Aufbau des Containers gesetzt |

`'version'` im Abschnitt `es` der `config.php` hat Vorrang. Es ist nur nötig, wenn der Server beim Aufbau des Containers nicht erreichbar ist; ohne Antwort gilt sonst `6`.

Plugins fragen `SearchServer`, statt die Antwort des Servers selbst auszuwerten. Aufrufe mit `type` oder `include_type_name` weist OpenSearch ab.

## Client

Der Shop behält den PHP-Client `elasticsearch/elasticsearch` 7.17. Er prüft nicht, von wem der Server stammt. Indexaufbau, Abgleich, Umschalten, Suche, Filter und Vorschläge laufen damit gegen OpenSearch 3.10.1. Ein Wechsel auf `opensearch-php` würde Klassennamen ändern, die Plugins benutzen (`Elasticsearch\Client`).

## Gleiche Ergebnisse wie die Datenbank

Suchserver und Datenbank zeigen dieselben Artikel und Varianten, dieselben Preise und Filterwerte in derselben Reihenfolge. Das gilt auch für Shops, die Varianten einzeln in der Liste zeigen. Maßgeblich ist die Datenbank.

Der Test `SearchServerComparisonTest` prüft das: Er verändert die Demodaten (Ausverkauf, eigene Preise je Variante, Staffeln, Preisgruppen, Kundengruppe mit Rabatt, Pseudopreise, Bewertungen, Handsortierung, leere und fehlende Freitextfelder, Namen und Nummern mit Sonderzeichen) und stellt beiden Suchen dieselben Fragen. Acht Einstellungen mit je 57 Filtern, 21 Sortierungen und beiden Arten von Filterwerten, dazu Seitenwechsel, Preisänderung, Bestellung und gelöschte Variante.

### Wie der Index die gezeigte Variante kennt

Eine Liste zeigt je Eintrag die erste passende Variante, also die mit der niedrigsten ID. In der Datenbanksuche legt das `QueryBuilderFactory::createProductQuery()` fest, für MySQL und MariaDB gleich.

Für Plugins gilt mit Variantenfilter in der Datenbanksuche:

- **Eigener `ConditionHandler` und ersetztes `VariantHelper::joinListingPrices()`:** Ihre Bedingungen zählen bei der Auswahl der Variante mit. Das gilt auch für Bedingungen, die ein Plugin an die fertige Abfrage hängt.
- **Eigener `SortingHandler` und eigene Spalten (`addSelect()`):** Sie bekommen die Werte der gezeigten Variante. Der Shop bestimmt dafür die Varianten in einer Unterabfrage mit denselben Bedingungen. Mit 125.000 Varianten dauert das unter MariaDB 10 bis 30 % länger als eine Sortierung des Shops, mit Filter nach Preis, Gewicht, Maßen oder „Sofort lieferbar“ etwa doppelt so lange.
- **`ORDER BY` und `HAVING` in einem eigenen `ConditionHandler`:** Auch sie bekommen die Werte der gezeigten Variante, auf demselben Weg. Das gilt nicht für Ausdrücke nur aus Aggregatfunktionen (`MAX(variant.instock)`, `COUNT(DISTINCT variant.id)`) und Spalten von `product`:
  - Ein solches `HAVING` gilt für alle passenden Varianten des Eintrags, solange kein anderes Plugin ein `HAVING` auf einen Wert der Variante ergänzt.
  - Ein solches `ORDER BY` gilt nur dann für alle passenden Varianten, wenn eine Abfrage reicht: ohne Sortierung und eigene Spalten eines Plugins und ohne Werte einzelner Varianten in `ORDER BY` oder `HAVING`. Sonst sieht es nur die gezeigte Variante.
  - Ein `HAVING`, das beides mischt (`COUNT(DISTINCT variant.id) > 1 AND variant.instock > 5`), sieht nur die gezeigte Variante. `COUNT` ergibt dort 1, die Liste bleibt leer. Bedingungen an die Variante gehören in `andWhere()`.
- **Spalten und Sortierungen, die ein Plugin an die fertige Abfrage hängt:** Die Abfrage fasst alle passenden Varianten eines Eintrags zusammen. `variant.instock` gehört dort zu irgendeiner davon. Die gezeigte liefert `$query->ofShownVariant('variant.instock')`, auch für `productAttribute`.
- **Filter, die irgendeine Variante des Artikels erfüllen darf** (Gewicht und Maße, ohne Auffächern auch „Sofort lieferbar“, Pseudopreis und „Ausverkauftes verbergen“), stehen in einer Unterabfrage, außer bei Bedingungen von Plugins. Die Aliase `allVariants` und `availableVariant` gibt es in der fertigen Abfrage dann nicht.

Jede Variante im Index trägt dafür das Feld `listing` (`ProductListing`):

| Feld | Inhalt |
|---|---|
| `entries` | Listen, in denen die Variante einen Eintrag vertritt: Zustand (`a` aktiv, `v` verfügbar, `s` auf Lager), aufgefächerte Gruppen, gefilterte Gruppe |
| `earlierEntries` | Optionen der gefilterten Gruppe, bei denen eine frühere Variante vorgeht |
| `keys` | Artikel und Optionen je Auswahl aufgefächerter Gruppen |
| `variantAvailable`, `inStock` | diese Variante verfügbar; irgendeine Variante des Artikels auf Lager |
| `options`, `availableOptions`, `pseudoPrices`, `weight` … `length` | Werte aller Varianten des Artikels |
| `nameSort`, `changeTime`, `propertySetId` | Sortierung und Reihenfolge der Eigenschaften wie in der Datenbank |

Bei Filtern nach mehreren nicht aufgefächerten Gruppen, nach Freitextfeldern oder mit Bedingungen von Plugins steht die erste Variante nicht vorab fest. Dann fragt `VariantSelector` sie mit einer zusätzlichen Anfrage ab. Benutzt werden nur Funktionen, die OpenSearch 3 und Elasticsearch 7 kennen.

Ändert sich Preis, Bestand oder Zustand einer Variante, auch durch eine Bestellung, schreibt `sw:es:backlog:sync` alle Varianten des Artikels neu. Bei Artikeln mit sehr vielen Varianten dauert der Abgleich deshalb länger. Die Admin-API merkt Änderungen am Ende jeder schreibenden Anfrage vor (`AdminApiHandler`), das klassische Backend am Ende der Dispatch-Schleife.

### Nach einem Update

Ein Index ohne `listing` funktioniert weiter, mit den alten Abweichungen bei Varianten. Gleicht der Shop vor dem Neuaufbau schon Änderungen ab, stehen Artikel mit und ohne `listing` nebeneinander; auch damit rechnen Suche und Filterwerte. Neu aufbauen: `bin/console sw:es:index:populate`, danach `bin/console sw:es:index:cleanup`. Die Systemprüfung meldet einen alten Index (`_meta.nuevo5_version` kleiner als `ProductMapping::VERSION`).

Ebenfalls neu aufbauen: nach Änderungen am Variantenfilter, an „Abverkaufsartikel ohne Bestand nicht anzeigen“, an den Einstellungen zum günstigsten Preis und an Kunden- oder Preisgruppen.

### Verbleibende Unterschiede

- **Mehrere der Filter „Sofort lieferbar“, Pseudopreis, Gewicht und Maße zugleich, ohne Auffächern; Gewicht und Maße zugleich auch mit:** In der Datenbank muss dieselbe Variante alle erfüllen, im Index genügt je Filter eine Variante des Artikels. Aus demselben Grund können die Grenzen der Schieberegler für Gewicht und Maße im Index weiter sein.
- **Groß- und Kleinschreibung in Freitextfeldern und bei der Bedingung „Artikelnummer“:** Die Datenbank unterscheidet sie nicht, der Index schon. Das betrifft Product Streams und eigene Filter oder Sortierungen nach Freitextfeldern.
- **Namen, die für die Datenbank gleich sind** (nur Groß- und Kleinschreibung, Akzente oder Leerzeichen am Ende verschieden): Die Reihenfolge dieser Artikel untereinander kann abweichen.
- **Anzahl der Bewertungen im Filter:** Die Datenbank zählt je Variante mehrfach, der Index nicht. Der Shop zeigt die Zahl nicht an.
- **Ohne Sortierung** ordnet der Index zuerst nach der ID des Artikels. Die Sitemap braucht das.
- **Suchbegriffe** bewertet der Suchserver selbst. Treffer und Reihenfolge der Suche sind deshalb nicht dieselben wie mit der Datenbank.

## Tests

`make test-phpunit-elasticsearch` mit eingeschaltetem Suchserver führt zwei Teile aus: die Gruppe `elasticSearch` (nur mit Suchserver) und die übrigen Tests im Ordner `tests/Functional/Bundle/SearchBundle`. Diese müssen mit Datenbank und Suchserver dasselbe Ergebnis haben; in der CI für Pull Requests laufen sie gegen die Datenbank. Ein neuer Test für Bedingungen, Sortierungen oder Filterwerte gehört deshalb in diesen Ordner und nicht in die Gruppe. Der Variantenfilter ist während eines Tests mit `VariantCondition` passend eingestellt (`TestCase::search()`).

Nur der Vergleich: `phpunit -c tests/phpunit.xml.dist --filter SearchServerComparisonTest`. Mit der Umgebungsvariable `N5_COMPARE_OUTPUT=<Datei>` schreibt er alle Unterschiede in eine Datei.

Die Tests löschen die Indizes mit dem eigenen `prefix` und lassen andere stehen.

**Automatisch:** Der Workflow „Suche mit OpenSearch“ (`.github/workflows/search-server.yml`) führt beide Teile einmal in der Woche mit OpenSearch 3.10.1 und MySQL 8.0 aus. Er gehört nicht zur Pflichtprüfung für Pull Requests. Nach Änderungen an Suche oder Artikellisten starte ihn von Hand unter „Actions“ mit Deinem Branch. Die Version des Images ist mit Prüfsumme festgelegt; wer sie anhebt, ändert auch die Angaben in dieser Datei und in den [Systemanforderungen](../SYSTEMANFORDERUNGEN.md).
