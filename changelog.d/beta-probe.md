# Probe der ersten Testversion

## CHANGELOG: Hinzugefügt
- **Schnellstart und Kurzanleitung im Paket** (2026-12-31; neu `docs/SCHNELLSTART.md`, `INSTALL.md`; `README.md`, `docs/BETA.md`, `docs/BETA.en.md`, `docs/handbuch/umstieg-von-shopware-5.md`, `docs/handbuch/umstieg-von-shopware-5.en.md`): vom Quellcode zum Testshop, deutsch und englisch. Die Pakete enthalten eine kurze Anleitung für Installation, Umstieg und Update. Die Anleitungen zur Testversion und zum Umstieg nennen Prüfsummen für Windows und macOS, den Weg auf der Konsole, erste Schritte, Nummernkreise und PDF-Belege nach dem Rückweg.
  *New quick start and short installation guide in the packages; clearer guides for the test version and the migration.*
- **Updater lehnt ältere Pakete ab** (2026-12-31; neu `recovery/update/src/DowngradeCheck.php`; `recovery/update/`): Gehört die Datenbank zu einer neueren Version als das Paket, stoppt der Updater vor der ersten Änderung und verweist auf die Sicherung.
  *The updater refuses a package that is older than the database.*
- **Umstiegs-Check nennt eigene Zeilen in der `.htaccess`** (2026-12-31; `tools/umstiegs-check/nuevo5-umstiegs-check.php`, `docs/umstieg-rueckmeldung.md`): Der Updater ersetzt den Abschnitt zwischen den Markierungen; der Check zeigt vorher, was darin abweicht.
  *The migration check names your own lines in the section of .htaccess that the updater replaces.*

## CHANGELOG: Geändert
- **Installer auf der Konsole** (2026-12-31; `recovery/install/src/Command/InstallCommand.php`, `recovery/common/src/IOHelper.php`): prüft Voraussetzungen und alle Angaben, bevor er etwas ändert, und nennt am Ende die Adressen von Shop und Backend. Enthält die Datenbank schon einen Shop, bricht er ohne Dialog ab; `--no-skip-import` ersetzt die Daten ausdrücklich. Die Frage nach einer kommerziellen Shopware-Edition samt Lizenzschlüssel entfällt.
  *Console installer: checks requirements and all values first, never overwrites an existing shop without being told to, and no longer asks for a commercial Shopware edition.*
- **Installer im Browser** (2026-12-31; `recovery/install/`, `engine/Shopware/Components/Check/Data/System.xml`): Fehlende PHP-Erweiterungen, ohne die der Shop nicht läuft, stoppen die Installation; Werte unter der Empfehlung stehen offen als Warnung da. Fehler der Datenbankverbindung sind übersetzt, die Vorauswahl von Sprache und Währung stimmt, E-Mail-Felder sind nicht mehr mit fremden Adressen gefüllt, und am Ende führt ein Knopf ins neue Backend.
  *Web installer: missing PHP extensions stop the installation, warnings are visible, database errors are translated, and the last page links to the new backend.*
- **Pakete** (2026-12-31; `build/update/package.sh`, `build/update/README.md`, `.gitattributes`): Der Bau verlangt die Node.js-Version des Projekts, legt Stückliste und Lizenztexte daneben und lässt Prüfdateien der Bibliotheken weg.
  *Package build: requires the Node.js version of the project and adds the bill of materials and the licence texts.*

## CHANGELOG: Behoben
- **Paket für neue Shops ohne `.htaccess` und `config.php`** (2026-12-31; `build/update/package.sh`): Beide Dateien fehlten; Startseite und Installation gingen damit unter Apache nicht. Das Paket für Umstieg und Update enthält sie weiter nicht.
  *The package for new shops lacked .htaccess and config.php.*
- **Suche in kleinen Shops** (2026-12-31; `engine/Shopware/Bundle/SearchBundleDBAL/SearchTerm/SearchIndexer.php`, `CacheKeywordFinder.php`): Wörter, die in fast allen Artikeln stehen, fallen erst ab mehr als 50 Treffern aus dem Suchindex. Vorher fand ein Shop mit einem einzigen Artikel nichts. Suchen ohne Treffer werden nicht mehr zwischengespeichert.
  *Search in small shops: common words are only removed from the index above 50 matches, and empty results are no longer cached.*
- **Steuersatz neuer Artikel** (2026-12-31; `admin-app/src/features/articles/`): Vorausgewählt ist der höchste statt des niedrigsten Satzes.
  *New articles preselect the highest tax rate instead of the lowest.*
- **Klassischer Einrichtungsassistent** (2026-12-31; `engine/Shopware/Controllers/Backend/FirstRunWizard.php`): Logo und Farben gelten für das Theme des Shops statt immer für „Responsive“.
  *The classic setup wizard saves logo and colours for the theme of the shop.*
- **Umstiegs-Assistent** (2026-12-31; `tools/umstieg/nuevo5-umstieg.php`): Hilfe geht auch ohne Shop, ein falsches Verzeichnis wird benannt, „anders“ im Zahlenvergleich ist erklärt. Der Rückweg weist auf Nummernkreise und übrige PDF-Belege hin; die Rückmeldung nennt die PHP-Version des Updaters.
  *Migration assistant: clearer messages, and the way back points out number ranges and remaining PDF documents.*
- **Englische Bestellbestätigung** (2026-12-31; `recovery/install/data/sql/en.sql`): Ort und Land der Rechnungsadresse stehen in neuen Shops in eigenen Zeilen.
  *English order confirmation: city and country of the billing address are on separate lines in new shops.*
