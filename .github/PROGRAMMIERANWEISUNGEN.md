# Programmieranweisungen – lizenzrechtliche Vorgaben

Verbindliche Arbeitsanweisung für alle, die Code in diesem Repository schreiben oder ändern, ob Mensch oder Werkzeug (Code-Assistenten, Generatoren, Skripte). Sie fasst die lizenzrechtlichen Pflichten als Handlungsanweisung zusammen. Maßgeblich bleiben [`CONTRIBUTING.md`](../CONTRIBUTING.md) (Abschnitte 5–9), [`license.txt`](../license.txt) und [`THIRD-PARTY-NOTICES.md`](../THIRD-PARTY-NOTICES.md). Bei Widerspruch gilt `CONTRIBUTING.md`; der Widerspruch wird per PR behoben.

> Diese Datei liegt unter `.github/` und ist damit per `.gitattributes` (`.github/ export-ignore`) **nicht Teil von Release-Archiven** (`git archive`, GitHub-ZIP, Composer-Dist). Im Git-Klon ist sie enthalten.
>
> Keine Rechtsberatung. Offene Rechtsfragen werden mit „zu verifizieren“ markiert und der Projektleitung vorgelegt, nicht selbst entschieden.

## 0. Kurzfassung: vor jeder Änderung

1. Welche Lizenz hat die Datei, die ich ändere? → Abschnitt 1
2. Ist es eine Upstream-Datei, die ich zum ersten Mal ändere? → Änderungsvermerk, Abschnitt 2
3. Lege ich eine neue Datei an? → Projektkopf mit SPDX, Abschnitt 3
4. Übernehme ich fremden Code, eine Bibliothek, ein Bild, eine Schrift oder einen Text? → Abschnitt 4
5. Berühre ich Lizenz-, Copyright-, Marken- oder Quellcodehinweise? → nicht entfernen, Abschnitte 5–7
6. Baue ich eine Verbindung nach außen, eine Sperre oder etwas Kostenpflichtiges ein? → verboten ohne Freigabe, Abschnitte 8–9
7. Changelog-Eintrag, DCO-Sign-off, Prüfskripte → Abschnitt 10
8. Featureliste und Handbuch-Stichpunkte nachführen → Abschnitt 11

## 1. Welche Lizenz gilt für welchen Code

| Bereich | Lizenz für eigene Änderungen | Grundlage |
|---|---|---|
| Kern (`engine/Shopware`, `_sql`, `recovery`, `bin`, `tests` …) | `AGPL-3.0-only` mit Zusatzerlaubnis nach § 7 aus `license.txt` | Dateiköpfe Upstream, `license.txt` |
| Backend auf Basis von Ext JS (`themes/Backend/ExtJs`, `engine/Library/ExtJs`) | **GPL-3.0** | `engine/Library/ExtJs/license.txt` |
| Themes `Bare` und `Responsive` (`themes/Frontend`) | Originalteile **MIT** (Hinweise bleiben); Änderungen dieses Projekts `AGPL-3.0-only` | `LICENSE-MIT` der Themes |
| Eingebettete Bibliotheken (`engine/Library/*`, `themes/Frontend/Responsive/frontend/_public/vendors/*`) | Lizenz der jeweiligen Bibliothek (Smarty/TinyMCE LGPL, Zend/Enlight BSD-3-Clause, Doctrine MIT …) | `THIRD-PARTY-NOTICES.md` Abschnitte 1, 2 |
| Dateien mit eigenem Lizenzkopf | Lizenz dieses Kopfs | Dateikopf |

Regeln:
- **Nur `AGPL-3.0-only`**, nie „or later“, nie „Dual License“, nie „proprietär“, keine zusätzliche Lizenz. Die proprietäre Lizenz der shopware AG gilt hier nicht und kann nicht vergeben werden.
- Die **Zusatzerlaubnis nach § 7** (Plugins dürfen unter eigenen Bedingungen weitergegeben werden) ist wortgleich zu erhalten und gilt für jeden Beitrag. Code darf nie so gebaut werden, dass Plugins dafür zwingend AGPL-Code kopieren müssen, wo vorher eine Schnittstelle genügte.
- `composer.json`: `"license": "AGPL-3.0-only"`.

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

Jede neue Datei bekommt den Projektkopf mit SPDX-Kennung (PHP-Beispiel, andere Typen sinngemäß):

