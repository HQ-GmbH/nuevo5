# Release-Checkliste: Lizenzen und Nachweise

Jedes Release dieses Projekts bekommt einen Nachweis über die enthaltene Software (Audit-Trail). Die Punkte gelten zusätzlich zu den übrigen Release-Schritten.

> Keine Rechtsberatung. Offene Rechtsfragen stehen in `THIRD-PARTY-NOTICES.md`, Abschnitt 3.

## 1. Vor dem Release

- [ ] `php .github/scripts/sbom.php check` ist grün (läuft auch in der CI): Alle Laufzeit-Abhängigkeiten haben eine erlaubte Lizenz laut [`.github/license-policy.json`](../.github/license-policy.json), und `sbom/` passt zu `composer.lock`.
- [ ] Sicherheitshinweise: `php .github/scripts/dependency-audit.php` endet ohne Fehler, auch vor Beta und Release Candidate (`package.sh` baut sonst nicht, [`SECURITY.md`](../SECURITY.md), Abschnitt 7.2); Einträge in `.github/audit-exceptions.json` sind noch begründet. Die eingebetteten Bibliotheken sind von Hand gegen neue Hinweise geprüft und [`SECURITY.md`](../SECURITY.md), Abschnitt 7.1, ist aktuell.
- [ ] Ausnahmen in `.github/license-policy.json` sind noch gültig und begründet (derzeit keine).
- [ ] `bash .github/scripts/check-third-party-notices.sh` ist grün: Jede eingebettete Bibliothek steht in `THIRD-PARTY-NOTICES.md`.
- [ ] `composer.json`: `"license": "AGPL-3.0-only"`, kein `repositories`-Eintrag auf private Server, Shopware-Store oder lokale Archive, keine kommerziellen Pakete der shopware AG.
- [ ] `CHANGELOG.md` ist vollständig (Änderungsvermerk nach AGPLv3 § 5 a): `php tools/changelog/transfer.php --none` meldet keine offenen Fragmente (sonst ohne `--none` übertragen und einchecken).
- [ ] Release-Hinweise des ersten Releases nennen, was Betreiberinnen und Betreiber vor oder nach dem Umstieg selbst tun müssen, mindestens:
  - Datenbank ab MySQL 8.0 oder MariaDB 10.6; ältere Server vorher aktualisieren, sonst brechen Installer und Updater ab.
  - Bilder von fremden Hosts in PDF-Belegen (z. B. Medien auf S3 oder einem CDN) erscheinen nur, wenn der Host in `config.php` unter `pdf.allowedRemoteHosts` steht. Standard: keiner; Bilder des eigenen Shops brauchen keinen Eintrag.
- [ ] Schnittstelle für Plugins: `php tools/plugin-api/php.php` und `npm run plugin-api` (in `admin-app/`) sind grün (laufen auch in der CI). Erscheint mit dem Release eine neue SDK-Version, vorher `php tools/plugin-api/php.php --release` ausführen und einchecken, zum ersten Mal mit SDK 1.0. Verlangt sie Anpassungen an Plugins, nennen die Release-Hinweise sie. Regeln: [`plugin-sdk/api/README.md`](../plugin-sdk/api/README.md).
- [ ] Systemanforderungen aktuell: [`SYSTEMANFORDERUNGEN.md`](./SYSTEMANFORDERUNGEN.md) stimmt mit `engine/Shopware/Components/Check/Data/System.xml`, den Plattform-Angaben in `composer.json` und der CI-Matrix überein; dieselben Angaben stehen auf der Projekt-Website.
- [ ] Ab dem ersten Release mit Vue-Komponenten (Backend, Storefront): `npm audit` ohne offene Befunde der Schwere hoch/kritisch; Lizenzen der npm-Laufzeitpakete laut Lizenz-Richtlinie geprüft und in SBOM und `THIRD-PARTY-LICENSES.txt` enthalten (Werkzeug dafür wird mit Phase C ergänzt).

