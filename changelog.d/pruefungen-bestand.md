# Bestandsbuchungen

## CHANGELOG: Hinzugefügt
- **Plugin-SDK und Admin-API: Bestand mit Schlüssel nur einmal buchen** (2026-12-31; neu `engine/Nuevo5/PluginSdk/Internal/StockBookings.php`, `engine/Nuevo5/PluginSdk/Stock/BookingKeyConflictException.php`, Migration 3375 mit Tabelle `s_nuevo5_stock_booking`; `StockChange`, `StockResult`, `StockWriter`, `StockChanger.php`, `ArticleStockController.php`): Plugins geben `StockChange` einen `bookingKey` mit, andere Systeme dem Aufruf `POST /v1/articles/stock`. Dieselbe Buchung wird dann nur einmal ausgeführt, auch bei gleichzeitigen Aufrufen. Die Schlüssel bleiben mindestens 90 Tage gespeichert. Hersteller müssen nichts ändern: Ohne Schlüssel zählt jeder Aufruf wie bisher.
  *Plugin SDK and Admin API: a stock booking with a key is carried out only once, also with simultaneous calls. Nothing changes without a key.*

## FEATURELISTE: Backend
| Plugin-SDK und Admin-API: Bestandsbuchung mit eigenem Schlüssel wird nur einmal ausgeführt | umgesetzt | Plugin-Anbieter | 2026-12-31 | [Status und Bestand ändern](docs/handbuch/STICHPUNKTE.md#plugin-status-bestand) |

## HANDBUCH: Plugin-Anbieter
### Status und Bestand ändern
<!-- ersetzt -->
<a id="plugin-status-bestand"></a>
- Was: Der Dienst `OrderStatusWriter` ändert Bestell- und Zahlungsstatus mit Kommentar, Sendungsnummer und auf Wunsch Statusmail. `StockWriter` ändert den Bestand einer Variante um eine Menge, auf Wunsch mit Untergrenze. Andere Systeme nutzen `PUT /v1/orders/{id}/status` und `POST /v1/articles/stock`.
- Regeln: Derselbe Status noch einmal bewirkt nichts. Ein Status ändert den Bestand nicht, auch nicht „Storniert“.
- Doppelte Nachrichten: Mit einem eigenen Schlüssel (`bookingKey`) führt der Shop eine Bestandsbuchung nur einmal aus, auch bei gleichzeitigen Aufrufen. Er merkt sich die Schlüssel mindestens 90 Tage. Ohne Schlüssel zählt jede Buchung.
- Anleitung: `docs/plugins/bestellung-bestand.md`.
