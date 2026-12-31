# nuevo5

**Unabhängige Open-Source-Fortentwicklung auf Basis von Shopware 5**
*Independent open-source further development based on Shopware 5*

> [!WARNING]
> **Vorabversion – nicht für den Produktivbetrieb.** nuevo5 ist eine Entwicklungs- und Testversion, eine stabile Version gibt es noch nicht. Zu den Paketen in den Sperrdateien war bei der letzten Prüfung (31.12.2026) kein Hinweis auf eine Sicherheitslücke offen. Das klassische Backend enthält ältere Bibliotheken (Ext JS 4.1, TinyMCE 3.5), für die es keine Updates mehr gibt; Einzelheiten und der Meldeweg für Sicherheitslücken stehen in [`SECURITY.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/SECURITY.md). Bitte nur in Testumgebungen einsetzen.
>
> ***Pre-release – not for production use.** nuevo5 is a development and test version; there is no stable version yet. No security advisory was open for the packages in the lock files at the last check (31 December 2026). The classic backend contains old libraries (Ext JS 4.1, TinyMCE 3.5) that no longer receive updates; see [`SECURITY.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/SECURITY.md) for details and for how to report vulnerabilities. Use it in test environments only.*

> **Hinweis:** Dieses Projekt ist eine von der HQ GmbH initiierte und unabhängig betreute Open-Source-Fortentwicklung auf Basis von Shopware 5. Es ist kein offizielles Produkt der shopware AG. Die Nennung der Marke Shopware dient der Beschreibung der Herkunft und, soweit nachgewiesen, der Kompatibilität der Software.
>
> ***Notice:** This project is an open-source further development based on Shopware 5, initiated and independently maintained by HQ GmbH. It is not an official product of shopware AG. The trademark Shopware is mentioned to describe the origin and, where demonstrated, the compatibility of the software.*

---

## Status: Entwicklungs- und Testversion / Development and test version

