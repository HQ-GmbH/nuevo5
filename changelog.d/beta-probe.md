# Probe der ersten Testversion

## CHANGELOG: Hinzugefügt
- **Schnellstart und Kurzanleitung im Paket** (2026-12-31; neu `docs/SCHNELLSTART.md`, `INSTALL.md`; `README.md`, `docs/BETA.md`, `docs/BETA.en.md`, `docs/handbuch/umstieg-von-shopware-5.md`, `docs/handbuch/umstieg-von-shopware-5.en.md`): vom Quellcode zum Testshop, deutsch und englisch. Die Pakete enthalten eine kurze Anleitung für Installation, Umstieg und Update. Die Anleitungen zur Testversion und zum Umstieg nennen Prüfsummen für Windows und macOS, den Weg auf der Konsole, erste Schritte, Nummernkreise und PDF-Belege nach dem Rückweg.
  *New quick start and short installation guide in the packages; clearer guides for the test version and the migration.*
- **Updater lehnt ältere Pakete ab** (2026-12-31; neu `recovery/update/src/DowngradeCheck.php`; `recovery/update/`): Gehört die Datenbank zu einer neueren Version als das Paket, stoppt der Updater vor der ersten Änderung und verweist auf die Sicherung.
  *The updater refuses a package that is older than the database.*
- **Umstiegs-Check nennt eigene Zeilen in der `.htaccess`** (2026-12-31; `tools/umstiegs-check/nuevo5-umstiegs-check.php`, `docs/umstieg-rueckmeldung.md`): Der Updater ersetzt den Abschnitt zwischen den Markierungen; der Check zeigt vorher, was darin abweicht.
  *The migration check names your own lines in the section of .htaccess that the updater replaces.*

## CHANGELOG: Geändert
- **Installer auf der Konsole** (2026-12-31; `recovery/install/src/Command/InstallCommand.php`, `recovery/common/src/IOHelper.php`): prüft Voraussetzungen und alle Angaben, bevor er etwas ändert, und nennt am Ende die Adressen von Shop und Backend. Die Frage nach einer kommerziellen Shopware-Edition samt Lizenzschlüssel entfällt.
  *Console installer: checks requirements and all values first and no longer asks for a commercial Shopware edition.*
- **Installer im Browser** (2026-12-31; `recovery/install/`, `engine/Shopware/Components/Check/Data/System.xml`): Fehlende PHP-Erweiterungen, ohne die der Shop nicht läuft, stoppen die Installation; Werte unter der Empfehlung stehen offen als Warnung da. Fehler der Datenbankverbindung sind übersetzt, die Vorauswahl von Sprache und Währung stimmt, E-Mail-Felder sind nicht mehr mit fremden Adressen gefüllt, und am Ende führt ein Knopf ins neue Backend.
  *Web installer: missing PHP extensions stop the installation, warnings are visible, database errors are translated, and the last page links to the new backend.*
- **Der Installer ersetzt nie einen vorhandenen Shop** (2026-12-31; `recovery/install/`, neu `recovery/install/src/Service/ImportProgress.php`): Enthält die Datenbank schon Tabellen eines Shops, bricht er vor jeder Änderung ab, auf der Konsole und im Browser. `--no-skip-import` wirkt nicht mehr. Vorher zerstörte die Option den Shop und brach dann ab. Eine unterbrochene Installation im Browser geht in derselben Sitzung weiter.
  *The installer never replaces an existing shop, on the console and in the browser. The option --no-skip-import has no effect any more.*
- **Cronjobs in neuen Shops** (2026-12-31; `engine/Nuevo5/AdminApi/Cronjob/`, `engine/Nuevo5/AdminApi/SystemCheck/`, `engine/Nuevo5/AdminApi/Setup/SetupItems.php`, `admin-app/`): Hat der Server die Cronjobs noch nie aufgerufen, zeigt das neue Backend einen ruhigen Hinweis mit dem Weg zur Anleitung statt „Die Cronjobs stehen“. Mitgelieferte Startzeiten von 2010 gelten nicht mehr als letzter Lauf. Echte Ausfälle bleiben Fehler.
  *New shops get a calm hint to set up the cron jobs instead of an error; delivered start times of 2010 no longer count as a run.*
- **Englischer Bestellknopf „Buy now“** (2026-12-31; `snippets/frontend/checkout/confirm.ini`): statt „Send order“, damit die Zahlungspflicht erkennbar ist. Selbst geänderte Textbausteine bleiben.
  *English order button "Buy now" instead of "Send order"; changed snippets stay.*
- **Bankverbindung in der Bestellbestätigung** (2026-12-31; neu `_sql/migrations/3380-order-mail-bank-account.php`; `recovery/install/data/sql/en.sql`, `engine/Nuevo5/AdminApi/Setup/SetupItems.php`): Neue Shops nennen bei Vorkasse die Bankverbindung aus den Stammdaten statt „Konto: ###“, ohne Angabe nichts. Bestehende Shops behalten ihre Vorlage; die Einrichtungsliste meldet dort die Platzhalter.
  *Order confirmation for prepayment: new shops use the bank account of the basic settings instead of "###"; the setup checklist reports the placeholder in existing shops.*
- **Texte zu Testversionen** (2026-12-31; `README.md`, `SECURITY.md`, `docs/`): sagen einheitlich, dass es noch keine stabile Version gibt und wo Testversionen stehen; die Angaben zu PHP 8.3 bis 8.5 widersprechen sich nicht mehr.
  *Documents state consistently that there is no stable version yet and where test versions are listed.*
