# Umstieg von Shopware 5

## CHANGELOG: Hinzugefügt
- **Umstiegs-Check: Kerndateien, Lizenzen und Plugin-Regeln** (2026-12-26; `tools/umstiegs-check/nuevo5-umstiegs-check.php`, neu `build/umstiegs-check/generate.php`, `engine/Nuevo5/PluginMigration/Rule/CheckRules.php`): Der Check nennt geänderte, fehlende und zusätzliche Kerndateien gegenüber Shopware 5.7.20, zeigt je Plugin die Lizenz und beurteilt es mit den Regeln des Werkzeugs „Plugin anpassen“, soweit das in einer Datei ohne Netz geht.
  *Migration check: names changed core files, shows the licence of each plugin and applies the shared plugin rules offline.*
- **Umstiegs-Assistent** (2026-12-26; neu `tools/umstieg/nuevo5-umstieg.php`, `tests/Unit/Tools/UmstiegsAssistentTest.php`): Stellt einen Shop mit Shopware 5.7 im Browser oder auf der Konsole auf nuevo5 um. Er nimmt nur Shopware 5.7.20 an, prüft den Shop, schließt ihn, sichert Dateien und Datenbank und liest die Sicherung zur Kontrolle, schaltet unpassende Plugins samt ihren Zahlungsarten ab, entpackt das Paket und übergibt an den Updater. Nach einem Abbruch macht er weiter, er spielt auf Wunsch den alten Stand zurück, nachdem er die Sicherung noch einmal geprüft hat, und zeigt der Shop danach Fehler, schaltet er alle übrigen Plugins auf einmal ab. Eine Datei, ohne Netzaufrufe und ohne JavaScript.
  *Migration assistant for the browser and the console: check, backup, change, resume after an interruption, and way back.*
- **Prüfbericht zum Umstieg im neuen Backend** (2026-12-26; neu `engine/Nuevo5/AdminApi/Migration`, `admin-app/src/features/migration-report`, `GET /v1/migration-report`, `POST /v1/migration-report/shops/check`): Shops erreichbar, Bestellung möglich, Themes kompiliert, abgeschaltete Plugins mit Gründen, Zahlen vorher und nachher, geänderte Kerndateien und offene Punkte.
  *Migration report in the new backend: shops, orders, themes, plugins switched off, figures before and after, open points.*
- **Paket bauen** (2026-12-26; neu `build/update/package.sh`): Baut aus einem Commit das Paket für Umstieg und Updates samt Assistent, Umstiegs-Check und Prüfsummen, auch ohne Netz.
  *Script that builds the package for migration and updates.*

## CHANGELOG: Geändert
- **Umstiegsanleitung neu geschrieben** (2026-12-26; `docs/handbuch/umstieg-von-shopware-5.md`): führt durch den Assistenten im Browser und auf der Konsole, dazu Testkopie, Rückweg und Hilfe bei Abbrüchen. Der Weg von Hand steht am Ende.
  *Migration guide rewritten around the assistant.*
- **Updater: Abschluss verständlicher** (2026-12-26; `recovery/update/templates/cleanup.php`, `recovery/update/templates/done.php`): Eine lange Liste zu löschender Dateien ist eingeklappt, und die letzte Seite sagt, dass erst „Zum Backend“ oder „Zum Shop“ den Shop wieder öffnet.
  *Updater: long file lists are collapsed, and the last page says that the shop only opens with one of its two buttons.*

## CHANGELOG: Behoben
- **Updater: zweites Update im selben Browser** (2026-12-26; neu `recovery/update/src/UpdateRun.php`, `recovery/update/src/app.php`): Wer nach „Aufräumen“ zum alten Stand zurückging und im selben Browser neu begann, landete sofort wieder bei „Aufräumen“. Neue Dateien und Migrationen wurden übersprungen. Der Updater erkennt jetzt einen neuen Lauf.
  *Updater: a second run in the same browser no longer skips the new files and the migrations.*
