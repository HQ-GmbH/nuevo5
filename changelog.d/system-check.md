# Systemprüfung

## CHANGELOG: Hinzugefügt
- **Systemprüfung im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/SystemCheck/`, `engine/Nuevo5/AdminApi/Controller/SystemCheckController.php`, `CronAlertController.php`, `engine/Nuevo5/Commands/CronCheckCommand.php`, `admin-app/src/features/system-check/`, Migrationen 3209 und 3210; geändert `engine/Nuevo5/AdminApi/Audit/ChangeLog.php`, `engine/Shopware/Components/Console/Application.php`, `admin-app/src/views/HomeView.vue`, `admin-app/src/features/system-info/`, `admin-app/src/features/users-roles/i18nPrivileges.ts`): Ampel mit Prüfungen für Server, Sicherheit, Shopdaten und Cronjobs, Erklärung und Verweis je Fund, „gewollt“ mit Begründung und Ablauf. E-Mail-Warnung bei stehenden Cronjobs (ab Werk aus), Befehl `nuevo5:cron:check`, Endpunkt für Überwachungsdienste. Rechte `systeminfo`: `security`, `update`, `heartbeat`.
  *New backend: system check with traffic light, checks for server, security, shop data and cron jobs, e-mail warning, console command and heartbeat endpoint.*

## CHANGELOG: Geändert
- **Test der gesperrten Pfade verlangt ein eigenes Recht** (2026-12-22; `engine/Nuevo5/AdminApi/Controller/SystemInfoController.php`, `admin-app/src/features/system-info/ServerTab.vue`): `POST /v1/system/webserver/check` braucht `systeminfo` / `security` statt `read`, weil das Ergebnis Schwachstellen nennt. Rollen ohne Vollzugriff brauchen das neue Recht.
  *The test of blocked paths needs its own privilege.*

## CHANGELOG: Behoben
- **Cronjobs zeigten nach einem erfolgreichen Lauf den alten Fehler** (2026-12-22; `engine/Library/Enlight/Components/Cron/Manager.php`): Ein erfolgreicher Lauf leert den Fehlertext.
  *A successful run of a cron job clears the error of an earlier one.*
- **Serverprüfung verglich einige Werte falsch** (2026-12-22; `engine/Shopware/Components/Check/Requirements.php`): Angaben wie `1G` und der Sollwert 0 werden richtig verglichen, `memory_limit = -1` gilt als unbegrenzt.
  *Server requirements: sizes such as 1G, a required value of 0 and an unlimited memory limit are compared correctly.*

## FEATURELISTE: Backend
| Systemprüfung im neuen Backend: Ampel für Server, Sicherheit, Shopdaten und Cronjobs mit Erklärung je Fund, „gewollt“ mit Begründung und Ablauf, nächtlicher Lauf | umgesetzt | Betreiber | 2026-12-22 | [Systemprüfung](docs/handbuch/STICHPUNKTE.md#systemprüfung) |
| E-Mail-Warnung bei stehenden Cronjobs (ab Werk aus), Befehl `nuevo5:cron:check`, Adresse für Überwachungsdienste | umgesetzt | Betreiber | 2026-12-22 | [Warnung bei stehenden Cronjobs](docs/handbuch/STICHPUNKTE.md#warnung-bei-stehenden-cronjobs) |

## HANDBUCH: Betreiberinnen und Betreiber
### Systemprüfung
- Was: zeigt, was im Shop Aufmerksamkeit braucht, und was zu tun ist. Wo: „Einstellungen“ > „Systemprüfung“.
- Vier Bereiche: Server, Sicherheit, Shopdaten, Cronjobs. Rot zuerst beheben, Gelb ansehen, Hinweise sind freiwillig.
- Server und Sicherheit prüft die Seite beim Öffnen, Shopdaten jede Nacht und auf Knopfdruck.
- „Ansehen“ listet die Funde mit Verweis zum Artikel, Kunden usw.
- Etwas ist Absicht: auswählen, Grund angeben, „als gewollt kennzeichnen“. Es zählt nicht mehr mit und lässt sich aufheben. Sicherheitshinweise kommen nach höchstens 180 Tagen wieder.
- Zuerst „Zuordnung zu Kategorien“ reparieren; davon hängen „Artikel ohne Kategorie“ und „Leere Kategorien“ ab.
- Die Startseite weist nur auf Fehler, stehende Cronjobs und einen Shop im Wartungsmodus hin.
- Rechte: Ressource `systeminfo`: `read`, `security` (Einzelheiten der Sicherheit), `update` (als gewollt kennzeichnen). Shopdaten zusätzlich mit dem Leserecht des Bereichs.

### Warnung bei stehenden Cronjobs
- Was: E-Mail, wenn Cronjobs stehen, hängen oder scheitern. Ab Werk aus. Wo: „Systemprüfung“ > „Cronjobs“.
- Einschalten: Empfänger eintragen, Schalter an, speichern. Vorher geht eine Bestätigung hinaus; kommt sie nicht durch, wird nichts gespeichert.
- Höchstens eine E-Mail pro Stunde, bis zu drei Erinnerungen, dann eine Entwarnung.
- Der Shop selbst merkt nicht, wenn der Server die Cronjobs gar nicht mehr aufruft. Dafür die angezeigte Zeile zusätzlich in die Crontab eintragen.
- Steht der ganze Server, hilft nur eine Überwachung von außen: Zugangsschlüssel mit einer Rolle anlegen, die nur `systeminfo` / `heartbeat` hat, und die angezeigte Adresse abfragen lassen.
- Kopie des Shops mit anderer Domain: Die Warnung ruht, bis jemand neu speichert.
- Rechte: Ressource `config`: `read`, `update`.

## HANDBUCH: Entwicklung und Betrieb
### Systemprüfung erweitern
- Prüfungen liegen in `engine/Nuevo5/AdminApi/SystemCheck/Check/`. Aufbau, Regeln und Messwerte: `docs/backend/system-check.md`.
- Prüfungen von Plugins sind vorbereitet, der Vertrag ist aber noch nicht freigegeben.
- `bin/console nuevo5:cron:check` eignet sich für eigene Überwachung: Rückgabe 0, 1 oder 2.
