# Third-Party Notices

Dieses Repository ist eine veränderte Fassung von Shopware 5 (Upstream `shopware5/shopware`, Tag `v5.7.20`, © shopware AG und Mitwirkende, `AGPL-3.0-only` mit Zusatzerlaubnis nach § 7, siehe [`license.txt`](./license.txt)). Es enthält zusätzlich Fremdcode unter eigenen Lizenzen. Die Lizenz- und Copyright-Hinweise in den jeweiligen Dateien bleiben maßgeblich und werden nicht verändert (CONTRIBUTING.md Abschnitt 5.3).

Stand: aus dem Upstream-Stand 5.7.20 übernommen und anhand der Dateien im Repository geprüft. Angaben mit „zu verifizieren“ sind noch nicht belegt.

## 1. Eingebettete Bibliotheken im Kern (`engine/Library`)

| Pfad | Komponente | Version | Lizenz | Lizenztext im Repository | Bemerkung |
|---|---|---|---|---|---|
| `engine/Library/ExtJs` | Ext JS (Sencha) | 4.1 | GPL-3.0 | `engine/Library/ExtJs/license.txt` | Backend-Oberfläche; Änderungen an Ext-JS-basiertem Code stehen unter GPL-3.0 |
| `engine/Library/Smarty` | Smarty | 3.1.12 | LGPL-2.1-or-later (Dateiköpfe) | `engine/Library/Smarty/COPYING.lib` (LGPL-3.0) | von Upstream gepatchte Kopie |
| `engine/Library/TinyMce` | TinyMCE | 3.5.12 (`tiny_mce_src.js`) | LGPL-2.1 | `engine/Library/TinyMce/license.txt` | |
| `engine/Library/Zend` | Zend Framework | 1.12.3 | BSD-3-Clause („New BSD“) | `engine/Library/Zend/LICENSE.txt` | gepatchte Kopie; Lizenztext unverändert aus `zendframework/zf1`, Tag `release-1.12.3` |
| `engine/Library/Enlight` | Enlight | – | BSD-3-Clause („New BSD“), © shopware AG | `engine/Library/Enlight/LICENSE.txt` | Ein veröffentlichter Originaltext war nicht auffindbar; Standardtext der BSD-3-Clause mit dem Copyright aus den Dateiköpfen, Vorbemerkung in der Datei |
| `engine/Library/Doctrine` | Doctrine (Überschreibungen einzelner Klassen) | – | MIT | `engine/Library/Doctrine/LICENSE` | |
| `engine/Library/minify` | Kompatibilitätsklasse `JSMin` (eigener Code des Projekts) | – | AGPL-3.0-only | `license.txt` | Ersetzt den JSMin-Port aus Shopware 5.7.20 (JSON-Lizenz, mit der AGPL nicht vereinbar); die Klasse leitet an `matthiasmullie/minify` (MIT, Composer) weiter |
| `engine/Library/DejaVu` | DejaVu Sans Condensed (Schriften) | 2.36 | Bitstream-Vera-Lizenz, DejaVu-Änderungen gemeinfrei, Arev-Lizenz | `engine/Library/DejaVu/LICENSE.txt` | Schrift der PDF-Belege (wie in Shopware 5.7.20 mit mPDF); unverändert aus `mpdf/mpdf` 8.1.6, Herkunft und SHA-256 in `engine/Library/DejaVu/ORIGIN.md` |

## 1a. Themes `Bare` und `Responsive` (`themes/Frontend`)

Die Standard-Themes von Shopware 5 stehen unter der **MIT-Lizenz**, abweichend vom übrigen Kern:

| Pfad | Lizenz | Lizenztext im Repository | Quelle der Angabe |
|---|---|---|---|
| `themes/Frontend/Bare` | MIT, © shopware AG and individual contributors | `themes/Frontend/Bare/LICENSE-MIT` | `README.md` des Themes („licensed under the MIT License“); AGB der shopware AG, Ziff. 22.1 (Stand 10.06.2026): für Shopware 5 gilt AGPLv3, für das Standard-Theme MIT |
| `themes/Frontend/Responsive` | MIT, © shopware AG and individual contributors | `themes/Frontend/Responsive/LICENSE-MIT` | `README.md` und `package.json` (`"license": "MIT"`) des Themes; AGB wie oben |

