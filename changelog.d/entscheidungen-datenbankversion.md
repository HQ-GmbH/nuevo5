# Mindestversion der Datenbank und Entscheidungen vom 21.12.2026

## CHANGELOG: Geändert
- **Datenbank ab MySQL 8.0 oder MariaDB 10.6** (2026-12-21; `engine/Shopware/Components/Check/Data/System.xml`, `MySQLVersionExtractor.php`, neu `recovery/common/src/DatabaseRequirement.php`, `UnsupportedDatabaseVersionException.php`; geändert `recovery/install/src/DatabaseFactory.php`, `app.php`, `recovery/update/src/app.php`, `Command/UpdateCommand.php`, `Controller/BatchController.php`, `RequirementsController.php`, `DependencyInjection/Container.php`, `recovery/update/templates/checks.php`, Sprachdateien von Installer und Updater, `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Components/Checks/MySQLVersionCheck.php` und Textbausteine, `tools/umstiegs-check/nuevo5-umstiegs-check.php`, `tests/Functional/Traits/MigrationTestTrait.php`; Tests `tests/Unit/Components/Check/MySQLVersionExtractorTest.php`, `MySQLVersionCheckTest.php`, `UmstiegsCheckTest.php`, `recovery/tests/Unit/DatabaseRequirementTest.php`, `DatabaseRequirementWiringTest.php`; Doku `README.md`, `docs/SYSTEMANFORDERUNGEN.md`, `docs/handbuch/umstieg-von-shopware-5.md`, `docs/RELEASE-CHECKLISTE.md`):
  - Vorher MySQL 5.7.0 und MariaDB 10.4.3. **Wer eine ältere Version nutzt, aktualisiert den Datenbank-Server vor dem Update.**
  - Der Installer prüfte bisher nur auf Version 5.5, der Updater gar nicht. Beide lesen die Mindestversion jetzt aus `System.xml` und brechen im Browser und auf der Konsole ab, bevor sie die Datenbank ändern; die Meldung nennt die gefundene und die nötige Version. Nach einem Abbruch des Updaters bleibt der Shop im Wartungsmodus; wie es weitergeht, steht in `docs/SYSTEMANFORDERUNGEN.md`.
  - MariaDB-Versionen mit vorangestelltem `5.5.5-` werden überall richtig ausgewertet, auch ohne die Endung „MariaDB“, ebenso Versionen wie `8.0.mysql_aurora.3.05.2`.
  - Update-Assistent im Backend: Die Prüfung `mysqlversion` vergleicht MariaDB nicht mehr mit einer MySQL-Version. Der Wert darf neben einer Zeichenkette (MySQL) auch `{"mysql": "…", "mariadb": "…"}` sein; ohne Angabe für MariaDB gilt die Mindestversion aus `System.xml`.
  *Minimum database version MySQL 8.0 or MariaDB 10.6 (before: 5.7.0 / 10.4.3). Installer and updater stop on older servers with a clear message before changing the database; MariaDB version strings with the prefix `5.5.5-` are evaluated correctly.*
- **Roadmap: Entscheidungen vom 21.12.2026** (2026-12-21; `docs/ROADMAP.md`, `docs/BACKEND-ARCHITEKTUR.md`, `docs/backend/background-runs.md`): Installer und Updater ohne Slim 2 nach dem Release Candidate; Kriterien für die Ablösung klassischer Module; Belege und Mails bei Massenvorgängen über die Hintergrundläufe; Vue-Inseln in der Storefront; Headless als fester Punkt nach Release 1; KI-Funktionen je Bereich mit eigenem Schalter.
  *Roadmap: decisions of 21 December 2026.*
- **Hinweis zu Bildern von fremden Hosts in PDF-Belegen** (2026-12-21; `docs/handbuch/umstieg-von-shopware-5.md`, `docs/RELEASE-CHECKLISTE.md`): Solche Bilder brauchen einen Eintrag in `pdf.allowedRemoteHosts` (`config.php`); das steht jetzt in der Anleitung zum Umstieg und gehört in die Release-Hinweise.
  *Note for operators: images on foreign hosts in PDF documents need an entry in `pdf.allowedRemoteHosts`.*

## FEATURELISTE: Installer
<!-- ersetzt: Systemprüfung verlangt MariaDB ab 10.4.3 -->
| Systemprüfung verlangt MySQL ab 8.0 oder MariaDB ab 10.6; gilt für Installer und Updater (Abbruch mit verständlicher Meldung), Systeminfo und Umstiegs-Check. Alle Anforderungen auf einer Seite: [`docs/SYSTEMANFORDERUNGEN.md`](docs/SYSTEMANFORDERUNGEN.md) | umgesetzt | Betreiber | 2026-12-21 | [Systemanforderungen](docs/SYSTEMANFORDERUNGEN.md) |

## FEATURELISTE: Geplant
<!-- ersetzt: KI-Schnittstelle (anbieterunabhängig -->
| KI-Schnittstelle (anbieterunabhängig, standardmäßig aus, Anbieter als Plugins), für Artikeldaten und nach Aktivierung für Bestellungen, Kunden und weitere Bereiche; Schalter je Bereich, Protokoll der übertragenen Daten, an Backend-Rechte gebunden; siehe `docs/ROADMAP.md` Phase K | geplant | Betreiber, Plugin-Anbieter | 2026-12-11 | – |
| Headless nach Release 1: eigene Oberflächen über die Store-API, siehe `docs/ROADMAP.md` Phase F | geplant | Betreiber, Plugin-Anbieter, Entwicklung | 2026-12-21 | – |
