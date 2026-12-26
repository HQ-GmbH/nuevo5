# Modul „Prüfbericht zum Umstieg“

Modulname `migration-report`. Endpunkte: [`../admin-api/migration-report.md`](../admin-api/migration-report.md). Die Seite `/migration-report` beantwortet nach dem Umstieg von Shopware 5 die Fragen des Betreibers: Ist der Shop erreichbar? Kann man bestellen? Sind die Themes kompiliert? Welche Plugins sind abgeschaltet? Sind alle Daten da? Was ist offen? Der Umstiegs-Assistent (`tools/umstieg/`) führt am Ende hierher; außerdem steht die Seite in der Suche und in der [Einrichtung](./setup-checklist.md) unter „Weitere Seiten“.

## Grundsätze

- Die Seite liest nur. Was sie braucht, steht in den Daten des Shops und in `files/backup/nuevo5-umstieg-…/stand.json`, der Datei des Assistenten. Gelesen wird die jüngste, deren Umstieg bis zum Updater kam; ein abgebrochener Umstieg zählt nicht.
- Ohne Assistenten oder nach dem Löschen der Sicherung bleibt der Bericht brauchbar: Erreichbarkeit, Bestellung, Themes, inaktive Plugins und liegengebliebene Dateien.
- Die Kennzahlen in `KeyFigures` sind dieselben wie im Assistenten (`Figures`). `MigrationReportTest` vergleicht beide Listen.
- „Bestellung möglich“ heißt: Ein aktiver Artikel, eine aktive Versandart und eine aktive Zahlungsart sind da, und keine aktive Zahlungsart gehört zu einem abgeschalteten Plugin. Ob eine Zahlung durchgeht, zeigt nur eine Testbestellung; der Bericht sagt das und nennt Bestellungen seit dem Umstieg. Preise, Länder und Steuern prüft die [Systemprüfung](./system-check.md).
- Die Startseiten ruft der Server mit `PageRequests` auf, wie beim Aufwärmen der Seiten: nur eigene Hosts, mit Zeitgrenzen. Das ist eine eigene Anfrage, damit der Bericht nicht darauf wartet. Der erste Aufruf kompiliert ein Theme, deshalb wird danach geschaut, ob die Dateien da sind.
- Der Verzeichnisname einer Sicherung ist zufällig, weil manche Server `.htaccess` nicht beachten. Die Admin-API gibt ihn nur gekürzt aus.