- **Pakete** (2026-12-31; `build/update/package.sh`, `build/update/README.md`, `.gitattributes`): Der Bau verlangt die Node.js-Version des Projekts, legt Stückliste und Lizenztexte daneben und lässt Prüfdateien der Bibliotheken weg.
  *Package build: requires the Node.js version of the project and adds the bill of materials and the licence texts.*

## CHANGELOG: Behoben
- **Installation mit `--shop-path=/`** (2026-12-31; `recovery/install/src/Command/InstallCommand.php`): führte zu Adressen mit doppeltem Schrägstrich.
  *Console installer: --shop-path=/ no longer leads to addresses with a double slash.*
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

- **Neue Artikel sofort in der Suche** (2026-12-31; neu `engine/Nuevo5/Components/Search/`, `SearchIndexUpkeep.php`, Migration 3381; `SearchIndexer.php`, `SearchTermQueryBuilder.php`, `CacheKeywordFinder.php`, `RebuildIndex/Bootstrap.php`, `Widgets/Listing.php`): Mit der Vorgabe „Sofort“ fehlten neue und geänderte Artikel bis zu 24 Stunden. Jetzt liest die Suche in der Datenbank nur die geänderten Datensätze neu. Den ganzen Neuaufbau großer Shops macht die Hintergrundverarbeitung.
  *New and changed products are found right after saving; only the changed records are read again. Large shops rebuild the whole index in the background.*
- **Installer nach geleerter Datenbank** (2026-12-31; `recovery/install/src/Service/ImportProgress.php`, `app.php`): beginnt wieder von vorn, auch wenn er schon weiter war. Die Sitzung hält auf dem Server so lange wie das Cookie, zwei Stunden.
  *The installer starts again if the database has been emptied, and keeps its session for two hours.*
- **Bankverbindung im Mailfuß neuer Shops** (2026-12-31; Migration 3382, `recovery/install/data/sql/en.sql`): steht dort nur, wenn sie eingetragen ist, wirkt ohne Leeren des Caches und steht bei Vorkasse nicht doppelt in der Bestellbestätigung. Neue englische Shops haben jetzt einen englischen Mailfuß.
  *New shops: the mail footer names the bank account only if there is one, without clearing the cache and not twice for prepayment. New English shops have an English footer.*
- **Texte** (2026-12-31; `tools/umstieg/nuevo5-umstieg.php`, `README.md`, `docs/ROADMAP.md`): Einzahl in der Meldung nach dem Rückweg, Stand der Abhängigkeiten wie in `SECURITY.md`.
  *Texts: singular in the message after going back, state of the dependencies as in SECURITY.md.*

## HANDBUCH: Betreiberinnen und Betreiber
### Suche ohne Suchserver
- Vorgabe „Sofort nach jeder Änderung“: Neue, geänderte, aktivierte, deaktivierte und gelöschte Artikel stimmen in der Suche gleich nach dem Speichern. Nach großen Importen dauert es kurz, bis alles auffindbar ist; mit eingerichteten Cronjobs läuft das im Hintergrund.
- Wo: „Einstellungen“ > „Performance“ > Suche. Nach dem Wechsel von „Nur per Cronjob“ oder „Nur von Hand“ auf „Sofort“ den Suchindex einmal unter „Wartungsläufe“ neu aufbauen.
- Skripte, die Artikel direkt in die Datenbank schreiben: Die Suche zeigt das erst nach dem nächsten Neuaufbau (täglich oder von Hand).

### Cronjobs
- Neuer Shop: Solange der Server die Cronjobs noch nie aufgerufen hat, zeigen Startseite, Systemprüfung und Einrichtung einen blauen Hinweis „noch nicht eingerichtet“ mit dem Weg zur Anleitung. „Die Cronjobs stehen“ erscheint erst, wenn schon einmal welche liefen.

### Einrichtung des Shops
- Zahlung: Ist Vorkasse aktiv, erinnert die Liste an die Bankverbindung in den Stammdaten. In älteren Shops meldet sie außerdem „###“ in der Bestellbestätigung (E-Mail-Vorlage `sORDER`, auch in Übersetzungen); das musst du selbst ersetzen.

### Installer ersetzt keinen Shop
- Was: Enthält die Datenbank schon Tabellen eines Shops, bricht der Installer vor jeder Änderung ab. Nimm eine leere Datenbank.
- Gilt im Browser und auf der Konsole; die frühere Option `--no-skip-import` wirkt nicht mehr.
- Unterbrochene Installation im Browser: in derselben Sitzung weitermachen. Sonst die Datenbank leeren und neu beginnen.

### Backend-Update abgeschaltet
<!-- ersetzt -->
- Was: Das Update über das Backend (Plugin SwagUpdate) ist standardmäßig aus. Es hätte das Paket der shopware AG eingespielt und die Änderungen dieses Projekts überschrieben. Bei `update.enabled = false` sendet `UpdateCheck` keine Anfrage und bietet kein Update an.
- Wo: Konfigurationsschlüssel `update.enabled` (Standard `false`), `update.url` (Standard `null`), `update.draft` (`false`), `update.prerelease` (`false`). Wieder einschalten nur mit einer kompatiblen eigenen Release-Quelle (`releases.json`) in `update.url`.
- Grenzen: Eine Release-Quelle des Projekts gibt es noch nicht. Das Verhalten im Backend-Fenster bei abgeschaltetem Update ist zu verifizieren.
- Fundstellen: `engine/Shopware/Configs/Default.php` (Block `update`), `engine/Shopware/Components/DependencyInjection/services.xml` (`%shopware.update.*%`), `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Components/UpdateCheck.php`, `tests/Unit/Plugin/Backend/SwagUpdate/Components/UpdateSourceTest.php`.
