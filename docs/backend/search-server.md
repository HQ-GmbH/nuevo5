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

Verglichen am 22.12.2026 mit den Demodaten (197 Artikel, 372 Varianten im Index), 18 Filtern und allen Sortierungen, dazu seitenweise. Bei gleichem Rang entscheidet auf beiden Seiten die ID der Variante, auch bei aufgefächerten Varianten. Bekannte Unterschiede:

- **Artikelnummer in einem alten Index:** Bis zum Neuaufbau stehen Großbuchstaben vor Kleinbuchstaben; danach zählt die Schreibweise wie in der Datenbank nicht (Feld `numberSortName`).
- **Varianten ohne Zeile in `s_articles_attributes`** (kommt nach manchen Importen und in den Demodaten vor) zeigt nur der Index.
- **Erscheinungsdatum:** Artikel desselben Tages ordnet die Datenbank nach der Uhrzeit der letzten Änderung, der Index nach der ID.
- **Artikelname:** Der Index unterscheidet Groß- und Kleinschreibung und stellt Umlaute ans Ende.
- **Ohne Sortierung** ordnet der Index zuerst nach der ID des Artikels. Die Sitemap braucht das.
- **Filter „Sofort lieferbar“:** Der Index wertet nur die Hauptvariante aus, die Datenbank alle Varianten.
- **Variantenfilter ohne Auffächern:** Ausverkaufte Abverkaufsvarianten zählen im Index nicht.
- **Preis bei aufgefächerten Varianten:** Der günstigste Preis eines Eintrags berücksichtigt im Index auch ausverkaufte Abverkaufsvarianten, in der Datenbank nicht.
- **Auffächern nach einer Gruppe und zugleich Filter nach einer anderen:** Datenbank und Index können verschiedene Varianten als Vertreter eines Eintrags zeigen und nach verschiedenen Preisen sortieren.
- **Filter „Nur verfügbare“** weicht nur ab, wenn „Abverkaufsartikel ohne Bestand nicht anzeigen“ ausgeschaltet ist. Der Shop setzt ihn dann nicht.
- **Eigenschaften im Filter** stehen beim Index nach dem Namen, bei der Datenbank nach der Reihenfolge im Set.

Sonst ergeben Hersteller, Lieferzeit, Schieberegler, Preis, Beliebtheit, Lagerbestand, Artikelnummer und Position dieselben Artikel in derselben Reihenfolge.

## Tests

`phpunit -c tests/phpunit.xml.dist --exclude-group=skipElasticSearch --group=elasticSearch` mit eingeschaltetem Suchserver. Die Tests löschen die Indizes mit dem eigenen `prefix` und lassen andere stehen. In der CI läuft kein Suchserver.