- [ ] Umstieg von Shopware 5 geprüft (Grundsatz in [`ROADMAP.md`](./ROADMAP.md)): Ein Shopware-5.7.20-Shop mit Testdaten lässt sich mit Assistent und Konsole auf dieses Release umstellen; Prüfbericht vorher und nachher ohne Fehler; Bestellung im Shop möglich; Anleitung im Handbuch passt zu diesem Release. Gilt ab dem ersten Release, sobald der Umstieg umgesetzt ist.
- [ ] Testläufe ohne offene Hinweise aus nuevo5-Code: PHPUnit-Notices, -Deprecations und -Warnungen der CI (Ausgabe mit Details) stammen nur aus unverändertem Upstream-Code oder Bibliotheken und sind in `docs/handbuch/STICHPUNKTE.md` („Werkzeugkonfiguration“) erklärt; `php .github/scripts/baseline-origin.php` zeigt keine neuen PHPStan-Fehler in nuevo5-Dateien.
- [ ] Artikelimport-Mengentest (Workflow „Artikelimport Mengentest“) auf `main` mit 10 000 und 50 000 Zeilen gelaufen; Dauer und Abfragen je Zeile im Release-Nachweis.
- [ ] Barrierefreiheit der Storefront geprüft (Roadmap, Phase R, R5): Der automatische Test nach WCAG 2.1 A und AA im Referenz-Testshop ist im Sammel-Check „CI-Ergebnis“ grün; zusätzlich manuelle Prüfung mit Tastatur, Screenreader und 200 % Zoom ohne offene Befunde der Schwere „hoch“. Der Test ist seit 23.12.2026 Pflicht, auch für alle Seiten des neuen Backends und für die Schwere „serious“.
- [ ] SEO geprüft (Roadmap, „SEO und Performance vor dem Release“): An einem umgestellten Testshop stimmen URLs, Weiterleitungen, Canonical-Links, hreflang, Sitemap, robots.txt und strukturierte Daten mit dem Stand unter Shopware 5.7.20 überein; Bericht liegt vor.
- [ ] Performance geprüft (ebenda): Messwerte für Storefront, Backend und Admin-API mit den Referenzdaten liegen vor: schneller als bei Shopware 5.7.20, kein Messwert schlechter, Storefront mit Core Web Vitals im Bereich „gut“.
- [ ] nuevo5-Store geprüft (Roadmap, „nuevo5-Store“): Der nuevo5-Store und das Plugin „nuevo5-Store-Anbindung“ sind fertig; die rechtlichen und steuerlichen Fragen des Verkaufs (Verträge mit Herstellern und Käufern, AGB, Umsatzsteuer, Zahlungsabwicklung) sind vor der Abnahme geklärt. Der Kern enthält keine Lizenzprüfung und keine Verbindung zu einem Dienstleister (Prüfung gegen `CONTRIBUTING.md` Abschnitt 9); geprüft ist insbesondere, dass der Kern vor dem Klick auf „nuevo5-Store einrichten“ keine Verbindung aufbaut und kein Code des Store-Plugins im Release-Paket liegt. Gilt ab dem ersten Release.
- [ ] Plugin-Migrationstool an Zahlungs-Plugins geprüft (Roadmap, Grundsatz, „Zahlungs-Plugins“): Mindestens ein verbreitetes Zahlungs-Plugin unter freier Lizenz läuft unter nuevo5, getestet im Dev-Shop mit Testzugang des Anbieters. Gilt ab dem ersten Release.

## 2. Release-Archiv bauen

- [ ] Ab dem ersten Release mit Vue-Komponenten: Frontend-Dateien mit der festgelegten Node-LTS-Version bauen (`npm ci`, dann `npm run build` in `admin-app/`). Die gebauten Dateien kommen ins Archiv: `web/admin/` und `themes/Frontend/Responsive/javascript.min.json` (minimierte Kopien der Theme-Skripte); Quellen und Build-Skripte liegen im Repository, damit jede und jeder sie nachbauen kann (AGPLv3).
- [ ] `composer install --no-dev` ausführen. `bin/composer-post-install.sh` entfernt nur Test- und Doku-Ordner von Google-Paketen; Lizenzdateien in `vendor/` dürfen nicht gelöscht werden.
- [ ] `php .github/scripts/sbom.php notices THIRD-PARTY-LICENSES.txt` erzeugen. Das Skript bricht ab, wenn einem Paket in `vendor/` die Lizenzdatei fehlt, außer bei den in `packagesWithoutLicenseFile` dokumentierten Paketen.
- [ ] `php .github/scripts/check-theme-javascript.php <entpacktes Archiv>` ist grün: Zu jedem Skript des Themes liegt eine minimierte Kopie bei, die zur Quelle im Archiv passt. `build/update/update.php sign` prüft dasselbe und unterschreibt sonst nicht.
- [ ] Das Archiv enthält `license.txt`, die Lizenzdateien unter `LICENSES/` (u. a. die nuevo5-Plugin-Erlaubnis), `README.md`, `CHANGELOG.md`, `THIRD-PARTY-NOTICES.md` (siehe `.gitattributes`), `THIRD-PARTY-LICENSES.txt`, die Lizenzdateien unter `engine/Library/*/` und `vendor/*/*/`.

