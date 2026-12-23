# Kernregeln

## CHANGELOG: Geändert
- **Eigenes Recht zum Exportieren von Kunden, Bestellungen und abgebrochenen Bestellungen** (2026-12-23; neu `_sql/migrations/3226-export-rights.php`; geändert `engine/Nuevo5/AdminApi/Controller/CustomerController.php`, `OrderController.php`, `CancelledOrderController.php`, `admin-app/src/features/customers/CustomersView.vue`, `admin-app/src/features/orders/OrdersView.vue`, `admin-app/src/features/cancelled-orders/CancelledOrderList.vue`, `admin-app/src/features/users-roles/i18nPrivileges.ts`): `customer` / `export`, `order` / `export` und `canceledorder` / `export`, getrennt vom Leserecht. Rollen, die die Listen lesen dürfen, bekommen das Recht beim Update einmalig; für sie ändert sich nichts. Neue Rollen und Zugriffstoken neuer Rollen brauchen es ausdrücklich.
  *Exporting customers, orders and cancelled orders needs a privilege of its own; existing roles that may read the lists get it once.*
- **Rechte für Product Streams und Eigenschaften nur noch für Rollen mit Artikel- oder Kategorierechten** (2026-12-23; neu `_sql/migrations/3226-export-rights.php`; geändert `docs/handbuch/umstieg-von-shopware-5.md`): Migration 3197 hatte sie allen Rollen gegeben. Rollen ohne ein Recht für Artikel, Artikelübersicht oder Kategorien verlieren sie wieder. Rollen, deren Rechte hier inzwischen von Hand geändert wurden, bleiben, wie sie sind.
  *Roles without any privilege for articles or categories lose the privileges for product streams and properties that migration 3197 gave to every role.*
- **Eigene Aufbewahrungsfrist für das Protokoll der Exporte** (2026-12-23; neu `_sql/migrations/3227-export-log-retention.php`; geändert `engine/Shopware/Plugins/Default/Frontend/CronRefresh/Bootstrap.php`, `engine/Nuevo5/AdminApi/Controller/LogController.php`, `engine/Nuevo5/AdminApi/Settings/CoreFormTexts.php`, `admin-app/src/features/system-info/i18n.ts`): Einstellung „Protokoll der Exporte aufbewahren (Tage)“ unter „Grundeinstellungen“ > „Log“. Neue Shops 365 Tage, bestehende übernehmen die Frist ihres Backend-Protokolls. Die Einträge lassen sich im neuen Backend vor Ablauf nicht mehr löschen.
  *The log of exports with personal data has a retention period of its own.*
- **Stapelverarbeitung: keine E-Mail, wenn sich nichts geändert hat** (2026-12-23; geändert `engine/Nuevo5/AdminApi/Order/OrderBatchOperations.php`, `engine/Nuevo5/AdminApi/Order/OrderBatchProcessor.php`, `engine/Nuevo5/AdminApi/Order/OrderBatchItem.php`, `engine/Nuevo5/AdminApi/Order/OrderBatchRuns.php`, `engine/Nuevo5/AdminApi/Controller/OrderBatchController.php`, `admin-app/src/features/orders/`, `admin-app/src/api/types/orders.ts`): Hat eine Bestellung den gewählten Status schon und entsteht kein Dokument, ging bisher die allgemeine Vorlage an den Kunden. Jetzt geht keine E-Mail hinaus, und das Ergebnis sagt es. Hängt ein vorhandenes Dokument an oder ist gar kein Status gewählt, bleibt es wie bisher.
  *Batch processing of orders: no mail if the order had the status already and no document was created.*
- **Verwendete Steuern und Kundengruppen lassen sich auch im klassischen Formular nicht mehr löschen** (2026-12-23; geändert `engine/Shopware/Controllers/Backend/Config.php`, `snippets/backend/config/controller/main.ini`): dieselben Regeln wie im neuen Backend, z. B. Artikel, Bestellungen, Kunden, Versandarten oder Gutscheine. Die Standard-Kundengruppe ist geschützt.
  *Tax rates and customer groups in use can no longer be deleted in the classic backend either.*

## CHANGELOG: Behoben
- **Shops mit Suchdaten lassen sich löschen** (2026-12-23; geändert `engine/Nuevo5/AdminApi/Shop/ShopRemoval.php`): Statistik und Synonyme der HQ Enterprise Suche verhinderten das Löschen mit einem Datenbankfehler, ihre Einstellungen und die Suchbegriffe blieben als Reste zurück. Jetzt gehen sie mit, auch bei ausgeschaltetem Plugin und über die REST-API. Auch die Liste der nicht gefundenen Seiten des Shops wird mitgelöscht.
  *Shops with search statistics, synonyms or search settings can be deleted; these data go with the shop, and so does its list of pages not found.*
