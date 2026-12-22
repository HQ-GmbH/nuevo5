# OpenSearch 3 als empfohlener Suchserver

## CHANGELOG: Hinzugefügt
- **OpenSearch 3 als Suchserver** (2026-12-22; neu `engine/Nuevo5/Components/SearchServer/SearchServer.php`, `SearchServerVersion.php`, `custom/project/HQGmbHEnterpriseSearch/Components/PhoneticSupport.php`, `docs/backend/search-server.md`; geändert `engine/Shopware/Bundle/ESIndexingBundle/DependencyInjection/CompilerPass/VersionCompilerPass.php`, `DependencyInjection/services.xml`, `engine/Shopware/Bundle/EsBackendBundle/EsBackendIndexer.php`, `Searcher/GenericSearcher.php`, `custom/project/HQGmbHEnterpriseSearch/Bundle/ESIndexingBundle/AnalyzerSettings.php`, `FieldMapping.php`, `Components/CheckElasticsearch.php`, `AdminApi/ElasticsearchGate.php`, `Resources/`, `admin-app/src/features/enterprise-search/`; Tests `tests/Unit/Components/SearchServer/SearchServerTest.php`, `tests/Unit/Plugin/HQGmbHEnterpriseSearch/PhoneticSupportTest.php`): Der Shop erkennt OpenSearch und behandelt es wie Elasticsearch 7.10. Der Index des klassischen Backends kommt ohne Typnamen aus, die OpenSearch nicht mehr kennt. Die HQ Enterprise Suche braucht das Server-Plugin `analysis-phonetic` nicht mehr. Elasticsearch 7 wird weiter unterstützt.
  *OpenSearch 3 is the recommended search server; Elasticsearch 7 stays supported. The HQ Enterprise Search no longer needs the server plugin analysis-phonetic.*
- **Systemprüfung: Suchserver** (2026-12-22; `engine/Nuevo5/AdminApi/SystemCheck/Check/ServerChecks.php`, `engine/Shopware/Components/DependencyInjection/admin-api/system-check.xml`, `admin-app/src/features/system-check/i18n.ts`): meldet einen eingeschalteten Suchserver, der nicht antwortet, und Versionen ohne Sicherheitsupdates oder ohne Unterstützung.
  *System check: reports a search server that does not answer and versions that are outdated or not supported.*

## CHANGELOG: Behoben
- **Gleiche Reihenfolge mit Suchserver und Datenbank** (2026-12-22; `engine/Shopware/Bundle/SearchBundleES/ProductNumberSearch.php`, `SortingHandler/ProductNumberSortingHandler.php`, `engine/Shopware/Bundle/ESIndexingBundle/Product/`, `Struct/Product.php`; Tests `tests/Functional/Bundle/SearchBundle/SearchServerOrderTest.php`, `Sorting/ProductNumberSortingTest.php`, `tests/Unit/Bundle/SearchBundleES/SortingHandlerTest.php`): Aufgefächerte Varianten eines Artikels hatten bei gleichem Rang keine feste Reihenfolge und konnten beim Blättern doppelt erscheinen oder fehlen. Jetzt entscheidet wie in der Datenbank die ID der Variante. Artikelnummern mit Bindestrich oder Leerzeichen sortiert der Index nach der ganzen Nummer statt nach einem ihrer Teile, unabhängig von Groß- und Kleinschreibung. Dafür den Index einmal neu aufbauen (`bin/console sw:es:index:populate`).
  *Same order with search server and database: expanded variants have a fixed order, numbers with hyphens are sorted as a whole.*
- **Befehle für den Suchindex** (2026-12-22; `engine/Shopware/Bundle/ESIndexingBundle/Commands/AnalyzeCommand.php`, `SwitchAliasCommand.php`): `sw:es:analyze` brach mit einem Fehler ab. `sw:es:switch:alias` ließ den Shop ohne Index zurück, wenn der genannte Index schon in Gebrauch war.
  *Commands for the search index: sw:es:analyze works again, sw:es:switch:alias keeps the alias of an index already in use.*

## FEATURELISTE: Backend
| OpenSearch 3 als empfohlener Suchserver (Elasticsearch 7 weiter möglich), Hinweis zu Server und Version in der Systemprüfung | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-22 | [Suchserver](docs/handbuch/STICHPUNKTE.md#suchserver) |

## HANDBUCH: Betreiberinnen und Betreiber
### Suchserver
<a id="suchserver"></a>
- Was: OpenSearch 3 ist der empfohlene Suchserver für Suche und Artikellisten. Er ist freiwillig; ohne ihn sucht der Shop in der Datenbank. Elasticsearch 7 funktioniert weiter, bekommt aber keine Sicherheitsupdates mehr.
- Einrichten: Server nur auf `127.0.0.1` hören lassen, mindestens 1 GB Speicher geben, in `config.php` unter `es` einschalten, bei nur einem Server `number_of_replicas` auf 0. Danach Cache leeren und `bin/console sw:es:index:populate`. Schritt für Schritt: `docs/backend/search-server.md`.
- Der Suchserver darf nie aus dem Internet erreichbar sein.
- Umzug von Elasticsearch: Adresse ändern, Cache leeren, Index neu aufbauen. Der Index entsteht immer aus der Datenbank, es ist nichts zu übertragen.
- Die Systemprüfung meldet im Bereich „Server“, wenn der Suchserver nicht antwortet oder seine Version veraltet ist.

### HQ Enterprise Suche
- Seit 22.12.2026 läuft sie mit OpenSearch 3 oder Elasticsearch 7. Das Server-Plugin `analysis-phonetic` ist nicht mehr nötig. Die Einstellung „Phonetische Suche“ hat derzeit keine Wirkung; ähnliche Schreibweisen findet die unscharfe Suche.

## HANDBUCH: Plugin-Anbieter
### Suchserver
- Version abfragen: Dienst `Nuevo5\Components\SearchServer\SearchServer`, `elasticsearchVersion()` zum Vergleichen, `version()` für Name und Nummer, `hasPlugin()` für Plugins des Servers. `info()` des Clients nicht selbst auswerten: OpenSearch 3 meldet „3.10.1“ und gälte als älter als Elasticsearch 7.
- Aufrufe mit `type` oder `include_type_name` und Mappings mit einem Typnamen weist OpenSearch ab. Ohne sie funktionieren sie auch mit Elasticsearch 7.
- Der Client bleibt `Elasticsearch\Client` 7.17.
