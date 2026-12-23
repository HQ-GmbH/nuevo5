# Plugin-SDK: Server

## CHANGELOG: Hinzugefügt
- **Plugin-SDK: Grundlage auf dem Server** (2026-12-23; neu `engine/Nuevo5/PluginSdk/Extension/`, `engine/Nuevo5/PluginSdk/Internal/`, `engine/Nuevo5/PluginSdk/Command/`, `engine/Nuevo5/AdminApi/Controller/ExtensionController.php`, `engine/Nuevo5/AdminApi/Routing/PluginRouteGuard.php`, `engine/Shopware/Components/Plugin/schema/acl.xsd`; geändert Register der Admin-API und `engine/Shopware/Bundle/PluginInstallerBundle/Service/PluginInstaller.php`): Plugins nennen in `Resources/admin/extension.json` SDK-Version, Präfix und Dateien ihrer Erweiterung und in `Resources/acl.xml` ihre Rechte; der Shop legt sie an, aktualisiert und entfernt sie. `GET /v1/extensions` liefert dem neuen Backend die Erweiterungen. Die Plugin-Liste zeigt, wenn eine Erweiterung wegen ihrer Angaben aus ist, und warum.
  *Plugin SDK, server side: manifest, rights from acl.xml, route for the extensions of the backend, reasons in the list of plugins.*
- **Prüfbefehl für Hersteller** (2026-12-23; neu `engine/Nuevo5/PluginSdk/Command/ExtensionCheckCommand.php`): `bin/console nuevo5:extension:check <Plugin>` prüft Manifest, Dateien, Dienste, Rechte und Routen. Beim Hochladen eines Plugins erscheinen dieselben Angaben als eigene Prüfpunkte.
  *Console command that checks a plugin against the rules of the SDK, for vendors and their CI.*

## CHANGELOG: Geändert
- **Regeln für Routen von Plugins** (2026-12-23; `engine/Nuevo5/AdminApi/Routing/RouteLoader.php`, `docs/admin-api/plugins.md`): Pfad und Name müssen mit dem Präfix des Plugins beginnen. Andere Routen lässt der Shop weg und nennt den Grund im Log; bisher war das nur eine Empfehlung.
  *Routes of plugins must start with their prefix, others are left out and logged.*
- **Probestart prüft auch Erweiterungen des Backends** (2026-12-23; `engine/Nuevo5/Components/Plugin/LoadCheck/`): Vor dem Einschalten und Aktualisieren fragt er ab, was ein Plugin anmeldet. Ein Dienst, der sich nicht erzeugen lässt, oder eine unzulässige Route verhindert das Einschalten.
  *The trial start also asks for everything a plugin adds to the backend.*

## CHANGELOG: Behoben
- **Ein fehlerhaftes Plugin legt die Admin-API nicht mehr lahm** (2026-12-23; `engine/Nuevo5/AdminApi/`): Bisher endete nach einem Fehler im Konstruktor eines Controllers oder bei doppelten Routennamen jede Anfrage mit einem Fehler. Jetzt fehlt nur der betroffene Teil, und das Core-Log nennt das Plugin.
  *A faulty plugin no longer takes the whole Admin API down, only its own part is left out.*

## FEATURELISTE: Backend
| Plugin-SDK: Erweiterungen, Rechte und Routen von Plugins einzeln eingegrenzt, Prüfbefehl für Hersteller | in Arbeit | Plugin-Anbieter | 2026-12-23 | [Plugin-SDK: Server](docs/handbuch/STICHPUNKTE.md#plugin-sdk-server) |

## HANDBUCH: Betreiberinnen und Betreiber
### Plugin-Teile, die nicht laufen
- Was: Passt ein Plugin nicht zum Plugin-SDK des Shops oder enthält es einen Fehler, schaltet der Shop nur diesen Teil ab. Der Rest des Shops und des Backends läuft weiter.
- Wo: Einstellungen → Plugins; passen SDK-Version oder Angaben des Plugins nicht, steht der Grund mit der Zahl der abgeschalteten Dienste unter dem Status. Andere Fehler stehen im Core-Log und in der Ausgabe von `bin/console nuevo5:extension:check <Plugin>`.
- Tun: nuevo5 oder das Plugin aktualisieren, sonst den Hersteller fragen.

## HANDBUCH: Plugin-Anbieter
### Plugin-SDK: Server
<a id="plugin-sdk-server"></a>
- `Resources/admin/extension.json`: SDK-Version, Präfix, Dateien und Rechte der Erweiterung. Auch ohne Oberfläche empfohlen, sobald das Plugin einen Dienst mit SDK-Tag anmeldet.
- `Resources/acl.xml`: Rechte mit Bezeichnungen und Abhängigkeiten. Ist die Datei vorhanden, muss sie alle Rechte des Plugins nennen; nach einem Update entfernt der Shop die übrigen.
- Routen beginnen mit `/plugins/<präfix>/` und `plugin.<präfix_mit_unterstrichen>.`; andere lässt der Shop weg.
- Dienste mit SDK-Tag einzeln eintragen, nicht über `<prototype>` oder `<instanceof>`.
- Prüfen, auch in der eigenen CI: `bin/console nuevo5:extension:check <Plugin>`.
- Regeln und Beispiele: [`docs/admin-api/plugins.md`](../admin-api/plugins.md), Aufbau: [`docs/backend/plugin-sdk-server.md`](../backend/plugin-sdk-server.md).
