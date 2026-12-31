# Plugins verwalten

## CHANGELOG: Geändert
- **Plugins im neuen Backend ohne Vorschau** (2026-12-31; `admin-app/src/features/plugins/`): Der Menüeintrag „Plugin Manager“ öffnet die neue Seite, die klassische erreichst du über den Link in der Kopfzeile.
  *Plugins in the new backend are no preview any more: the menu entry opens the new page.*

## FEATURELISTE: Backend
<!-- ersetzt: Plugins im neuen Backend verwalten (Vorschau) -->
| Plugins im neuen Backend verwalten: installieren, aktualisieren, entfernen, ZIP-Datei mit Prüfung hochladen, abgesicherter Modus, Notfall-Seite und Konsolenbefehl für Plugins, die den Shop anhalten | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-31 | [Plugins verwalten](docs/handbuch/STICHPUNKTE.md#plugins-verwalten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Plugins verwalten im neuen Backend
<!-- ersetzt -->
<a id="plugins-verwalten"></a>
- Was: Plugins installieren, einschalten, aktualisieren und entfernen; neue Plugins als ZIP-Datei hochladen.
- Wo: neues Backend → Einstellungen → „Plugin Manager“. Den klassischen Plugin-Manager öffnet der Link in der Kopfzeile.
- Neues Plugin: „Plugin hochladen“, ZIP-Datei wie vom Hersteller geliefert wählen, Ergebnis der Prüfung lesen, übernehmen, installieren, aktivieren. Beim Prüfen ändert sich am Shop noch nichts.
- Nur Plugins aus vertrauenswürdiger Quelle hochladen: Ein Plugin hat Zugriff auf den ganzen Shop. Die Prüfung findet Fehler, keine bösen Absichten.
- Neue Version: genauso hochladen, danach „Aktualisieren“. Vorher eine Datensicherung anlegen; zurück zur alten Version geht es sonst oft nicht.
- Vorübergehend ausschalten: „Deaktivieren“. Einstellungen und Daten bleiben.
- Deinstallieren: „Daten behalten“ hebt Einstellungen und Daten für später auf, „Daten löschen“ entfernt sie endgültig und verlangt das Passwort. Manche Plugins können ihre Daten nicht behalten; der Dialog sagt das vorher.
- Dateien löschen: erst nach der Deinstallation möglich.
- Abgesicherter Modus: schaltet alle zusätzlichen Plugins auf einmal aus und beim Beenden dieselben wieder ein. So zeigt sich, ob ein Plugin eine Störung verursacht. Auch Kunden merken das, etwa bei Zahlungsarten.
- Nichts geht mehr: `/admin/plugin-rescue` öffnen (die Seite erscheint meist von selbst) und das zuletzt geänderte Plugin ausschalten. Hilft das nicht, „Dateien zurücknehmen“. Ohne Anmeldung auf dem Server im Ordner des Shops: `php bin/console nuevo5:plugin:rescue`.
- Rechte: Ressource „pluginmanager“ mit den Rechten zum Ansehen, Installieren, Aktualisieren und Hochladen. Das Recht zum Hochladen ist so mächtig wie Administratorrechte; nur wenigen geben.
- Hochladen ganz abschalten: in `config.php` `'nuevo5_code_upload' => ['enabled' => false]`. Gilt für Plugins und Themes in beiden Backends.
- „Plugin hochladen“ im klassischen Plugin-Manager öffnet die neue Seite. Eventuell ist dort zuerst eine Anmeldung nötig; danach die Liste im klassischen Plugin-Manager neu laden.
- Themes eines Plugins stehen nach dem Aktivieren im Theme-Manager. Deinstallieren geht erst, wenn kein Shop und kein anderes Theme sie mehr braucht.
- Noch im klassischen Backend: Konfigurationsformulare mit eigenen Schaltflächen oder eigenem Code des Plugins.
- Probestart: Vor dem Aktivieren und Aktualisieren probiert der Shop das Plugin in einem eigenen Prozess aus; das dauert einige Sekunden. Startet er damit nicht, bleibt das Plugin ausgeschaltet, der Shop läuft weiter und du siehst die Fehlermeldung für den Hersteller.
- „Der Server konnte das Plugin nicht vorab ausprobieren“: Der Webserver darf keine Prozesse starten oder findet das passende PHP nicht. Das Plugin ist dann trotzdem aktiv; Shop und Backend gleich prüfen. Abhilfe: in `config.php` unter `plugin_management` → `load_check` → `php_binary` den Pfad zu PHP angeben.
- Kein Probestart möglich: Dann steht schon vor dem Aktivieren und Aktualisieren eine Warnung im Dialog, beim Hochladen auf der Seite. Einschalten geht trotzdem. Lege vorher eine Datensicherung an. Geht danach etwas nicht mehr, hilft der abgesicherte Modus auf der Seite „Plugins“ oder die Notfall-Seite `/admin/plugin-rescue`.
- Grund nachsehen: Einstellungen → „Systemprüfung“ → „Plugins vorher ausprobieren“. „Probestart für Plugins“ probiert es auf Wunsch wirklich aus.
- Viele Hoster sperren PHP-Funktionen wie `proc_open`, damit eingeschleuster Code keine Programme starten kann. Diese Sperre schützt den Shop. Lass sie nur aufheben, wenn dir der Probestart wichtiger ist.
- Ohne Freigabe: das Plugin auf der Konsole einschalten, `php bin/console sw:plugin:activate <Name>`, mit derselben PHP-Version wie der Webserver. Dort sind Prozesse oft erlaubt. Ob es auf deinem Server so ist, zeigt vorher `php -r "var_dump(function_exists('proc_open'));"` mit `bool(true)`. Konnte die Konsole das Plugin nicht ausprobieren, sagt sie das nach dem Einschalten mit dem Grund.
- Update auf dem Server (`php bin/console sw:plugin:update <Name>`): Startet der Shop mit den neuen Dateien nicht, holt die Konsole die vorigen Dateien zurück, wenn sie von einem Hochladen im Backend aufgehoben sind. Sonst schaltet sie das Plugin aus und sagt es. Nach der Reparatur: `php bin/console sw:plugin:activate <Name>`. Startet nicht einmal die Konsole: `php bin/console nuevo5:plugin:rescue <Name> --withdraw` schaltet das Plugin aus und holt die vorigen Dateien zurück oder nimmt die defekten aus dem Plugin-Ordner.
- Die Konsole bricht ab und nennt ein Plugin: `php bin/console nuevo5:plugin:rescue <Name>` schaltet es aus, ohne seinen Code auszuführen. Sind seine Dateien defekt, nimmt `--withdraw` auch sie zurück. Danach die Dateien neu einspielen und das Plugin wieder einschalten.
