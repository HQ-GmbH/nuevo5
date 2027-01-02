# Mitarbeit – Grundregeln

*English version: [CONTRIBUTING.en.md](./CONTRIBUTING.en.md)*

> **Außendarstellung:** Das Projekt tritt immer als **„von der HQ GmbH initiierte und unabhängig betreute Open-Source-Fortentwicklung auf Basis von Shopware 5“** auf, offen für Beiträge aus der Community (englisch: *„open-source further development based on Shopware 5, initiated and independently maintained by HQ GmbH“*). Untertitel: **„Unabhängige Open-Source-Fortentwicklung auf Basis von Shopware 5“**.
> - Die HQ GmbH wird als Initiator und derzeitiger Maintainer klar benannt; ihre tatsächliche Leistung darf konkret beschrieben werden.
> - Das Projekt ist unentgeltlich; die Nutzung hängt nicht von entgeltlichen Dienstleistungen ab. Dienstleistungen der HQ GmbH sind davon getrennt und optional (Abschnitt 9).
> - Solange es keine externen Maintainer gibt, ist es kein gemeinschaftlich getragenes Projekt: Formulierungen wie „community-driven“ oder „von der Community entwickelt“ sind nicht zu verwenden.
> - Das Projekt ist **kein offizielles Produkt der shopware AG** und darf nicht so wirken (Abschnitt 5.7).
> - Personen werden nur mit tatsächlicher Rolle und mit ihrer Einwilligung namentlich genannt.
>
> Das gilt für README, SECURITY.md, `composer.json`, Release-Texte, Issues und PRs.

Diese Regeln gelten **für alle, die an diesem Repository arbeiten**, intern wie extern. Sie sind verbindlich. Wer eine Regel ändern will, macht das per Pull Request an dieser Datei.

## 1. Pflichtlektüre vor jeder Arbeit

| Datei | Wozu |
|---|---|
| [CHANGELOG.md](./CHANGELOG.md) | Alle Änderungen gegenüber Upstream 5.7.20, mit Datum |
| [changelog.d/](./changelog.d/README.md) | Noch nicht übertragene Einträge für Changelog, Featureliste und Handbuch |
| [THIRD-PARTY-NOTICES.md](./THIRD-PARTY-NOTICES.md) | Eingebettete Bibliotheken mit Herkunft und Lizenz |
| [license.txt](./license.txt) | Lizenztext inkl. Zusatzerlaubnis der shopware AG für Plugins (AGPLv3 § 7) und Erläuterung dazu |
| [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt) | nuevo5-Plugin-Erlaubnis (AGPLv3 § 7) für Plugins und Themes, für die Beiträge zu nuevo5, mit Geltungsbereich |
| [`LICENSES/MIT-0.txt`](./LICENSES/MIT-0.txt) | Lizenz für eigenständige eigene Codebeispiele (Abschnitt 5.4a) |
| [`LICENSES/MIT.txt`](./LICENSES/MIT.txt) | Lizenz für die Typen und Helfer des Plugin-SDK, die Hersteller in ihre Plugins und Programme übernehmen (Abschnitt 5.4a) |
| [SECURITY.md](./SECURITY.md) | Umgang mit Sicherheitslücken. Nie öffentlich in Issues oder PRs melden. |

## 2. Quellen und Faktentreue

