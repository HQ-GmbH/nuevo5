# Featureliste nuevo5

Diese Liste nennt die Funktionen und Änderungen von nuevo5 **gegenüber Shopware 5.7.20**. Sie beschreibt nicht den Funktionsumfang von Shopware 5 selbst. Der Stand ist eine Entwicklungs- und Testversion, es gibt noch kein Release.

Die Liste wird nach [`.github/PROGRAMMIERANWEISUNGEN.md`](.github/PROGRAMMIERANWEISUNGEN.md), Abschnitt 11, bei jeder Änderung im selben PR gepflegt: eine Zeile je Funktion, geänderte Funktionen werden aktualisiert, nicht doppelt eingetragen. Die Details stehen in den [Handbuch-Stichpunkten](docs/handbuch/STICHPUNKTE.md), die Änderungshistorie in [`CHANGELOG.md`](CHANGELOG.md), die Vorhaben in [`docs/ROADMAP.md`](docs/ROADMAP.md).

**Status:** `umgesetzt` (im Code vorhanden), `in Arbeit` (offener PR oder nicht abgeschlossen), `geplant` (nur Vorhaben, unverbindlich), `entfernt` (gegenüber 5.7.20 weggefallen).

**Zielgruppe:** Betreiber (Shop-Betreiberinnen und -Betreiber), Plugin-Anbieter, Entwicklung (Mitwirkende und Betrieb des Projekts).

**Rechtliche Punkte** sind keine Rechtsberatung.

