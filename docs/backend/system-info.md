# Modul „Systeminfo, Protokolle, Cronjobs“

Modulname `system-info`. Endpunkte: [`../admin-api/system-info.md`](../admin-api/system-info.md). Ersetzt die Ext-JS-Module `systeminfo` und `log` und das Formular `CronJob` der Grundeinstellungen.

## Aufbau

| Klasse | Aufgabe |
|---|---|
| `Nuevo5\AdminApi\SystemInfo\ServerRequirements` | Prüfungen des klassischen Moduls, Uhren von PHP und Datenbank, JIT |
| `Nuevo5\AdminApi\SystemInfo\FileIntegrity` | Prüfsummen des Veröffentlichungspakets |
| `Nuevo5\AdminApi\SystemInfo\PhpInformation` | feste Auswahl statt `phpinfo()` |
| `Nuevo5\AdminApi\SystemLog\SystemLogFiles` | Liste der erlaubten Protokolldateien |
| `Nuevo5\AdminApi\SystemLog\LogReader`, `LogLine` | Dateien in Stücken lesen, Zeilen zerlegen |
| `Nuevo5\AdminApi\SystemLog\LogRedactor` | personenbezogene Daten und Zugangsdaten unkenntlich machen |
| `Nuevo5\AdminApi\Audit\ChangeLog`, `BackendLog` | Änderungen der Admin-API protokollieren |
| `Nuevo5\AdminApi\Cronjob\CronjobRepository`, `CronjobEvents`, `CronStatus` | Zustand, bekannte Ereignisse, Einrichtung |
| `Nuevo5\AdminApi\Cronjob\CronjobTitles` | Namen der Cronjobs des Shops auf Deutsch und Englisch; neue Cronjobs hier eintragen, die Erklärung in `i18n.ts` |
| `Nuevo5\Components\Cron\CronjobRuns`, `RunTracking` | vermerken, welcher Lauf arbeitet |

## Protokollierung der Admin-API

`AdminApiHandler` ruft nach jeder erfolgreichen schreibenden Anfrage `ChangeLog` auf. Module schreiben keinen eigenen Eintrag.

- Schlüssel des Eintrags: `Admin-API: <Routenname>`. Der Text nennt Methode, Pfad, Nummern und Feldnamen, nie Werte.
- Nicht protokolliert werden Anmeldung, Vorschauen, Prüfungen und die Schritte von Läufen. Maßgeblich ist der Routenname: letzter Teil `preview`, `preview_draft`, `check`, `analyze` oder `step`.
- Schreibt ein Modul einen ausführlicheren Eintrag, steht seine Route in `ChangeLog::OWN_ENTRY`.
- Scheitert das Protokollieren, gelingt die Anfrage trotzdem; der Fehler steht im Systemprotokoll `core`.
- Aufbewahrung: Einstellung `nuevo5BackendLogDays` (Formular `Log`, Standard 30 Tage wie bisher, 0 = nie löschen), angewendet vom Cronjob „Aufräumen“. Ihn bedient das mitgelieferte Plugin `CronRefresh`; ist es nicht installiert, bleiben die Einträge stehen. Von Hand gelöscht wird in beiden Backends über `BackendLogDeletion`: Einträge über Löschungen und Exporte bleiben, jede Löschung hinterlässt einen Eintrag. Einträge über Exporte personenbezogener Daten haben eine eigene Frist (`nuevo5ExportLogDays`, siehe [`list-exports.md`](list-exports.md)). Das Protokoll der Belege liegt in einer eigenen Tabelle mit einer Frist in Jahren (`nuevo5DocumentLogYears`, siehe [`documents.md`](documents.md)).

## Systemprotokolle

- Der Name aus der Anfrage wird nur mit der Liste verglichen und nie Teil eines Pfads. Verknüpfungen (Symlinks) fehlen in der Liste.
- Eine Seite beginnt immer an einem Zeilenanfang. Mitten in einer Zeile ließe sich ein Passwort nicht mehr am Feldnamen erkennen.
- Gesucht wird im angezeigten Text, damit die Suche nichts Unkenntliches verrät.
- Neue Muster gehören in `LogRedactor::PATTERNS`, Feldnamen in `SECRET_NAMES` oder `PERSONAL_NAMES`; dazu ein Fall in `LogRedactorTest`.

## Hängende Cronjobs

Ein Cronjob ohne Endzeit läuft oder hängt. Früher war das nicht zu unterscheiden, und Speichern gab ihn stillschweigend frei.