- **Maßgeblich ist der Quelltext von [shopware5/shopware](https://github.com/shopware5/shopware) im Tag `v5.7.20`** und die Entwicklerdokumentation [shopware5/devdocs](https://github.com/shopware5/devdocs). Für Bibliotheken gilt deren offizielle Dokumentation bzw. `UPGRADE`-Datei in der jeweiligen Version.
- **Nichts aus dem Gedächtnis umsetzen.** Fundstellen (Datei:Zeile, Link auf Tag oder Commit) gehören in den Code-Kommentar oder den PR.
- **Keine erfundenen Fakten:** CVE-Nummern, API-Verhalten, Versionsstände und Supportdaten nur mit Quelle. Was nicht belegt ist, wird als „zu verifizieren“ markiert.
- **Keine neuen Verbindungen nach außen** (CDN, APIs, Telemetrie, Update-Server) ohne Freigabe der Maintainer. Freigegeben sind nur der News-Feed von nuevo5.de für das Dashboard und, nach dem Einschalten, Updates von nuevo5 aus den Releases auf GitHub (Bedingungen: `.github/PROGRAMMIERANWEISUNGEN.md` Abschnitt 8), dazu die Ausnahme in Abschnitt 9.

## 3. Commits, Branches, Pull Requests

- **Committet wird immer als die Person, die gerade bei GitHub angemeldet ist.**
  - Git-Name und -E-Mail müssen zum angemeldeten Konto passen: `gh api user` zeigt das Konto; die noreply-Adresse steht unter GitHub → Settings → Emails.
  - Pro Repository einstellen:
    ```bash
    git config user.name "<GitHub-Name>"
    git config user.email "<ID>+<login>@users.noreply.github.com"
    ```
  - Keine fremden Identitäten und keine automatisch erzeugten Autorenangaben oder Trailer von Werkzeugen (z. B. zusätzliche `Co-Authored-By`-Zeilen oder „Generated with …“).
  - **Pull Requests, Kommentare, Reviews und Issues nur mit dem eigenen GitHub-Konto** (Weboberfläche oder `gh` mit eigenem Token), nie über die GitHub-App eines Code-Assistenten oder KI-Werkzeugs. GitHub zeigt sonst dauerhaft „with \<App>“ neben dem Namen, das lässt sich nachträglich nicht entfernen.
  - Nirgends im Repository und auf GitHub Werbung oder Hinweise auf solche Werkzeuge: nicht in Commits, Commit-Texten, Branch-Namen, PR-Titeln und -Beschreibungen, Kommentaren, Dateien und Dateinamen. Geprüft vom Workflow „Herkunft“ (`.github/workflows/provenance.yml`, `.github/scripts/check-provenance.sh`).
- **Nie direkt auf `main` arbeiten.** Jede Arbeit läuft auf einem Branch (`feature/…`, `fix/…`, `docs/…`, `ci/…`) mit **sofort geöffnetem Draft-PR**.
- **Zwischenstände pushen**, damit jederzeit jemand anderes übernehmen kann.
- **Tests zu neuen Funktionen:** Größere neue Funktionen bekommen im selben PR automatische Tests, der Server-Teil unter `tests/` (PHPUnit), das neue Backend unter `admin-app/tests/`. Fehlerkorrekturen bekommen einen Test, der den Fehler ohne die Korrektur zeigt, soweit das mit vertretbarem Aufwand geht. Fehlt ein Test, steht der Grund im PR. Für Sicherheitslücken gilt zusätzlich Abschnitt 7.
  *Major new functionality needs automated tests in the same pull request; bug fixes get a regression test where reasonable.*
- **Mergen nur bei grüner CI** (`.github/workflows/ci.yml`). Befunde werden behoben, nicht unterdrückt. Gemergt wird per Merge-Commit `Merge PR #<n>: …`.
- **Commit-Nachrichten:** Deutsch, im Präsens, mit Betreffzeile von höchstens 72 Zeichen. Code-Kommentare auf Englisch.

## 4. Changelog und Releases

- Jede Änderung bekommt im selben PR einen Changelog-Eintrag, aber nicht direkt in `CHANGELOG.md`, sondern als Fragment `changelog.d/<modul>.md` (Aufbau: [`changelog.d/README.md`](./changelog.d/README.md)). So stören sich gleichzeitige PRs nicht. Die Projektleitung überträgt die Fragmente nach dem Zusammenführen mit `php tools/changelog/transfer.php` unter `[Unreleased]` in [CHANGELOG.md](./CHANGELOG.md); Format [Keep a Changelog](https://keepachangelog.com/de/1.1.0/). Der Eintrag trägt das Datum und nennt die betroffenen Dateien bzw. Bereiche so, dass die Änderung auffindbar ist; das ist Teil der Kennzeichnungspflicht (Abschnitt 5.2).
- Jede Änderung mit Wirkung auf Nutzerinnen und Nutzer enthält im selben Fragment zusätzlich die Zeilen für [`FEATURELISTE.md`](./FEATURELISTE.md) und die Handbuch-Stichpunkte für [`docs/handbuch/STICHPUNKTE.md`](./docs/handbuch/STICHPUNKTE.md). Einzelheiten: `.github/PROGRAMMIERANWEISUNGEN.md`, Abschnitt 11.
- Direkt geändert werden `CHANGELOG.md`, `FEATURELISTE.md` und `STICHPUNKTE.md` nur noch beim Übertragen und für Korrekturen vorhandener Texte, die ein Fragment nicht ausdrücken kann (z. B. Verweise).
- **Texte auf Deutsch und Englisch:** Diese fünf Texte gibt es in beiden Sprachen. Wer eine Fassung inhaltlich ändert, ändert die andere im selben PR. Maßgeblich ist die deutsche Fassung.
  - Beitragsregeln: [Deutsch](./CONTRIBUTING.md), [Englisch](./CONTRIBUTING.en.md)
  - Systemanforderungen: [Deutsch](./docs/SYSTEMANFORDERUNGEN.md), [Englisch](./docs/SYSTEMANFORDERUNGEN.en.md)
  - Umstieg von Shopware 5: [Deutsch](./docs/handbuch/umstieg-von-shopware-5.md), [Englisch](./docs/handbuch/umstieg-von-shopware-5.en.md)
  - Testversion: [Deutsch](./docs/BETA.md), [Englisch](./docs/BETA.en.md)
  - Plugins entwickeln: [Deutsch](./docs/plugins/README.md), [Englisch](./docs/plugins/README.en.md)
- Ändert ein PR die Schnittstelle für Plugins (Klassen mit `#[PluginApi]`, Dienst-Tags, `plugin-sdk/admin/index.d.ts`, Webhooks, Storefront-Ereignisse), meldet das die CI. Dann das Abbild mit `php tools/plugin-api/php.php --write` und `npm run plugin-api -- --write` (in `admin-app/`) neu schreiben und im Fragment mit dem Wort „Plugin-SDK“ sagen, was Hersteller tun müssen. Einzelheiten: [`plugin-sdk/api/README.md`](./plugin-sdk/api/README.md).
- Migrationen (`_sql/migrations`) bekommen im Branch die nächste freie Nummer. Endgültig vergibt sie die Projektleitung beim Zusammenführen, fortlaufend. Nummernbereiche werden nie reserviert: Der Updater überspringt jede Migration mit einer Nummer unter der höchsten bereits eingespielten. Ab dem ersten Versions-Tag braucht deshalb jede neue Migration eine höhere Nummer als alle ausgelieferten, und ausgelieferte werden nicht mehr geändert oder gelöscht (prüft die CI mit `.github/scripts/check-migrations.sh`).
- Vor einem Release sind alle Fragmente übertragen (`php tools/changelog/transfer.php --none`, [Release-Checkliste](./docs/RELEASE-CHECKLISTE.md)).
- Releases werden **ausschließlich aus einem öffentlichen, annotierten Tag** dieses Repositorys erzeugt (Abschnitt 5.6). Versionsschema und Benennung werden vor dem ersten Release festgelegt; sie dürfen nicht wie ein offizielles Upstream-Release aussehen (z. B. nicht „5.8“).

## 5. Lizenzrechtliche Pflichten bei Änderungen (Pflicht)

Dieses Repository ist eine **veränderte Fassung** eines Werks der shopware AG. Die folgenden Pflichten ergeben sich aus der GNU Affero General Public License, Version 3 (AGPLv3), dem Text in [`license.txt`](./license.txt) und den Lizenzen der eingebetteten Bibliotheken. Sie gelten für **jede** Änderung, egal wie klein. Ein PR, der sie nicht erfüllt, wird nicht gemergt.

> Diese Regeln setzen die Lizenzbedingungen für die Projektarbeit um. Sie sind keine Rechtsberatung. Im Zweifel vor dem Merge die Projektleitung fragen.

### 5.1 Lizenz des Projekts und der Beiträge

- Das Projekt steht unter **`AGPL-3.0-only`**, so wie es die Dateiköpfe des Upstream-Codes vorsehen („version 3“, ohne „or any later version“). Weder „or later“ ergänzen noch eine andere oder zusätzliche Lizenz angeben (einzige Ausnahme: eigenständige Codebeispiele unter MIT-0 und die Dateien des Plugin-SDK unter MIT nach Abschnitt 5.4a).
- Die **proprietäre Lizenz** der shopware AG gilt für dieses Repository nicht und kann von niemandem im Projekt vergeben werden. Formulierungen wie „Dual License“ oder „proprietär“ gehören nicht in eigene Texte oder `composer.json`.
- **Zwei getrennte Plugin-Erlaubnisse (AGPLv3 § 7):**
  - Die **Zusatzerlaubnis der shopware AG** für vollständig selbst geschriebene Plugins steht in ihrem ursprünglichen Wortlaut unverändert in `license.txt`. Sie gilt im Rahmen ihrer ursprünglichen Voraussetzungen und begründet keine zusätzliche Lizenzierungsmöglichkeit für Änderungen am Shopware-Core (Erläuterung in `license.txt`). Sie wird nicht auf Beiträge zu nuevo5 ausgedehnt.
  - Die **nuevo5-Plugin-Erlaubnis** (*nuevo5 Plugin Exception*) erteilen die HQ GmbH und die Mitwirkenden jeweils für ihre eigenen Beiträge. Sie gilt für vollständig selbst geschriebene Plugins und, seit 13.12.2026, auch für Themes (Entscheidung der Projektleitung); Name und SPDX-Kennung bleiben trotz der Erweiterung unverändert. Wortlaut und Geltungsbereich stehen in [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt); sie gilt nicht für Material der shopware AG und nicht für Material Dritter. Grundlage bei Beiträgen ist die Beitragserklärung (Abschnitt 8).
- **Jeder Beitrag wird unter `AGPL-3.0-only` eingereicht**; die zusätzliche nuevo5-Plugin-Erlaubnis für den Beitrag ergibt sich aus der Beitragserklärung (Abschnitt 8), nicht aus der Zusatzerlaubnis der shopware AG.
- **Ausnahme – Dateien mit eigener Lizenz:** Änderungen an eingebetteten Bibliotheken (`engine/Library/*`, `themes/Frontend/Responsive/frontend/_public/vendors/*`) und an Dateien mit eigenem Lizenzkopf stehen unter der Lizenz der jeweiligen Datei. Insbesondere Änderungen an Code, der auf **Ext JS** beruht oder es verändert (Backend), stehen unter **GPL-3.0** (Lizenz von Ext JS, siehe `engine/Library/ExtJs/license.txt`). Wie weit die Plugin-Erlaubnisse bei solchen Dateien tragen, ist zu verifizieren (`docs/ROADMAP.md`, „Lizenz von Backend-Erweiterungen“).
- Es gibt **keine Übertragung ausschließlicher Nutzungsrechte und keine CLA**, weder an die HQ GmbH noch an die shopware AG. Die Herkunft jedes Beitrags wird per DCO bestätigt, die Lizenz des Beitrags per Beitragserklärung (beides Abschnitt 8).

### 5.2 Änderungen kennzeichnen (AGPLv3 § 5 a)

Veränderte Fassungen müssen deutlich als verändert gekennzeichnet sein, mit Datum. Im Projekt geschieht das dreifach:

1. **Dateikopf:** Jede Datei, die gegenüber Upstream verändert wird, bekommt beim **ersten** Ändern einen Vermerk direkt unter dem bestehenden Kopfkommentar bzw. als letzte Zeile darin. Der bestehende Kopf bleibt vollständig erhalten. Für PHP:

   ```php
    * Modified by the nuevo5 project (HQ GmbH and contributors)
    * since YYYY-MM-DD; see CHANGELOG.md and the Git history for details.
   ```

   Für JavaScript, Smarty, Less, XML und SQL gilt dasselbe in der Kommentarsyntax der Datei. Dateien ohne Kommentarmöglichkeit (z. B. JSON, Bilder) werden nur im Changelog gekennzeichnet. Spätere Änderungen derselben Datei brauchen keinen neuen Vermerk; sie sind über Changelog und Git-Historie datiert.
2. **Changelog:** Eintrag in [CHANGELOG.md](./CHANGELOG.md) mit Datum (Release-Datum bzw. `[Unreleased]`) und betroffenen Bereichen; bis zum Übertragen als Fragment in `changelog.d/` (Abschnitt 4). Noch nicht übertragene Fragmente sind Teil der Archive.
3. **Git-Historie:** Jede Änderung ist als eigener Commit mit Autor und Datum nachvollziehbar. Die Historie wird nicht umgeschrieben, außer zum Entfernen vertraulicher Daten (Abschnitt 7).

### 5.3 Bestehende Hinweise erhalten (AGPLv3 §§ 4, 5, 7)

- **Nie entfernen oder verändern:** Copyright-Zeilen, Lizenzköpfe und den Markenhinweis der shopware AG in den Dateiköpfen, `license.txt` (inkl. der Zusatzerlaubnis der shopware AG nach § 7 und der Erläuterung dazu), `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt` sowie die Lizenzdateien eingebetteter Bibliotheken (z. B. `engine/Library/ExtJs/license.txt`, `engine/Library/TinyMce/license.txt`, `engine/Library/Doctrine/LICENSE`).
- Wird Code aus einer Datei in eine andere verschoben, wandern Copyright- und Lizenzhinweise mit.
- Wird eine Datei gelöscht, bleibt der Hinweis auf ihre Herkunft im Changelog-Eintrag.
- **Keine zusätzlichen Einschränkungen (AGPLv3 § 10):** Keine Nutzungsbedingungen, Lizenzschlüssel, Geheimhaltungsauflagen, Kopierschutz oder technischen Sperren, die die Rechte aus der AGPL einschränken.

### 5.4 Neue Dateien

Neue Dateien, die vollständig im Projekt entstehen, bekommen einen eigenen Kopf mit der SPDX-Kennung `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` (AGPL-3.0-only mit der nuevo5-Plugin-Erlaubnis). Einen `WITH`-Ausdruck gibt es nicht, weil die Ausnahme nicht in der SPDX-Liste steht. Für PHP:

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

Eigene Copyright-Zeilen der beitragenden Person sind zulässig (z. B. `Copyright (c) YYYY Name`). Für andere Dateitypen (JavaScript, Shell, Smarty, XML …) gilt der Kopf sinngemäß in deren Kommentarsyntax. Die frühere Kennung `AGPL-3.0-only` im Projektkopf ist für neue Dateien nicht mehr zulässig; `.github/scripts/check-php-headers.sh` meldet sie als Fehler.

Nicht betroffen: Upstream-Dateien der shopware AG behalten ihren Kopf (nur Änderungsvermerk nach 5.2); die nuevo5-Plugin-Erlaubnis für die nuevo5-Änderungen darin ergibt sich aus dem Geltungsbereich in der Lizenzdatei. Dateien unter eigener Lizenz (eingebettete Bibliotheken, Themes unter MIT, Ext-JS-Backend unter GPL-3.0) behalten ihre Lizenz; neue Dateien im Ext-JS-Backend siehe `.github/PROGRAMMIERANWEISUNGEN.md` Abschnitt 3.

### 5.4a Codebeispiele (MIT-0 oder AGPL-3.0) und Plugin-SDK (MIT)

Für Codebeispiele und die Dateien des Plugin-SDK gilt eine Abgrenzungsregel:

- **MIT-0** (`LICENSES/MIT-0.txt`): ausschließlich eigenständige, von der HQ GmbH oder berechtigten Mitwirkenden geschaffene Codebeispiele (Dokumentation und Handbuch, Beispiel-Plugins, Plugin-Vorlagen).
- **MIT** (`LICENSES/MIT.txt`): nur die eigenen Dateien in `plugin-sdk/admin/` und `plugin-sdk/webhook/`. Welche Lizenz in welchem Ordner von `plugin-sdk/` gilt, steht in [`plugin-sdk/README.md`](./plugin-sdk/README.md).
- **AGPL-3.0:** übernommene oder abgeleitete Codebestandteile von Shopware.
- **Gemischte Beispiele:** MIT-0 nur für eindeutig abgrenzbare eigene Bestandteile; Shopware-Anteile bleiben gekennzeichnet und unter der AGPL.

Umsetzung ohne Einzelbewertung jedes Beispiels, durch Kennzeichnung:
- In der Dokumentation steht direkt am Codeblock ein Hinweis, z. B. „MIT-0: frei kopierbarer eigener Beispielcode“ bzw. „AGPL-3.0: Shopware-basierter Code, bleibt unter der AGPL“.
- Dateien tragen die SPDX-Kennung `MIT-0`, `MIT` bzw. ihre jeweilige Kennung.
- **Nicht rückwirkend:** Bestehende Beispiele bleiben ungekennzeichnet und damit unter der AGPL, bis Shopware-Codefragmente darin identifiziert sind (offener Punkt in `docs/ROADMAP.md`, C4).

### 5.5 Rechtliche Hinweise in Oberflächen (AGPLv3 § 5 d)

Interaktive Oberflächen müssen die rechtlichen Hinweise (Copyright, Gewährleistungsausschluss, Lizenz, Weg zum Lizenztext) anzeigen, wenn das Werk sie bisher anzeigt. Deshalb gilt:

- Der Dialog **„Über nuevo5“** im Backend (`themes/Backend/ExtJs/backend/index/controller/main.js`) und der **Lizenzschritt des Installers** (`recovery/install`) werden nicht entfernt und nicht so verändert, dass Lizenz-, Copyright- oder Gewährleistungshinweise fehlen.
- Bevor ein Release erscheint, müssen diese Oberflächen die veränderte Fassung erkennbar machen (Projektname, Version, Link auf dieses Repository), damit sie nicht als offizielles Shopware-Release erscheinen.

### 5.6 Quellcode bereitstellen (AGPLv3 §§ 6, 13)

- Jedes Release entsteht **ausschließlich aus einem öffentlichen Tag** dieses Repositorys. Alle Skripte, die zum Bauen und Installieren nötig sind, liegen im Repository; es gibt keine geheimen Build-Schritte und keine Dateien im Release, die nicht aus dem Tag erzeugt werden können.
- Release-Pakete enthalten `license.txt`, die Lizenzdateien unter `LICENSES/`, `CHANGELOG.md`, `THIRD-PARTY-NOTICES.md` und einen Hinweis, wo der Quellcode zum Tag zu finden ist.
- Mechanismen, über die Nutzer den Quellcode erhalten können, dürfen nicht entfernt werden. Betreiber, die den Code selbst verändern und als Shop betreiben, sind nach § 13 selbst verpflichtet, den Quellcode ihrer Fassung anzubieten; die README weist darauf hin.

### 5.7 Marken

- Die AGPL räumt **keine Rechte an Marken** der shopware AG ein. Kein Shopware-Logo, keine Gestaltung, die einen offiziellen Eindruck erweckt, keine Bezeichnung als „offizielles“, „zertifiziertes“ oder „von Shopware unterstütztes“ Release.
- Weder behaupten, das Projekt stehe in keinerlei Verbindung zu Shopware (es beruht auf Shopware 5), noch eine Billigung, Unterstützung oder Zertifizierung durch die shopware AG andeuten. Geschäftliche Beziehungen der HQ GmbH zur shopware AG werden in Projekttexten nicht genannt.
- „Shopware“ wird nur beschreibend für die Herkunft und, soweit nachgewiesen, die Kompatibilität verwendet. Projekt-, Paket- und Versionsnamen enthalten die Marke nicht als Bestandteil des eigenen Namens.

### 5.8 Prüfung im Review

Wer reviewt, prüft und bestätigt im PR ausdrücklich:
- [ ] Änderungsvermerk in jeder neu veränderten Upstream-Datei (5.2)
- [ ] Changelog-Eintrag mit betroffenen Bereichen als Fragment in `changelog.d/` (4, 5.2)
- [ ] Schnittstelle für Plugins unverändert, oder neues Abbild in `plugin-sdk/api/` und Hinweis „Plugin-SDK“ im Fragment (4)
- [ ] keine entfernten oder veränderten Copyright-, Lizenz- oder Markenhinweise (5.3)
- [ ] Kopf mit SPDX-Kennung `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` in neuen Dateien (5.4)
- [ ] Beitragserklärung abgegeben (Abschnitt 8)
- [ ] Fremdcode nur mit zulässiger Lizenz und vollständig dokumentiert (Abschnitt 6)
- [ ] DCO-Sign-off in allen Commits (Abschnitt 8)

## 6. Fremdcode und Lizenzen (Pflicht)

Code, der nicht im Projekt selbst geschrieben wurde, darf nur übernommen werden, wenn seine Lizenz das erlaubt **und** die Übernahme korrekt dokumentiert ist. Das gilt für kopierte, angepasste oder übersetzte Teile genauso wie für gebündelte Bibliotheken, Composer-Abhängigkeiten, Schemas, Bilder, Schriften und Texte.

**Zulässig**, weil mit AGPL-3.0 vereinbar (jeweils mit Erhalt der Lizenz- und Copyright-Hinweise):
- AGPL-3.0, GPL-3.0 bzw. GPL-3.0-or-later (Kombination nach § 13 von AGPLv3 und GPLv3), GPL-2.0-or-later, LGPL-2.1-or-later, LGPL-3.0
- permissive Lizenzen wie MIT, BSD-2-Clause, BSD-3-Clause, ISC, Apache-2.0
- MPL-2.0, sofern der Code nicht als „Incompatible With Secondary Licenses“ gekennzeichnet ist
- Schriften unter OFL-1.1 bzw. Apache-2.0

**Besondere Quellen:**
- **Spätere Commits aus `shopware5/shopware`** (AGPL-3.0): zulässig; im Changelog und im Commit Upstream-Commit und Link angeben.
- **Code aus Shopware 6** (`shopware/shopware`, MIT): zulässig mit Erhalt des MIT-Hinweises und Eintrag in THIRD-PARTY-NOTICES.md.
- **Code der shopware AG unter proprietärer Lizenz** (kommerzielle Plugins, Enterprise- bzw. Professional-Editionen, Store-Plugins): **nicht zulässig**.

**Nur nach ausdrücklicher Freigabe durch die Maintainer:** jede Lizenz, die oben nicht genannt ist.

**Nicht zulässig:**
- **proprietärer Code**, also Code ohne Open-Source-Lizenz: aus kommerziellen Plugins oder Produkten, aus Kundenprojekten, aus Verträgen oder internen Quellen
- Code **ohne erkennbare Lizenz**, z. B. aus Foren, Blogs, Stack-Overflow-Antworten ohne Lizenzangabe oder Gists ohne Lizenz
- mit AGPL-3.0 unvereinbare Lizenzen, z. B. GPL-2.0-only, CC-BY-NC, SSPL, Lizenzen mit Nutzungseinschränkungen (z. B. die JSON-Lizenz mit der Klausel „shall be used for Good, not Evil“) oder „nur zur Ansicht“

**Dokumentation bei jeder Übernahme:**
1. In der Datei bzw. am übernommenen Block die Herkunft vermerken: Projekt, Datei, Version bzw. Commit und Link, ursprüngliches Copyright, SPDX-Lizenzkennung. Ursprüngliche Lizenzköpfe bleiben erhalten.
2. In [THIRD-PARTY-NOTICES.md](./THIRD-PARTY-NOTICES.md) einen Eintrag ergänzen. Verlangt die Lizenz es, auch den vollständigen Lizenztext beilegen.
3. Im PR die Übernahme ausdrücklich nennen.
4. Neue oder angehobene Composer-Abhängigkeiten nur mit zulässiger Lizenz; `composer licenses` hilft beim Prüfen. Ändert sich durch ein Update die Lizenz einer Abhängigkeit, gehört das in den PR.

Was nur als **Referenz gelesen** wird, wird nicht übernommen, sondern mit Fundstelle zitiert.

## 7. Sicherheit und vertrauliche Informationen

- **Tests nur mit harmlosen Markern.** Kein Code, keine Beispiele und keine Issues mit funktionierenden Exploits.
- **Jeder Fix bekommt einen Regressionstest**, wo das technisch möglich ist.
- **Keine Geheimnisse ins Repository:** keine Zugangsdaten, Tokens oder personenbezogenen Daten in Code, Logs, Issues oder PRs. Die CI nutzt nur Wegwerf-Zugänge.

**Alle Branches, Pull Requests und die gesamte Commit-Historie müssen frei von internen oder vertraulichen Informationen sein.** Das gilt auch für Commit-Nachrichten, gelöschte Dateien, Branch-Namen, PR-Titel, PR-Beschreibungen, Kommentare, Issues, Release-Texte und CI-Logs.

Nicht ins Repository gehören insbesondere:
- Zugangsdaten, Passwörter, Tokens, API-Schlüssel, private Schlüssel, `.env`-/`config.php`-Inhalte
- interne Hostnamen, Server- und IP-Adressen, interne URLs, Pfade lokaler Rechner (z. B. `/Users/<name>/…`)
- personenbezogene Daten: Namen, private oder persönliche E-Mail-Adressen, Telefonnummern, Kunden- und Bestelldaten, Logauszüge mit solchen Daten
- Kunden- und Projektnamen, Inhalte von Verträgen (z. B. Partnerverträge), Preise, Angebote, interne Absprachen
- unveröffentlichte Sicherheitslücken mit Ausnutzungsdetails (siehe [SECURITY.md](./SECURITY.md))

Freigegeben sind die öffentlichen Firmenangaben aus Impressum und README sowie `security@hqgmbh.de`.

**So wird geprüft:**
1. **Vor jedem Push** den Diff ansehen. Die Suche nach verdächtigen Mustern muss leer bleiben, Treffer werden einzeln bewertet:

   ```bash
   git diff origin/main...HEAD | grep -inE 'password|passwort|secret|token|api[_-]?key|BEGIN .*PRIVATE KEY|/Users/|/home/|[0-9]{1,3}(\.[0-9]{1,3}){3}|@[a-z0-9.-]+\.(de|com|eu)'
   ```

   Im Upstream-Code gibt es viele harmlose Treffer (z. B. `password`-Felder); bewertet werden nur Treffer in den eigenen Änderungen.
2. **Vor dem Öffnen und vor dem Merge eines PRs** die gesamte Branch-Historie prüfen (`git log -p origin/main..HEAD`), dazu PR-Titel, Beschreibung und Kommentare.
3. **Vor jedem Release-Tag** die Historie seit dem letzten Tag prüfen.
4. **Wird etwas gefunden:** nicht weiterarbeiten, den Fund nicht in einem neuen Commit „überschreiben“, sofort die Verantwortlichen informieren (nicht öffentlich) und betroffene Zugangsdaten sofort widerrufen. Über das Bereinigen der Historie entscheidet die verantwortliche Person; ein Force-Push auf `main` passiert nur nach ausdrücklicher Freigabe.

## 8. Externe Beiträge

Beiträge von außerhalb der HQ GmbH sind willkommen. Bis weitere Maintainer hinzukommen, prüft und mergt die HQ GmbH als Maintainerin.

Für den Umgang miteinander gelten die [Verhaltensregeln](./CODE_OF_CONDUCT.md).

- **Wohin womit:** Fragen und Ideen → [GitHub-Discussions](https://github.com/HQ-GmbH/nuevo5/discussions) (Fragen in der Kategorie [Q&A](https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a)); Fehler → [Issues](https://github.com/HQ-GmbH/nuevo5/issues); Sicherheitslücken → nie öffentlich, sondern wie in [SECURITY.md](./SECURITY.md) beschrieben.
- **Ablauf:** Fork anlegen, Branch nach Abschnitt 3 benennen, Pull Request gegen `main` öffnen. Größere Änderungen vorher in einem Issue abstimmen.
- **Keine Sicherheitslücken in öffentlichen Issues oder PRs:** ausschließlich wie in [SECURITY.md](./SECURITY.md) beschrieben melden.
- **Beitragserklärung (Lizenz der Beiträge):** Wer einen Beitrag einreicht (Pull Request, Patch oder auf anderem Weg), erklärt damit:
  1. Der Beitrag wird unter **`AGPL-3.0-only`** eingereicht; die beitragende Person räumt die dafür erforderlichen Rechte ein. Für Dateien mit eigener Lizenz gilt deren Lizenz, insbesondere GPL-3.0 für Ext-JS-basierten Code (Abschnitt 5.1).
  2. Die beitragende Person erteilt für ihren eigenen Beitrag zusätzlich die **nuevo5-Plugin-Erlaubnis** (für Plugins und Themes) nach [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt) **oder** räumt der HQ GmbH ausdrücklich das Recht ein, diese Erlaubnis für ihren Beitrag zu erteilen. Die Erlaubnis gilt nur im dort definierten Umfang und nicht für fremde Bestandteile.
  3. Die beitragende Person bestätigt, die dafür erforderlichen Rechte zu besitzen.
  4. Es werden keine Rechte an Marken der shopware AG („Shopware“) oder an fremden Bestandteilen übertragen.
  5. Die Annahme eines Beitrags begründet keine Berechtigung zur proprietären Weiterlizenzierung.
  6. Die Contributor-Regeln und die Contributor License Agreement der shopware AG aus dem Upstream-Repository gelten für nuevo5 nicht.
- **Verhältnis zum DCO:** Die Beitragserklärung gilt zusätzlich zur Herkunftsbestätigung per DCO. Das DCO bestätigt die Herkunft des Beitrags und das Recht, ihn einzureichen; es überträgt keine ausschließlichen Nutzungsrechte und ist keine Grundlage für die nuevo5-Plugin-Erlaubnis. Deshalb ist die ausdrückliche Beitragserklärung nötig.
- **So wird die Beitragserklärung abgegeben:** Die Vorlage für Pull Requests (`.github/PULL_REQUEST_TEMPLATE.md`) enthält sie als Checkbox; wer sie abhakt, gibt sie ausdrücklich ab. Die Einreichung eines Pull Requests oder Patches schließt die Erklärung ein. Ist die Checkbox nicht abgehakt, fragen die Maintainer vor dem Merge nach. Es gibt keine CLA-Bots und keine externen Dienste dafür.
- **Herkunftsbestätigung (DCO):**
  - Mit jedem Commit bestätigt die beitragende Person das [Developer Certificate of Origin 1.1](https://developercertificate.org/): Sie hat den Beitrag selbst erstellt oder darf ihn unter der Projektlizenz einreichen.
  - Die Bestätigung erfolgt mit `git commit -s`; das ergänzt die Zeile `Signed-off-by: Name <E-Mail>`.
  - Name und E-Mail müssen zum GitHub-Konto passen, unter dem der PR eingereicht wird. Die noreply-Adresse von GitHub ist erlaubt.
  - Die CI prüft das in jedem PR (Job „DCO“): Jeder Commit außer Merge-Commits braucht eine `Signed-off-by`-Zeile mit derselben E-Mail wie der Autor des Commits. Fehlt sie, ergänzt `git commit --amend -s --no-edit` (letzter Commit) oder `git rebase --signoff origin/main` (alle Commits des Branches) den Sign-off; danach mit `git push --force-with-lease` hochladen.
  - PRs ohne Sign-off werden nicht gemergt.
- **Es gelten dieselben Regeln wie intern**, insbesondere die lizenzrechtlichen Pflichten (Abschnitt 5), Fremdcode (Abschnitt 6) und vertrauliche Informationen (Abschnitt 7).
- **Prüfung vor dem Merge:** Die CI muss grün sein; bei Erstbeitragenden geben die Maintainer die Workflows nach Sichtung des Codes frei. Mindestens eine Maintainerin bzw. ein Maintainer reviewt und hakt die Prüfliste aus Abschnitt 5.8 ab.
- **Nennung:** Beitragende bleiben über die Git-Historie als Autorinnen und Autoren sichtbar; eigene Copyright-Zeilen sind bei neuen Dateien zulässig (Abschnitt 5.4).

## 9. Kostenlos und ohne Bezahlfassung (Projektregel)

Das Projekt bleibt unentgeltlich. Für alle, die daran arbeiten, gilt:

- **Keine kostenpflichtige Fassung:** keine „Enterprise“- oder „Pro“-Version des Kerns und keine Funktionen, Releases oder Sicherheitsupdates, die nur gegen Bezahlung, Registrierung oder Spende erhältlich sind.
- **Gleicher Zugang:** Quellcode, Releases und Sicherheitsupdates werden für alle gleichzeitig im öffentlichen Repository veröffentlicht.
- **Dienstleistungen getrennt:** Beratung, Installation, Wartung oder Support, ob von der HQ GmbH oder anderen, sind optionale, getrennte Angebote. Sie werden weder in die Software eingebaut (keine Werbung, keine Lizenzprüfung, keine Verbindung zu einem Dienstleister) noch zur Voraussetzung für Updates gemacht. Der News-Feed des Projekts im Dashboard enthält deshalb nur Projektnachrichten, keine Werbung für Dienstleistungen.
  - **Einzige Ausnahme – Einrichtung der Store-Anbindung per Klick** (entschieden am 13.12.2026): Der Plugin-Manager darf einen Eintrag „nuevo5-Store einrichten“ anbieten. Erst wenn die Betreiberin bzw. der Betreiber ihn anklickt, lädt der Kern das optionale Plugin „nuevo5-Store-Anbindung“ herunter, prüft dessen Signatur und installiert es. Vorher baut der Kern keine Verbindung auf, auch nicht für Update-Prüfung oder Statistik. Das Release-Paket enthält keinen Code des Store-Plugins. Der Eintrag lässt sich ausblenden. Werbung, eine Lizenzprüfung im Kern und automatische Verbindungen bleiben ausgeschlossen.
- **Spenden** sind möglich, dürfen aber nie Bedingung für Zugang zu Code oder Updates sein.

**Grund:** Nach dem Cyber Resilience Act (VO (EU) 2024/2847) gilt freie Software nur dann als „im Rahmen einer Geschäftstätigkeit“ bereitgestellt, wenn sie zu Geld gemacht wird. Optionale, getrennt angebotene Dienstleistungen gehören laut Leitlinie der Kommission vom 27.07.2026 nicht dazu (Erwägungsgründe 15 und 18; Leitlinie, Beispiele 17, 18 und 30). Die Regel ist Voraussetzung dafür, dass die HQ GmbH für das Projekt als „Verwalter quelloffener Software“ (Art. 3 Nr. 14, Art. 24) und nicht als Hersteller eingeordnet werden kann; diese Einordnung ist gut vertretbar, aber nicht garantiert. Eine Änderung dieser Regel braucht eine Entscheidung der Projektleitung.

