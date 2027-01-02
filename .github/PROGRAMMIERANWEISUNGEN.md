# Programmieranweisungen – lizenzrechtliche Vorgaben

Verbindliche Arbeitsanweisung für alle, die Code in diesem Repository schreiben oder ändern, ob Mensch oder Werkzeug (Code-Assistenten, Generatoren, Skripte). Sie fasst die lizenzrechtlichen Pflichten als Handlungsanweisung zusammen. Maßgeblich bleiben [`CONTRIBUTING.md`](../CONTRIBUTING.md) (Abschnitte 5–9), [`license.txt`](../license.txt), [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](../LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt) und [`THIRD-PARTY-NOTICES.md`](../THIRD-PARTY-NOTICES.md). Bei Widerspruch gilt `CONTRIBUTING.md`; der Widerspruch wird per PR behoben.

> Diese Datei liegt unter `.github/` und ist damit per `.gitattributes` (`.github/ export-ignore`) **nicht Teil von Release-Archiven** (`git archive`, GitHub-ZIP, Composer-Dist). Im Git-Klon ist sie enthalten.
>
> Keine Rechtsberatung. Offene Rechtsfragen werden mit „zu verifizieren“ markiert und der Projektleitung vorgelegt, nicht selbst entschieden.

## 0. Kurzfassung: vor jeder Änderung

1. Welche Lizenz hat die Datei, die ich ändere? → Abschnitt 1
2. Ist es eine Upstream-Datei, die ich zum ersten Mal ändere? → Änderungsvermerk, Abschnitt 2
3. Lege ich eine neue Datei an? → Projektkopf mit SPDX-Kennung `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`, Abschnitt 3
4. Übernehme ich fremden Code, eine Bibliothek, ein Bild, eine Schrift oder einen Text? → Abschnitt 4
5. Berühre ich Lizenz-, Copyright-, Marken- oder Quellcodehinweise? → nicht entfernen, Abschnitte 5–7
6. Baue ich eine Verbindung nach außen, eine Sperre oder etwas Kostenpflichtiges ein? → verboten ohne Freigabe, Abschnitte 8–9
7. Changelog-Eintrag, DCO-Sign-off, Prüfskripte → Abschnitt 10
8. Featureliste und Handbuch-Stichpunkte nachführen → Abschnitt 11

## 1. Welche Lizenz gilt für welchen Code

| Bereich | Lizenz für eigene Änderungen | Grundlage |
|---|---|---|
| Kern (`engine/Shopware`, `engine/Nuevo5`, `_sql`, `recovery`, `bin`, `tests` …) | `AGPL-3.0-only` mit der nuevo5-Plugin-Erlaubnis (neue Dateien: SPDX `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`); für das Material der shopware AG darin gilt deren Zusatzerlaubnis aus `license.txt` | Dateiköpfe Upstream, `license.txt`, `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt` |
| Backend auf Basis von Ext JS (`themes/Backend/ExtJs`, `engine/Library/ExtJs`) | **GPL-3.0** | `engine/Library/ExtJs/license.txt` |
| Themes `Bare` und `Responsive` (`themes/Frontend`) | Originalteile **MIT** (Hinweise bleiben); Änderungen dieses Projekts `AGPL-3.0-only` | `LICENSE-MIT` der Themes |
| Eingebettete Bibliotheken (`engine/Library/*`, `themes/Frontend/Responsive/frontend/_public/vendors/*`) | Lizenz der jeweiligen Bibliothek (Smarty/TinyMCE LGPL, Zend/Enlight BSD-3-Clause, Doctrine MIT …) | `THIRD-PARTY-NOTICES.md` Abschnitte 1, 2 |
| Dateien mit eigenem Lizenzkopf | Lizenz dieses Kopfs | Dateikopf |
| Eigenständige eigene Codebeispiele (Dokumentation/Handbuch, Beispiel-Plugins, Plugin-Vorlagen) der HQ GmbH oder berechtigter Mitwirkender | **MIT-0** (SPDX `MIT-0`, Hinweis am Codeblock „MIT-0: frei kopierbarer eigener Beispielcode“) | `LICENSES/MIT-0.txt`, `CONTRIBUTING.md` 5.4a |
| Eigene Dateien des Plugin-SDK in `plugin-sdk/admin/` und `plugin-sdk/webhook/` (Typen und Helfer, die Hersteller übernehmen) | **MIT** (SPDX `MIT`) | `LICENSES/MIT.txt`, `plugin-sdk/README.md`, `CONTRIBUTING.md` 5.4a |
| Codebeispiele mit übernommenen oder abgeleiteten Shopware-Bestandteilen | **AGPL-3.0** (Hinweis „AGPL-3.0: Shopware-basierter Code, bleibt unter der AGPL“); bei gemischten Beispielen MIT-0 nur für eindeutig abgrenzbare eigene Teile | `CONTRIBUTING.md` 5.4a |