Die Dateien `Theme.php` der beiden Themes tragen den Dateikopf des Kerns (AGPLv3 oder proprietär). Änderungen dieses Projekts an den Themes stehen unter der Projektlizenz (`AGPL-3.0-only`) und sind in `CHANGELOG.md` vermerkt; die MIT-Hinweise bleiben erhalten.

## 1b. Logo und eigene Grafiken (`build/branding`)

| Pfad | Komponente | Lizenz | Lizenztext im Repository | Bemerkung |
|---|---|---|---|---|
| `build/branding/fonts` | Space Grotesk Bold (Schrift, © The Space Grotesk Project Authors) | SIL OFL 1.1 | `build/branding/fonts/OFL.txt` | Quelle `github.com/floriankarsten/space-grotesk`, Commit `03507d024a01282884232081fc6011c09ff4e849`; SHA-256 der Datei `7209bbb75fc0f5c546a5f5773b0db74ffc6abf04c2148c1105cace5765a96bdb`. Nur Werkzeug für die Wortmarke „nuevo5“; nicht in Release-Archiven (`build/` ist `export-ignore`), im Shop keine Webfont |
| `build/branding/nuevo5-signet.svg`, `build/branding/generate-neutral-images.php` | Signet und Erzeugungsskript dieses Projekts | AGPL-3.0-only | `license.txt` | Das Skript erzeugt Logos, Icons, Vorschaubilder und Testbilder in gleicher Größe wie die ersetzten Dateien von Shopware 5.7.20, ohne fremde Vorlagen; weitere Texte in Open Sans (Apache-2.0) |

Die erzeugten Bilder in Installer, Updater, Backend, Theme `Responsive` und Testfixtures sind eigene Werke dieses Projekts (`AGPL-3.0-only`); welche Dateien das sind, steht im Skript und in `tests/Unit/NeutralBrandingTest.php`.

## 2. Frontend-Bibliotheken im Theme `Responsive` (`themes/Frontend/Responsive/frontend/_public/vendors`)

Die Dateien werden mit `grunt` aus den in `themes/Frontend/Responsive/package.json` genannten Paketen kopiert. Lizenzangaben, die nicht im Verzeichnis selbst stehen, stammen aus dem Original-Repository bzw. Paket der jeweiligen Version.

| Pfad (unter `vendors/`) | Komponente | Lizenz | Quelle der Angabe |
|---|---|---|---|
| `js/jquery` | jQuery 3.6.0 | MIT | Dateien im Verzeichnis |
| `js/flatpickr` | flatpickr 2.6.3 | MIT | Dateien im Verzeichnis |
| `js/jquery.transit` | jquery.transit 0.9.12 | MIT | Dateien im Verzeichnis |
| `js/picturefill` | picturefill 3.0.3 | MIT | Dateien im Verzeichnis |
| `js/modernizr` | Modernizr (Custom Build 3.12.0) | MIT | Kopfzeile von `modernizr-custom.js` |
| `js/customEventPolyfill` | CustomEvent-Polyfill von MDN | CC0-1.0 (bzw. MIT für Beispiele vor dem 20.08.2010) | Herkunfts-URL im Dateikopf; Lizenzregel für Codebeispiele in `mdn/content`, Datei `LICENSE.md` |
| `js/jquery.event.move` | jquery.event.move 2.0.0 (Stephen Band) | WTFPL | Feld `licenses` in `package.json` von `stephband/jquery.event.move` |
| `js/jquery.event.swipe` | jquery.event.swipe 0.5.4 (Stephen Band) | WTFPL | Feld `licenses` in `package.json` von `stephband/jquery.event.swipe` |
| `less/normalize-less` | normalize.css.less 3.0.3 | MIT | Dateien im Verzeichnis |
| `less/pocketgrid` | pocketgrid-less 1.0.1 | MIT | Dateien im Verzeichnis |
| `fonts/open-sans-fontface` | Open Sans (Font-Face-Kit von FontFaceKit) | Apache-2.0 | Feld `license` in `package.json`/`bower.json` von `FontFaceKit/open-sans` (Branch `gh-pages`); Lizenztext in [`LICENSES/Apache-2.0.txt`](./LICENSES/Apache-2.0.txt) |

