# Plugin-Verwaltung: Hinweis vor dem Einschalten ohne Probestart

## CHANGELOG: Hinzugefügt
- **Hinweis vor dem Einschalten, wenn der Server Plugins nicht ausprobieren kann** (2026-12-22; neu `engine/Nuevo5/Components/Plugin/LoadCheck/PluginLoadObstacle.php`; geändert `engine/Nuevo5/Components/Plugin/LoadCheck/PluginLoadCheck.php`, `engine/Nuevo5/AdminApi/Controller/PluginManagementController.php`, `engine/Nuevo5/AdminApi/SystemCheck/SystemCheckOverview.php`, `engine/Nuevo5/AdminApi/SystemCheck/Check/ServerChecks.php`, `engine/Shopware/Bundle/PluginInstallerBundle/Service/PluginInstaller.php`, `engine/Shopware/Commands/PluginCommand.php`, `engine/Shopware/Components/Plugin/Context/InstallContext.php`, `admin-app/src/features/plugins/`, `admin-app/src/features/system-check/`, `admin-app/src/components/ConfirmDialog.vue`): Die Plugin-Verwaltung warnt vor dem Einschalten und Aktualisieren und rät zu einer Datensicherung. Zwei neue Prüfungen in der Systemprüfung nennen Grund, Folge und Abhilfe, die Konsole nennt den Grund. Gesperrte Funktionen wie `proc_terminate` gelten als „nicht möglich“ statt als Fehler.
  *Note before a plugin is switched on if the server cannot try it beforehand, with two new system checks and the reason on the console.*

## FEATURELISTE: Backend
| Warnung vor dem Einschalten, wenn der Server Plugins nicht vorab ausprobieren kann, mit Prüfung in der Systemprüfung | in Arbeit | Betreiber | 2026-12-22 | [Plugins verwalten](docs/handbuch/STICHPUNKTE.md#plugins-verwalten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Plugins verwalten im neuen Backend
- Kein Probestart möglich: Dann steht schon vor dem Aktivieren und Aktualisieren eine Warnung im Dialog, beim Hochladen auf der Seite. Einschalten geht trotzdem. Lege vorher eine Datensicherung an. Geht danach etwas nicht mehr, hilft der abgesicherte Modus auf der Seite „Plugins“ oder die Notfall-Seite `/admin/plugin-rescue`.
- Grund nachsehen: Einstellungen → „Systemprüfung“ → „Plugins vorher ausprobieren“. „Probestart für Plugins“ probiert es auf Wunsch wirklich aus.
- Viele Hoster sperren PHP-Funktionen wie `proc_open`, damit eingeschleuster Code keine Programme starten kann. Diese Sperre schützt den Shop. Lass sie nur aufheben, wenn dir der Probestart wichtiger ist.
- Ohne Freigabe: das Plugin auf der Konsole einschalten, `php bin/console sw:plugin:activate <Name>`, mit derselben PHP-Version wie der Webserver. Dort sind Prozesse oft erlaubt. Ob es auf deinem Server so ist, zeigt vorher `php -r "var_dump(function_exists('proc_open'));"` mit `bool(true)`. Konnte die Konsole das Plugin nicht ausprobieren, sagt sie das nach dem Einschalten mit dem Grund.
