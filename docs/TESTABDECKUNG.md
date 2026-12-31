<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Testabdeckung / Test coverage

Stand: 31.12.2026

*English version below.*

Diese Seite zeigt, welchen Teil des PHP-Kerns die automatischen Tests ausführen, wie wir das messen und wie sich der Wert entwickelt.

## Verlauf

| Datum | Stand | Gesamt | `engine/Nuevo5` | `engine/Shopware` | `engine/Library/Enlight` | Quelle |
| --- | --- | --- | --- | --- | --- | --- |
| 31.12.2026 | [`01bcbc3a`](https://github.com/HQ-GmbH/nuevo5/commit/01bcbc3a) | **77,0 %** (136.456 von 177.264 Anweisungen) | 93,3 % (72.032 von 77.223) | 64,0 % (61.195 von 95.605) | 72,8 % (3.229 von 4.436) | eigene Messung vor dem ersten Lauf in der CI |
| 31.12.2026 | [`3dccec46`](https://github.com/HQ-GmbH/nuevo5/commit/3dccec46) | **76,5 %** (135.598 von 177.236 Anweisungen) | 93,1 % (71.889 von 77.195) | 63,3 % (60.480 von 95.605) | 72,8 % (3.229 von 4.436) | [erster Lauf in der CI](https://github.com/HQ-GmbH/nuevo5/actions/runs/52952011226) |

Maßgeblich ist der Wert aus der CI. Der Unterschied von 0,5 Prozentpunkten liegt fast ganz bei den Konsolenbefehlen (`engine/Shopware/Commands`, `engine/Nuevo5/Commands`), die in der CI weniger mitgezählt werden. Die Ursache ist noch offen.

Neue Zeilen kommen zu jedem Release und bei deutlichen Änderungen dazu, auch wenn der Wert sinkt. Die Einzelwerte jeder Messung stehen in der Zusammenfassung der [Läufe auf GitHub](https://github.com/HQ-GmbH/nuevo5/actions/workflows/coverage.yml).

## Was gezählt wird

- **Der ganze PHP-Kern, auch der Altcode:** `engine/Nuevo5` (neuer Code), `engine/Shopware` (überwiegend aus Shopware 5 übernommen) und `engine/Library/Enlight` (Framework von Shopware 5). Dateien ohne Tests zählen mit 0 % mit.
- **Ausgenommen** sind nur nachträglich installierte Plugins (`engine/Shopware/Plugins/Community` und `engine/Shopware/Plugins/Local`). Die Festlegung steht in [`tests/phpunit.xml.dist`](../tests/phpunit.xml.dist) und [`tests/phpunit_unit.xml.dist`](../tests/phpunit_unit.xml.dist).
- **Nicht enthalten:** JavaScript und Vue, Installer, Updater, Templates, Fremdbibliotheken und die Werkzeuge unter `tools/`. Tests, die einen Suchserver brauchen, laufen bei der Messung nicht mit.

## Wie gemessen wird

Der Workflow [„Testabdeckung“](../.github/workflows/coverage.yml) führt sonntags die Unit- und Funktionstests mit Xdebug aus und fasst die Berichte zusammen. Gezählt sind Anweisungen (Statement Coverage). Von Hand geht es in einem installierten Test-Shop mit `bash .github/scripts/coverage.sh <neuer Ordner>`.

## Was der Wert nicht sagt

Eine ausgeführte Anweisung ist noch keine geprüfte Anweisung. Der Wert zeigt, wo Tests fehlen. Er belegt nicht, dass der Rest fehlerfrei oder sicher ist, und nicht jede Verzweigung ist erfasst.

## Ziel

Mindestens **80 %** des PHP-Kerns, das sind auf dem Stand vom 31.12.2026 rund 6.200 Anweisungen mehr. Die Arbeit daran beginnt nach der Beta 1.0.0. Neue Tests sollen zuerst dort entstehen, wo ein Fehler am meisten schadet, nicht dort, wo sich der Wert am leichtesten heben lässt:

1. Rechteprüfung im Backend und Anmeldung
2. Verschlüsselung gespeicherter Zugangsdaten und Umgang mit Passwörtern
3. Seiten, die ohne Anmeldung erreichbar sind, zum Beispiel das Widerrufsformular
4. Checkout, Belege und E-Rechnung

Danach folgt eine erste Messung für JavaScript und Vue.

---

## English version

This page shows which part of the PHP core is executed by the automated tests, how it is measured and how the value develops. The history is in the table above ("Gesamt" = total).

- **Scope:** the whole PHP core including legacy code: `engine/Nuevo5` (new code), `engine/Shopware` (mostly taken over from Shopware 5) and `engine/Library/Enlight` (framework of Shopware 5). Files without tests count as 0 %. Only plugins installed later are excluded (`engine/Shopware/Plugins/Community` and `engine/Shopware/Plugins/Local`), see `tests/phpunit.xml.dist` and `tests/phpunit_unit.xml.dist`.
- **Not included:** JavaScript and Vue, installer, updater, templates, third-party libraries and the tools in `tools/`. Tests that need a search server are not part of the measurement.
- **Method:** the workflow ["Testabdeckung"](../.github/workflows/coverage.yml) runs the unit and functional tests with Xdebug every Sunday and merges the reports. It counts statements. The first row was measured by us before the first run in the CI; the CI value is authoritative. The difference of 0.5 percentage points is almost entirely in the console commands, the cause is still open. The figures of every measurement are in the summary of the [runs on GitHub](https://github.com/HQ-GmbH/nuevo5/actions/workflows/coverage.yml).
- **Updates:** a new row is added for every release and for significant changes, also if the value drops.
- **Limits:** an executed statement is not a verified statement. The value shows where tests are missing; it does not prove that the rest is free of errors or secure.
- **Goal:** at least **80 %** of the PHP core, about 6,200 more statements as of 31.12.2026. The work starts after the beta 1.0.0, first where an error does the most harm: permission checks in the backend and login; encryption of stored credentials and handling of passwords; pages that can be reached without login, such as the withdrawal form; checkout, documents and e-invoices. A first measurement for JavaScript and Vue follows after that.