WTFPL, CC0-1.0, MIT und Apache-2.0 sind mit GPL-3.0/AGPL-3.0 vereinbar. Der Apache-Lizenztext liegt unter `LICENSES/` und nicht im Vendor-Verzeichnis, weil `grunt clean` dieses Verzeichnis beim Neuaufbau leert.

## 3. Lizenzbefunde gegenüber Shopware 5.7.20

Keine bekannten offenen Lizenzbefunde. Gegenüber dem Upstream-Stand wurde Folgendes geändert:

- **mPDF (`mpdf/mpdf` 8.1.6, GPL-2.0-only) entfernt:** GPL-2.0-only ist mit der AGPLv3 nicht vereinbar. Belege und SEPA-Mandat erzeugt Dompdf (`dompdf/dompdf`, LGPL-2.1) über `engine/Shopware/Components/Pdf/HtmlToPdfRenderer.php`; mPDF wird nicht mitgeliefert und steht weder in `composer.json` noch in `composer.lock`. Wer mPDF selbst installiert, kann es per Einstellung `pdf.renderer` nutzen; die Lizenzverantwortung liegt dann bei der Betreiberin bzw. dem Betreiber.
- **JSMin unter der JSON-Lizenz entfernt** (Klausel „The Software shall be used for Good, not Evil.“, mit der AGPL nicht vereinbar). Die Theme-Komprimierung (`engine/Shopware/Components/Theme/Compressor/Js.php`) nutzt `matthiasmullie/minify` (MIT); die Klasse `JSMin` bleibt als Kompatibilitätsschicht für Plugins erhalten.
- **Fehlende Lizenztexte ergänzt** für Zend Framework 1 und Enlight; Lizenzen von `customEventPolyfill`, `jquery.event.move`, `jquery.event.swipe` und Open Sans anhand der Original-Repositorys belegt.

**Zu verifizieren:** Die lückenlose Rechtekette der eingebetteten, von Upstream gepatchten Bibliotheken (Smarty, Zend Framework 1, Enlight) ist nur anhand der Dateiköpfe und Lizenzdateien im Repository geprüft, nicht anhand der Originalquellen jeder einzelnen Änderung.

## 4. Composer-Abhängigkeiten

Abhängigkeiten aus `composer.json`/`composer.lock` werden nicht im Repository mitgeliefert, sondern bei der Installation geladen.

- **Stückliste (SBOM):** [`sbom/composer.cdx.json`](./sbom/composer.cdx.json) im Format CycloneDX 1.5 und als Tabelle [`sbom/composer-licenses.md`](./sbom/composer-licenses.md), beide erzeugt aus `composer.lock` mit `php .github/scripts/sbom.php generate`. Erfasst sind die Laufzeit-Abhängigkeiten; Entwicklungswerkzeuge (`packages-dev`) werden nicht ausgeliefert.
- **Lizenzprüfung:** Die CI prüft mit `php .github/scripts/sbom.php check` jede Laufzeit-Abhängigkeit gegen die erlaubten Lizenzen in [`.github/license-policy.json`](./.github/license-policy.json) und ob die SBOM zu `composer.lock` passt. Ausnahmen stehen mit Begründung in der Richtlinie (derzeit keine).
- **Stand der SBOM:** 104 Laufzeit-Pakete, davon 87 MIT, 7 Apache-2.0, 4 BSD-3-Clause, 1 BSD-2-Clause, 1 LGPL-2.1, 1 LGPL-2.1-or-later, 1 LGPL-3.0-or-later, 1 Apache-2.0 oder LGPL-2.1-only, 1 (Apache-2.0 or GPL-2.0); bei `voku/portable-utf8` („Apache-2.0 oder GPL-2.0“) wird Apache-2.0 gewählt.
- **Copyright-Hinweise** der Pakete liegen jeweils dem installierten Paket bei (`vendor/<paket>/LICENSE`). Für Releases bündelt `php .github/scripts/sbom.php notices THIRD-PARTY-LICENSES.txt` alle Lizenztexte in eine Datei (siehe `docs/RELEASE-CHECKLISTE.md`).

Neue oder angehobene Abhängigkeiten dürfen nur zulässige Lizenzen haben (CONTRIBUTING.md Abschnitt 6); nach jeder Änderung an `composer.lock` die SBOM neu erzeugen.