- **`sw:plugin:update` lässt nach einem gescheiterten Probestart kein kaputtes Plugin eingeschaltet** (2026-12-23; neu `engine/Nuevo5/AdminApi/Plugin/PluginUpdateRecovery.php`; geändert `engine/Shopware/Commands/PluginUpdateCommand.php`, `engine/Shopware/Components/Console/Application.php`, `engine/Nuevo5/AdminApi/Plugin/PluginRescue.php`, `engine/Nuevo5/Components/Plugin/LoadCheck/PluginLoadException.php`, `engine/Shopware/Components/DependencyInjection/admin-api/plugin-management.xml`): Sind die vorigen Dateien aufgehoben, kommen sie zurück und das Plugin bleibt aktiv. Sonst wird es ausgeschaltet. Die Konsole sagt, was geschehen ist, und nennt den Befehl zum Einschalten. Startet wegen der neuen Dateien schon die Konsole nicht, nennt sie den Notfall-Befehl `nuevo5:plugin:rescue`.
  *After a failed trial start, `sw:plugin:update` puts the former files back or switches the plugin off, and says so.*
- **Klassischer Plugin-Manager: gescheiterte Updates** (2026-12-23; geändert `engine/Shopware/Controllers/Backend/PluginInstaller.php`, `snippets/backend/plugin_manager/translation.ini`): Ein aktives Plugin blieb nach jedem Fehler ohne Hinweis ausgeschaltet. Jetzt ist es danach so aktiv wie vorher; startet der Shop nicht damit, bleibt es aus, und die Meldung sagt das.
  *Classic plugin manager: a plugin stays as active as before if its update fails; if the shop does not start with it, the message says that it is off.*
- **Plugin-Updates arbeiten nicht mehr mit den gespeicherten Modellen der vorigen Version** (2026-12-23; geändert `engine/Shopware/Bundle/PluginInstallerBundle/Service/InstallerService.php`): Vor dem Installieren und Aktualisieren leert der Shop den Zwischenspeicher der Doctrine-Metadaten. Sonst fehlten neue Spalten oder Tabellen.
  *The cache of the Doctrine metadata is cleared before a plugin is installed or updated.*

## FEATURELISTE: Backend
| Eigene Rechte zum Exportieren von Kunden, Bestellungen und abgebrochenen Bestellungen, eigene Aufbewahrungsfrist für das Protokoll der Exporte | in Arbeit | Betreiber | 2026-12-23 | [Listen exportieren](docs/handbuch/STICHPUNKTE.md#listen-exportieren) |

## HANDBUCH: Betreiberinnen und Betreiber
### Listen exportieren
- Eigenes Recht seit 23.12.2026: Kunden, Bestellungen und abgebrochene Bestellungen exportieren nur Rollen mit `customer`, `order` bzw. `canceledorder` `export` („Kundenliste exportieren“, „Bestellliste exportieren“, „Liste der abgebrochenen Bestellungen exportieren“). Rollen, die die Listen vorher lesen durften, haben es beim Update bekommen. Nimm es denen, die nur nachsehen sollen (*Benutzer und Rollen*).
- Aufbewahrung des Protokolls: „Grundeinstellungen“ > „Log“ > „Protokoll der Exporte aufbewahren (Tage)“. Neue Shops 365 Tage; bestehende Shops behalten die Frist ihres Backend-Protokolls, bis du eine andere einträgst. 0 = nie löschen. Die Frist gehört ins Verzeichnis der Verarbeitungstätigkeiten.

### Abgebrochene Bestellungen im neuen Backend
- Export der Liste: eigenes Recht `canceledorder` `export`. Die Auswertungen enthalten nur Summen, für ihren Export genügt das Leserecht.

### Stapelläufe: Bestellungen im Hintergrund bearbeiten (Vorschau)
- „Keine E-Mail: Status schon gesetzt, kein neues Dokument“: Die Bestellung hatte den gewählten Status schon, und es entstand kein Dokument. Es gibt dann nichts mitzuteilen. Gilt auch für kleine Stapel im Fenster. Soll trotzdem eine E-Mail hinaus, einen Stapel nur mit „E-Mail“ und ohne Status starten.

### Plugins verwalten im neuen Backend
- Update auf dem Server (`php bin/console sw:plugin:update <Name>`): Startet der Shop mit den neuen Dateien nicht, holt die Konsole die vorigen Dateien zurück, wenn sie von einem Hochladen im Backend aufgehoben sind. Sonst schaltet sie das Plugin aus und sagt es. Nach der Reparatur: `php bin/console sw:plugin:activate <Name>`. Startet nicht einmal die Konsole: `php bin/console nuevo5:plugin:rescue <Name> --withdraw` schaltet das Plugin aus und holt die vorigen Dateien zurück oder nimmt die defekten aus dem Plugin-Ordner.

## HANDBUCH: Plugin-Anbieter
### Rechte im klassischen Backend
- Stand 23.12.2026: `productstream` und `property` behalten nur Rollen, die auch ein Recht für `article`, `articlelist` oder `category` haben (Migration 3226). Andere Rollen, z. B. nur für Einkaufswelten, bekommen sie bei Bedarf von Hand.