- [ ] Neuinstallation aus `nuevo5-<Version>-installation.zip` geprüft, im Browser und auf der Konsole, mit MySQL und MariaDB: Shop, neues und klassisches Backend öffnen sich, alle Migrationen sind eingetragen.

## 2a. Update-Paket: gelöschte Dateien entfernen

Bei einem Update entfernt der Updater (`recovery/update`) Dateien, die nicht mehr zum Release gehören, nur über die Liste `update-assets/cleanup.txt` im Update-Paket (`recovery/update/src/CleanupFilesFinder.php`). Fehlt die Liste, bleiben gelöschte Dateien in bestehenden Installationen liegen, ohne Fehlermeldung. Das betrifft z. B. `engine/Library/ExtJs/ext-all-dev.js` (Lizenzkopf der kommerziellen Lizenz) und die entfernten Schriften.

- [ ] Paket, Assistent und Prüfsummen mit `build/update/package.sh` gebaut ([Anleitung](../build/update/README.md#paket-bauen)); das Werkzeug erledigt die Punkte bis einschließlich der Composer-Pakete.
- [ ] Vollständiger Klon: `git rev-parse --is-shallow-repository` gibt `false` aus (sonst `git fetch --unshallow`). `.github/deleted_files.php` bricht bei einem flachen Klon ab.
- [ ] `bash .github/scripts/check-cleanup-list.sh` ist grün (läuft auch in der CI): Die Liste enthält jede seit der Upstream-Basis gelöschte Datei oder ihr Verzeichnis.
- [ ] Liste erzeugen: `mkdir -p update-assets && php .github/deleted_files.php --input="$PWD" > update-assets/cleanup.txt`.
- [ ] Gelöschte Composer-Pakete anhängen: `.github/deleted_files_vendor.sh -o <vendor des Vorgänger-Release> -n "$PWD/vendor" "$PWD" >> update-assets/cleanup.txt`; Vorgänger des ersten Releases ist Shopware 5.7.20.
- [ ] `update-assets/cleanup.txt` durchsehen: keine Pfade mit eigenen Daten der Betreiber (z. B. `files/`, `media/`, `custom/plugins/`), keine zusammengezogenen Zeilen. Ganze Verzeichnisse in der Liste löscht der Updater samt Inhalt.
- [ ] Umstieg von 5.7.20 mit `nuevo5-umstieg.php` und dem gebauten Paket nach der [Anleitung](./handbuch/umstieg-von-shopware-5.md) geprüft, im Browser und auf der Konsole, je mit einem schlichten Shop und einem mit Subshop, Sprachshop, eigenem Theme, Plugins und geänderten Kerndateien; danach sind die Pfade aus `cleanup.txt` entfernt.
- [ ] Dabei je einmal mittendrin abgebrochen und fortgesetzt und einmal nach dem Updater den Rückweg genommen: Dateien und Datenbank gleichen dem Stand vorher.
- [ ] Prüfbericht im neuen Backend (`/admin/migration-report`) ohne unerwartete Abweichung bei den Zahlen.

## 2b. Update-Paket: Version und Signatur

Damit Shops das Release aus dem Backend einspielen können ([`backend/software-updates.md`](./backend/software-updates.md)). Anleitung des Werkzeugs: [`../build/update/README.md`](../build/update/README.md).

- [ ] Vor dem ersten Release: Haupt- und Ersatzschlüssel offline erzeugt, Kopien getrennt bei zwei Personen, beide öffentlichen Schlüssel in `engine/Nuevo5/Components/Update/UpdateKeys.php`, in `engine/Shopware/Configs/Default.php` die Adresse `nuevo5_update.preReleaseUrl` für Vorabversionen und, erst ab der ersten stabilen Version, `nuevo5_update.url`.
- [ ] Im Release-Archiv steht statt `___NUEVO5_VERSION___` in `engine/Nuevo5/Components/Update/Nuevo5Version.php` die Version von nuevo5. Der Platzhalter im Repository bleibt.
- [ ] Ebenso trägt `package.sh` in `engine/Shopware/Kernel.php` die Version ein, die Plugins prüfen (`5.7.20`, nicht die von nuevo5), dazu die Revision, und in `recovery/install/data/version` die Version von nuevo5. `bin/console --version`, Installer, Updater und die Seite „Updates“ nennen die Version von nuevo5.
- [ ] Ab dem zweiten Paket: alle früheren Versionen als zweiter Wert an `package.sh` übergeben, auch das `vendor` von Shopware 5.7.20.
- [ ] Das Paket enthält oben die Dateien des Shops und `update-assets/` mit `version`, `cleanup.txt` und allen Migrationen aus `_sql/migrations/` als `migrations/`, aber keine Daten von Betreibern (das Werkzeug prüft es).
- [ ] Nachweis der Prüfung auf bekannte Schwachstellen (`nuevo5-<Version>.audit.json`) liegt neben dem Paket und ist beim Veröffentlichen höchstens 24 Stunden alt, sonst [erneuern](../build/update/README.md#prüfung-auf-bekannte-schwachstellen). Gilt auch für Pakete ohne Unterschrift.
- [ ] `php build/update/update.php sign …` auf dem Rechner mit dem Schlüssel ausgeführt, danach `verify` mit dem öffentlichen Schlüssel aus dem Code ohne Fehler.
- [ ] In einem Testshop mit dem Vorgänger-Release aus dem Backend aktualisiert, danach Shop und Backend geprüft.
- [ ] Update je einmal von Shopware 5.7.20 und vom Vorgänger-Release geprüft: im Browser mit Zugangscode, aus dem Backend und auf der Konsole, je einmal mit Abbruch und Fortsetzung. Der Updater arbeitet immer in der Reihenfolge Dateien, `.htaccess`, Migrationen, Textbausteine, aufräumen und Caches, Themes, Kennwörter verschlüsseln.
- [ ] Danach im Testshop, in dieser Reihenfolge:
  - alle Caches geleert, auch ein vorgeschalteter Varnish;
  - `config_secrets.php` liegt neben der `config.php`, mit demselben Besitzer und ohne Rechte für andere; `php bin/console nuevo5:secrets:status` nennt keinen unlesbaren Wert, die Test-E-Mail geht hinaus;
  - die Systemprüfung ist durchgelaufen, auch „Gespeicherte Kennwörter“, „Befehle in Texten der Shopseiten“ und „Kundendaten in E-Mail-Vorlagen“;
  - Hinweise zu Ländern, Zahlungsarten und Shopseiten erscheinen in der Storefront.
- [ ] Neuinstallation im Browser und auf der Konsole: Ein danach gespeichertes SMTP-Passwort steht verschlüsselt in der Datenbank.
- [ ] Die Hinweise zum Release nennen `config_secrets.php` als Teil der Sicherung, getrennt von der Datenbank.
- [ ] Stabile Version: Beschreibung und Paket liegen unter beiden Adressen, zuerst unter der für stabile, unter der für Vorabversionen nur, wenn dort keine höhere Version liegt ([Vorabversionen](../build/update/README.md#vorabversionen)).
- [ ] Die Beschreibung gilt 90 Tage. Die tägliche Erinnerung (`php build/update/update.php expiry`, [Anleitung](../build/update/README.md#erinnerung)) läuft und prüft beide Adressen.

## 2c. Vorabversion (Beta, Release Candidate)

- [ ] Das Paket ist mit `package.sh` ohne `NUEVO5_TRIAL_BUILD` gebaut; die Sperre aus [`SECURITY.md`](../SECURITY.md), Abschnitt 7.2, gilt ebenso.
- [ ] Version mit Zusatz, z. B. `1.0.0-beta.1`; auf GitHub als „Pre-release“ gekennzeichnet, nicht als „Latest“.
- [ ] Beschreibung (`update.json`) nur unter der Adresse für Vorabversionen, nie unter der für stabile ([Vorabversionen](../build/update/README.md#vorabversionen)). Ohne Schlüssel im Code gibt es keine Beschreibung; Tester spielen Updates von Hand ein.
- [ ] Update von der vorigen Vorabversion geprüft.
- [ ] [`BETA.md`](./BETA.md) passt zur Version, die Liste der Lücken ist aktuell. Hinweise auf Testversionen („noch keine stabile Version“) in `README.md`, `SECURITY.md`, `docs/SYSTEMANFORDERUNGEN.md` und im Handbuch zum Umstieg angepasst.
- [ ] Beim ersten stabilen Release: `minimumVersion` ist die erste Beta; ein Shop mit der letzten Vorabversion wurde darauf aktualisiert.

## 3. Nachweise am Release ablegen

Als Anhang des GitHub-Releases:

- [ ] `sbom/composer.cdx.json` (CycloneDX 1.5, Stand des Releases)
- [ ] `THIRD-PARTY-LICENSES.txt` (gebündelte Lizenztexte aller Laufzeit-Pakete)
- [ ] `nuevo5-<Version>.audit.json` (Nachweis der Prüfung auf bekannte Schwachstellen mit den genutzten Ausnahmen)
- [ ] Prüfsumme (SHA-256) des Archivs in der Release-Beschreibung

## 4. Nach dem Release

- [ ] Quellcode zum Release ist öffentlich abrufbar (AGPLv3 § 13; Link im Dialog „Über …“).
