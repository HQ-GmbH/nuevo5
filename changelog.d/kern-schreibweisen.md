# Schreibweisen, geheime Einstellungen, Bestellungen

## CHANGELOG: Behoben
- **Schreibweisen von Aktionen und Feldern** (2026-12-25; neu `engine/Nuevo5/Components/Model/FieldNames.php`; geändert `engine/Library/Enlight/Controller/Dispatcher/Default.php`, `engine/Shopware/Components/CSRFTokenValidator.php`, `engine/Library/Enlight/Controller/Plugins/ViewRenderer/Bootstrap.php`, `engine/Shopware/Plugins/Default/Frontend/Seo/Bootstrap.php`, klassische Backend-Controller, Ressourcen der REST-API): Adressen und Feldnamen in anderer Schreibweise (`getform`, `get-form`, `OwnFilter`) behandelt der Shop überall gleich. Plugins sehen in der Anfrage immer den Namen der Methode; die Namen der Ereignisse bleiben. Für eigene Controller gibt es `FieldNames::canonical()`.
  *Addresses and field names in another notation (`getform`, `get-form`, `OwnFilter`) are treated the same everywhere. Plugins always see the name of the method in the request; the names of the events stay. `FieldNames::canonical()` is there for controllers of your own.*
- **Benutzerverwaltung im klassischen Backend** (2026-12-25; geändert `engine/Shopware/Controllers/Backend/UserManager.php`, `engine/Shopware/Components/Acl.php`, `themes/Backend/ExtJs/backend/user_manager/controller/roles.js`): Ressourcen und Privilegien mit einem vorhandenen Namen lehnt der Shop ab. Gibt es einen Namen schon doppelt, startet das Backend trotzdem. Lässt sich eine Rolle nicht löschen, siehst du den Grund und die erbenden Rollen.
  *Resources and privileges with an existing name are refused. The backend starts even if a name exists twice already. If a role cannot be deleted, you see the reason and the inheriting roles.*
- **Fehlerfenster beim Start des klassischen Backends** (2026-12-25; geändert `themes/Backend/ExtJs/backend/base/component/Shopware.component.Preloader.js`): Das Backend lädt nur noch Module vor, die deine Rolle öffnen darf. Ohne Recht für Product Streams, Einkaufswelten, Medien oder Blog erscheint kein Fehlerfenster mehr.
  *The classic backend only preloads modules your role may open. Without a right for product streams, shopping worlds, media or the blog there is no error window any more.*

## CHANGELOG: Hinzugefügt
- **Unvollständige Bestellungen erkennen** (2026-12-25; neu `engine/Nuevo5/Components/Order/IncompleteOrders.php`, `themes/Backend/ExtJs/backend/systeminfo/view/systeminfo/incomplete_orders.js`; geändert `engine/Shopware/Core/sOrder.php`, `engine/Shopware/Controllers/Backend/Systeminfo.php`, Systemprüfung): Bricht das Speichern einer Bestellung ab, stehen Bestellnummer und Transaktionsnummer im Log. Die Systemprüfung des neuen Backends und die Systeminfo des klassischen nennen Bestellungen ohne Positionen oder Rechnungsadresse und öffnen sie mit einem Klick.
  *If saving an order is aborted, the log names the order number and the transaction number. The system check of the new backend and the system information of the classic one list orders without items or billing address and open them with a click.*

## CHANGELOG: Sicherheit und Datenschutz
- **Geheime und versteckte Einstellungen** (2026-12-25; neu `engine/Nuevo5/Components/Config/SecretSetting.php`; geändert `engine/Shopware/Controllers/Backend/Config.php`, `engine/Nuevo5/Components/Acl/EntityAccess.php`, `engine/Nuevo5/AdminApi/Controller/PluginConfigController.php`, `engine/Nuevo5/AdminApi/Controller/SettingsController.php`, `engine/Nuevo5/AdminApi/Form/ConfigFieldMapper.php`): Gespeicherte Passwörter zeigen beide Backends und die Admin-API nur als `********`, versteckte Einstellungen gar nicht. Speicherst du das Formular, bleiben sie erhalten. Plugins kennzeichnen Zugangsdaten mit dem Typ `password` oder der Option `secret`.
  *Both backends and the Admin API show stored passwords only as `********` and hidden settings not at all. Saving the form keeps them. Plugins mark credentials with the type `password` or the option `secret`.*
- **Plugin-Einstellungen über die Admin-API** (2026-12-25; geändert `engine/Nuevo5/AdminApi/PluginConfig/PluginConfigService.php`, `engine/Nuevo5/AdminApi/Controller/PluginConfigController.php`): Speichern löst dieselben Ereignisse aus wie im klassischen Backend. Plugins erfahren von jeder Änderung.
  *Saving plugin settings through the Admin API fires the same events as the classic backend, so plugins hear of every change.*

## HANDBUCH: Betreiberinnen und Betreiber
### Unvollständige Bestellungen
- Was: Bestellungen, deren Speichern abgebrochen wurde, zum Beispiel durch einen Fehler in einem Plugin. Bezahlt sein können sie trotzdem.
- Wo: neues Backend unter Systemprüfung, klassisches Backend unter Einstellungen > Systeminfo, beides mit dem Recht für Bestellungen.
- Tun: Transaktionsnummer beim Zahlungsanbieter vergleichen, beim Kunden nachfragen, Bestellung ergänzen oder stornieren. Die Ursache steht im Log des Shops mit Bestellnummer.
- Grenze: Geprüft werden die neuesten 20.000 Bestellungen.
