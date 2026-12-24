# Webhooks

## CHANGELOG: Hinzugefügt
- **Webhooks: Server** (2026-12-24; neu `engine/Nuevo5/AdminApi/Webhook/`, `engine/Nuevo5/AdminApi/Controller/WebhookController.php` und `WebhookDeliveryController.php`, `engine/Nuevo5/Components/Http/PublicAddress.php`, `_sql/migrations/3236-webhooks.php`, `plugin-sdk/webhook/`, `docs/admin-api/webhooks.md`, `docs/backend/webhooks.md`; geändert `engine/Nuevo5/PluginSdk/Internal/ChangeCollector.php`, `engine/Shopware/Components/DependencyInjection/Bridge/Db.php`, `engine/Nuevo5/AdminApi/ImportExport/ImageDownloader.php`, `engine/Nuevo5/AdminApi/SystemLog/LogRedactor.php`): Der Shop meldet gespeicherte Bestellungen, Kunden, Artikel, Varianten, Hersteller und Einstellungen signiert an andere Systeme, nur mit IDs und Feldnamen. Die Meldung entsteht in derselben Transaktion wie die Änderung. Mit Wiederholung, Pause bei Ausfall, Protokoll und Schutz vor Zielen im eigenen Netz. Vorgabe: aus. Zunächst nur über die Admin-API.
  *Outgoing webhooks: signed messages about saved changes with ids and names of fields only, written in the transaction of the change; repetition, pause, log and protection against internal targets. Off by default, Admin API only for now.*
- **Plugin-SDK: Nachrichten anderer Dienste annehmen** (2026-12-24; neu `engine/Nuevo5/PluginSdk/Webhook/`, `engine/Nuevo5/PluginSdk/Internal/IncomingWebhookGuard.php`, `docs/plugins/webhooks.md`; geändert `engine/Nuevo5/AdminApi/Http/AdminApiHandler.php`, `engine/Nuevo5/AdminApi/Routing/PluginRouteGuard.php`, `engine/Nuevo5/Components/Security/InstallationSecret.php`): Das Attribut `IncomingWebhook` prüft Größe, Signatur, Zeit und Wiederholung vor dem Aufruf der Route. Der Prüfbefehl weist auf öffentliche schreibende Routen ohne dieses Attribut hin.
  *Plugin SDK: the attribute IncomingWebhook checks size, signature, time and repetition of messages of other services.*

## FEATURELISTE: Backend
| Webhooks: gespeicherte Änderungen signiert an andere Systeme melden, Nachrichten anderer Dienste für Plugins annehmen (Seite im Backend folgt) | in Arbeit | Betreiber, Plugin-Anbieter | 2026-12-24 | [Webhooks](docs/handbuch/STICHPUNKTE.md#webhooks) |

## HANDBUCH: Betreiberinnen und Betreiber
### Webhooks
<a id="webhooks"></a>
- Was: Der Shop meldet Änderungen an Bestellungen, Kunden, Artikeln, Herstellern und Einstellungen an ein anderes System, etwa eine Warenwirtschaft. Das holt sich die Einzelheiten mit einem Zugangsschlüssel.
- Vorgabe: aus. Zum Einschalten und Anlegen ist das eigene Passwort nötig. Bis zur Seite im Backend geht das nur über die Admin-API (`docs/admin-api/webhooks.md`).
- Datenschutz: Übertragen werden IDs, Feldnamen, Statusnummern und Zeit, keine Namen oder E-Mail-Adressen. IDs von Kunden und Bestellungen lassen sich trotzdem auf Personen beziehen; prüfe, ob du mit dem Empfänger eine Vereinbarung brauchst.
- Geheimnis: erscheint nur einmal nach dem Anlegen. Verloren: ein neues erzeugen, das alte gilt noch 24 Stunden.
- Achtung: Nimmt der Empfänger fünf Tage lang nichts an, schaltet der Shop den Webhook ab. Das steht auf der Startseite und in der Systemprüfung. Änderungen aus dieser Zeit meldet er nicht nachträglich.
- Voraussetzung: der Cronjob für Hintergrundläufe.

## HANDBUCH: Entwicklung und Betrieb
### Webhooks einrichten
- `config.php`: `'nuevo5_webhooks' => ['enabled' => false]` verbietet Webhooks für die ganze Installation. Ziele im eigenen Netz gibt nur `allow_internal` frei, als Liste aus `host:port`.
- Mehr: `docs/backend/webhooks.md`.

## HANDBUCH: Plugin-Anbieter
### Nachrichten anderer Dienste annehmen
- Was: Eine öffentliche Route mit dem Attribut `IncomingWebhook` bekommt nur geprüfte Nachrichten, jede nur einmal.
- Anleitung: `docs/plugins/webhooks.md`. Prüfhelfer für Empfänger ausgehender Webhooks: `plugin-sdk/webhook/`.