- Der Cron-Manager hält während eines Laufs die Sperre `cronjob_<id>` (`ShopLock`) und schreibt die Startzeit nach `s_nuevo5_cronjob_runs`. Endet der Prozess, gibt die Datenbank die Sperre frei.
- Sperre belegt: arbeitet, Freigeben ist gesperrt. Sperre frei und Vermerk zur selben Startzeit: beendet, Freigeben ist sicher. Sonst unklar: Freigeben nach Rückfrage.
- Die Hintergrundverarbeitung gibt der Cron-Manager bei sicher beendetem Prozess selbst frei ([`background-runs.md`](background-runs.md), „Hartes Ende“). Für alle anderen Cronjobs entscheidet ein Mensch.
- Ein Cronjob ohne Endzeit, der noch nie gestartet ist, hängt nicht, sondern ist ausgeschaltet, auch wenn `active` 1 ist (wie im klassischen Modul). So liefert der Shop das Löschen von Gastkonten und abgebrochenen Bestellungen aus. Er startet erst nach dem Einschalten.
- Läuft derselbe Cronjob zweimal, löscht der zweite den Vermerk. Danach gilt der Zustand als unklar.
- Der Vermerk darf keinen Cronjob verhindern: Fehler dabei werden übergangen.
- Änderungen nehmen dieselbe Sperre, weil ein Lauf am Ende alle Spalten zurückschreibt. `getNextJob()` liest den Cronjob unmittelbar vor dem Start neu.
- „Beim nächsten Lauf ausführen“ schiebt den Termin um ganze Intervalle zurück. Der Manager addiert sie nach dem Lauf wieder; die Uhrzeit bleibt.

## Cronjobs von Plugins

`CronjobSynchronizer` überträgt `cronjob.xml` beim Installieren und Aktualisieren eines Plugins. Beim Aktualisieren bleiben „Aktiv“ und das Intervall, wie sie gespeichert sind; Name und „Bei Fehler ausschalten“ kommen aus dem Paket.

Der Vorgabewert der vorigen Version steht nirgends, und die neuen Dateien liegen vor dem Update schon an ihrem Platz. Ob der Betreiber das Intervall geändert hat, ist deshalb nicht erkennbar. Ein neuer Vorgabewert gilt nur für neue Installationen und nach dem Deinstallieren und erneuten Installieren. Bekommt ein Cronjob eine andere `action`, ist er ein neuer: Der alte fällt weg, „Aktiv“ und Intervall kommen aus dem Paket. Muss ein Plugin das Intervall bestehender Shops ändern, tut es das in `update()` selbst und prüft dabei auf den alten Vorgabewert.

## Vergleich mit den klassischen Modulen

| Klassisch | Neu |
|---|---|
| Serverkonfiguration, Schreibrechte, Versionen, Bildoptimierung | gleich, dazu JIT und Vorzeichen der Zeitdifferenz |
| Webserver-Selbsttest bei jedem Öffnen | auf Knopfdruck |
| Dateiabgleich zeigt alle Dateien | nur Abweichungen und Zahlen |
| `phpinfo()` vollständig | feste Auswahl |
| Backend-Protokoll lesen und löschen | gleich; Löschen hinterlässt einen Eintrag, dazu Filter und Export |
| Systemprotokolle lesen und herunterladen | gleich, aber unkenntlich gemacht und protokolliert; Filter nach Schwere und Text |
| Protokolldateien nach Kanal filtern | entfällt: Jede Datei gehört zu einem Kanal, er steht in der Dateiauswahl |
| Cronjobs bearbeiten | dazu Zustand, Freigeben mit Prüfung, Ausführen beim nächsten Aufruf, Einrichtungshilfe |

Das unveränderte Original einer Protokolldatei gibt es nur auf dem Server oder im klassischen Modul.

## Bibliotheken und Supportende

`Nuevo5\AdminApi\SystemInfo\LibraryList` liest nur ausgelieferte Dateien:

| Gruppe | Quelle |
|---|---|
| PHP | `sbom/composer.cdx.json`, verglichen mit dem, was Composer installiert hat |
| Neues Backend | `web/admin/THIRD-PARTY-LICENSES.txt`, entsteht beim Bauen |
| fest eingebaut | Tabellen mit den Spalten „Komponente“ und „Lizenz“ in `THIRD-PARTY-NOTICES.md` |

`Nuevo5\AdminApi\SystemInfo\SupportEnd` enthält je Version von PHP, MySQL und MariaDB den letzten Tag mit Sicherheitsupdates des Herstellers und den Stand (`AS_OF`). Vor jedem Release anhand der Angaben der Hersteller durchsehen und `AS_OF` anpassen, auch wenn sich nichts geändert hat. Nach 550 Tagen weist die Systemprüfung darauf hin, dass die Angaben veraltet sein können. Unbekannte Versionen ergeben „keine Angabe“, nie einen Fehler.
