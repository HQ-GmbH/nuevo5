# Third-Party Notices

Dieses Repository ist eine veränderte Fassung von Shopware 5 (Upstream `shopware5/shopware`, Tag `v5.7.20`, © shopware AG und Mitwirkende, `AGPL-3.0-only` mit Zusatzerlaubnis der shopware AG nach § 7, siehe [`license.txt`](./license.txt)). Die eigenen Beiträge des nuevo5-Projekts stehen unter `AGPL-3.0-only` mit der davon getrennten nuevo5-Plugin-Erlaubnis ([`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt)). Beide Erlaubnisse gelten nicht für den hier aufgeführten Fremdcode. Es enthält zusätzlich Fremdcode unter eigenen Lizenzen. Die Lizenz- und Copyright-Hinweise in den jeweiligen Dateien bleiben maßgeblich und werden nicht verändert (CONTRIBUTING.md Abschnitt 5.3).

Stand: aus dem Upstream-Stand 5.7.20 übernommen und anhand der Dateien im Repository geprüft. Angaben mit „zu verifizieren“ sind noch nicht belegt.

## 1. Eingebettete Bibliotheken im Kern (`engine/Library`)

| Pfad | Komponente | Version | Lizenz | Lizenztext im Repository | Bemerkung |
|---|---|---|---|---|---|
| `engine/Library/ExtJs` | Ext JS (Sencha) | 4.1 | GPL-3.0 | `engine/Library/ExtJs/license.txt` | Backend-Oberfläche; Änderungen an Ext-JS-basiertem Code stehen unter GPL-3.0. Ausgeliefert wird nur der Build `ext-all.js` mit GPL-3.0-Dateikopf; der Entwickler-Build `ext-all-dev.js` (Dateikopf „licensed commercially“) und dessen Ladehilfe `bootstrap.js` sind entfernt |
| `engine/Library/TinyMce` | TinyMCE | 3.5.12 (`tiny_mce_src.js`) | LGPL-2.1 | `engine/Library/TinyMce/license.txt` | Geändert (Vermerk in `CHANGELOG.md`): Die Platzhalter `themes/advanced/img/{flash,quicktime,realmedia,shockwave,windowsmedia}.gif` zeigten Logos von Medienformaten und sind durch neutrale eigene Grafiken ersetzt. Das Plugin `plugins/media_selection` stammt nicht von TinyMCE, sondern aus Shopware 5; seine Bilder `assets/inbox-image.png` und `assets/placeholder-image.png` (Herkunft nicht belegt) sind ebenfalls durch eigene Grafiken ersetzt (`build/branding/generate-neutral-images.php`) |
| `engine/Library/Zend` | Zend Framework 1: Ergänzungen und Überschreibungen zu `shardj/zf1-future` 1.28.0 (Composer, BSD-3-Clause) | ZF 1.12 (Gebietsschema-Daten aus 1.12.20) | BSD-3-Clause („New BSD“) | `engine/Library/Zend/LICENSE.txt` | Seit 2026-12-14 (Roadmap D4a) kommt Zend Framework 1 aus dem Composer-Paket `shardj/zf1-future` (siehe Abschnitt 4 und SBOM); die frühere gepatchte Kopie von ZF 1.12.3 ist entfernt. Im Verzeichnis bleiben: Lizenztext (unverändert aus `zendframework/zf1`, Tag `release-1.12.3`, gleichlautend mit `LICENSE.txt` des Pakets); Gebietsschema-Daten `Locale/Data/*.xml` (CLDR 25 aus ZF 1.12.20 mit Anpassungen von Shopware, unverändert aus Shopware 5.7.20); Überschreibungen von Dateien des Pakets mit Änderungsvermerk im Dateikopf: `Locale/Data.php` (unveränderte Kopie aus 1.28.0, liest die Daten dieses Verzeichnisses), `Auth/Adapter/Http.php` und `Auth/Storage/Session.php` (Kopien aus 1.28.0 mit den Anpassungen von Shopware an Request, Response und Session von Enlight), `Db/Select.php` (Kopie aus 1.28.0 mit der Brücke von nuevo5 für Funktionsaufrufe als Zeichenkette in `order()`/`group()`); Ergänzungen von Shopware ohne Gegenstück im Paket: `Cache/Backend/Apcu.php`, `Cache/Backend/Redis.php` (Copyright Carl Oscar Aaro, New BSD), `Mail/Protocol/ProtocolTrait.php`. Die Änderungen stehen unter der BSD-3-Clause |
| `engine/Library/Enlight` | Enlight | – | BSD-3-Clause („New BSD“), © shopware AG | `engine/Library/Enlight/LICENSE.txt` | Ein veröffentlichter Originaltext war nicht auffindbar; Standardtext der BSD-3-Clause mit dem Copyright aus den Dateiköpfen, Vorbemerkung in der Datei |
| `engine/Library/Doctrine` | Doctrine (Überschreibungen einzelner Klassen; Annotation-Brücke; DBAL-3-Brücke) | `doctrine/orm` 3.8.0, `doctrine/annotations` 2.0.2, `doctrine/dbal` 3.10.7 | MIT | `engine/Library/Doctrine/LICENSE` | Geänderte Kopien, Änderungsvermerk im Dateikopf: `ORM/Proxy/ProxyFactory.php` und `ORM/Persisters/Entity/BasicEntityPersister.php` (Überschreibungen wie in Shopware 5.7.20, auf `doctrine/orm` 3.8.0 übertragen); `Nuevo5/Annotations/DocParser.php` (aus `doctrine/annotations` 2.0.2), `Nuevo5/Mapping/AnnotationDriver.php` (aus dem `AttributeDriver` von `doctrine/orm` 3.8.0) und `Nuevo5/Mapping/AnnotationReader.php` (nach dem `AttributeReader` von `doctrine/orm` 3.8.0) lesen Docblock-Annotationen von Plugin-Modellen (seit 2026-12-13, siehe `CHANGELOG.md`). `Nuevo5/Dbal/Result.php` (Methoden `fetch()`/`fetchAll()`), `Nuevo5/Dbal/Statement.php` (Parameter an `execute()`), `Nuevo5/Dbal/ObjectType.php` (Spaltentyp `object`) und `Nuevo5/Dbal/FetchMode.php` stammen aus `doctrine/dbal` 3.10.7 (Lizenztext gleichlautend, Copyright Doctrine Project) und halten in DBAL 4 entfernte Teile für Plugins bereit (seit 2026-12-13). Die frühere Überschreibung `Common/Proxy/AbstractProxyFactory.php` (`doctrine/common`) ist entfernt |
| `engine/Library/minify` | Kompatibilitätsklasse `JSMin` (eigener Code des Projekts) | – | AGPL-3.0-only | `license.txt` | Ersetzt den JSMin-Port aus Shopware 5.7.20 (JSON-Lizenz, mit der AGPL nicht vereinbar); die Klasse leitet an `matthiasmullie/minify` (MIT, Composer) weiter |
| `engine/Library/DejaVu` | DejaVu Sans Condensed (Schriften) | 2.36 | Bitstream-Vera-Lizenz, DejaVu-Änderungen gemeinfrei, Arev-Lizenz | `engine/Library/DejaVu/LICENSE.txt` | Schrift der PDF-Belege (wie in Shopware 5.7.20 mit mPDF); unverändert aus `mpdf/mpdf` 8.1.6, Herkunft und SHA-256 in `engine/Library/DejaVu/ORIGIN.md` |

## 1a. Themes `Bare` und `Responsive` (`themes/Frontend`)

Die Standard-Themes von Shopware 5 stehen unter der **MIT-Lizenz**, abweichend vom übrigen Kern:

| Pfad | Lizenz | Lizenztext im Repository | Quelle der Angabe |
|---|---|---|---|
| `themes/Frontend/Bare` | MIT, © shopware AG and individual contributors | `themes/Frontend/Bare/LICENSE-MIT` | `README.md` des Themes („licensed under the MIT License“); AGB der shopware AG, Ziff. 22.1 (Stand 10.06.2026): für Shopware 5 gilt AGPLv3, für das Standard-Theme MIT |
| `themes/Frontend/Responsive` | MIT, © shopware AG and individual contributors | `themes/Frontend/Responsive/LICENSE-MIT` | `README.md` und `package.json` (`"license": "MIT"`) des Themes; AGB wie oben |

Die Dateien `Theme.php` der beiden Themes tragen den Dateikopf des Kerns (AGPLv3 oder proprietär). Änderungen dieses Projekts an den Themes stehen unter der Projektlizenz (`AGPL-3.0-only`) und sind in `CHANGELOG.md` vermerkt; die MIT-Hinweise bleiben erhalten.

Schriften im Theme `Responsive` (`themes/Frontend/Responsive/frontend/_public/src/fonts`):

| Datei | Komponente | Lizenz | Beleg | Bemerkung |
|---|---|---|---|---|
| `captcha.ttf` | Inter Variable 4.000 (© 2016 The Inter Project Authors, Rasmus Andersson) | SIL OFL 1.1 | Namenstabelle der Schrift (Copyright, Lizenz, Lizenz-URL); Lizenztext in `captcha-OFL.txt` im selben Verzeichnis | Schrift des Captcha-Bildes; unverändert aus Shopware 5.7.20 |
| `shopware.ttf`, `shopware.woff`, `shopware.svg` | Icon-Schrift des Themes, Export aus IcoMoon (Namenstabelle: „Font generated by IcoMoon.“) | MIT als Teil des Themes (siehe oben); Herkunft der einzelnen Glyphen **zu verifizieren** | Glyphennamen in `shopware.svg`: der überwiegende Teil entspricht dem Symbolsatz Entypo von Daniel Bruce (z. B. Glyphen `danielbruce`, `flow-cascade`, `infinity`); einzelne Glyphen stammen erkennbar aus anderen Sätzen (Codepunkte `\e900`–`\e905`, `\f0c1`, `\f1a5`, `\f1a6`) | Glyphen mit Logos und Marken (Signet der shopware AG, soziale Netzwerke und andere Dienste, Creative-Commons-Zeichen, `danielbruce`; 69 Glyphen) sind leer, siehe `build/branding/empty-icon-font-glyphs.php`; die Codepunkte bleiben erhalten. `shopware.woff2` ist entfernt, die Schrift wird als WOFF und TTF geladen |

## 1b. Logo und eigene Grafiken (`build/branding`)

| Pfad | Komponente | Lizenz | Lizenztext im Repository | Bemerkung |
|---|---|---|---|---|
| `build/branding/fonts` | Space Grotesk Bold (Schrift, © The Space Grotesk Project Authors) | SIL OFL 1.1 | `build/branding/fonts/OFL.txt` | Quelle `github.com/floriankarsten/space-grotesk`, Commit `03507d024a01282884232081fc6011c09ff4e849`; SHA-256 der Datei `7209bbb75fc0f5c546a5f5773b0db74ffc6abf04c2148c1105cace5765a96bdb`. Nur Werkzeug für die Wortmarke „nuevo5“; nicht in Release-Archiven (`build/` ist `export-ignore`). Die Webfont des Themes `Nuevo5` steht in Abschnitt 1d |
| `build/branding/nuevo5-signet.svg`, `build/branding/generate-neutral-images.php` | Signet und Erzeugungsskript dieses Projekts | AGPL-3.0-only | `license.txt` | Das Skript erzeugt Logos, Icons, Vorschaubilder und Testbilder in gleicher Größe wie die ersetzten Dateien von Shopware 5.7.20, ohne fremde Vorlagen; weitere Texte in Open Sans (Apache-2.0) |

Die erzeugten Bilder in Installer, Updater, Backend, Theme `Responsive`, TinyMCE und Testfixtures sind eigene Werke dieses Projekts (`AGPL-3.0-only`); welche Dateien das sind, steht im Skript und in `tests/Unit/NeutralBrandingTest.php`. Dazu gehören auch die Symbole der Standard-Plugins (`engine/Shopware/Plugins/Default/*/*/plugin.png`), die Gerätesymbole der Einkaufswelten (`extra-icon-set-devices.png`), die Teaser im Plugin-Manager und die Bilder des Update-Assistenten. `build/branding/empty-icon-font-glyphs.php` (`AGPL-3.0-only`) leert die Glyphen mit Logos in der Icon-Schrift des Themes `Responsive`.

## 1d. Theme `Nuevo5` (`themes/Frontend/Nuevo5`)

Das Theme ist ein eigenes Werk dieses Projekts (`AGPL-3.0-only` mit der nuevo5-Plugin-Erlaubnis, Dateiköpfe mit SPDX-Kennung). Es erweitert das Theme `Responsive` (MIT, siehe 1a), ohne dessen Dateien zu ändern. Enthaltene Fremdschrift:

| Datei | Komponente | Lizenz | Lizenztext im Repository | Bemerkung |
|---|---|---|---|---|
| `frontend/_public/src/fonts/space-grotesk/SpaceGrotesk-wght.woff2` | Space Grotesk, variable Schrift (Achse `wght` 300–700, © The Space Grotesk Project Authors) | SIL OFL 1.1 | `frontend/_public/src/fonts/space-grotesk/OFL.txt` (gleich `build/branding/fonts/OFL.txt`) | Unverändert aus `github.com/floriankarsten/space-grotesk`, Commit `03507d024a01282884232081fc6011c09ff4e849`, Datei `fonts/woff2/SpaceGrotesk[wght].woff2` (Git-Blob `0c4d65824309f9107f096fb4421e14782cb3ec81`); SHA-256 `8e085aa438094f11487a836652edd5c054fa6a96f63fc7c282105ee3a4b08c07`. Im Theme unter dem Dateinamen `SpaceGrotesk-wght.woff2` abgelegt, Inhalt unverändert. Wird nur vom eigenen Shop-Server geladen (`@font-face`, kein Webfont-Dienst) |

## 1c. Backend-Theme (`themes/Backend/ExtJs/backend/_resources`)

| Pfad | Komponente | Lizenz | Beleg | Bemerkung |
|---|---|---|---|---|
| `resources/themes/images/icons/extra-icon-set-01.png` bis `-08.png`, Fugue-Symbole in `core-icon-set.png` | **Fugue Icons**, © Yusuke Kamiyamane | CC BY 3.0 (<https://creativecommons.org/licenses/by/3.0/>) | Die Klassennamen in `resources/css/extra-icon-set-0*.css` und `core-icon-set.css` entsprechen den Dateinamen von Fugue Icons (z. B. `cookie-heart-chocolate-sprinkles`, `user-thief-female`, `zodiac-aries`). Welche Version von Fugue Icons übernommen wurde, ist nicht bekannt | **Namensnennung nach CC BY 3.0:** Fugue Icons © Yusuke Kamiyamane, lizenziert unter CC BY 3.0. **Verändert** von diesem Projekt: Symbole mit Logos (z. B. Facebook, Twitter, Android, Windows, YouTube, Flickr, Bluetooth, USB, Creative Commons, Programm-Logos auf Dokumentsymbolen) sind leer bzw. durch neutrale Dokumentsymbole ersetzt (`build/branding/generate-neutral-images.php`); die Zusammenstellung in Sprites stammt aus Shopware 5 |
| `resources/themes/images/icons/core-icon-set-new.png`, `extra-icon-set-keys.png` | Symbole von Shopware 5 | AGPL-3.0 (Kern, `license.txt`) | ohne eigenen Hinweis; Zuordnung zum Kern | je eine Zelle ersetzt (PDF-Symbol mit Programm-Logo, Taste mit Apple-Logo) |
| `resources/themes/fonts/open-sans/*/OpenSans-*.woff` | Open Sans 1.10 (Google, „Digitized data copyright © 2010-2011, Google Corporation.“), WOFF-Umwandlung mit dem Font Squirrel Generator | Apache-2.0 | Namenstabelle der Schriften (Name, Version, Copyright); dieselbe Version wie `open-sans-fontface` im Theme `Responsive` (Abschnitt 2); Lizenztext in [`LICENSES/Apache-2.0.txt`](./LICENSES/Apache-2.0.txt) | Backend-Schrift |

Entfernt: die Icon-Schrift `scc.woff` (Backend und `recovery/common/assets/fonts`, IcoMoon-Export mit Logos Dritter ohne Lizenzangabe); Installer, Updater und Einrichtungsassistent nutzen stattdessen Zeichen der Systemschriften. Außerdem die nicht verwendeten Bildschirmfotos `images/customer_stream/*.jpg` (Fotos unklarer Herkunft).

## 1e. Neues Backend (`admin-app`, gebaut nach `web/admin`)

Seit 2026-12-17 (Roadmap C1b). Der Quelltext in `admin-app/` ist eigener Code des Projekts. Der Build (`make admin-build`) bündelt die folgenden npm-Pakete in `web/admin/assets/`; `web/admin/` wird nicht eingecheckt. Die Liste entsteht beim Build aus den tatsächlich gebündelten Modulen (`admin-app/build/third-party-licenses.ts`): Der Build bricht ab, wenn eine Lizenz nicht in `.github/license-policy.json` steht oder ein Paket keine Lizenzdatei hat, und schreibt die Lizenztexte mit den Copyright-Hinweisen der Pakete nach `web/admin/THIRD-PARTY-LICENSES.txt`. Build-Werkzeuge (Vite, TypeScript, Vitest) sind nicht im Build enthalten und hier nicht aufgeführt. Die Tabelle ist bei Änderungen an `admin-app/package-lock.json` mit der Ausgabe des Builds abzugleichen (die CI zeigt sie im Job „Neues Backend (Vue)“).

Schrift: `admin-app/src/assets/fonts/SpaceGrotesk-wght.woff2` (Space Grotesk, © The Space Grotesk Project Authors, SIL OFL 1.1, Lizenztext `admin-app/src/assets/fonts/OFL.txt`) ist dieselbe Datei wie im Theme `Nuevo5` (Abschnitt 1d; Quelle und Prüfsumme dort). Der Build legt sie in `web/admin/assets/` ab, geladen wird sie nur vom eigenen Server.

| Paket | Version | Lizenz (`package.json` des Pakets) | Bemerkung |
|---|---|---|---|
| `@intlify/core-base` | 11.5.2 | MIT |  |
| `@intlify/message-compiler` | 11.5.2 | MIT |  |
| `@intlify/shared` | 11.5.2 | MIT |  |
| `@mdi/js` | 7.4.47 | Apache-2.0 | Symbole (SVG-Pfade) der Material Design Icons |
| `@tiptap/core` | 3.35.2 | MIT | HTML-Editor (Roadmap C2e), wird nur bei HTML-Feldern nachgeladen |
| `@tiptap/extension-blockquote` | 3.35.2 | MIT |  |
| `@tiptap/extension-bold` | 3.35.2 | MIT |  |
| `@tiptap/extension-code` | 3.35.2 | MIT |  |
| `@tiptap/extension-code-block` | 3.35.2 | MIT |  |
| `@tiptap/extension-document` | 3.35.2 | MIT |  |
| `@tiptap/extension-hard-break` | 3.35.2 | MIT |  |
| `@tiptap/extension-heading` | 3.35.2 | MIT |  |
| `@tiptap/extension-horizontal-rule` | 3.35.2 | MIT |  |
| `@tiptap/extension-italic` | 3.35.2 | MIT |  |
| `@tiptap/extension-link` | 3.35.2 | MIT |  |
| `@tiptap/extension-list` | 3.35.2 | MIT |  |
| `@tiptap/extension-paragraph` | 3.35.2 | MIT |  |
| `@tiptap/extension-strike` | 3.35.2 | MIT |  |
| `@tiptap/extension-text` | 3.35.2 | MIT |  |
| `@tiptap/extension-underline` | 3.35.2 | MIT |  |
| `@tiptap/extensions` | 3.35.2 | MIT |  |
| `@tiptap/starter-kit` | 3.35.2 | MIT |  |
| `@tiptap/vue-3` | 3.35.2 | MIT |  |
| `@vitejs/plugin-vue` | 6.1.1 | MIT | nur eine Hilfsfunktion für Vue-Komponenten (`export-helper`); das Plugin selbst ist Build-Werkzeug |
| `@vue/reactivity` | 3.5.47 | MIT |  |
| `@vue/runtime-core` | 3.5.47 | MIT |  |
| `@vue/runtime-dom` | 3.5.47 | MIT |  |
| `@vue/shared` | 3.5.47 | MIT |  |
| `@vuetify/v0` | 1.5.0 | MIT |  |
| `linkifyjs` | 4.4.0 | MIT |  |
| `orderedmap` | 2.1.1 | MIT |  |
| `pinia` | 4.1.1 | MIT |  |
| `prosemirror-commands` | 1.7.2 | MIT |  |
| `prosemirror-dropcursor` | 1.8.4 | MIT |  |
| `prosemirror-gapcursor` | 1.4.1 | MIT |  |
| `prosemirror-history` | 1.5.3 | MIT |  |
| `prosemirror-keymap` | 1.2.3 | MIT |  |
| `prosemirror-model` | 1.25.13 | MIT |  |
| `prosemirror-schema-list` | 1.6.1 | MIT |  |
| `prosemirror-state` | 1.4.4 | MIT |  |
| `prosemirror-transform` | 1.13.0 | MIT |  |
| `prosemirror-view` | 1.44.4 | MIT |  |
| `rope-sequence` | 1.3.4 | MIT |  |
| `vue-i18n` | 11.5.2 | MIT |  |
| `vue-router` | 5.7.2 | MIT |  |
| `vuetify` | 4.4.1 | MIT |  |
| `w3c-keyname` | 2.2.8 | MIT |  |

## 1f. Übernommener Quelltext in einzelnen Dateien

| Datei | Komponente | Version | Lizenz | Quelle der Angabe | Bemerkung |
|---|---|---|---|---|---|
| `engine/Shopware/Components/DependencyInjection/LegacyPhpDumper.php` | Teile aus Symfony DependencyInjection (`Dumper/PhpDumper.php`), © Fabien Potencier | 4.4 (laut `docs/handbuch/STICHPUNKTE.md`) | MIT | Autorenangaben im Dateikopf der Klasse (Fabien Potencier, Johannes M. Schmitt), gleich mit `PhpDumper.php` aus `symfony/dependency-injection`; Lizenztext in `vendor/symfony/dependency-injection/LICENSE` | Aus Shopware 5.7.20, dort und in nuevo5 geändert (Vermerk im Dateikopf); die Änderungen stehen unter der Lizenz des Kerns |
| `themes/Frontend/Responsive/frontend/_public/src/js/jquery.plugin-base.js` (Anfang der Datei) | Tiny Pub/Sub, © 2014 „Cowboy“ Ben Alman | 0.7.0 (2013-01-29) | MIT | Hinweis im Quelltext („Licensed MIT“), Quelle dort: `github.com/cowboy/jquery-tiny-pubsub` | Der übrige Inhalt der Datei gehört zum Theme (Abschnitt 1a) |

Allgemeiner Text der MIT-Lizenz: [`LICENSES/MIT.txt`](./LICENSES/MIT.txt).

## 2. Frontend-Bibliotheken im Theme `Responsive` (`themes/Frontend/Responsive/frontend/_public/vendors`)

Die Dateien werden mit `grunt` aus den in `themes/Frontend/Responsive/package.json` genannten Paketen kopiert. Lizenzangaben, die nicht im Verzeichnis selbst stehen, stammen aus dem Original-Repository bzw. Paket der jeweiligen Version.

| Pfad (unter `vendors/`) | Komponente | Lizenz | Quelle der Angabe |
|---|---|---|---|
| `js/jquery` | jQuery 3.6.0 | MIT | Dateien im Verzeichnis |
| `js/flatpickr` | flatpickr 2.6.3 | MIT | Dateien im Verzeichnis |
| `js/jquery.transit` | jquery.transit 0.9.12 | MIT | Dateien im Verzeichnis |
| `js/picturefill` | picturefill 3.0.3 | MIT | Dateien im Verzeichnis; seit 2026-12-25 nicht mehr im JavaScript des Themes |
| `js/modernizr` | Modernizr (Custom Build 3.12.0) | MIT | Kopfzeile von `modernizr-custom.js` |
| `js/customEventPolyfill` | CustomEvent-Polyfill von MDN | CC0-1.0 (bzw. MIT für Beispiele vor dem 20.08.2010) | Herkunfts-URL im Dateikopf; Lizenzregel für Codebeispiele in `mdn/content`, Datei `LICENSE.md`; seit 2026-12-25 nicht mehr im JavaScript des Themes |
| `js/jquery.event.move` | jquery.event.move 2.0.0 (Stephen Band) | WTFPL | Feld `licenses` in `package.json` von `stephband/jquery.event.move` |
| `js/jquery.event.swipe` | jquery.event.swipe 0.5.4 (Stephen Band) | WTFPL | Feld `licenses` in `package.json` von `stephband/jquery.event.swipe` |
| `less/normalize-less` | normalize.css.less 3.0.3 | MIT | Dateien im Verzeichnis |
| `less/pocketgrid` | pocketgrid-less 1.0.1 | MIT | Dateien im Verzeichnis |
| `fonts/open-sans-fontface` | Open Sans (Font-Face-Kit von FontFaceKit) | Apache-2.0 | Feld `license` in `package.json`/`bower.json` von `FontFaceKit/open-sans` (Branch `gh-pages`); Lizenztext in [`LICENSES/Apache-2.0.txt`](./LICENSES/Apache-2.0.txt) |

WTFPL, CC0-1.0, MIT und Apache-2.0 sind mit GPL-3.0/AGPL-3.0 vereinbar. Der Apache-Lizenztext liegt unter `LICENSES/` und nicht im Vendor-Verzeichnis, weil `grunt clean` dieses Verzeichnis beim Neuaufbau leert.

## 3. Lizenzbefunde gegenüber Shopware 5.7.20

Gegenüber dem Upstream-Stand wurde Folgendes geändert:

- **mPDF (`mpdf/mpdf` 8.1.6, GPL-2.0-only) entfernt:** GPL-2.0-only ist mit der AGPLv3 nicht vereinbar. Belege und SEPA-Mandat erzeugt Dompdf (`dompdf/dompdf`, LGPL-2.1) über `engine/Shopware/Components/Pdf/HtmlToPdfRenderer.php`; mPDF wird nicht mitgeliefert und steht weder in `composer.json` noch in `composer.lock`. Wer mPDF selbst installiert, kann es per Einstellung `pdf.renderer` nutzen; die Lizenzverantwortung liegt dann bei der Betreiberin bzw. dem Betreiber.
- **JSMin unter der JSON-Lizenz entfernt** (Klausel „The Software shall be used for Good, not Evil.“, mit der AGPL nicht vereinbar). Die Theme-Komprimierung (`engine/Shopware/Components/Theme/Compressor/Js.php`) nutzt `matthiasmullie/minify` (MIT); die Klasse `JSMin` bleibt als Kompatibilitätsschicht für Plugins erhalten.
- **Fehlende Lizenztexte ergänzt** für Zend Framework 1 und Enlight; Lizenzen von `customEventPolyfill`, `jquery.event.move`, `jquery.event.swipe` und Open Sans anhand der Original-Repositorys belegt.
- **Ext JS:** Der Entwickler-Build `ext-all-dev.js` trug den Dateikopf der kommerziellen Lizenz von Sencha und ist entfernt; das Backend lädt immer `ext-all.js` (GPL-3.0). Die Einstellung `extjs.developer_mode` hat keine Wirkung mehr.
- **Fugue Icons (CC BY 3.0):** Namensnennung ergänzt (Abschnitt 1c), Symbole mit Logos entfernt.
- **Zend Framework 1 als Composer-Paket** (2026-12-14, Roadmap D4a): Die eingebettete, von Upstream und von nuevo5 gepatchte Kopie von Zend Framework 1.12.3 (`engine/Library/Zend`, 338 Dateien) ist entfernt. Der Kern nutzt `shardj/zf1-future` 1.28.0 aus Composer (BSD-3-Clause, gepflegte Fortführung von Zend Framework 1, gleiche Klassennamen `Zend_*`). Im Verzeichnis bleiben nur Lizenztext, Gebietsschema-Daten, vier Überschreibungen und drei Ergänzungen von Shopware (siehe Abschnitt 1).
- **Smarty als Composer-Paket** (2026-12-13, Roadmap D3): Die eingebettete, von Upstream gepatchte Kopie von Smarty 3.1.12 (`engine/Library/Smarty`, Dateiköpfe LGPL-2.1-or-later) ist entfernt. Der Kern nutzt `smarty/smarty` 4.6.1 aus Composer (Lizenz laut `composer.json` des Pakets `LGPL-3.0`; Dateiköpfe und `LICENSE` des Pakets: LGPL Version 3.0 oder später; mit der AGPL-3.0 vereinbar). Die Anpassungen von Shopware liegen als Unterklassen und Erweiterungen in Enlight (`engine/Library/Enlight/Template`, BSD-3-Clause) und in `engine/Nuevo5/Components/Template` (Projektlizenz) und verändern Smarty selbst nicht.
- **Inter (SIL OFL 1.1):** Lizenztext beigelegt (`captcha-OFL.txt`).
- **Icon-Schrift `scc.woff`** (Lizenz nicht belegt, Logos Dritter) entfernt; Bilder unklarer Herkunft in Backend, TinyMCE und Plugin-Symbolen durch eigene Grafiken ersetzt oder entfernt.

**Zu verifizieren:** Herkunft und Lizenz der Glyphen der Icon-Schrift `shopware.*` im Theme `Responsive` (überwiegend Entypo, siehe Abschnitt 1a); es ist nicht belegt, dass die Lizenzangabe des Themes (MIT) auch für die Glyphenquellen gilt. Für Fugue Icons ist die Herkunft nur über die Symbolnamen belegt, nicht über einen Abgleich mit dem Originalpaket.

**Zu verifizieren:** Die lückenlose Rechtekette der eingebetteten, von Upstream gepatchten Bibliotheken (Zend Framework 1, Enlight) ist nur anhand der Dateiköpfe und Lizenzdateien im Repository geprüft, nicht anhand der Originalquellen jeder einzelnen Änderung.

## 4. Composer-Abhängigkeiten

Abhängigkeiten aus `composer.json`/`composer.lock` werden nicht im Repository mitgeliefert, sondern bei der Installation geladen.

- **Stückliste (SBOM):** [`sbom/composer.cdx.json`](./sbom/composer.cdx.json) im Format CycloneDX 1.5 und als Tabelle [`sbom/composer-licenses.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/sbom/composer-licenses.md), beide erzeugt aus `composer.lock` mit `php .github/scripts/sbom.php generate`. Erfasst sind die Laufzeit-Abhängigkeiten; Entwicklungswerkzeuge (`packages-dev`) werden nicht ausgeliefert. Seit 17.12.2026 gehört `nikic/php-parser` (BSD-3-Clause) zu den Laufzeit-Abhängigkeiten, weil das Plugin-Migrationstool es braucht.
- **Lizenzprüfung:** Die CI prüft mit `php .github/scripts/sbom.php check` jede Laufzeit-Abhängigkeit gegen die erlaubten Lizenzen in [`.github/license-policy.json`](https://github.com/HQ-GmbH/nuevo5/blob/main/.github/license-policy.json) und ob die SBOM zu `composer.lock` passt. Ausnahmen stehen mit Begründung in der Richtlinie (derzeit keine).
- **Stand der SBOM:** 124 Laufzeit-Pakete, davon 97 MIT, 10 Apache-2.0, 8 BSD-3-Clause, 1 BSD-2-Clause, 1 LGPL-2.1, 1 LGPL-2.1-or-later, 2 LGPL-3.0 (`smarty/smarty`, `smalot/pdfparser`), 1 LGPL-3.0-or-later, 1 Apache-2.0 oder LGPL-2.1-only, 2 Apache-2.0 oder GPL-2.0; bei diesen beiden (`voku/portable-utf8`, `voku/portable-utf8-emoji-data`) wird Apache-2.0 gewählt.
- **Copyright-Hinweise** der Pakete liegen jeweils dem installierten Paket bei (`vendor/<paket>/LICENSE`). Für Releases bündelt `php .github/scripts/sbom.php notices THIRD-PARTY-LICENSES.txt` alle Lizenztexte in eine Datei (siehe `docs/RELEASE-CHECKLISTE.md`).

- **ZUGFeRD/Factur-X** (2026-12-19, Roadmap R3): `atgp/factur-x` 3.5.1 (MIT, © 2018 @GP; Lizenztext `vendor/atgp/factur-x/LICENSE`) bettet die E-Rechnung in die PDF der Belege ein (`engine/Nuevo5/Components/EInvoice/ZugferdPdfWriter.php`). Das Paket enthält die XML-Schemas von Factur-X/ZUGFeRD und das ICC-Profil sRGB2014 für den PDF/A-Ausgabe-Intent; deren Lizenzen sind nur über das Paket (MIT) belegt (**zu verifizieren** anhand der Originalquellen FNFE-MPE/FeRD bzw. ICC). Es zieht `smalot/pdfparser` 2.15.0 nach (Lizenz laut `composer.json` des Pakets `LGPL-3.0`; Dateiköpfe: LGPL Version 3 oder später; mit der AGPL-3.0 vereinbar, unverändert genutzt). `setasign/fpdi` und `setasign/fpdf` (MIT) waren schon im Projekt.
- **PhpSpreadsheet** (2026-12-20, Import und Export von Artikeln, von der Projektleitung freigegeben am 19.12.2026): `phpoffice/phpspreadsheet` 5.13.0 (MIT, © PhpSpreadsheet Authors; Lizenztext `vendor/phpoffice/phpspreadsheet/LICENSE`) liest und schreibt XLSX-Dateien (`engine/Nuevo5/AdminApi/ImportExport/`). Es zieht nach: `phpoffice/wmf` 0.2.1, `maennchen/zipstream-php` 3.2.2, `markbaker/complex` 3.0.2, `markbaker/matrix` 3.0.1, `psr/simple-cache` 3.0.0 und `composer/pcre` 3.3.2 (bisher nur Entwicklungswerkzeug), alle MIT. Neue PHP-Erweiterungen: `xmlreader` und `xmlwriter` (in `composer.json` und `System.xml` ergänzt).
- **Zeichentabellen des Eingabefilters** (2026-12-31, von der Projektleitung freigegeben am 31.12.2026): `voku/anti-xss` 4.2.6 zieht über `voku/portable-ascii` und `voku/portable-utf8` die Pakete `voku/portable-ascii-mapping-data` 1.0.4 (MIT, © 2019 Lars Moelleken) und `voku/portable-utf8-emoji-data` 1.1.1 (Apache-2.0 oder GPL-2.0) nach. Sie enthalten Tabellen, die bisher in den beiden Bibliotheken selbst steckten. Die Dateien `LICENSE*` und `NOTICE` liegen den Paketen bei.

Neue oder angehobene Abhängigkeiten dürfen nur zulässige Lizenzen haben (CONTRIBUTING.md Abschnitt 6); nach jeder Änderung an `composer.lock` die SBOM neu erzeugen.