Regeln:
- **Codebeispiele:** MIT-0 nur nach der Abgrenzungsregel (`CONTRIBUTING.md` 5.4a), keine Einzelbewertung, sondern Kennzeichnung am Codeblock bzw. per SPDX. Bestehende Beispiele nicht pauschal umkennzeichnen; sie bleiben AGPL, bis Shopware-Fragmente identifiziert sind.
- **Nur `AGPL-3.0-only`** (Ausnahme: Codebeispiele und Dateien des Plugin-SDK nach 5.4a), nie „or later“, nie „Dual License“, nie „proprietär“, keine zusätzliche Lizenz. Die proprietäre Lizenz der shopware AG gilt hier nicht und kann nicht vergeben werden.
- **Zwei getrennte Plugin-Erlaubnisse nach § 7**, nie vermischen:
  - Die **Zusatzerlaubnis der shopware AG** in `license.txt` ist wortgleich zu erhalten, ebenso die Erläuterung dazu. Sie gilt im Rahmen ihrer ursprünglichen Voraussetzungen und wird **nicht** auf Beiträge zu nuevo5 ausgedehnt.
  - Die **nuevo5-Plugin-Erlaubnis** in `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt` erteilen die HQ GmbH und die Mitwirkenden für ihre eigenen Beiträge (Beitragserklärung, `CONTRIBUTING.md` Abschnitt 8). Sie gilt für vollständig selbst geschriebene Plugins und Themes (Name und SPDX-Kennung bleiben trotz der Erweiterung auf Themes). Sie gilt nicht für Material der shopware AG und nicht für Material Dritter.
  - In eigenen Texten nie schreiben, eine Erlaubnis gelte „pauschal für alle Beiträge“ oder „für das gesamte Werk“.
- Code darf nie so gebaut werden, dass Plugins dafür zwingend AGPL-Code kopieren müssen, wo vorher eine Schnittstelle genügte.
- `composer.json`: `"license": "AGPL-3.0-only"` (bleibt so: Composer und die CycloneDX-SBOM erwarten dort eine Kennung aus der SPDX-Liste; die Plugin-Erlaubnisse stehen in `license.txt` und `LICENSES/`).

## 2. Upstream-Dateien ändern (AGPLv3 § 5 a)

- Beim **ersten** Ändern einer Upstream-Datei den Vermerk direkt unter bzw. als letzte Zeile des bestehenden Kopfkommentars ergänzen. Der bestehende Kopf bleibt vollständig erhalten.

  ```php
   * Modified by the nuevo5 project (HQ GmbH and contributors)
   * since YYYY-MM-DD; see CHANGELOG.md and the Git history for details.
  ```
- JavaScript, Smarty, Less, XML, SQL: derselbe Text in der Kommentarsyntax der Datei. Dateien ohne Kommentarmöglichkeit (JSON, Bilder) nur im Changelog kennzeichnen.
- Spätere Änderungen derselben Datei brauchen keinen neuen Vermerk.
- Die CI prüft PHP-Dateien mit `.github/scripts/check-php-headers.sh` gegen den ersten Commit (unveränderter Upstream-Import). Für andere Dateitypen gibt es keine automatische Prüfung: selbst darauf achten.
- `php-cs-fixer` darf die Köpfe nicht umschreiben; die Regel `header_comment` bleibt deaktiviert.

## 3. Neue Dateien

Jede neue Datei bekommt den Projektkopf mit der SPDX-Kennung `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` (PHP-Beispiel; JavaScript, Shell, Smarty, XML, Markdown sinngemäß in deren Kommentarsyntax). Kein `WITH`-Ausdruck, die Ausnahme steht nicht in der SPDX-Liste:

```php
<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) YYYY HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */
```