## Lizenz und Rechtliches

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Lizenz `AGPL-3.0-only` mit Zusatzerlaubnis der shopware AG nach § 7 (wortgleich, mit Erläuterung), neuer Vorspann in `license.txt`, proprietäre Lizenz der shopware AG gilt nicht | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-11, erweitert 2026-12-12 | [Lizenz und Herkunft](docs/handbuch/STICHPUNKTE.md#lizenz-und-herkunft) |
| Eigene nuevo5-Plugin-Erlaubnis (AGPLv3 § 7) für die Beiträge der HQ GmbH und der Mitwirkenden, getrennt von der Zusatzerlaubnis der shopware AG (`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`, SPDX `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`); Beitragserklärung in `CONTRIBUTING.md` und PR-Vorlage; gilt seit 2026-12-13 auch für Themes (Name und SPDX-Kennung unverändert) | umgesetzt | Plugin-Anbieter, Entwicklung | 2026-12-12, erweitert 2026-12-13 | [Plugin-Erlaubnisse](docs/handbuch/STICHPUNKTE.md#plugin-erlaubnisse) |
| Abgrenzungsregel für Codebeispiele: eigenständige eigene Beispiele unter MIT-0 (`LICENSES/MIT-0.txt`), Shopware-basierte Anteile unter AGPL-3.0, Kennzeichnung am Codeblock; Bestand noch ungeprüft (bleibt AGPL) | Regel umgesetzt, Bestandsprüfung offen | Plugin-Anbieter, Entwicklung | 2026-12-12 | [Codebeispiele (MIT-0)](docs/handbuch/STICHPUNKTE.md#codebeispiele-mit-0) |
| Änderungsvermerk nach AGPLv3 § 5 a (`CHANGELOG.md`, Vermerke in geänderten Dateien) | umgesetzt | Entwicklung | 2026-12-11 | [Lizenz-Dateiköpfe prüfen](docs/handbuch/STICHPUNKTE.md#lizenz-dateikoepfe-pruefen) |
| Fremdlizenzen: `THIRD-PARTY-NOTICES.md`, Lizenztexte (Zend, Enlight, Open Sans, DejaVu, Inter im Captcha), Namensnennung Fugue Icons (CC BY 3.0) im Backend | umgesetzt | Betreiber, Entwicklung | 2026-12-11, erweitert 2026-12-12 | [Projektdokumentation](docs/handbuch/STICHPUNKTE.md#projektdokumentation) |
| Dialog „Über …“ im Backend mit Lizenz, Gewährleistungsausschluss, Quellcode-Link und Markenhinweis (AGPLv3 §§ 5 d, 13) | umgesetzt | Betreiber | 2026-12-11 | [Backend-Infodialog](docs/handbuch/STICHPUNKTE.md#backend-infodialog) |
| Logo nuevo5 und eigene Grafiken statt der Logos der shopware AG und Dritter (Installer, Updater, Backend, Standard-Logos, Favicons und Vorschau des Themes, Browser-, PayPal- und Teilen-Logos, Testfixtures); dazu eigene Symbole der Standard-Plugins, Gerätesymbole der Einkaufswelten, Teaser im Plugin-Manager, Bilder des Update-Assistenten und Platzhalter im Editor; Logo-Symbole in den Backend-Icon-Sprites neutral; Icon-Schrift des Themes ohne Logo-Glyphen | umgesetzt | Betreiber | 2026-12-11, erweitert 2026-12-12 | [Neutrale Grafiken](docs/handbuch/STICHPUNKTE.md#neutrale-grafiken) |
| Projektdokumentation: README (de/en), CONTRIBUTING (DCO statt CLA), SECURITY (Schwachstellenprozess nach CRA Art. 24), Issue- und PR-Vorlagen, Release-Checkliste | umgesetzt | Entwicklung | 2026-12-11 | [Projektdokumentation](docs/handbuch/STICHPUNKTE.md#projektdokumentation) |
| Backend lädt nur den GPL-3.0-Build von Ext JS (`ext-all.js`); Entwickler-Build `ext-all-dev.js` mit kommerziellem Lizenzkopf entfernt, Einstellung `extjs.developer_mode` ohne Wirkung | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-12 | [Ext JS nur als GPL-Build](docs/handbuch/STICHPUNKTE.md#ext-js-nur-als-gpl-build) |
| Verhaltensregeln für die Mitarbeit (`CODE_OF_CONDUCT.md`) | umgesetzt | Entwicklung | 2026-12-12 | [Projektdokumentation](docs/handbuch/STICHPUNKTE.md#projektdokumentation) |
| Programmieranweisungen für Mitwirkende und Code-Werkzeuge (nicht in Release-Archiven) | umgesetzt | Entwicklung | 2026-12-11 | [Programmieranweisungen](docs/handbuch/STICHPUNKTE.md#programmieranweisungen) |

## Installer

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Schritt „Lizenz“ zeigt die lokale `license.txt`, keine Zustimmung nötig, Texte in acht Sprachen angepasst | umgesetzt | Betreiber | 2026-12-11 | [Installer-Lizenzschritt](docs/handbuch/STICHPUNKTE.md#installer-lizenzschritt) |
| Installer und Updater in den Farben des Projekts (Petrol statt Blau); Pfeile, Häkchen und Hinweissymbol als Zeichen der Systemschriften statt der Icon-Schrift `scc.woff` | umgesetzt | Betreiber | 2026-12-12 | [Neutrale Grafiken](docs/handbuch/STICHPUNKTE.md#neutrale-grafiken) |

## Backend

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Keine sichtbare Nennung von „Shopware“ mehr: alle Textbausteine, Ext-JS-Vorgaben, Installer und Updater (alle Sprachen), Konsole (`bin/console` heißt „nuevo5“); Forum, Hilfe und Fragen führen zu den GitHub-Discussions, Fehler zu den Issues, Sicherheitslücken zu `SECURITY.md` (Migration 3013) | umgesetzt | Betreiber | 2026-12-12 | [Sichtbare Texte ohne „Shopware“](docs/handbuch/STICHPUNKTE.md#sichtbare-texte-ohne-shopware) |
| Links auf nuevo5.de statt auf Forum, Wiki, Store, Konto und Update-API der shopware AG (Textbausteine, Menü „Zum Forum“, Standard-Plugins, Installer, SEO-Backlinks); Links abgeschalteter Funktionen entfernt (Migration 3011) | umgesetzt | Betreiber | 2026-12-12 | [Links auf nuevo5.de](docs/handbuch/STICHPUNKTE.md#links-auf-nuevo5de) |
| Texte zu Store, Konto und Lizenzen nennen den künftigen nuevo5-Store bzw. ein nuevo5-Konto statt „Shopware Account“, „Shopware ID“ und „Community Store“; nicht geplante Funktionen neutral (Migration 3012) | umgesetzt | Betreiber | 2026-12-12 | [Store-Texte für den nuevo5-Store](docs/handbuch/STICHPUNKTE.md#store-texte-nuevo5) |
| Plugins ohne eigene Autorangabe erscheinen mit Autor „unbekannt“ statt „shopware AG“ | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-12 | [Plugin-Autor ohne Angabe](docs/handbuch/STICHPUNKTE.md#plugin-autor-ohne-angabe) |
| `plugin.xml` wird auch mit libxml2 ab 2.15 gelesen: `plugin.xsd` ohne mehrdeutigen Platzhalter; unbekannte Elemente bleiben erlaubt, bekannte Elemente in beliebiger Reihenfolge, Ergebnis unabhängig von der libxml2-Version | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-12 | [plugin.xml und libxml2](docs/handbuch/STICHPUNKTE.md#pluginxml-und-libxml2) |
| Produktexporte „Google Produktsuche“ (Text) und „Google Produktsuche XML“ nach der Google-Produktdatenspezifikation: englische Attribute und Werte, EAN als GTIN, Preis und Versand mit Währung, eindeutige ID, Links mit dem Schema des Shops; angepasste Vorlagen bleiben unverändert (Migration 3014) | umgesetzt | Betreiber | 2026-12-13 | [Google-Produktexporte](docs/handbuch/STICHPUNKTE.md#google-produktexporte) |
| Hilfe-Links zeigen auf „Fragen und Probleme“ dieses Projekts bzw. `shopware5/devdocs` (Migration 3001) | umgesetzt | Betreiber | 2026-12-11 | [Hilfelinks und Feedback-Eintrag](docs/handbuch/STICHPUNKTE.md#hilfelinks-und-feedback-eintrag) |
| Menü: „Feedback senden“ öffnet die Issues dieses Projekts (Migration 3000) | umgesetzt | Betreiber | 2026-12-11 | [Hilfelinks und Feedback-Eintrag](docs/handbuch/STICHPUNKTE.md#hilfelinks-und-feedback-eintrag) |
| Eigene Migrationen ab Nummer 3000 | umgesetzt | Plugin-Anbieter, Entwicklung | 2026-12-11 | [Eigene Migrationen ab 3000](docs/handbuch/STICHPUNKTE.md#eigene-migrationen-ab-3000) |
| Neuer Kerncode im Namespace `Nuevo5\` (`engine/Nuevo5/`, PSR-4) | umgesetzt | Plugin-Anbieter, Entwicklung | 2026-12-12 | [Namespace Nuevo5 für neuen Code](docs/handbuch/STICHPUNKTE.md#namespace-nuevo5-fuer-neuen-code) |
| SwagUpdate: Versionsvergleich entfernt auch bei der installierten Version ein führendes „v“ | umgesetzt | Betreiber | 2026-12-11 | [Korrektur Versionsvergleich im Update](docs/handbuch/STICHPUNKTE.md#korrektur-versionsvergleich-im-update) |
| Dashboard-Widget „nuevo5 News“ statt „shopware News“: News aus dem Release, dazu Feed von nuevo5.de (höchstens alle 8 Stunden, abschaltbar, Einstellung `nuevo5NewsFetch`, Migration 3003); kein Abruf bei der shopware AG mehr | umgesetzt | Betreiber | 2026-12-12 | [nuevo5 News im Dashboard](docs/handbuch/STICHPUNKTE.md#nuevo5-news-im-dashboard) |
| Backend-Texte ohne „Shopware“: Fenstertitel und Anmeldung „nuevo5 – Backend“, Menü „Über nuevo5“, Einrichtungsassistent (Titel, Begrüßung, Dokukachel), Systeminfo, Update-Hinweise, Performance-Modul, Cache-Namen, Fehlerbericht, Hilfetexte, Einstellungen und Kern-Plugin-Namen neutral (Migration 3007). Store-, Account- und Lizenzoberfläche bleibt bis zum eigenen nuevo5-Store unverändert | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-12 | [Neutrale Backend-Texte](docs/handbuch/STICHPUNKTE.md#neutrale-backend-texte) |

## PDF und Belege

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| PDF-Erzeugung mit Dompdf (Dienst `shopware.pdf.html_renderer`), Einstellungen `pdf.renderer`, `pdf.tempDir`, `pdf.fontCache`, `pdf.allowedRemoteHosts` | umgesetzt | Betreiber | 2026-12-11 | [PDF-Belege mit Dompdf](docs/handbuch/STICHPUNKTE.md#pdf-belege-mit-dompdf) |
| Kompatibilität zu mPDF-Konfiguration und Event, optionaler Wechsel zu eigener mPDF-Installation | umgesetzt | Plugin-Anbieter | 2026-12-11 | [Plugin-Bruch mPDF](docs/handbuch/STICHPUNKTE.md#plugin-bruch-mpdf) |
| Belegvorlagen laden kein Logo mehr von Servern der shopware AG (Migration 3002); die alte Tabelle `s_billing_template` enthält kein Bild von shopwaredemo.de mehr (Migration 3010) | umgesetzt | Betreiber | 2026-12-11, erweitert 2026-12-12 | [Belegvorlagen ohne externes Logo](docs/handbuch/STICHPUNKTE.md#belegvorlagen-ohne-externes-logo) |

## Themes und Frontend

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| JavaScript-Komprimierung der Themes mit `matthiasmullie/minify` statt JSMin | umgesetzt | Betreiber | 2026-12-11 | [JavaScript-Komprimierung der Themes](docs/handbuch/STICHPUNKTE.md#javascript-komprimierung-der-themes) |
| JSMin-Kompatibilitätsklasse (`JSMin::minify()` bleibt nutzbar, veraltet) | umgesetzt | Plugin-Anbieter | 2026-12-11 | [JSMin-Kompatibilitätsklasse](docs/handbuch/STICHPUNKTE.md#jsmin-kompatibilitaetsklasse) |
| Theme-Compiler löscht bei frischer Installation die gerade erzeugten Dateien nicht mehr (Prüfung per CI und Entwicklungsserver ausstehend) | umgesetzt | Betreiber, Entwicklung | PR #3 | [Theme-Compiler frische Installation](docs/handbuch/STICHPUNKTE.md#theme-compiler-frische-installation) |
| Filter- und Sortiernamen im Sprachshop: ausgelieferte Standardnamen erscheinen in der Sprache des Shops (Deutsch, Englisch), geänderte oder übersetzte bleiben | umgesetzt | Betreiber | 2026-12-12 | [Filter- und Sortiernamen im Sprachshop](docs/handbuch/STICHPUNKTE.md#filter--und-sortiernamen-im-sprachshop) |
| Prämienartikel dürfen inaktiv sein: Name, Bild, Bestellnummer und Varianten werden für die Prämie geladen, der Artikel bleibt im Shop unsichtbar und nicht einzeln kaufbar; Prämien ohne ladbaren Artikel erscheinen nicht; passende Meldung statt „Variante wählen“ bei Prämien ohne Varianten; Beschriftung von Variantenauswahl und Knopf für Screenreader (Migration 3015) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-13 | [Prämienartikel im Warenkorb](docs/handbuch/STICHPUNKTE.md#praemienartikel-im-warenkorb) |
| `sAdmin::sNewsletterSubscription()`: Meldungstexte beim Abmelden explizit als `string` | umgesetzt | Plugin-Anbieter | 2026-12-11 | [Korrektur Newsletter-Meldungstexte](docs/handbuch/STICHPUNKTE.md#korrektur-newsletter-meldungstexte) |
| Storefront-Theme „nuevo5“ (erweitert Responsive): CI-Farben, Systemschrift und Space Grotesk lokal, flache Buttons, Produktkacheln mit Rahmen, sichtbarer Fokusrahmen, Kontraste nach WCAG 2.1 AA; Standard für neue Installationen und den Demoshop, bestehende Shops behalten ihr Theme; `$extend = 'Nuevo5'` für eigene Themes empfohlen | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-13 | [nuevo5-Theme](docs/handbuch/STICHPUNKTE.md#nuevo5-theme) |
| Conversion-Header im Theme „nuevo5“: schmale Leiste über der Top-Bar mit bis zu drei Vorteilen (Text, Link, Symbol), einstellbar in den Theme-Einstellungen und per Textbaustein, Standard aus; im Demoshop mit neutralen Texten an | umgesetzt | Betreiber | 2026-12-13 | [nuevo5-Theme](docs/handbuch/STICHPUNKTE.md#nuevo5-theme) |
| Storefront und Mails ohne Shopware-Bezug: Footer „Realisiert mit nuevo5“ ohne Bildmarke, Newsletter-Copyright mit Shopnamen, Rechnungstext und Formular-Mails neutral, Mailvorschau ohne Bilder von shopwaredemo.de, Standard-Shopname „nuevo5 Demo“ statt „Shopware Demo“ (Migrationen 3004–3006) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-12 | [Neutrale Storefront- und Mailtexte](docs/handbuch/STICHPUNKTE.md#neutrale-storefront-und-mailtexte) |

## Demodaten

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Eigene neutrale Demodaten mit selbst erzeugten Bildern (5 Kategorien, 24 Artikel mit Variantenartikel, Filter, Zubehör, 3 erfundene Hersteller, Einkaufswelt, Blogbeitrag; Deutsch und Englisch), Befehl `nuevo5:demodata:install`, Entfernen mit `--remove`, `make demo-nuevo5` | umgesetzt | Betreiber, Entwicklung | 2026-12-12 | [Eigene Demodaten](docs/handbuch/STICHPUNKTE.md#eigene-demodaten) |
| Demodaten: drei eigene Prämienartikel (Gratisartikel ab 50/100/250 € Warenkorbwert) mit eigenen Bildern; Prämienartikel inaktiv und ohne Kategorie; Prämien der alten Demodaten mit fehlendem oder deaktiviertem Alt-Artikel werden ersetzt | umgesetzt | Betreiber, Entwicklung | 2026-12-13 | [Eigene Demodaten](docs/handbuch/STICHPUNKTE.md#eigene-demodaten) |
| Demodaten setzen das Theme „nuevo5“ und schalten den Conversion-Header mit neutralen Texten ein; `--remove` behält das Theme | umgesetzt | Betreiber, Entwicklung | 2026-12-13 | [Eigene Demodaten](docs/handbuch/STICHPUNKTE.md#eigene-demodaten) |
| Alte Demodaten `_sql/demo/latest.sql` unverändert als Testdaten der CI eingeordnet, nicht für Demoshops | umgesetzt | Entwicklung | 2026-12-12 | [Eigene Demodaten](docs/handbuch/STICHPUNKTE.md#eigene-demodaten) |

## Verbindungen nach außen und Datenschutz

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Store- und Account-Anbindung (`api.shopware.com`) standardmäßig aus, Schalter `store.enabled`, `StoreDisabledException`, Update-Assistent ohne `storeapi.endpoint` | umgesetzt | Betreiber | 2026-12-11 | [Store-Anbindung abgeschaltet](docs/handbuch/STICHPUNKTE.md#store-anbindung-abgeschaltet) |
| Plugin-Manager ohne Store (Etappe E0): nur lokale Plugins und „Plugin hochladen“, Hinweis „nuevo5-Store folgt bald“; Store-Startseite, Suche, Kategorien, Konto, Käufe, Lizenzen, Updates aus dem Store, Premium- und Import/Export-Teaser ausgeblendet; keine Fehlermeldung „Store nicht verfügbar“ (Migration 3009) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-12 | [Store-Anbindung abgeschaltet](docs/handbuch/STICHPUNKTE.md#store-anbindung-abgeschaltet) |
| Einrichtungsassistent ohne Store: PayPal- und Empfehlungsschritt ausgeblendet, keine Verbindungsprüfung und kein Fehlerkasten, Demodaten-Schritt nennt `bin/console nuevo5:demodata:install`, Abschluss nur mit nuevo5-Dokumentation | umgesetzt | Betreiber | 2026-12-12 | [Store-Anbindung abgeschaltet](docs/handbuch/STICHPUNKTE.md#store-anbindung-abgeschaltet) |
| Lizenz- und Subscription-Warnungen (`SubscriptionWarning`), Lizenzspalte und „Lizenzen synchronisieren“ ohne Store abgeschaltet; Lizenzprüfung im Update-Assistenten wird übersprungen | umgesetzt | Betreiber | 2026-12-12 | [Store-Anbindung abgeschaltet](docs/handbuch/STICHPUNKTE.md#store-anbindung-abgeschaltet) |
| `sw:store:*`-Befehle als veraltet gekennzeichnet; bei abgeschaltetem Store Meldung „not available in nuevo5“ und Exit-Code 1 | umgesetzt | Betreiber, Entwicklung | 2026-12-12 | [Store-Anbindung abgeschaltet](docs/handbuch/STICHPUNKTE.md#store-anbindung-abgeschaltet) |
| Backend-Update (SwagUpdate) standardmäßig aus, Schalter `update.enabled` und `update.url` | umgesetzt | Betreiber | 2026-12-11 | [Backend-Update abgeschaltet](docs/handbuch/STICHPUNKTE.md#backend-update-abgeschaltet) |
| Nutzungs-Tracking in Einrichtungsassistent und Installer entfernt (`doTrackEvent()` sendet nichts) | umgesetzt | Betreiber | 2026-12-11 | [Kein Nutzungs-Tracking](docs/handbuch/STICHPUNKTE.md#kein-nutzungs-tracking) |
| `StoreClient`-Konstruktor ohne `UniqueIdGeneratorInterface` (Plugin-Bruch „gering“) | umgesetzt | Plugin-Anbieter | 2026-12-11 | [Plugin-Bruch StoreClient](docs/handbuch/STICHPUNKTE.md#plugin-bruch-storeclient) |
| Kein Abruf des News-Feeds der shopware AG mehr; einzige Verbindung im Standard ist der News-Feed von nuevo5.de (höchstens alle 8 Stunden, abschaltbar); Backend-CSS ohne Platzhalterbild von placehold.it | umgesetzt | Betreiber | 2026-12-12 | [nuevo5 News im Dashboard](docs/handbuch/STICHPUNKTE.md#nuevo5-news-im-dashboard) |

## Sicherheit

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| CLI-Download aus dem Store (`sw:store:download`) prüft die SHA-1-Prüfsumme vor dem Entpacken wie der Backend-Weg | umgesetzt | Betreiber | 2026-12-12 | [Store-Anbindung abgeschaltet](docs/handbuch/STICHPUNKTE.md#store-anbindung-abgeschaltet) |
| Schwachstellenprozess und vertrauliche Meldewege in `SECURITY.md` (CRA-Einordnung) | umgesetzt | Betreiber, Entwicklung | 2026-12-11 | [Projektdokumentation](docs/handbuch/STICHPUNKTE.md#projektdokumentation) |
| Bekannte Schwachstellen der Abhängigkeiten in `SECURITY.md` eingeordnet (Abschnitt 7.1: Paket, Schwere, Behebung in Phase B bzw. D); Hinweis „Vorabversion, nicht für den Produktivbetrieb“ oben in `README.md` | umgesetzt | Betreiber, Entwicklung | 2026-12-12 | [Bekannte Schwachstellen der Abhängigkeiten](docs/handbuch/STICHPUNKTE.md#bekannte-schwachstellen-der-abhaengigkeiten) |
| Sicherheitsupdates der Abhängigkeiten innerhalb ihrer Hauptversion vor den Paket-Upgrades (PHP-Pakete, npm-Werkzeuge der Themes, `vendor-bin/cs-fixer`), siehe `docs/ROADMAP.md` Phase A; `composer audit` 56 → 38 Hinweise, Rest (Guzzle, AWS SDK, Symfony 4.4 u. a.) mit Begründung in `SECURITY.md` Abschnitt 7.1 | umgesetzt | Betreiber | 2026-12-12 | [Bekannte Schwachstellen der Abhängigkeiten](docs/handbuch/STICHPUNKTE.md#bekannte-schwachstellen-der-abhängigkeiten) |
| Abhängigkeiten für HTTP-Client und Medienspeicher auf dem neuesten Stand ihrer Hauptversion: Guzzle 7.18 (alle Guzzle-Hinweise behoben), `guzzlehttp/promises` 2, AWS SDK 3.365, Google Cloud Storage 1.38; `composer audit` 38 → 24 Hinweise; Grenzen (AWS SDK, Google-Pakete) in `SECURITY.md` Abschnitt 7.1 (Phase B, B7, Teil 1) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-13 | [Bekannte Schwachstellen der Abhängigkeiten](docs/handbuch/STICHPUNKTE.md#bekannte-schwachstellen-der-abhaengigkeiten) |
| Übrige Laufzeit-Abhängigkeiten und `recovery/common` auf dem neuesten Stand ihrer Hauptversion (u. a. `voku/anti-xss` 4.1.50 mit Korrekturen am XSS-Filter, Monolog 2.11, less.php 4.4 mit gleichem CSS, ramsey/uuid 4.10, Pimple 3.6) (Phase B, B7, Teil 2) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-13 | [Bekannte Schwachstellen der Abhängigkeiten](docs/handbuch/STICHPUNKTE.md#bekannte-schwachstellen-der-abhaengigkeiten) |
| Doctrine-Nebenpakete auf dem neuesten Stand ihrer Hauptversion (`doctrine/persistence` 3.4, `doctrine/annotations` 1.14.4, `doctrine/inflector` 2.1, `doctrine/deprecations` 1.2, `beberlei/doctrineextensions` 1.4); ORM, DBAL und Common unverändert bis D1 (Phase B, B7, Teil 3) | umgesetzt | Plugin-Anbieter, Entwicklung | 2026-12-13 | [Bekannte Schwachstellen der Abhängigkeiten](docs/handbuch/STICHPUNKTE.md#bekannte-schwachstellen-der-abhaengigkeiten) |
| Doctrine DBAL 3.10 und ORM 2.20 als Brücke zu ORM 3 / DBAL 4 (`beberlei/doctrineextensions` 1.5); `Shopware()->Db()`, `Shopware()->Models()`, `dbal_connection` und Repository-Methoden bleiben; Übergangslösungen für Parameter mit Doppelpunkt, `FETCH_GROUP` und den Typ `json_array`; Plugin-Änderungen mit Vorher/Nachher-Beispielen und Rector-Regeln (Phase D, D1a) | in Arbeit | Plugin-Anbieter, Entwicklung | 2026-12-13 | [Doctrine DBAL 3 / ORM 2.20](docs/handbuch/STICHPUNKTE.md#doctrine-dbal-3-orm-2-20) |
| PHP 8.3 bis 8.5 als Plattform: `require.php` `~8.3.0 \|\| ~8.4.0 \|\| ~8.5.0`, Sperrdatei für PHP 8.3, Versionsprüfungen in Installer, `shopware.php`, Systeminfo und Performance-Prüfung (empfohlen 8.4); PHP 7.4 bis 8.2 entfallen (Phase B, B2) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-12 | [PHP-Versionen der Entwicklungsfassung](docs/handbuch/STICHPUNKTE.md#php-versionen-der-entwicklungsfassung) |
| CI-Sammeljob „CI-Ergebnis“ für den Branch-Schutz; Tests und Referenz-Testset auf PHP 8.3, 8.4 und 8.5 als Pflicht (8.4/8.5 seit B8, vorher Probe-Jobs), Lint 8.3 bis 8.5 Pflicht und 8.6 experimentell (Phase B, B2 und B8) | umgesetzt | Entwicklung | 2026-12-12, erweitert 2026-12-13 | [CI-Workflow](docs/handbuch/STICHPUNKTE.md#ci-workflow) |
| Support-Regel: gepflegte Release-Linien, Dauer der Sicherheitsupdates, unterstützte PHP-Versionen (gilt ab dem ersten Release) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-11 | [Support-Zeitraum und PHP-Versionen](docs/handbuch/STICHPUNKTE.md#support-zeitraum-und-php-versionen) |

Die abgeschalteten Verbindungen (Store, Update, Tracking) stehen im Bereich „Verbindungen nach außen und Datenschutz“.

## Umstieg von Shopware 5

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Umstiegs-Check `tools/umstiegs-check/nuevo5-umstiegs-check.php`: prüft einen Shopware-5.7-Shop vor dem Umstieg nur lesend (Shopware-Version und Migrationen, Datenbank-Server, -Rechte und -Größe, PHP-Version, -Erweiterungen und -Einstellungen, `php8.3`–`php8.5` im Suchpfad, Plugins mit verschlüsselten Dateien, Freigabe in `plugin.xml`, PHP-Bedingung in `composer.json`, mPDF und Kerneingriffen, Themes, Speicherplatz, Schreibrechte, Änderungen in nuevo5); PHP 7.4 bis 8.5, nur Kommandozeile, Text oder JSON, Exit-Code 0/1/2 | in Arbeit | Betreiber | 2026-12-13 | [Umstiegs-Check](docs/handbuch/STICHPUNKTE.md#umstiegs-check) |
| Anleitung „Umstieg von Shopware 5 auf nuevo5“ in Alltagssprache: Voraussetzungen, Check, Sicherung und ihre Prüfung, Wartungsmodus, Software und PHP-Version in einem Schritt, Updater, Prüfung danach, Rückweg (`docs/handbuch/umstieg-von-shopware-5.md`); Release-Paket zu verifizieren | in Arbeit | Betreiber | 2026-12-13 | [Umstieg von Shopware 5](docs/handbuch/STICHPUNKTE.md#umstieg-von-shopware-5) |
| Kommandozeilen-Updater (`php recovery/update/index.php`, ohne Argument) und -Installer laufen unter PHP 8.4 und 8.5: Deprecations der mitgelieferten Bibliotheken und mit `@` unterdrückte Meldungen brechen nicht mehr ab, Fehler und Warnungen weiterhin; Startprobe in den Recovery-Tests auf 8.3 bis 8.5 | umgesetzt | Betreiber | 2026-12-13 | [Umstieg von Shopware 5](docs/handbuch/STICHPUNKTE.md#umstieg-von-shopware-5) |

## Entwicklung und CI

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| CI-Workflow: PHP-Lint, `composer audit`, Shop-Installation, PHPUnit, PHPStan, PHP-CS-Fixer, Prüfung von Dateiköpfen, Fremdlizenzen, SBOM und Aufräumliste für Updates, DCO-Sign-off in Pull Requests, Actions auf Commit-SHAs | umgesetzt | Entwicklung | 2026-12-11, erweitert 2026-12-12 | [CI-Workflow](docs/handbuch/STICHPUNKTE.md#ci-workflow) |
| PHP-Lint ohne Kompilier-Deprecations auf PHP 8.3 bis 8.5; Deprecations auf 8.3 bis 8.5 sind ein Fehler, auf 8.6 Bericht (Phase B, B4: Zend, Smarty, zwei Kerndateien; Lint 8.2 entfällt mit B2) | umgesetzt | Entwicklung | 2026-12-12 | [CI-Workflow](docs/handbuch/STICHPUNKTE.md#ci-workflow) |
| Keine Laufzeit-Deprecations von PHP 8.4/8.5 im eigenen Code (`E_STRICT`, `E_USER_ERROR`, CSV-`$escape`, `xml_set_object`, `PDO::MYSQL_ATTR_INIT_COMMAND`, `setAccessible`, `SplObjectStorage::contains`, `curl_close`, `imagedestroy`, `utf8_*`, `date_sunrise`); Deprecation-Bericht listet Funde im eigenen Code mit Datei und Zeile (Phase B, B5) | umgesetzt | Entwicklung, Plugin-Anbieter | 2026-12-13 | [PHP-Versionen der Entwicklungsfassung](docs/handbuch/STICHPUNKTE.md#php-versionen-der-entwicklungsfassung) |
| Gleiche Rundung von Geldbeträgen auf PHP 8.3, 8.4 und 8.5 (`Nuevo5\Math\Rounding` statt `round()`/`number_format()` in Warenkorb, Bestellung, Belegen und Preisberechnung; PHP 8.4 rundet ohne Vorrundung) (Phase B, B5) | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-13 | [PHP-Versionen der Entwicklungsfassung](docs/handbuch/STICHPUNKTE.md#php-versionen-der-entwicklungsfassung) |
| Deprecation-Bericht für `vendor/` und Laufzeit in den CI-Jobs für PHP 8.4/8.5 (`.github/scripts/deprecation-report.sh`; Phase B, B0 als Probe-Jobs, seit B8 Pflicht-Jobs); Testsuite startet über `tests/phpunit.php`, das Deprecations beim Laden von Dateien unter `vendor/` nicht ausgibt, sondern nur ins PHP-Fehlerlog schreibt, damit Tests in eigenem Prozess nicht an Fremdpaketen scheitern; Deprecations im eigenen Code bleiben sichtbar (Phase B, B8) | umgesetzt | Entwicklung | 2026-12-12, erweitert 2026-12-13 | [CI-Workflow](docs/handbuch/STICHPUNKTE.md#ci-workflow) |
| Entwicklungswerkzeuge auf aktuellem Stand ihrer Hauptversion: PHPStan 1.12, PHPUnit 9.6, Prophecy 1.27, PHP-CS-Fixer 3.95; laufen auf PHP 8.2 bis 8.5 (Phase B, B3) | umgesetzt | Entwicklung | 2026-12-12 | [Werkzeugkonfiguration](docs/handbuch/STICHPUNKTE.md#werkzeugkonfiguration) |
| CI-Job „Plugin-Schema (libxml2 aktuell)“ kompiliert alle XML-Schemata mit aktuellem libxml2 (Homebrew auf macOS) (Phase B, zu B1) | umgesetzt | Entwicklung | 2026-12-12 | [CI-Workflow](docs/handbuch/STICHPUNKTE.md#ci-workflow) |
| Prüfung der Lizenz-Dateiköpfe (`.github/scripts/check-php-headers.sh`, seit 2026-12-13 auch `tools/`), `.php-cs-fixer.php` ohne `header_comment` | umgesetzt | Entwicklung | 2026-12-11 | [Lizenz-Dateiköpfe prüfen](docs/handbuch/STICHPUNKTE.md#lizenz-dateikoepfe-pruefen) |
| Referenz-Testset Teil 1 (`docs/REFERENZ-TESTSET.md`, `.github/scripts/reference-smoke.sh`) | umgesetzt | Entwicklung | 2026-12-11 | [Referenz-Testset](docs/handbuch/STICHPUNKTE.md#referenz-testset) |
| Neue Tests (Lizenzvorspann, Branding, StoreClient, Store-Verfügbarkeit, Prüfsumme des CLI-Downloads, Lizenzprüfung, `sw:store:*`, PDF, JS-Komprimierung, SwagUpdate, Installer, Migrationen 3000 bis 3013, Filternamen im Sprachshop, eigene Demodaten) | umgesetzt | Entwicklung | 2026-12-11 | [Tests dieses Projekts](docs/handbuch/STICHPUNKTE.md#tests-dieses-projekts) |
| `.gitattributes`: Pflichthinweise (README, CHANGELOG, THIRD-PARTY-NOTICES) bleiben in Archiven | umgesetzt | Entwicklung | 2026-12-11 | [Werkzeugkonfiguration](docs/handbuch/STICHPUNKTE.md#werkzeugkonfiguration) |

## Composer und SBOM

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Paketname `hq-gmbh/nuevo5` mit `replace` auf `shopware/shopware` 5.7.20, Lizenz `AGPL-3.0-only` | umgesetzt | Plugin-Anbieter, Entwicklung | 2026-12-11 | [Composer-Paketname](docs/handbuch/STICHPUNKTE.md#composer-paketname) |
| SBOM (CycloneDX 1.5), Lizenzübersicht, Lizenzrichtlinie, `sbom.php generate\|check\|notices` | umgesetzt | Entwicklung | 2026-12-11 | [SBOM und Lizenzprüfung](docs/handbuch/STICHPUNKTE.md#sbom-und-lizenzpruefung) |
| Kein Verweis mehr auf das aufgegebene Paket `symfony/debug` im Kern (Phase B, B6); seit D2a (Symfony 5.4) auch nicht mehr in der Sperrdatei | umgesetzt | Plugin-Anbieter, Entwicklung | 2026-12-13 | [Bekannte Schwachstellen der Abhängigkeiten](docs/handbuch/STICHPUNKTE.md#bekannte-schwachstellen-der-abhaengigkeiten) |
| Symfony 5.4 LTS statt 4.4 (Phase D, D2a, Zwischenschritt ohne eigenes Release), auch in `recovery/common` für Installer und Updater; AWS SDK 3.413; `composer audit` 24 → 2 Hinweise, keine zu Symfony und AWS SDK mehr; Brücken für `Container::set()` mit Nicht-Objekten und den Controller-Tag `shopware.controller` | in Arbeit | Betreiber, Plugin-Anbieter, Entwicklung | 2026-12-13 | [Symfony 5.4: Änderungen für Plugins](docs/handbuch/STICHPUNKTE.md#symfony-54-aenderungen-fuer-plugins), [Hinweise für Betreiber](docs/handbuch/STICHPUNKTE.md#symfony-54-hinweise-fuer-betreiber) |
| Composer-Abhängigkeiten für PDF: `dompdf/dompdf` und Hilfspakete statt `mpdf/mpdf`; `matthiasmullie/minify` | umgesetzt | Entwicklung | 2026-12-11 | [PDF-Belege mit Dompdf](docs/handbuch/STICHPUNKTE.md#pdf-belege-mit-dompdf) |
| Smarty 4.6 aus Composer (`smarty/smarty`, LGPL-3.0) statt der eingebetteten, gepatchten Kopie von Smarty 3.1.12; Anpassungen von Shopware als Erweiterungen über die Schnittstellen von Smarty in Enlight und `engine/Nuevo5/Components/Template` (Snippets, `extendsTemplate()`/`extendsBlock()`, Ressource `parent:`, Blöcke in eingebundenen Vorlagen, Zeilenumbrüche wie bisher); PHP-Funktionen der Sicherheitsliste als Modifier registriert (Phase D, D3) | in Arbeit | Betreiber, Plugin-Anbieter, Entwicklung | 2026-12-13 | [Smarty 4: Änderungen für Themes und Plugins](docs/handbuch/STICHPUNKTE.md#smarty-4-aenderungen-fuer-themes-und-plugins) |

## Entfernt

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| mPDF (`mpdf/mpdf`, GPL-2.0-only) | entfernt | Betreiber, Plugin-Anbieter | 2026-12-11 | [Plugin-Bruch mPDF](docs/handbuch/STICHPUNKTE.md#plugin-bruch-mpdf) |
| JSMin-Port unter der JSON-Lizenz (ersetzt durch Kompatibilitätsklasse) | entfernt | Plugin-Anbieter | 2026-12-11 | [JSMin-Kompatibilitätsklasse](docs/handbuch/STICHPUNKTE.md#jsmin-kompatibilitaetsklasse) |
| Installer-Schritt „Shopware-Lizenz“ für kommerzielle Editionen (`edition.php`) | entfernt | Betreiber | 2026-12-11 | [Installer-Lizenzschritt](docs/handbuch/STICHPUNKTE.md#installer-lizenzschritt) |
| Backend-Menüeintrag „Support“ (Shopware-Konto) | entfernt | Betreiber | 2026-12-11 | [Hilfelinks und Feedback-Eintrag](docs/handbuch/STICHPUNKTE.md#hilfelinks-und-feedback-eintrag) |
| Grundeinstellung „Shopware-Lizenz“ (`CoreLicense`), Menüeinträge „Premium Plugins“ und „Import/Export“ (Store-Teaser, ausgeblendet), Start des Update-Assistenten Shopware 4 → 5 (Migration 3009) | entfernt | Betreiber | 2026-12-12 | [Store-Anbindung abgeschaltet](docs/handbuch/STICHPUNKTE.md#store-anbindung-abgeschaltet) |
| Ext JS `ext-all-dev.js` (Dateikopf der kommerziellen Lizenz) und `bootstrap.js`; Icon-Schrift `scc.woff` (Backend, Installer, Updater); `shopware.woff2` im Theme `Responsive`; ungenutzte Bildschirmfotos `images/customer_stream/*.jpg` | entfernt | Betreiber, Plugin-Anbieter | 2026-12-12 | [Neutrale Grafiken](docs/handbuch/STICHPUNKTE.md#neutrale-grafiken) |
| `CLA.md` (Contributor License Agreement der shopware AG) | entfernt | Entwicklung | 2026-12-11 | [Projektdokumentation](docs/handbuch/STICHPUNKTE.md#projektdokumentation) |
| Upstream-Workflows, `.danger.php`, `.gitlab-ci.yml`, `.envrc`, `devenv.*` | entfernt | Entwicklung | 2026-12-11 | [Entfernte Upstream-Infrastruktur](docs/handbuch/STICHPUNKTE.md#entfernte-upstream-infrastruktur) |

## Geplant

Alle Vorhaben sind unverbindlich, ohne Zusage zu Zeitpunkt oder Umfang. Quelle ist [`docs/ROADMAP.md`](docs/ROADMAP.md).

| Funktion | Status | Zielgruppe | seit | Handbuch |
|---|---|---|---|---|
| Unterstützung PHP 8.3 bis 8.5 (Phase B, Teil des ersten Releases zusammen mit modernisiertem Stack und neuem Backend; PHP 8.6 experimentell in der CI), Sicherheits-Patches der Abhängigkeiten, siehe `docs/ROADMAP.md` | geplant | Betreiber, Plugin-Anbieter | 2026-12-11 | – |
| Interaktive Storefront-Teile (Warenkorb, Dialoge, Filter, Varianten, Checkout) als Vue-3-Komponenten mit eingebauter Barrierefreiheit; Storefront bleibt server-gerendert, siehe `docs/ROADMAP.md` Phase F | geplant | Betreiber, Theme- und Plugin-Anbieter | 2026-12-12 | – |
| Technische Namen in D6: Kern von `Shopware\` nach `Nuevo5\` mit Kompatibilitätsbrücke für Plugins; Header und Cookies mit nuevo5-Namen und Übergangsfrist, siehe `docs/ROADMAP.md` Phase D | geplant | Plugin-Anbieter, Betreiber | 2026-12-12 | – |
| Umstieg von Shopware 5.7 in jeder Version, von Betreibern selbst durchführbar: Prüfung vorab, Sicherung, Assistent im Browser und Konsole, Prüfbericht, Anleitung; vor jedem Release getestet, siehe `docs/ROADMAP.md` (Grundsatz). Umstiegs-Check und Anleitung in Arbeit (siehe „Umstieg von Shopware 5“) | geplant | Betreiber | 2026-12-12 | [Umstieg von Shopware 5](docs/handbuch/STICHPUNKTE.md#umstieg-von-shopware-5) |
| Umstiegs-Check ausbauen: Reste verschlüsselter Plugins als Altlast mit Hinweis (entfernen oder aktuelle Version beim Hersteller holen); Einträge in `s_core_licenses` als Hinweis, dass die Lizenzen erhalten bleiben. Zusage: Lizenzdaten bestehender Plugins bleiben beim Umstieg erhalten, Store-Anbindung nur nach Entscheidung der Betreiber (`store.enabled`, Standard aus), keine Umgehung von Lizenzprüfungen, siehe `docs/ROADMAP.md` (Grundsatz) | geplant | Betreiber | 2026-12-13 | [Umstiegs-Check](docs/handbuch/STICHPUNKTE.md#umstiegs-check) |
| Odoo-Anbindung als eigenständiges Anbieter-Plugin der HQ GmbH nach dem ersten Release; Anforderungen an Plugin-SDK und Admin-API bei C4, siehe `docs/ROADMAP.md` | geplant | Betreiber, Plugin-Anbieter | 2026-12-12 | [Anbindungen an externe Systeme](docs/handbuch/STICHPUNKTE.md#anbindungen-an-externe-systeme) |
| Rechtliche Pflichten für Shops R1 bis R8 als abschaltbare Funktionen (z. B. Widerrufsbutton, E-Rechnung, GPSR, Barrierefreiheit), siehe `docs/ROADMAP.md` Phase R | geplant | Betreiber | 2026-12-11 | – |
| Automatischer Test der Barrierefreiheit der Storefront nach WCAG 2.1 A und AA im Referenz-Testshop (zuerst Bericht in der CI, nach Abschluss von R5 Pflicht und Punkt der Release-Checkliste; Werkzeuge nur in Entwicklung und CI), siehe `docs/ROADMAP.md` R5 | geplant | Entwicklung, Betreiber | 2026-12-13 | – |
| Neues Backend (Vue 3, Vite, Vuetify, neue Admin-API) mit Kompatibilitätsmodus für Ext-JS-Plugins; die Admin-API deckt alles ab, was das neue Backend kann (versioniert und dokumentiert), siehe `docs/ROADMAP.md` Phase C | geplant | Betreiber, Plugin-Anbieter | 2026-12-11, erweitert 2026-12-13 | – |
| Plugin-Importer für Plugin-Anbieter (Prüfen, Anpassen, Testen eigener Shopware-5-Plugins), siehe `docs/ROADMAP.md` | geplant | Plugin-Anbieter | 2026-12-11 | – |
| Plugin-Migrationstool nach dem Umstiegs-Check, parallel zum Stack-Umbau mitgeführt (Regeln je Schritt: Doctrine, Symfony, Smarty 4, jQuery-Ersatz) und fertig zum ersten Release: passt Plugins mit Rector und eigenen nuevo5-Regeln an PHP 8.3–8.5 und an Änderungen von nuevo5 an; nur lokale Kopie, Diff vor dem Schreiben, kein Hochladen; für Open-Source-Plugins, bei anderer oder unbekannter Lizenz nur nach bestätigter schriftlicher Zustimmung des Herstellers bzw. Lizenzgebers zur Anpassung an PHP 8.x und zur Nutzung in nuevo5; verschlüsselte Plugins bleiben unverändert, siehe `docs/ROADMAP.md` (Grundsatz) | geplant | Betreiber | 2026-12-13 | – |
| nuevo5-Store: signierter Plugin-Katalog, Prüfen und Installieren per Konsole/Composer, Plugin-Modul im neuen Backend, Hersteller-Portal, später auch kostenpflichtige Plugins; Update-Prüfung nur nach Zustimmung, siehe `docs/ROADMAP.md` | geplant | Betreiber, Plugin-Anbieter | 2026-12-12 | – |
| KI-Schnittstelle (anbieterunabhängig, standardmäßig aus, Anbieter als Plugins), siehe `docs/ROADMAP.md` Phase K | geplant | Betreiber, Plugin-Anbieter | 2026-12-11 | – |
| Einkaufen über KI-Assistenten nach dem ersten Release: verknüpfte strukturierte Daten (JSON-LD), Feed-Vorlage und Pflichtfelder (Stufe 1), lesende Store-API mit MCP-/UCP-Anbindung als Plugin (Stufe 2), Checkout-API und signierte Webhooks im Kern, standardmäßig aus, Protokoll- und Zahlungsadapter als Plugins (Stufe 3); Kern protokollneutral, keine Verbindung nach außen ohne Einschalten, siehe `docs/ROADMAP.md` | geplant | Betreiber, Plugin-Anbieter | 2026-12-13 | – |
| ERP-Plugin (Open Source, Lager, Einkauf, Retouren, E-Rechnung, DATEV-Export als Datei), siehe `docs/ROADMAP.md` Phase E | geplant | Betreiber | 2026-12-11 | – |
