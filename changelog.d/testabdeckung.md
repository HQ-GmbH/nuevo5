# Testabdeckung

## CHANGELOG: Hinzugefügt
- **Testabdeckung wöchentlich messen** (2026-12-31; neu `.github/workflows/coverage.yml`, `.github/scripts/coverage.sh`, `.github/scripts/coverage-report.php`; `tests/phpunit.xml.dist`, `tests/phpunit_unit.xml.dist`, `README.md`): Ein eigener Lauf der CI misst sonntags, welche Anweisungen des PHP-Kerns die Tests ausführen. Erste Messung: 77 %, bei den neuen Teilen von nuevo5 93 %.
  *The CI measures weekly which statements of the PHP core the tests execute. First result: 77 %, 93 % for the new parts of nuevo5.*

## HANDBUCH: Entwicklung und Betrieb
### Testabdeckung
- Was: Der Workflow „Testabdeckung“ (`.github/workflows/coverage.yml`) misst sonntags und von Hand mit Xdebug, welche Anweisungen des PHP-Kerns (`engine/Nuevo5`, `engine/Shopware`, `engine/Library/Enlight`) die Unit- und Funktionstests ausführen. Er läuft getrennt von den Pull Requests.
- Ergebnis: Tabelle nach Bereichen in der Zusammenfassung des Laufs. Es gibt keinen Mindestwert. Der Lauf schlägt fehl, wenn ein Bericht fehlt; ob die Tests bestehen, prüft die CI.
- Grenzen: Gezählt sind Anweisungen, nicht jede Verzweigung. JavaScript, Vue, Installer, Updater und die Werkzeuge unter `tools/` sind nicht enthalten.
- Erste Messung am 31.12.2026: 77 % gesamt, `engine/Nuevo5` 93 %, `engine/Shopware` 64 %, `engine/Library/Enlight` 73 %.
- Von Hand: `bash .github/scripts/coverage.sh <neuer Ordner>` in einem installierten Shop (`make init`), PHP mit Xdebug.
- Fundstellen: `.github/scripts/coverage.sh`, `.github/scripts/coverage-report.php`.