- Die frühere Kennung `AGPL-3.0-only` im Projektkopf neuer Dateien ist ein Fehler (`check-php-headers.sh` prüft alle Dateitypen darauf). Upstream-Dateien behalten ihren Kopf; die nuevo5-Plugin-Erlaubnis für die nuevo5-Änderungen darin ergibt sich aus dem Geltungsbereich der Lizenzdatei. Köpfe von Upstream-Dateien deshalb nicht umschreiben.
- Neue Dateien im Ext-JS-Backend: `SPDX-License-Identifier: GPL-3.0-only` statt AGPL (zu verifizieren: ob `GPL-3.0-only` oder `GPL-3.0-or-later` der Ext-JS-Lizenz entspricht; bis zur Klärung vor dem Anlegen die Maintainer fragen).
- Ausgenommen sind Dateien in Plugin-Verzeichnissen Dritter (`Plugins/Community`, `Plugins/Local`) und `vendor/`.
- Code-Kommentare auf Englisch.
- **Namespace für neuen Code:** Neue PHP-Klassen des Kerns liegen im Namespace `Nuevo5\` unter `engine/Nuevo5/` (PSR-4, z. B. `Nuevo5\Components\News\NewsProvider` in `engine/Nuevo5/Components/News/NewsProvider.php`). DI-Service-ID ist der volle Klassenname. Ausnahmen: Migrationen (`_sql/migrations`, Klassen `Migrations_Migration…`), Tests (`Shopware\Tests\…`, bis die Tests umziehen) und Dateien, die eine Upstream-Klasse an Ort und Stelle ändern. Bestehende `Shopware\…`-Klassen werden nicht einzeln verschoben; die Umstellung des Kerns mit Kompatibilitätsbrücke ist für D6 geplant (`docs/ROADMAP.md`).

## 4. Fremdcode, Abhängigkeiten, Bilder, Schriften, Texte

**Erlaubt** (Hinweise erhalten): AGPL-3.0, GPL-3.0(-or-later), GPL-2.0-or-later, LGPL-2.1(-or-later), LGPL-3.0, MIT, MIT-0, BSD-2/3-Clause, ISC, Apache-2.0, Zlib, 0BSD, CC0-1.0, Unlicense, MPL-2.0 (nicht „Incompatible With Secondary Licenses“), Schriften unter OFL-1.1 oder Apache-2.0. Für Composer-Laufzeitpakete gilt die Liste in [`license-policy.json`](./license-policy.json).

**Verboten:**
- **GPL-2.0-only** (Beispiel: mPDF wurde deshalb entfernt und darf nicht zurückkommen)
- Lizenzen mit Nutzungseinschränkung, z. B. JSON-Lizenz („Good, not Evil“), CC-BY-NC, SSPL, „nur zur Ansicht“
- Code ohne erkennbare Lizenz: Foren, Blogs, Stack Overflow ohne Lizenzangabe, Gists ohne Lizenz
- proprietärer Code: kommerzielle Plugins, Enterprise-/Professional-Editionen und Store-Plugins der shopware AG, Kundenprojekte, Verträge, interne Quellen
- Code, den ein Werkzeug erkennbar aus einer Quelle mit unbekannter oder unzulässiger Lizenz wiedergibt: verwerfen und neu schreiben

**Besondere Quellen:**
- spätere Commits aus `shopware5/shopware` (AGPL-3.0): erlaubt; Upstream-Commit und Link in Commit und Changelog
- Code aus Shopware 6 (MIT): erlaubt mit MIT-Hinweis und Eintrag in `THIRD-PARTY-NOTICES.md`
- jede oben nicht genannte Lizenz: **nur nach ausdrücklicher Freigabe der Maintainer**

**Pflichtdokumentation bei jeder Übernahme:**
1. Am Block bzw. in der Datei: Projekt, Datei, Version/Commit, Link, ursprüngliches Copyright, SPDX-Kennung. Originalköpfe bleiben.
2. Eintrag in `THIRD-PARTY-NOTICES.md`; wenn die Lizenz es verlangt, Lizenztext beilegen (Vendor-Verzeichnisse, die `grunt clean` leert, nicht als Ablage nutzen, stattdessen `LICENSES/`).
3. Übernahme im PR ausdrücklich nennen.
4. Composer: nach jeder Änderung an `composer.lock` die SBOM neu erzeugen (`php .github/scripts/sbom.php generate`) und prüfen (`php .github/scripts/sbom.php check`). Ändert ein Update die Lizenz eines Pakets, gehört das in den PR. Bei Doppellizenz die gewählte Lizenz in `THIRD-PARTY-NOTICES.md` nennen.
5. Neue eingebettete Bibliothek: `bash .github/scripts/check-third-party-notices.sh` muss grün sein.

Was nur als Referenz gelesen wird, wird mit Fundstelle zitiert, nicht kopiert.

## 5. Bestehende Hinweise erhalten (AGPLv3 §§ 4, 5, 7)

Nie entfernen oder inhaltlich verändern:
- Copyright-Zeilen, Lizenzköpfe und den Markenhinweis der shopware AG in Dateiköpfen
- `license.txt` einschließlich Vorspann, Zusatzerlaubnis der shopware AG nach § 7 und Erläuterung dazu sowie `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt` (beides per `tests/Unit/LegalNoticesTest.php` abgesichert)
- Lizenzdateien eingebetteter Bibliotheken, `LICENSE-MIT` der Themes, `LICENSES/*`, `engine/Library/DejaVu/ORIGIN.md`
- Lizenzdateien in `vendor/` (auch nicht in Post-Install-Skripten)

Beim Verschieben von Code wandern Copyright und Lizenzhinweis mit. Beim Löschen einer Datei bleibt ihre Herkunft im Changelog-Eintrag.

**Keine zusätzlichen Einschränkungen (AGPLv3 § 10):** keine Lizenzschlüssel, Lizenzprüfungen, Aktivierungen, Kopierschutz, Nutzungsbedingungen, Geheimhaltungsauflagen oder technischen Sperren, die Rechte aus der AGPL einschränken. Der Installer verlangt keine Zustimmung zur Lizenz.

## 6. Rechtliche Hinweise in Oberflächen und Quellcodeangebot (AGPLv3 §§ 5 d, 6, 13)

- Der Dialog **„Über …“** im Backend (`themes/Backend/ExtJs/backend/index/controller/main.js`) und der **Lizenzschritt des Installers** (`recovery/install`) bleiben erhalten und zeigen weiterhin: Projektname mit Basisversion, Lizenz, Gewährleistungsausschluss, Urheber, Link zum Quellcode, Markenhinweis.
- Mechanismen, über die Nutzer den Quellcode erhalten (Link zum Repository bzw. Tag), dürfen nicht entfernt oder auf nicht öffentliche Ziele umgebogen werden.
- Releases nur aus einem öffentlichen, annotierten Tag. Keine geheimen Build-Schritte; jede Datei im Release muss aus dem Tag erzeugbar sein. Ablauf: [`docs/RELEASE-CHECKLISTE.md`](../docs/RELEASE-CHECKLISTE.md).
- Release-Archive enthalten `license.txt`, `README.md`, `CHANGELOG.md`, `THIRD-PARTY-NOTICES.md` und `THIRD-PARTY-LICENSES.txt`. Die `-export-ignore`-Zeilen in `.gitattributes` dafür nicht entfernen.
- Offen (zu verifizieren): ob im Shop-Frontend ein zusätzlicher Quellcodehinweis nach § 13 nötig ist. Nicht eigenmächtig einbauen oder entfernen.

## 7. Marken

- Keine Logos oder Gestaltungsmerkmale der shopware AG; Grafiken nur neutral (Monogramm „n5“, erzeugt mit `build/branding/generate-neutral-images.php`, geprüft durch `tests/Unit/NeutralBrandingTest.php`).
- „Shopware“ nur beschreibend für Herkunft („auf Basis von Shopware 5“) und belegte Kompatibilität. Nie Bestandteil eigener Projekt-, Paket-, Klassen-Präfix-, Plugin- oder Versionsnamen.
- Alles, was wir selbst machen, heißt nuevo5: Zugänge und Namen in Tests und CI, Beispieldaten, sichtbare Texte, Meldungen, erzeugte Dateien. Technische Namen, an denen Plugins oder der Umstieg hängen, Herkunfts- und Lizenzhinweise sowie Aussagen über Shopware 5 selbst bleiben (geprüft von `.github/scripts/check-project-name.sh` mit Ausnahmeliste).
- Keine Formulierungen wie „offiziell“, „zertifiziert“, „von Shopware unterstützt“; ebenso wenig „steht in keinerlei Verbindung zu Shopware“. Keine geschäftlichen Beziehungen der HQ GmbH zur shopware AG nennen.
- Versionsnummern dürfen nicht wie ein Upstream-Release aussehen (z. B. kein „5.8“).
- Projektname: kein ®- oder ™-Zeichen an „nuevo5“ setzen, solange die Projektleitung das nicht ausdrücklich freigibt.
- Außendarstellung wie in `CONTRIBUTING.md` (Kasten oben): „Unabhängige Open-Source-Fortentwicklung auf Basis von Shopware 5“; nicht „community-driven“.

## 8. Keine Verbindungen nach außen

- Keine neuen Aufrufe externer Dienste (CDN, APIs, Telemetrie, Tracking, Update-Server, Schriften von Fremdservern) ohne Freigabe der Maintainer.
- Die Store-Anbindung an die shopware AG bleibt standardmäßig aus (`store.enabled` = `false`), Updates der shopware AG bietet der Shop nie an; Tracking bleibt entfernt.
- Belegvorlagen, Mails und Oberflächen laden keine Ressourcen von Hosts der shopware AG.
- Einzige Verbindung zum Projekt, die von Anfang an besteht: der News-Feed von nuevo5.de für das Dashboard-Widget „nuevo5 News“ (Entscheidung der Projektleitung vom 12.12.2026). Bedingungen: höchstens alle 8 Stunden je Sprache und nur beim Öffnen des Dashboards, ohne Parameter, Cookies oder Kennungen, in den Grundeinstellungen abschaltbar (`nuevo5NewsFetch`), für Hoster in `config.php` abschaltbar (`nuevo5_news.enabled`), Fehler werden ebenfalls gecacht. Weitere Abrufe brauchen eine eigene Entscheidung.
- Freigegeben, aber aus, bis die Betreiberin bzw. der Betreiber sie einschaltet: Updates von nuevo5 aus den Releases des Projekts auf GitHub (Entscheidungen der Projektleitung vom 22.12.2026 und 02.01.2027). Bedingungen: fest eingetragenes Repository, keine Angaben zum Shop in den Anfragen, in `config.php` abschaltbar (`nuevo5_update.enabled`), siehe `docs/backend/software-updates.md`.

## 9. Kostenlos, ohne Bezahlfassung (CRA-Einordnung)

- Keine Funktionen, Releases oder Sicherheitsupdates nur gegen Bezahlung, Registrierung oder Spende; keine „Pro“-/„Enterprise“-Variante des Kerns.
- Keine Werbung, keine Lizenzprüfung und keine Verbindung zu einem Dienstleister (auch nicht zur HQ GmbH) in der Software. Der News-Feed von nuevo5.de (Abschnitt 8) ist ein Kanal des Projekts: Er enthält nur Projektnachrichten wie Releases und Sicherheitshinweise, keine Werbung für Dienstleistungen, auch nicht der HQ GmbH.
  - Einzige Ausnahme (entschieden am 13.12.2026, `CONTRIBUTING.md` Abschnitt 9): Eintrag „nuevo5-Store einrichten“ im Plugin-Manager. Erst nach dem Klick der Betreiberin bzw. des Betreibers lädt der Kern das optionale Plugin „nuevo5-Store-Anbindung“, prüft die Signatur und installiert es; vorher keine Verbindung, auch nicht für Update-Prüfung oder Statistik. Kein Code des Store-Plugins im Release-Paket, Eintrag ausblendbar. Werbung, Lizenzprüfung im Kern und automatische Verbindungen bleiben ausgeschlossen.
- Grund und Ausnahmen: `CONTRIBUTING.md` Abschnitt 9. Änderung nur nach Entscheidung der Projektleitung.

## 10. Pflichtschritte je Commit und PR

- Branch statt `main`, sofort Draft-PR.
- Commit als die bei GitHub angemeldete Person, mit **`git commit -s`** (DCO-Sign-off). Keine automatisch erzeugten Autorenangaben oder Trailer von Werkzeugen.
- Pull Requests, Kommentare, Reviews und Issues nur mit dem eigenen GitHub-Konto anlegen, nie über die GitHub-App eines Code-Assistenten oder KI-Werkzeugs; nirgends Hinweise auf solche Werkzeuge (Commits, Branch-Namen, PR-Texte, Kommentare, Dateien, Dateinamen). Prüfung: Workflow „Herkunft“.
- Changelog-Eintrag als Fragment `changelog.d/<modul>.md` (Aufbau: `changelog.d/README.md`) mit Datum und betroffenen Dateien bzw. Bereichen (Teil der Kennzeichnung nach § 5 a).
- **Featureliste und Handbuch-Stichpunkte im selben Fragment** (Abschnitt 11).
- Lokal vor dem Push:

  ```bash
  bash .github/scripts/check-php-headers.sh
  bash .github/scripts/check-third-party-notices.sh
  php .github/scripts/sbom.php check
  git diff origin/main...HEAD | grep -inE 'password|passwort|secret|token|api[_-]?key|BEGIN .*PRIVATE KEY|/Users/|/home/|[0-9]{1,3}(\.[0-9]{1,3}){3}|@[a-z0-9.-]+\.(de|com|eu)'
  ```
- PR-Prüfliste aus `.github/PULL_REQUEST_TEMPLATE.md` vollständig abhaken.
- Keine internen oder vertraulichen Inhalte in Code, Commits, Branch-Namen, PR-Texten oder Logs (Verträge, Kunden, Preise, interne Hosts, personenbezogene Daten, Zugangsdaten), siehe `CONTRIBUTING.md` Abschnitt 7.

## 11. Featureliste und Handbuch (Pflicht bei jeder Änderung)

Jede Arbeit, ob neue Funktion, Änderung, Entfernung, Fix mit sichtbarer Wirkung oder neue Einstellung, aktualisiert **im selben PR** zwei Dateien. Die Texte dafür stehen im Fragment `changelog.d/<modul>.md` (Aufbau: `changelog.d/README.md`); die Projektleitung überträgt sie nach dem Zusammenführen mit `php tools/changelog/transfer.php`:

1. **[`FEATURELISTE.md`](../FEATURELISTE.md)**: eine Zeile je Funktion mit Bereich, Status (`umgesetzt`, `in Arbeit`, `geplant`, `entfernt`), Zielgruppe, PR bzw. Datum und Verweis auf den Abschnitt in den Handbuch-Stichpunkten. Geänderte Funktionen werden aktualisiert (`<!-- ersetzt: … -->` im Fragment), nicht doppelt eingetragen.
2. **[`docs/handbuch/STICHPUNKTE.md`](../docs/handbuch/STICHPUNKTE.md)**: das Handbuch während der Entwicklung, **nur in Stichpunkten**, gegliedert nach Zielgruppe:
   - Betreiberinnen und Betreiber (Installation, Einstellungen, Bedienung)
   - Plugin-Anbieter (Schnittstellen, Brüche, Migration)
   - Entwicklung und Betrieb (Konsolenbefehle, Konfiguration, CI)

   Je Funktion stehen dort:
   - Was sie tut
   - Wo sie zu finden ist: Menüpfad, Konsolenbefehl oder Konfigurationsschlüssel mit Standardwert
   - Voraussetzungen und Grenzen
   - Rechtliche oder Sicherheitshinweise
   - Fundstellen im Code

   Die Stichpunkte müssen so vollständig sein, dass daraus später in einer eigenen Sitzung das **gesamte Handbuch** in ganzen Sätzen erstellt werden kann, ohne den Code erneut zu durchsuchen.

Regeln:
- Nur Fakten aus dem Code bzw. der Änderung. Was nicht geprüft ist, wird als „zu verifizieren“ markiert.
- Keine internen oder vertraulichen Angaben (Abschnitt 10, `CONTRIBUTING.md` Abschnitt 7).
- Reine Dokumentations- oder CI-Änderungen ohne Wirkung auf Nutzer brauchen keinen Eintrag. Das wird im PR vermerkt.

## 12. Ein Punkt der Wahrheit (Projektregel)

Jeder Wert hat genau eine Quelle, vor allem Beträge, Steuern und Status: **einmal berechnen, beim Entstehen speichern, überall sonst nur lesen.** Beispiel: Die Bestellung speichert ihre Steueraufteilung, Beleg, E-Rechnung, Export und E-Mail lesen sie.

- Ändert sich die Grundlage, rechnet eine zentrale Stelle neu und speichert das Ergebnis.
- Gespeicherte Werte eines Buchungsbelegs ändern sich nie.
- Im Review fragen: Wo entsteht der Wert, wo steht er, rechnet noch jemand selbst?
- Alte Datensätze ohne gespeicherten Wert werden nicht rückwirkend umgerechnet.
