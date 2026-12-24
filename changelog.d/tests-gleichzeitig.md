# Tests gleichzeitig

## CHANGELOG: Geändert
- **CI: Funktionstests laufen in drei Teilen gleichzeitig** (2026-12-24; `.github/workflows/ci.yml`, `.github/scripts/php-lint.sh`, `.github/scripts/deprecation-report.sh`, neu `.github/scripts/background.sh`, `tests/phpunit-parallel.php`, `tests/phpunit-parallel.json`, `tests/Parallel/`): Jeder Teil bekommt eine eigene Kopie des Shops mit eigener Datenbank; das Ergebnis ist nur grün, wenn jeder Test der Testsuite genau einmal gelaufen ist. PHPStan, PHP-CS-Fixer und Unit-Tests laufen daneben, die Syntaxprüfung prüft viele Dateien je PHP-Aufruf. Fünfzehn Testklassen, die Reste anderer Klassen brauchten oder hinterließen, laufen jetzt auch für sich allein.
  *CI: the functional tests run in three parts at the same time, each on its own copy of the shop; faster syntax check.*

## HANDBUCH: Entwicklung und Betrieb
### Tests in mehreren Teilen gleichzeitig
- Aufruf: `php tests/phpunit-parallel.php --parts=3 -- --exclude-group=elasticSearch` (alles nach `--` geht an PHPUnit; weitere Optionen im Kopf der Datei). Braucht einen installierten Shop, `tar`, `mysqldump`, `mysql` und einen Datenbankbenutzer, der `<Datenbank>_part<n>` anlegen darf. Einzelne Tests weiter mit `php tests/phpunit.php --filter …`.
- Jeder Teil hat eine eigene Kopie des Shops, eine eigene Datenbank und einen eigenen Ordner für temporäre Dateien. Danach wird alles wieder gelöscht (`--keep` behält es).
- Die Liste der Testdateien wird in ihrer Reihenfolge in gleich lange Abschnitte geteilt (Laufzeiten in `tests/phpunit-parallel.json`). Neue Dateien laufen automatisch mit. Weichen die Teile in der Dauer stark voneinander ab: `--write-times` schreibt die Zeiten neu.
- Rot wird der Lauf auch, wenn ein Test der Liste (`--list-tests-xml`) fehlt oder doppelt lief oder ein Teil ohne Ergebnis endete (Absturz, `exit`, zu wenig Speicher); genannt wird der Test, der zuletzt lief.
- Testdateien ohne gelistete Tests (ausgenommene Gruppen, aber auch falscher Klassenname oder Klasse ohne Tests) lädt der letzte Teil mit, damit PHPUnit solche Fehler wie im Gesamtlauf meldet.
- Tests dürfen sich nicht auf Reste anderer Testklassen verlassen. Geht es nicht anders, stehen die Dateien mit Grund unter `together` in `tests/phpunit-parallel.json` und laufen im selben Teil.
- CI: PHPStan, PHP-CS-Fixer und Unit-Tests laufen neben den Funktionstests (`.github/scripts/background.sh`); jede Prüfung hat einen eigenen Schritt mit Protokoll und Ergebnis.
