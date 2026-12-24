# Plugin-SDK: Status und Bestand

## CHANGELOG: Hinzugefügt
- **Plugin-SDK: Dienste für Bestellstatus und Bestand** (2026-12-24; neu `engine/Nuevo5/PluginSdk/Order/`, `engine/Nuevo5/PluginSdk/Stock/`, `engine/Nuevo5/PluginSdk/Internal/OrderStatusChanger.php`, `StockChanger.php`, `docs/plugins/bestellung-bestand.md`, Tests; geändert `engine/Nuevo5/PluginSdk/Internal/OriginStack.php`, `engine/Nuevo5/AdminApi/Controller/OrderStatusController.php`, `engine/Nuevo5/AdminApi/Order/CoreOrderBatchActions.php`, `plugin-sdk/api/php.json`): Plugins ändern Bestell- und Zahlungsstatus mit Kommentar, Sendungsnummer und auf Wunsch Statusmail und buchen Bestand als Menge statt als neuen Wert. Gleichzeitige Meldungen zählen nicht doppelt, gleichzeitige Bestellungen gehen nicht verloren. Die Admin-API ändert den Status über denselben Weg. Bestehende Plugins müssen nichts tun.
  *Plugin SDK: services to change the status of an order (comment, tracking number, optional status mail) and to change the stock by a quantity, safe with parallel requests. Existing plugins need no change.*
- **Admin-API: Bestand um eine Menge ändern** (2026-12-24; neu `engine/Nuevo5/AdminApi/Controller/ArticleStockController.php`; `docs/admin-api/article-variants.md`): `POST /v1/articles/stock` für angebundene Systeme, auf Wunsch mit Untergrenze.
  *Admin API: change the stock of a variant by a quantity, with an optional lower limit.*

## CHANGELOG: Behoben
- **Nacharbeit einer verworfenen inneren Transaktion** (2026-12-24; geändert `engine/Nuevo5/Components/Dbal/Connection.php`, `docs/backend/http-cache.md`): Was mit `Connection::runAfterCommit()` in einer inneren Transaktion angemeldet wurde, entfällt, wenn sie verworfen wird. Wichtig für den Dienst zum Bestellstatus im Plugin-SDK: Es geht keine Mail zu einem Status hinaus, der nicht gespeichert wurde.
  *Work registered with `Connection::runAfterCommit()` in an inner transaction is dropped if that transaction is rolled back, so the plugin SDK sends no mail for a status that was not saved.*

## FEATURELISTE: Backend
| Plugin-SDK: Bestellstatus ändern und Bestand um eine Menge buchen, auch über die Admin-API für angebundene Systeme | in Arbeit | Plugin-Anbieter | 2026-12-24 | [Status und Bestand ändern](docs/handbuch/STICHPUNKTE.md#plugin-status-bestand) |

## HANDBUCH: Plugin-Anbieter
### Status und Bestand ändern
<a id="plugin-status-bestand"></a>
- Was: Der Dienst `OrderStatusWriter` ändert Bestell- und Zahlungsstatus mit Kommentar, Sendungsnummer und auf Wunsch Statusmail. `StockWriter` ändert den Bestand einer Variante um eine Menge, auf Wunsch mit Untergrenze. Andere Systeme nutzen `PUT /v1/orders/{id}/status` und `POST /v1/articles/stock`.
- Regeln: Derselbe Status noch einmal bewirkt nichts. Ein Status ändert den Bestand nicht, auch nicht „Storniert“.
- Achtung: Jede Buchung zählt, auch eine wiederholte. Wer Nachrichten mehrfach bekommt, merkt sich ihre Kennung in einer eigenen Tabelle.
- Anleitung: `docs/plugins/bestellung-bestand.md`.