- **Migrationen: Fortsetzen nach hartem Abbruch** (2026-12-26; `engine/Shopware/Components/Migrations/Manager.php`): Endete PHP mitten in einer Migration, scheiterte „Updater fortsetzen“ an einer Spalte, die schon angelegt war. Beim Fortsetzen gilt eine einzelne Anweisung als erledigt, wenn Tabelle, Spalte oder Index schon da sind.
  *Migrations: an interrupted migration goes on if the table, column or index was already created.*

## FEATURELISTE: Umstieg von Shopware 5
| Umstiegs-Assistent `nuevo5-umstieg.php` im Browser und auf der Konsole: Prüfung, geprüfte Sicherung von Dateien und Datenbank, unpassende Plugins abschalten, Umstieg, Fortsetzen nach Abbruch, Rückweg zum alten Stand | fertig (Vorabversion) | Betreiber | 2026-12-26 | [Anleitung](docs/handbuch/umstieg-von-shopware-5.md) |
| Prüfbericht zum Umstieg im neuen Backend: Erreichbarkeit, Bestellung, Themes, abgeschaltete Plugins, Zahlen vorher und nachher, offene Punkte | fertig (Vorabversion) | Betreiber | 2026-12-26 | [Modul](docs/backend/migration-report.md) |
| Umstiegs-Check: Vergleich der Kerndateien mit Prüfsummen von 5.7.20, Lizenz je Plugin, Regeln des Werkzeugs „Plugin anpassen“ | fertig (Vorabversion) | Betreiber | 2026-12-26 | [Anleitung](docs/handbuch/umstieg-von-shopware-5.md#5-shop-prüfen) |

## FEATURELISTE: Geplant
<!-- ersetzt: Umstieg von Shopware 5.7 in jeder Version, von Betreibern selbst durchführbar: -->
| Umstieg von Shopware 5.7 in jeder Version, von Betreibern selbst durchführbar: Prüfung vorab, Sicherung, Assistent im Browser und Konsole, Prüfbericht, Anleitung; vor jedem Release getestet, siehe `docs/ROADMAP.md` (Grundsatz). Werkzeuge und Anleitung stehen seit 26.12.2026, das Paket gibt es mit dem ersten Release | in Arbeit | Betreiber | 2026-12-12 | [Umstieg von Shopware 5](docs/handbuch/STICHPUNKTE.md#umstieg-von-shopware-5) |

## HANDBUCH: Betreiberinnen und Betreiber
### Umstiegs-Assistent
- Was: führt von Shopware 5.7.20 zu nuevo5 und auf Wunsch zurück. `nuevo5-umstieg.php` und `nuevo5-<Version>.zip` in das Hauptverzeichnis des Shops legen, im Browser öffnen oder `php nuevo5-umstieg.php hilfe`. Anleitung: [`umstieg-von-shopware-5.md`](./umstieg-von-shopware-5.md).
- Zugang im Browser nur mit dem Code aus `nuevo5-umstieg-code.php`, die der Assistent anlegt.
- Sicherung: `files/backup/nuevo5-umstieg-…`, übliche Formate (`tar.gz`, `sql.gz`). Sie enthält Kundendaten. `media/` und `files/` nur auf Wunsch, der Umstieg ändert sie nicht.
- Zeigt der Shop nach dem Umstieg nur Fehler: im Assistenten „Alle Plugins abschalten“, Konsole `php nuevo5-umstieg.php plugins-aus`.
- Danach: Prüfbericht im neuen Backend unter `/admin/migration-report`, dann Assistent und Paket löschen.

## HANDBUCH: Entwicklung und Betrieb
### Umstiegs-Assistent und Paket
- Der Assistent läuft mit PHP 7.4 bis 8.5, ohne Code des Shops, in kurzen Stücken; der Stand steht in `stand.json` bei der Sicherung. Den liest auch der Prüfbericht (`Nuevo5\AdminApi\Migration`).
- Die Kennzahlen stehen im Assistenten (`Figures`) und in `KeyFigures`; `UmstiegsAssistentTest` vergleicht beide und die Regeln für den Inhalt des Pakets.
- `build/umstiegs-check/generate.php` schreibt Regeln, Dienste und Prüfsummen an das Ende des Umstiegs-Checks; `build/update/package.sh` baut das Paket ([Anleitung](../../build/update/README.md)).
