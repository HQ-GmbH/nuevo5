# Prüfungen und Bestandsbuchungen

## CHANGELOG: Hinzugefügt
- **Plugin-SDK und Admin-API: Bestand mit Schlüssel nur einmal buchen** (2026-12-31; neu `engine/Nuevo5/PluginSdk/Internal/StockBookings.php`, `engine/Nuevo5/PluginSdk/Stock/BookingKeyConflictException.php`, Migration 3375 mit Tabelle `s_nuevo5_stock_booking`; `StockChange`, `StockResult`, `StockWriter`, `StockChanger.php`, `ArticleStockController.php`): Plugins geben `StockChange` einen `bookingKey` mit, andere Systeme dem Aufruf `POST /v1/articles/stock`. Dieselbe Buchung wird dann nur einmal ausgeführt, auch bei gleichzeitigen Aufrufen. Die Schlüssel bleiben mindestens 90 Tage gespeichert. Hersteller müssen nichts ändern: Ohne Schlüssel zählt jeder Aufruf wie bisher.
  *Plugin SDK and Admin API: a stock booking with a key is carried out only once, also with simultaneous calls. Nothing changes without a key.*
- **Wöchentliche Prüfung der Suche mit OpenSearch** (2026-12-31; neu `.github/workflows/search-server.yml`; `build/config-elasticsearch.php`, `docs/backend/search-server.md`, `docs/SYSTEMANFORDERUNGEN.md`): Der Vergleich von Suchserver und Datenbank und die übrigen Tests der Suche laufen einmal in der Woche und auf Wunsch von Hand gegen OpenSearch 3.10.1. Kein Teil der Pflichtprüfung.
  *Weekly test of search and listings with OpenSearch.*
- **Tests der Storefront-Skripte in der CI** (2026-12-31; `.github/workflows/ci.yml`, `Makefile`): Die vorhandenen Tests des Themes „Responsive“ laufen bei jeder Änderung mit und gehören zur Pflichtprüfung.
  *The existing tests of the storefront scripts run in the CI for every change.*

## CHANGELOG: Behoben
- **Suchserver: Bereiche in Freitextfeldern mit Text** (2026-12-31; `ProductAttributeConditionHandler.php` und `ProductAttributeFacetHandler.php` in `engine/Shopware/Bundle/SearchBundleES`): „größer“, „kleiner“ und „zwischen“ sowie die Grenzen des Bereichsfilters verglichen mit OpenSearch oder Elasticsearch die einzelnen Wörter, bei einem Datum also Jahr, Monat und Tag. Jetzt zählt wie mit der Datenbank der ganze Text. Der Index muss nicht neu aufgebaut werden.
  *Search server: ranges in free text fields compare the whole text, as the database does.*

## FEATURELISTE: Backend
| Plugin-SDK und Admin-API: Bestandsbuchung mit eigenem Schlüssel wird nur einmal ausgeführt | umgesetzt | Plugin-Anbieter | 2026-12-31 | [Status und Bestand ändern](docs/handbuch/STICHPUNKTE.md#plugin-status-bestand) |

## FEATURELISTE: Entwicklung und CI
| Suche und Artikellisten wöchentlich mit OpenSearch geprüft, Tests der Storefront-Skripte bei jeder Änderung | umgesetzt | Entwicklung | 2026-12-31 | [Automatische Prüfungen der Suche und der Storefront-Skripte](docs/handbuch/STICHPUNKTE.md#pruefung-suche-skripte) |

## HANDBUCH: Plugin-Anbieter
### Status und Bestand ändern
<!-- ersetzt -->
<a id="plugin-status-bestand"></a>
- Was: Der Dienst `OrderStatusWriter` ändert Bestell- und Zahlungsstatus mit Kommentar, Sendungsnummer und auf Wunsch Statusmail. `StockWriter` ändert den Bestand einer Variante um eine Menge, auf Wunsch mit Untergrenze. Andere Systeme nutzen `PUT /v1/orders/{id}/status` und `POST /v1/articles/stock`.
- Regeln: Derselbe Status noch einmal bewirkt nichts. Ein Status ändert den Bestand nicht, auch nicht „Storniert“.
- Doppelte Nachrichten: Mit einem eigenen Schlüssel (`bookingKey`) führt der Shop eine Bestandsbuchung nur einmal aus, auch bei gleichzeitigen Aufrufen. Er merkt sich die Schlüssel mindestens 90 Tage. Ohne Schlüssel zählt jede Buchung.
- Anleitung: `docs/plugins/bestellung-bestand.md`.

## HANDBUCH: Entwicklung und Betrieb
### Automatische Prüfungen der Suche und der Storefront-Skripte
<a id="pruefung-suche-skripte"></a>
- Suche: Der Workflow „Suche mit OpenSearch“ läuft einmal in der Woche und auf Wunsch von Hand. Er vergleicht Suchserver und Datenbank. Er gehört nicht zur Pflichtprüfung; nach Änderungen an Suche oder Artikellisten von Hand starten.
- Storefront-Skripte: Der Job „Storefront-Skripte (jest)“ gehört zur Pflichtprüfung. Lokal: `make test-jest`. Neue Tests liegen in `themes/Frontend/Responsive/tests` und enden auf `spec.js`.