```php
<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) YYYY HQ GmbH and contributors
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Licensed under the GNU Affero General Public License, version 3, including
 * the additional permission under section 7 stated in license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */
```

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
- `license.txt` einschließlich Vorspann und Zusatzerlaubnis nach § 7 (per `tests/Unit/LegalNoticesTest.php` abgesichert)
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
- Keine Formulierungen wie „offiziell“, „zertifiziert“, „von Shopware unterstützt“; ebenso wenig „steht in keinerlei Verbindung zu Shopware“. Keine geschäftlichen Beziehungen der HQ GmbH zur shopware AG nennen.
- Versionsnummern dürfen nicht wie ein Upstream-Release aussehen (z. B. kein „5.8“).
- Projektname: kein ®- oder ™-Zeichen an „nuevo5“ setzen, solange die Projektleitung das nicht ausdrücklich freigibt.
- Außendarstellung wie in `CONTRIBUTING.md` (Kasten oben): „Unabhängige Open-Source-Fortentwicklung auf Basis von Shopware 5“; nicht „community-driven“.

## 8. Keine Verbindungen nach außen

- Keine neuen Aufrufe externer Dienste (CDN, APIs, Telemetrie, Tracking, Update-Server, Schriften von Fremdservern) ohne Freigabe der Maintainer.
- Store- und Update-Anbindung an die shopware AG bleiben standardmäßig aus (`store.enabled`, `update.enabled` = `false`); Tracking bleibt entfernt.
- Belegvorlagen, Mails und Oberflächen laden keine Ressourcen von Hosts der shopware AG.
- Einzige freigegebene Verbindung zum Projekt selbst: der News-Feed von nuevo5.de für das Dashboard-Widget „nuevo5 News“ (Entscheidung der Projektleitung vom 12.12.2026). Bedingungen: höchstens alle 8 Stunden je Sprache und nur beim Öffnen des Dashboards, ohne Parameter, Cookies oder Kennungen, in den Grundeinstellungen abschaltbar (`nuevo5NewsFetch`), für Hoster in `config.php` abschaltbar (`nuevo5_news.enabled`), Fehler werden ebenfalls gecacht. Weitere Abrufe brauchen eine eigene Entscheidung.

## 9. Kostenlos, ohne Bezahlfassung (CRA-Einordnung)

- Keine Funktionen, Releases oder Sicherheitsupdates nur gegen Bezahlung, Registrierung oder Spende; keine „Pro“-/„Enterprise“-Variante des Kerns.
- Keine Werbung, keine Lizenzprüfung und keine Verbindung zu einem Dienstleister (auch nicht zur HQ GmbH) in der Software. Der News-Feed von nuevo5.de (Abschnitt 8) ist ein Kanal des Projekts: Er enthält nur Projektnachrichten wie Releases und Sicherheitshinweise, keine Werbung für Dienstleistungen, auch nicht der HQ GmbH.
- Grund und Ausnahmen: `CONTRIBUTING.md` Abschnitt 9. Änderung nur nach Entscheidung der Projektleitung mit rechtlicher Prüfung.

## 10. Pflichtschritte je Commit und PR

- Branch statt `main`, sofort Draft-PR.
- Commit als die bei GitHub angemeldete Person, mit **`git commit -s`** (DCO-Sign-off). Keine automatisch erzeugten Autorenangaben oder Trailer von Werkzeugen.
- Eintrag in `CHANGELOG.md` unter `[Unreleased]` mit Datum und betroffenen Dateien bzw. Bereichen (Teil der Kennzeichnung nach § 5 a).
- **Featureliste und Handbuch-Stichpunkte im selben PR** (Abschnitt 11).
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

Jede Arbeit, ob neue Funktion, Änderung, Entfernung, Fix mit sichtbarer Wirkung oder neue Einstellung, aktualisiert **im selben PR** zwei Dateien:

1. **[`FEATURELISTE.md`](../FEATURELISTE.md)**: eine Zeile je Funktion mit Bereich, Status (`umgesetzt`, `in Arbeit`, `geplant`, `entfernt`), Zielgruppe, PR bzw. Datum und Verweis auf den Abschnitt in den Handbuch-Stichpunkten. Geänderte Funktionen werden aktualisiert, nicht doppelt eingetragen.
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