nuevo5 ist eine **Entwicklungs- und Testversion**. Eine stabile Version gibt es noch nicht; Testversionen stehen, sobald sie erschienen sind, unter [Releases](https://github.com/HQ-GmbH/nuevo5/releases) als „Pre-release“. Der Code beruht auf dem Upstream-Release Shopware 5.7.20 und wird schrittweise verändert. Installation und Standardfunktionen laufen mit PHP 8.3, 8.4 und 8.5: Testsuite und Referenz-Testset laufen seit 13.12.2026 in der CI vollständig auf PHP 8.3, 8.4 und 8.5, gegen eine Standardinstallation mit Demodaten (siehe „Grenzen der Tests“); Shops mit eigenen Plugins, Themes und Anpassungen sind damit **nicht geprüft**, ihre Lauffähigkeit wird **nicht zugesagt**.

**PHP-Version:** Installation und Betrieb setzen seit 13.12.2026 **PHP 8.3** voraus (erlaubt: 8.3, 8.4, 8.5; empfohlen: **8.4**). PHP 7.4 bis 8.2 werden nicht mehr unterstützt. Alle Systemanforderungen (PHP-Erweiterungen, Datenbank ab MySQL 8.0 oder MariaDB 10.6, empfohlen MySQL 8.4 oder MariaDB 10.11, Webserver) stehen in [`docs/SYSTEMANFORDERUNGEN.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/SYSTEMANFORDERUNGEN.md). Die Composer-Sperrdatei ist für PHP 8.3 aufgelöst.

Dieser Stand ist **nicht für den Produktivbetrieb freigegeben**. Über den Einsatz in einem Live-Shop entscheiden Betreiberinnen und Betreiber in eigener Verantwortung.

**Vorhaben** *(unverbindlich, ohne Zusage zu Zeitpunkt oder Umfang)*:

* Ausbau des neuen Backends und der Werkzeuge zum Anpassen von Plugins.
* Umstieg an echten Shops erproben.
* Sicherheitsupdates der Abhängigkeiten.
* Neue rechtliche Pflichten für Shops als abschaltbare Funktionen.

Reihenfolge und weitere Vorhaben: [`docs/ROADMAP.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/ROADMAP.md). Wer entscheidet und wer welche Aufgabe hat: [`docs/PROJEKTORGANISATION.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/PROJEKTORGANISATION.md) (also in English).

Änderungen gegenüber Shopware 5.7.20 stehen in [`CHANGELOG.md`](./CHANGELOG.md). Die ursprüngliche README des Upstream-Projekts liegt unverändert unter [`docs/UPSTREAM-README.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/UPSTREAM-README.md).

*nuevo5 is a **development and test version**. There is no stable version yet; test versions are listed under [Releases](https://github.com/HQ-GmbH/nuevo5/releases) as pre-releases once they are published. The code is based on the upstream release Shopware 5.7.20 and is being changed step by step. Installation and standard functions run on PHP 8.3, 8.4 and 8.5: since 13 December 2026 the test suite and the reference test set run completely in the CI on PHP 8.3, 8.4 and 8.5, against a standard installation with demo data (see “Limits of testing”); shops with their own plugins, themes and custom code are **not tested** by this, and it is **not promised** that they run. Installation requires **PHP 8.3** or later since 13 December 2026 (allowed: 8.3, 8.4, 8.5; recommended: **8.4**); PHP 7.4 to 8.2 are no longer supported. The database must be MySQL 8.0 or MariaDB 10.6 or later. All system requirements are listed in [`docs/SYSTEMANFORDERUNGEN.en.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/SYSTEMANFORDERUNGEN.en.md). This version is **not released for production use**; operators decide on use in a live shop at their own responsibility. Planned work (non-binding, no commitment regarding timing or scope): extending the new backend and the tools for adapting plugins, trying out the migration with real shops, security updates of dependencies, new legal requirements for shops as optional features; order and further plans in [`docs/ROADMAP.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/ROADMAP.md). Changes compared with Shopware 5.7.20 are listed in [`CHANGELOG.md`](./CHANGELOG.md); the original upstream README is kept unchanged in [`docs/UPSTREAM-README.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/UPSTREAM-README.md).*

### Schnellstart / Quick start

Aus dem Quellcode zum laufenden Testshop, Demodaten und Tests: [`docs/SCHNELLSTART.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/SCHNELLSTART.md).

*From the source code to a running test shop, demo data and tests: [`docs/SCHNELLSTART.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/SCHNELLSTART.md#english-version).*

### Testversion 1.0.0-beta / Test version 1.0.0-beta

Die erste öffentliche Testversion ist nur zum Testen da, nicht für echte Shops. Die Pakete stehen unter [Releases](https://github.com/HQ-GmbH/nuevo5/releases), sobald sie erschienen ist. Voraussetzungen, Installation, Umstieg an einer Kopie, bekannte Lücken und wie Du Fehler meldest: [`docs/BETA.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.md).

*The first public test version is for testing only, not for live shops. The packages are listed under [Releases](https://github.com/HQ-GmbH/nuevo5/releases) once it is published. Requirements, installation, migration of a copy, known gaps and how to report bugs: [`docs/BETA.en.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/BETA.en.md).*

### Grenzen der Tests / Limits of testing

Getestet wird auf zwei Wegen, beide mit einer **Standardinstallation** mit Demodaten:

* **Automatisch** in der CI: Testsuite und Referenz-Testset mit PHP 8.3, 8.4 und 8.5 gegen MySQL 8.0, die Testsuite dazu gegen MySQL 8.4 und MariaDB 10.11 und wöchentlich gegen MariaDB 10.6. Die Tests führen 76,5 % der Anweisungen des PHP-Kerns aus (Stand 31.12.2026, ohne JavaScript und Vue); gemessen wird wöchentlich. Umfang, Verlauf und Ziel: [`docs/TESTABDECKUNG.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/TESTABDECKUNG.md).
* **Persönlich** nach jeder Änderung, parallel zur Weiterentwicklung: in Testshops mit PHP 8.3, 8.4 und 8.5 auf Apache 2.4 und MariaDB 10.11. Der neue Stand wird mit dem Updater eingespielt; danach prüfen wir Storefront (u. a. Startseite, Suche, Artikel, Warenkorb) und Backend (u. a. Anmeldung, Bestellungen, Einstellungen) von Hand. Die Grundabläufe (Anmeldung, Artikel anlegen, bearbeiten und löschen, Theme-Einstellung mit Cache und Kompilieren, Bestellung in der Storefront und Bearbeitung im neuen Backend) prüfen dabei die Skripte in `build/testshop/`.

Ein echter Shop sieht fast immer anders aus: Plugins, Themes, Eigenentwicklungen und individuelle Einstellungen ergeben Kombinationen, die **nicht alle getestet werden können**. Änderungen am Kern wirken sich zudem stärker aus als ein Plugin, weil sie nicht einzeln abschaltbar sind.

Deshalb gilt: **Vor jedem Einsatz in einer Testumgebung mit dem eigenen Plugin- und Theme-Stand prüfen** und vorher ein aktuelles Backup von Dateien und Datenbank anlegen.

*Testing is done in two ways, both against a **standard installation** with demo data: **automatically** in the CI (test suite and reference test set on PHP 8.3, 8.4 and 8.5 with MySQL 8.0; test suite also on MySQL 8.4 and MariaDB 10.11 and weekly on MariaDB 10.6; the tests execute 76.5 % of the statements of the PHP core, as of 31 December 2026, without JavaScript and Vue, measured weekly, see [test coverage](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/TESTABDECKUNG.md)) and **by hand** before code changes are merged (test shops on PHP 8.3, 8.4 and 8.5 with Apache 2.4 and MariaDB 10.11; the update is applied with the updater, then storefront and backend are checked manually). Real shops almost always differ: plugins, themes, custom code and individual settings result in combinations that **cannot all be tested**, and core changes have a larger impact than a plugin because they cannot be switched off individually. Always test in a test environment with your own plugins and theme first and create a current backup of files and database beforehand.*

### Umstieg von Shopware 5 / Migrating from Shopware 5

Shopware 5.7.20 läuft offiziell bis PHP 8.2, nuevo5 braucht PHP 8.3 bis 8.5. Software und PHP-Version wechseln deshalb in einem Schritt. Vorher prüft der **Umstiegs-Check** [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](./tools/umstiegs-check/nuevo5-umstiegs-check.php) den bestehenden Shop, nur lesend und auf der Kommandozeile (`php nuevo5-umstiegs-check.php`). Die Schritte mit Sicherung und Rückweg stehen in der Anleitung [`docs/handbuch/umstieg-von-shopware-5.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/handbuch/umstieg-von-shopware-5.md). Beides ist in Arbeit; bis zur ersten stabilen Version nur in Testkopien verwenden.

*Shopware 5.7.20 officially runs up to PHP 8.2, nuevo5 requires PHP 8.3 to 8.5, so software and PHP version are switched in one step. The read-only **migration check** [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](./tools/umstiegs-check/nuevo5-umstiegs-check.php) examines the existing shop on the command line beforehand; the steps including backup and way back are described in [`docs/handbuch/umstieg-von-shopware-5.en.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/handbuch/umstieg-von-shopware-5.en.md). Both are work in progress; use them in test copies only until the first stable version.*

## Fragen und Probleme / Questions and problems

Wer Fragen hat oder auf Probleme stößt, kann sich an die Maintainer des Projekts wenden. Wir versuchen gemeinsam, eine Lösung zu finden. Das geschieht freiwillig und ohne Anspruch auf Support, Reaktionszeiten oder eine Lösung.

* Fragen und Fehlerberichte über die [GitHub-Issues](https://github.com/HQ-GmbH/nuevo5/issues) dieses Repositorys oder über die im [Impressum](https://www.hqgmbh.de/impressum/) genannten Kontaktdaten der HQ GmbH.
* Hilfreich sind PHP-Version, Datenbank-Version, der verwendete Stand dieses Projekts (Tag oder Commit), die Liste der aktiven Plugins und die Fehlermeldung bzw. der Eintrag aus `var/log/`. **Keine Zugangsdaten, Kundendaten oder anderen personenbezogenen Daten mitschicken.**
* **Sicherheitslücken bitte nicht öffentlich melden**, sondern wie in [SECURITY.md](https://github.com/HQ-GmbH/nuevo5/blob/main/SECURITY.md) beschrieben.

*If you have questions or problems, you can contact the project maintainers; we will try to find a solution together. This is voluntary and without any entitlement to support, response times or a solution. Use the [GitHub issues](https://github.com/HQ-GmbH/nuevo5/issues) of this repository or the contact details in HQ GmbH's [legal notice](https://www.hqgmbh.de/impressum/). Please include PHP and database versions, the version of this project (tag or commit), the list of active plugins and the error message or log entry – never credentials, customer data or other personal data. Report security vulnerabilities privately as described in [SECURITY.md](https://github.com/HQ-GmbH/nuevo5/blob/main/SECURITY.md).*

## Mitwirken / Contributing

Beiträge sind willkommen. Verbindlich sind die Regeln in [CONTRIBUTING.md](https://github.com/HQ-GmbH/nuevo5/blob/main/CONTRIBUTING.md), insbesondere die **Lizenz der Beiträge** und die **Herkunftsbestätigung per DCO** (Abschnitt 8) sowie die **lizenzrechtlichen Pflichten bei Änderungen** (Abschnitt 5).

*Contributions are welcome. The rules in [CONTRIBUTING.en.md](https://github.com/HQ-GmbH/nuevo5/blob/main/CONTRIBUTING.en.md) are binding (if the versions differ, the German one applies), in particular the **licence of contributions** and the **Developer Certificate of Origin** (section 8) and the **licensing obligations for modifications** (section 5).*

### Für Plugin-Anbieter / For plugin vendors

Ein Shop läuft unter neueren PHP-Versionen nur, wenn auch seine Plugins es tun. Deshalb freuen wir uns über jede **Kontaktaufnahme von Plugin-Herstellern**, über die [GitHub-Issues](https://github.com/HQ-GmbH/nuevo5/issues) oder die im [Impressum](https://www.hqgmbh.de/impressum/) genannten Kontaktdaten der HQ GmbH.

Ob und unter welcher Lizenz Plugins weiterentwickelt oder veröffentlicht werden, entscheiden allein die Hersteller; dank der Zusatzerlaubnis der shopware AG in `license.txt` und der nuevo5-Plugin-Erlaubnis (beide AGPLv3 § 7, jeweils im Rahmen ihrer Voraussetzungen, siehe Abschnitt „Lizenz“) können Plugins weiterhin unter eigener Lizenz stehen; die nuevo5-Plugin-Erlaubnis gilt auch für Themes. Ziel des Projekts ist, die Plugin-Schnittstellen bis auf Weiteres unverändert zu lassen.

*A shop only runs on newer PHP versions if its plugins do too. That is why we welcome **plugin vendors getting in touch**, via the [GitHub issues](https://github.com/HQ-GmbH/nuevo5/issues) or the contact details in HQ GmbH's [legal notice](https://www.hqgmbh.de/impressum/). Whether and under which licence plugins are developed further or published is entirely the vendor's decision; thanks to the additional permission of shopware AG in `license.txt` and the nuevo5 Plugin Exception (both AGPLv3 section 7, each within its own conditions, see section "License"), plugins may keep their own licence; the nuevo5 Plugin Exception also covers themes. The project aims to keep the plugin interfaces unchanged for now.*

---

## Im Blickpunkt: Einkaufswelten, die sich selbst füllen / In focus: shopping worlds that fill themselves

Du platzierst Banner, Texte und Videos, den Rest füllt der Shop: Alle freien Flächen einer Einkaufswelt zeigen automatisch passende Artikel aus Kategorien oder Product Streams. So entstehen Kategorieseiten, die gestaltet sind und trotzdem aktuell bleiben, ohne dass jemand Artikel von Hand einsetzt. **Shopware 5.7.20 bringt diese Funktion nicht mit.** Stand: in Arbeit, geplant für Release 1.

* **Eigene Auswahl und Reihenfolge:** bis zu fünf Quellen nacheinander, Filter über Product Streams, Sortierung zum Beispiel nach Preis, Lagerbestand, Hersteller oder Lieferzeit.
* **Passend für jedes Gerät:** Kachelgrößen für fünf Ansichten vom Smartphone bis zum großen Bildschirm.
* **Kein Artikel doppelt:** auch nicht neben einem fest gesetzten.
* **Weitere Artikel laden:** auf Wunsch per Schaltfläche, auch mit der Tastatur bedienbar.
* **Bestehende Einkaufswelten bleiben unverändert,** bis die Funktion eingeschaltet wird.

*You place banners, texts and videos, the shop does the rest: all free areas of a shopping world automatically show matching products from categories or product streams – with your own selection and order, tile sizes for five views, no duplicates and an optional “Load more” button. **Shopware 5.7.20 does not include this feature.** Existing shopping worlds stay unchanged until it is switched on. Status: in progress, planned for release 1.*

---

## Pilotkunden gesucht / Looking for pilot users

Du betreibst einen Shopware-5-Shop, betreust Shops als Agentur oder entwickelst Plugins? Dann erprobe nuevo5 als Pilot mit dem Release Candidate, der im ersten Quartal 2027 erscheint – kostenlos und mit Begleitung beim Umstieg. Einzelheiten und Anmeldung: [nuevo5.de/pilotkunden](https://www.nuevo5.de/pilotkunden/), für Agenturen [nuevo5.de/agenturen](https://www.nuevo5.de/agenturen/), für Plugin-Hersteller [nuevo5.de/plugin-hersteller](https://www.nuevo5.de/plugin-hersteller/). Fragen gern in der [Diskussion „Pilotkunden gesucht“](https://github.com/HQ-GmbH/nuevo5/discussions/168).

*Do you run a Shopware 5 shop, look after shops as an agency or develop plugins? Then try nuevo5 as a pilot user with the release candidate, due in the first quarter of 2027 – free of charge and with support for the switch. Details and sign-up (in German): [nuevo5.de/pilotkunden](https://www.nuevo5.de/pilotkunden/), for agencies [nuevo5.de/agenturen](https://www.nuevo5.de/agenturen/), for plugin vendors [nuevo5.de/plugin-hersteller](https://www.nuevo5.de/plugin-hersteller/). Questions are welcome, in English or German, in the [discussion “Pilotkunden gesucht”](https://github.com/HQ-GmbH/nuevo5/discussions/168).*

---

## Herkunft und Kennzeichnung der Änderungen / Origin and modification notice

* **Ursprung:** Shopware 5, Upstream-Repository `shopware5/shopware`, Tag `v5.7.20` (Commit `d126ee7`), Urheber: shopware AG und Mitwirkende. Der erste Commit dieses Repositorys enthält diesen Stand unverändert.
* **Verändert durch:** HQ GmbH und Mitwirkende dieses Projekts. Jede Änderung ist mit Datum in [`CHANGELOG.md`](./CHANGELOG.md) und in der Git-Historie dieses Repositorys dokumentiert; veränderte Quelldateien tragen zusätzlich einen Änderungsvermerk im Dateikopf (Kennzeichnung gemäß GNU AGPLv3 § 5 a).
* Urheber-, Lizenz- und Markenhinweise in den Quelldateien bleiben erhalten.

*Origin: Shopware 5, upstream repository `shopware5/shopware`, tag `v5.7.20` (commit `d126ee7`), copyright shopware AG and contributors; the first commit of this repository contains this state unchanged. Modified by HQ GmbH and contributors to this project; every change is dated in [`CHANGELOG.md`](./CHANGELOG.md) and the Git history, and modified source files carry an additional notice in their header (pursuant to GNU AGPLv3 section 5 a). Copyright, licence and trademark notices in the source files are preserved.*

---

## Lizenz / License

Der Upstream-Code ist von der shopware AG doppelt lizenziert (AGPL-3.0 und proprietär, siehe [`license.txt`](./license.txt)). Die **HQ GmbH stellt dieses Repository ausschließlich unter der GNU Affero General Public License, Version 3 (SPDX: `AGPL-3.0-only`) bereit**, wie es die Dateiköpfe des Upstream-Codes vorsehen. Eine proprietäre Lizenz kann die HQ GmbH nicht vergeben.

* **Zwei getrennte Plugin-Erlaubnisse (AGPLv3 § 7):**
  * **Zusatzerlaubnis der shopware AG:** [`license.txt`](./license.txt) enthält die Zusatzerlaubnis der shopware AG, Plugins, die vollständig selbst geschrieben sind, unter eigenen Bedingungen weiterzugeben. Sie bleibt in ihrem ursprünglichen Wortlaut erhalten und gilt im Rahmen ihrer ursprünglichen Voraussetzungen; sie begründet keine zusätzliche Lizenzierungsmöglichkeit für Änderungen am Shopware-Core (Erläuterung in `license.txt`).
  * **nuevo5-Plugin-Erlaubnis:** Für ihre eigenen Beiträge zu nuevo5 erteilen die HQ GmbH und die Mitwirkenden eine eigene Erlaubnis, deren Wortlaut sich an der Zusatzerlaubnis der shopware AG orientiert, getrennt von dieser. Sie gilt für vollständig selbst geschriebene Plugins und Themes; der Name „Plugin-Erlaubnis“ bleibt trotz der Erweiterung auf Themes. Wortlaut und Geltungsbereich: [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt). Eigene Dateien des Projekts tragen dafür die SPDX-Kennung `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`.
  * Welche Erlaubnis für welchen Code gilt, steht in den [Handbuch-Stichpunkten für Plugin-Anbieter](https://github.com/HQ-GmbH/nuevo5/blob/main/docs/handbuch/STICHPUNKTE.md#plugin-erlaubnisse).
* **Abweichend lizenzierte Teile:**
  * Die Standard-Themes `Bare` und `Responsive` (`themes/Frontend`) stehen unter der **MIT-Lizenz**.
  * Das Backend beruht auf **Ext JS**, das unter der **GPL-3.0** steht; Änderungen an Ext-JS-basiertem Code stehen ebenfalls unter GPL-3.0.
  * Weitere eingebettete Bibliotheken stehen unter eigenen Lizenzen (z. B. TinyMCE unter LGPL), ebenso die Composer-Abhängigkeiten (z. B. Smarty unter LGPL, Zend Framework 1 aus `shardj/zf1-future` unter BSD-3-Clause).
  * Einzelheiten und Fundstellen: [`THIRD-PARTY-NOTICES.md`](./THIRD-PARTY-NOTICES.md).
* **Hinweis für Betreiber (AGPLv3 § 13):** Wer den Code verändert und als Online-Shop betreibt, muss den Nutzern, die über das Netzwerk mit dem Shop interagieren, den entsprechenden Quellcode der veränderten Fassung anbieten. Das Projekt selbst bietet den Quellcode über dieses Repository und den Dialog „Über …“ im Backend an. Ob zusätzlich ein Hinweis im Shop-Frontend nötig ist, ist noch zu klären. Dieser Hinweis ist keine Rechtsberatung.

*HQ GmbH provides this repository solely under the GNU Affero General Public License, version 3 (`AGPL-3.0-only`), as stated in the upstream file headers; it cannot grant a proprietary licence. There are two separate additional permissions for plugins under AGPLv3 section 7: the additional permission of shopware AG in `license.txt` is preserved in its original wording and applies within its original conditions; it does not create any additional licensing option for changes to the Shopware core (explanation in `license.txt`). Separately, HQ GmbH and the contributors grant the nuevo5 Plugin Exception for their own contributions to nuevo5; it covers plugins and themes (the name stays despite the extension to themes); wording and scope: [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt) (SPDX identifier `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`). Differently licensed parts: the default themes `Bare` and `Responsive` are under the **MIT licence**; the backend is based on **Ext JS** under **GPL-3.0**, and changes to Ext JS based code are also under GPL-3.0; further embedded libraries have their own licences (e.g. TinyMCE under LGPL), as do the Composer dependencies (e.g. Smarty under LGPL, Zend Framework 1 from `shardj/zf1-future` under BSD-3-Clause), see [`THIRD-PARTY-NOTICES.md`](./THIRD-PARTY-NOTICES.md). Operators who modify the code and run it as an online shop must offer the corresponding source of their modified version to users interacting with it over a network (AGPLv3 section 13). The project offers its source code via this repository and the "About" dialog in the backend; whether an additional notice in the shop frontend is required is still to be clarified. This notice is not legal advice.*

---

## Unentgeltlichkeit und Updates / Free of charge and updates

Das Projekt wird unentgeltlich als Open-Source-Software bereitgestellt. Die Nutzung der Software ist nicht vom Abschluss entgeltlicher Dienstleistungsverträge abhängig.

Soweit Sicherheitsupdates veröffentlicht werden, stehen sie allen Nutzern gleichzeitig und kostenlos zur Verfügung. Ein vertraglicher Anspruch auf zukünftige Updates oder bestimmte Reaktionszeiten wird durch die unentgeltliche Bereitstellung nicht begründet. Zwingende gesetzliche Pflichten bleiben unberührt. Welche Versionen gepflegt werden, regelt die Support-Regel in [`SECURITY.md`](https://github.com/HQ-GmbH/nuevo5/blob/main/SECURITY.md), Abschnitt 2.

Beratung, Installation, Wartung und Support für Shopware-5-Shops bietet die HQ GmbH **getrennt und optional** an: [Shopware 5 Wartung & Support](https://www.hqgmbh.de/unsere-leistungen/shopware-5-wartung-support/). Diese Angebote sind keine Voraussetzung für die Nutzung der Software oder den Erhalt von Updates.

*The project is provided free of charge as open-source software. Use of the software does not depend on concluding any paid service contract. Where security updates are published, they are available to all users at the same time and free of charge. Providing the software free of charge does not create any contractual entitlement to future updates or particular response times. Mandatory statutory obligations remain unaffected. Consulting, installation, maintenance and support for Shopware 5 shops are offered by HQ GmbH **separately and optionally**: [Shopware 5 maintenance & support](https://www.hqgmbh.de/en/our-services/shopware-5-maintenance-support/). These offers are not a prerequisite for using the software or receiving updates.*

## Über das Projekt / About the project

Das Projekt wurde von der **[HQ GmbH](https://www.hqgmbh.de/ueber-uns/)** initiiert, einer E-Commerce-Agentur aus Deutschland. Anlass ist das Ende der Sicherheitsupdates für Shopware 5 am 31.07.2024: Viele Shops laufen weiter, während die von Shopware 5.7 unterstützten PHP-Versionen nach und nach ihr Supportende erreichen.

Die HQ GmbH verantwortet derzeit Wartung und Releases. Ziel ist ein breiterer Kreis von Maintainern; bis dahin koordiniert die HQ GmbH das Projekt.

**Projektleitung und Maintainer:** Mathias Goldhan, HQ GmbH ([Autorenprofil](https://www.hqgmbh.de/autoren/mathias-goldhan/), GitHub: [`hqgmbh`](https://github.com/hqgmbh))

*The project was initiated by **[HQ GmbH](https://www.hqgmbh.de/en/about-us/)**, an e-commerce agency from Germany, after security updates for Shopware 5 ended on 31 July 2024: many shops keep running while the PHP versions supported by Shopware 5.7 reach their end of support one after another. HQ GmbH is currently responsible for maintenance and releases. The goal is a broader group of maintainers; until then, HQ GmbH coordinates the project.*

***Project lead and maintainer:** Mathias Goldhan, HQ GmbH ([author profile](https://www.hqgmbh.de/autoren/mathias-goldhan/), GitHub: [`hqgmbh`](https://github.com/hqgmbh))*

**Impressum / Legal notice:** [https://www.hqgmbh.de/impressum/](https://www.hqgmbh.de/impressum/)

---

## Rechtliche Hinweise / Legal notices

### Marken / Trademarks

Dieses Projekt ist eine von der HQ GmbH initiierte und unabhängig betreute Open-Source-Fortentwicklung auf Basis von Shopware 5. Es ist kein offizielles Produkt der shopware AG und wird von ihr weder unterstützt noch zertifiziert. „Shopware“ ist eine eingetragene Marke der shopware AG. Die Nennung der Marke Shopware dient der Beschreibung der Herkunft und, soweit nachgewiesen, der Kompatibilität der Software. Die AGPL-Lizenz des Codes räumt keine Rechte an Marken der shopware AG ein. Der Projektname „nuevo5“ ist von der HQ GmbH als Marke angemeldet; eine Eintragung besteht noch nicht.

*This project is an open-source further development based on Shopware 5, initiated and independently maintained by HQ GmbH. It is not an official product of shopware AG and is neither endorsed nor certified by it. "Shopware" is a registered trademark of shopware AG. The trademark Shopware is mentioned to describe the origin and, where demonstrated, the compatibility of the software. The AGPL licence of the code grants no rights to shopware AG's trademarks. The project name "nuevo5" has been filed as a trademark application by HQ GmbH; it is not yet registered.*

### Haftung und Gewährleistung / Liability and warranty

Die Software wird unentgeltlich bereitgestellt. Soweit auf die Überlassung deutsches Schenkungsrecht Anwendung findet, gelten die gesetzlichen Haftungsprivilegierungen gemäß §§ 521, 523 und 524 BGB. Im Übrigen gelten die Haftungs- und Gewährleistungsbestimmungen der GNU AGPLv3 (Abschnitte 15 und 16, siehe [`license.txt`](./license.txt)), soweit diese nach dem anwendbaren Recht wirksam sind. Zwingende gesetzliche Haftungstatbestände bleiben unberührt.

* **Keine Zusagen zu Sicherheit und Kompatibilität:** Weder die Lauffähigkeit unter bestimmten PHP-Versionen, Server-Konfigurationen oder Bibliotheksversionen noch die vollständige Sicherheit eines Shops oder der Schutz vor unbekannten Schwachstellen wird zugesagt. Es wird keine Kompatibilität mit jeder Kombination aus Plugins, Themes und Anpassungen zugesagt (siehe [Grenzen der Tests](#grenzen-der-tests--limits-of-testing)).
* **Keine Garantie:** Beschreibungen in README, CHANGELOG und den Dokumenten unter `docs/` sind keine Garantie, insbesondere keine Beschaffenheits- oder Haltbarkeitsgarantie.
* **Verantwortung der Betreiber:** Einsatz, Konfiguration und Prüfung im eigenen Shop liegen bei der Betreiberin bzw. dem Betreiber. Änderungen und Updates sollten stets zuerst in einer Testumgebung geprüft und vor dem Einsatz ein aktuelles Backup von Dateien und Datenbank erstellt werden.

*The software is provided free of charge. Where German gift law (Schenkungsrecht) applies to the provision, the statutory liability privileges under sections 521, 523 and 524 of the German Civil Code (BGB) apply. Otherwise, the liability and warranty provisions of the GNU AGPLv3 (sections 15 and 16, see [`license.txt`](./license.txt)) apply to the extent they are effective under applicable law. Mandatory statutory liability remains unaffected.*

* ***No promises regarding security and compatibility:** Neither operability on particular PHP versions, server configurations or library versions nor complete security of a shop or protection against unknown vulnerabilities is promised. Compatibility with every combination of plugins, themes and customisations is not promised (see [Limits of testing](#grenzen-der-tests--limits-of-testing)).*
* ***No guarantee:** Descriptions in the README, CHANGELOG and the documents under `docs/` do not constitute a guarantee, in particular no guarantee of quality or durability.*
* ***Operator responsibility:** Use, configuration and verification in the operator's own shop are the operator's responsibility. Always test changes and updates in a test environment first and create a current backup of files and database before deployment.*
