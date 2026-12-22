# Systeminfo, Protokolle, Cronjobs

## CHANGELOG: Hinzugefügt
- **Systeminfo, Protokolle und Cronjobs im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/SystemInfo/`, `engine/Nuevo5/AdminApi/SystemLog/`, `engine/Nuevo5/AdminApi/Cronjob/`, `engine/Nuevo5/AdminApi/Controller/SystemInfoController.php`, `engine/Nuevo5/AdminApi/Controller/LogController.php`, `engine/Nuevo5/AdminApi/Controller/CronjobController.php`, `admin-app/src/features/system-info/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/system-info.xml`): Serverprüfung mit Erklärungen, Schreibrechte, Dateiabgleich, Versionen und eine sichere Auswahl der PHP-Angaben. Backend-Protokoll mit Filter und Export. Systemprotokolle mit Suche und Download; Passwörter und personenbezogene Daten sind unkenntlich. Cronjobs mit Zustand und Einrichtungshilfe.
  *System information, logs and cron jobs in the new backend: server check with explanations, write permissions, file comparison, versions and a safe selection of the PHP settings. Backend log with filters and export. System logs with search and download; passwords and personal data are masked. Cron jobs with their state and help with the setup.*
- **Änderungen im neuen Backend werden protokolliert** (2026-12-22; neu `engine/Nuevo5/AdminApi/Audit/`; geändert `engine/Nuevo5/AdminApi/Http/AdminApiHandler.php`, `engine/Shopware/Components/DependencyInjection/admin-api/core.xml`): Das Backend-Protokoll nennt, wer wann welchen Datensatz geändert hat, ohne die Werte.
  *Changes in the new backend are logged: the backend log names who changed which record and when, without the values.*
- **Hängende Cronjobs sicher freigeben** (2026-12-22; neu `engine/Nuevo5/Components/Cron/`, `_sql/migrations/3208-cronjob-runs-backend-log.php`; geändert `engine/Library/Enlight/Components/Cron/Manager.php`, `engine/Library/Enlight/Components/Cron/Adapter/DBAL.php`): Der Shop vermerkt, welcher Lauf arbeitet. Ein Lauf, der noch arbeitet, lässt sich nicht freigeben; ist das unklar, warnt das Backend vor einem doppelten Start.
  *Release hanging cron jobs safely: the shop notes which run is working. A working run cannot be released; if this is unclear, the backend warns of a second start.*

## CHANGELOG: Geändert
- **Aufbewahrung des Backend-Protokolls einstellbar** (2026-12-22; geändert `engine/Shopware/Plugins/Default/Frontend/CronRefresh/Bootstrap.php`, `engine/Nuevo5/AdminApi/Settings/CoreFormTexts.php`): Standard bleiben 30 Tage, 0 löscht nie.
  *Retention of the backend log can be set: 30 days remain the default, 0 never deletes.*

## FEATURELISTE: Backend
| Systeminfo im neuen Backend: Serverprüfung, gesperrte Pfade, Schreibrechte, Dateiabgleich, Versionen, PHP-Angaben ohne Geheimnisse | umgesetzt | Betreiber | 2026-12-22 | [Systeminfo](docs/handbuch/STICHPUNKTE.md#systeminfo) |
| Protokolle im neuen Backend: wer was geändert hat, technische Meldungen mit unkenntlichen Daten, Filter, Export, Download | umgesetzt | Betreiber | 2026-12-22 | [Protokolle](docs/handbuch/STICHPUNKTE.md#protokolle) |
| Cronjobs im neuen Backend: Zustand, Einrichtungshilfe, hängende Läufe freigeben, beim nächsten Aufruf ausführen | umgesetzt | Betreiber | 2026-12-22 | [Cronjobs](docs/handbuch/STICHPUNKTE.md#cronjobs) |

## HANDBUCH: Betreiberinnen und Betreiber
### Systeminfo
- Was: prüft, ob Server und Installation in Ordnung sind. Wo: „Einstellungen“ > „Systeminfo“.
- Oben stehen Fehler und Warnungen mit Erklärung. Fehler beheben, z. B. mit dem Hoster; Warnungen beobachten.
- „Gesperrte Pfade prüfen“ testet, ob der Webserver interne Dateien ausliefert. Nach jedem Serverumzug ausführen.
- „Verzeichnisse“: Kann der Shop irgendwo nicht schreiben, fehlen z. B. Bilder oder Belege.
- „Dateien“: zeigt Dateien, die vom Original abweichen. Nach einem Einbruch oder bei seltsamem Verhalten prüfen.
- Rechte: Ressource `systeminfo`: `read`.

### Protokolle
- Was: „Änderungen“ zeigt, wer im Backend was geändert hat. „Technische Meldungen“ zeigt Fehler des Shops. Wo: „Einstellungen“ > „Logfile“.
- Änderungen nennen Datensatz und Feldnamen, nie die Werte.
- Einträge gelöscht? Das Löschen steht selbst im Protokoll und lässt sich nicht löschen.
- Aufbewahrung: 30 Tage, einstellbar unter „Grundeinstellungen“ > „Log“. Gelöscht wird nur, wenn das mitgelieferte Plugin „CronRefresh“ installiert und aktiv ist.
- Technische Meldungen: Datei nach Tag wählen, nach Schwere filtern, suchen, herunterladen. Passwörter, Adressen und Kontonummern sind durch `***` ersetzt.
- Vor dem Weitergeben trotzdem durchsehen: Ein Name mitten in einem Satz wird nicht erkannt.
- Jedes Ansehen und Herunterladen steht unter „Änderungen“.
- Rechte: Ressource `log`: `read`, `delete`, `system` (technische Meldungen).

### Cronjobs
- Was: Aufgaben, die der Shop regelmäßig von selbst erledigt, z. B. Aufräumen oder Suchindex. Wo: „Grundeinstellungen“ > „Cronjobs“.
- Einrichten: Der Server muss den Shop jede Minute aufrufen. Die Seite zeigt den fertigen Befehl zum Kopieren und meldet, wenn der Aufruf ausbleibt.
- Läuft die „Hintergrundverarbeitung“ nicht, bleiben Importe, Exporte und Massenänderungen stehen.
- „Beim nächsten Aufruf ausführen“: startet einmal zusätzlich. Die regelmäßige Uhrzeit bleibt.
- „Hängt“: Der letzte Lauf hat sich nicht abgemeldet, der Cronjob startet nicht mehr. „Freigeben“ löst das. Ist unklar, ob der Lauf noch arbeitet, warnt die Seite: Er könnte doppelt laufen.
- Das Löschen von Gastkonten und abgebrochenen Bestellungen ist im Auslieferungszustand ausgeschaltet und startet erst nach dem Einschalten.
- Fehlgeschlagen: Der Grund steht im Cronjob und oft genauer in den technischen Meldungen.
- Löschen lassen sich nur eigene Cronjobs und Reste entfernter Plugins. Alles andere ausschalten.
- Rechte: Ressource `config`: `read`, `create`, `update`, `delete`.

## HANDBUCH: Entwicklung und Betrieb
### Änderungen der Admin-API protokollieren
- Jede erfolgreiche schreibende Anfrage steht automatisch im Backend-Protokoll. Plugins müssen nichts tun.
- Eine Route, die nichts ändert, endet auf `.preview`, `.check`, `.analyze` oder `.step`; dann entsteht kein Eintrag. Löschende Routen enden auf `.delete`, `.delete_…` oder `_delete`, `.remove`, `.trash`, `.clear` oder `.revoke`.
- Einzelheiten: `docs/backend/system-info.md`.
