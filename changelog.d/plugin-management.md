# Plugin-Verwaltung

## CHANGELOG: Hinzugefügt
- **Probestart vor dem Einschalten und Aktualisieren von Plugins** (2026-12-22; neu `engine/Nuevo5/Components/Plugin/LoadCheck/`; geändert `engine/Shopware/Bundle/PluginInstallerBundle/Service/PluginInstaller.php`, `PluginInitializer.php`, `engine/Shopware/Kernel.php`, `engine/Shopware/Components/Plugin/Context/InstallContext.php`, `engine/Shopware/Configs/Default.php`, `engine/Shopware/Commands/PluginActivateCommand.php`, `PluginCommand.php`, `PluginInstallCommand.php`, `PluginReinstallCommand.php`, `PluginUpdateCommand.php`, `engine/Shopware/Controllers/Backend/PluginInstaller.php`, `PluginManager.php`, `engine/Nuevo5/AdminApi/Plugin/PluginActions.php`, `PluginSafeMode.php`, `PluginUploads.php`, `admin-app/src/features/plugins/`): Der Shop startet vorher einmal mit dem Plugin in einem eigenen PHP-Prozess, beim Hochladen im neuen Backend schon vor dem Ersetzen der Dateien. Scheitert das, bleibt das Plugin aus und Konsole, neues und klassisches Backend nennen den Fehler. Braucht die neue Version Tabellen, die erst ihre Aktualisierung anlegt, läuft der Probestart danach. Kann der Server keinen passenden Prozess starten, gilt das bisherige Verhalten mit Hinweis. Einstellung: `plugin_management.load_check`.
  *Trial start before a plugin is switched on or updated: a plugin the shop does not start with stays off, with the reason in console and both backends.*

## FEATURELISTE: Backend
| Probestart vor dem Einschalten und Aktualisieren von Plugins: Ein Plugin, mit dem der Shop nicht startet, bleibt aus | in Arbeit | Betreiber, Plugin-Anbieter | 2026-12-22 | [Plugins verwalten](docs/handbuch/STICHPUNKTE.md#plugins-verwalten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Plugins verwalten im neuen Backend
- Probestart: Vor dem Aktivieren und Aktualisieren probiert der Shop das Plugin in einem eigenen Prozess aus; das dauert einige Sekunden. Startet er damit nicht, bleibt das Plugin ausgeschaltet, der Shop läuft weiter und du siehst die Fehlermeldung für den Hersteller.
- „Der Server konnte das Plugin nicht vorab ausprobieren“: Der Webserver darf keine Prozesse starten oder findet das passende PHP nicht. Das Plugin ist dann trotzdem aktiv; Shop und Backend gleich prüfen. Abhilfe: in `config.php` unter `plugin_management` → `load_check` → `php_binary` den Pfad zu PHP angeben.
