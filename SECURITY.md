# Sicherheitsstrategie / Security Policy

> **Sicherheitslücken nie öffentlich melden** (keine Issues, Diskussionen oder Pull Requests), sondern vertraulich an **[security@hqgmbh.de](mailto:security@hqgmbh.de)** oder über [GitHub Private Vulnerability Reporting](https://github.com/HQ-GmbH/nuevo5/security/advisories/new).
>
> ***Never report security vulnerabilities publicly** (no issues, discussions or pull requests). Report them privately to **[security@hqgmbh.de](mailto:security@hqgmbh.de)** or via [GitHub Private Vulnerability Reporting](https://github.com/HQ-GmbH/nuevo5/security/advisories/new). Reports in English are welcome. A short English summary of this policy is at the end.*

Stand: 30.12.2026 · Security-Team: Mathias Goldhan (Projektleitung) und Daniel Vogel (Vertretung), beide HQ GmbH; GitHub `hqgmbh`

Dieses Dokument ist die dokumentierte Cybersicherheitsstrategie des Projekts im Sinne von Art. 24 Abs. 1 der Verordnung (EU) 2024/2847 (Cyber Resilience Act, CRA). Es beschreibt, wie Schwachstellen gemeldet, bewertet, behoben und veröffentlicht werden und wie das Projekt sicher entwickelt wird.

## 1. Projekt und Rolle

- **nuevo5** ist eine unentgeltliche Open-Source-Fortentwicklung auf Basis von Shopware 5 (Basis 5.7.20) unter `AGPL-3.0-only`, derzeit als Entwicklungs- und Testversion. Das Projekt wurde von der HQ GmbH initiiert und wird von ihr unabhängig betreut. Es ist kein offizielles Produkt der shopware AG; deren Meldeweg für Sicherheitslücken ist für dieses Projekt nicht zuständig.
- **Rolle nach dem CRA:** Die HQ GmbH unterstützt das Projekt systematisch und dauerhaft, bringt es aber nicht in Verkehr. Nach Einschätzung des Projekts ist sie damit „Verwalter quelloffener Software“ (Art. 3 Nr. 14 CRA) mit den Pflichten aus Art. 24 CRA. Diese Einordnung ist gut vertretbar, aber nicht garantiert; sie hängt insbesondere von der Projektregel „kostenlos und ohne Bezahlfassung“ ab ([CONTRIBUTING.md](./CONTRIBUTING.md), Abschnitt 9).
- **Ohne Gewähr:** Die Arbeit erfolgt nach bestem Bemühen, ohne Service-Level-Vereinbarungen und ohne zugesagte Reaktionszeiten (siehe Abschnitt 10). Dienstleistungen der HQ GmbH für Shopware-5-Shops sind davon getrennt und optional.

## 2. Unterstützte Versionen

Eine **stabile Version gibt es noch nicht**. Testversionen (Beta, Release Candidate) sind nicht für den Produktivbetrieb; Korrekturen kommen nur mit der nächsten Testversion. Ab der ersten stabilen Version gilt die folgende Support-Regel. Sie ist ein Ziel nach bestem Bemühen, keine Zusage (Abschnitt 1, „Ohne Gewähr“).

**Arten von Releases** (die Bezeichnungen gelten, bis das Versionsschema mit der ersten stabilen Version festgelegt ist):
- **Major:** neue Hauptversion; nur hier sind Brüche für Plugins erlaubt, gebündelt und vorher angekündigt.
- **Minor:** neue Funktionen ohne Bruch für Plugins.
- **Patch:** nur Fehlerbehebungen und Sicherheits-Fixes.

| Linie | Fehlerbehebungen | Sicherheitsupdates |
|---|---|---|
| aktuelle Major-Version, neueste Minor-Version | ja | ja |
| aktuelle Major-Version, ältere Minor-Versionen | nein, bitte auf die neueste Minor-Version aktualisieren | nein |
| vorige Major-Version, neueste Minor-Version | nein | ja, 12 Monate ab Erscheinen der neuen Major-Version |
| ältere Versionen | nein | nein |
| Branch `main` | Entwicklungsstand, nicht für den Produktivbetrieb | – |

**PHP-Versionen:**
- Ein Release unterstützt die PHP-Versionen, die bei seinem Erscheinen noch Sicherheitsupdates des PHP-Projekts erhalten und in der CI getestet sind.
- Neue PHP-Versionen laufen zuerst experimentell in der CI mit und werden in einer Minor-Version offiziell unterstützt.
- Eine PHP-Version, deren Sicherheitsupdates enden, entfällt frühestens mit der nächsten Minor-Version danach. Das wird mindestens 6 Monate vorher angekündigt.
- Maßgeblich sind die Termine unter [php.net/supported-versions](https://www.php.net/supported-versions.php).

**Abhängigkeiten:** Sicherheits-Fixes für Bibliotheken kommen von deren Projekten. Gibt es dort keinen Fix mehr, wird die Lücke in dieser Datei als bekannter Befund eingeordnet, mit Auswirkung und möglicher Abhilfe. Eigene Backports gibt es nur bei kritischen Lücken und nur, soweit machbar.

**Ankündigung:** Das Ende einer gepflegten Linie wird mindestens 6 Monate vorher in `CHANGELOG.md`, `README.md` und dieser Datei angekündigt.

Sicherheitsupdates erscheinen für alle gleichzeitig und kostenlos im öffentlichen Repository.

## 3. Schwachstellen melden

**Wege:**
1. **GitHub Private Vulnerability Reporting:** [Meldung anlegen](https://github.com/HQ-GmbH/nuevo5/security/advisories/new).
2. **E-Mail:** [security@hqgmbh.de](mailto:security@hqgmbh.de).

**Inhalt der Meldung:**
- Beschreibung der Schwachstelle und der möglichen Auswirkung (z. B. XSS, SQL-Injection, Codeausführung, CSRF)
- betroffene Version (Tag oder Commit), PHP- und Datenbankversion
- Schritte zum Nachvollziehen oder ein Proof of Concept; bitte nur mit harmlosen Markierungen, keine Schadfunktion
- optional: Vorschlag zur Behebung

**Bitte keine Zugangsdaten, Kundendaten oder anderen personenbezogenen Daten mitschicken.** Testen Sie nur an eigenen Installationen, nicht an fremden Shops.

Gemeldet werden können auch Schwachstellen im Shopware-5-Kern, die Upstream nicht mehr behoben werden, und Schwachstellen in Abhängigkeiten, soweit sie diesen Kern betreffen.

## 4. Bearbeitung und Fristen

Ziele, nach bestem Bemühen:

| Schritt | Ziel |
|---|---|
| Eingangsbestätigung | innerhalb von 3 Werktagen |
| Erstbewertung (bestätigt ja/nein, Schweregrad nach CVSS) | innerhalb von 10 Werktagen |
| Behebung **kritisch** | so schnell wie möglich, Ziel 14 Tage |
| Behebung **hoch** | Ziel 30 Tage |
| Behebung **mittel** | Ziel 90 Tage |
| Behebung **niedrig** | mit dem nächsten regulären Release |

- **Koordinierte Veröffentlichung:** Wir stimmen den Veröffentlichungstermin mit der meldenden Person ab. Ohne andere Absprache veröffentlichen wir spätestens 90 Tage nach Eingang der Meldung, auch wenn noch keine vollständige Behebung vorliegt; dann mit Hinweisen zur Risikominderung.
- **Vertraulichkeit:** Bis zur Veröffentlichung werden Details nur im privaten Sicherheitshinweis auf GitHub bzw. per E-Mail behandelt, nicht in öffentlichen Issues, Commits oder Pull Requests ([CONTRIBUTING.md](./CONTRIBUTING.md), Abschnitt 7).
- **Nennung:** Meldende Personen werden im Sicherheitshinweis genannt, wenn sie das wünschen.

## 5. Veröffentlichung und Information der Nutzer

Zu jeder behobenen Schwachstelle veröffentlichen wir:
- einen **GitHub Security Advisory** in diesem Repository; er ist über die GitHub-API maschinenlesbar abrufbar (JSON),
- eine **CVE-Kennung**, sofern die Schwachstelle das rechtfertigt (über GitHub als CVE-Vergabestelle),
- einen Eintrag im Abschnitt „Sicherheit“ von [`CHANGELOG.md`](./CHANGELOG.md) und in den Release-Hinweisen,
- Hinweise zur Risikominderung, wenn eine Aktualisierung nicht sofort möglich ist.

So werden die Nutzer über Schwachstellen und Gegenmaßnahmen informiert, auch in einem strukturierten, maschinenlesbaren Format (vgl. Art. 14 Abs. 8 CRA).

## 6. Aktiv ausgenutzte Schwachstellen und schwerwiegende Sicherheitsvorfälle (Meldepflicht)

Die Meldepflichten nach Art. 14 CRA gelten für **Hersteller seit dem 11.09.2026**. Für **Verwalter quelloffener Software** gelten sie nach Art. 24 Abs. 3 CRA in dem dort genannten Umfang **erst ab dem 11.12.2027**. Bis dahin sind Meldungen für das Projekt freiwillig (Art. 15 CRA). Ab dem 11.12.2027 betrifft die Meldepflicht:

- **Aktiv ausgenutzte Schwachstellen** in diesem Projekt, soweit die HQ GmbH an der Entwicklung beteiligt ist (Art. 14 Abs. 1).
- **Schwerwiegende Sicherheitsvorfälle**, die die Systeme betreffen, die das Projekt für die Entwicklung bereitstellt: Repository, Organisation auf GitHub, CI und Release-Prozess (Art. 14 Abs. 3).

**Meldeweg:** über die einheitliche Meldeplattform der ENISA (Art. 16 CRA), an das koordinierende CSIRT des Mitgliedstaats der Hauptniederlassung (Deutschland) und gleichzeitig an die ENISA (Art. 14 Abs. 7). Welche Stelle in Deutschland als koordinierendes CSIRT benannt ist, ist zu verifizieren.

**Fristen ab Kenntnis:**

| Meldung | Aktiv ausgenutzte Schwachstelle | Schwerwiegender Sicherheitsvorfall |
|---|---|---|
| Frühwarnung | 24 Stunden (Art. 14 Abs. 2 a) | 24 Stunden (Art. 14 Abs. 4 a) |
| Meldung mit Einzelheiten und Abhilfe | 72 Stunden (Art. 14 Abs. 2 b) | 72 Stunden (Art. 14 Abs. 4 b) |
| Abschlussbericht | 14 Tage, nachdem eine Korrektur verfügbar ist (Art. 14 Abs. 2 c) | 1 Monat nach der Meldung (Art. 14 Abs. 4 c) |

Zuständig ist die Projektleitung (Mathias Goldhan); bei Abwesenheit vertritt sie Daniel Vogel, HQ GmbH. Betroffene Nutzer werden zusätzlich nach Abschnitt 5 informiert. Freiwillige Meldungen nach Art. 15 CRA, z. B. zu Schwachstellen in Abhängigkeiten, sind möglich.

## 7. Abhängigkeiten und Upstream

- **Shopware 5 Upstream** wird von der shopware AG nicht mehr gepflegt. Schwachstellen im Kern beheben wir in diesem Projekt.
- **Composer-Abhängigkeiten:** Die CI prüft bei jedem Push und Pull Request alle Sperrdateien mit `composer audit` und `npm audit` und berichtet, ohne den Pull Request aufzuhalten. Vor jedem Paket (Beta, Release Candidate, stabile Version) hält dieselbe Prüfung den Bau auf (Abschnitt 7.2). Gefundene Sicherheitslücken werden bewertet und durch Aktualisierung, Ersatz oder Abschwächung behoben; die derzeit bekannten stehen in Abschnitt 7.1. Zusätzlich läuft die Prüfung jede Woche als Workflow „Abhängigkeiten prüfen“, damit neue Hinweise ohne Änderung am Code auffallen. Die Stückliste der Abhängigkeiten liegt als SBOM unter [`sbom/`](./sbom/) (CycloneDX), die Lizenzprüfung unter [`.github/license-policy.json`](./.github/license-policy.json).
- **Eingebettete Bibliotheken** (`engine/Library`, Theme-Bibliotheken) sind in [`THIRD-PARTY-NOTICES.md`](./THIRD-PARTY-NOTICES.md) erfasst. Bekannte Hinweise dazu prüfen wir vor jedem Release von Hand (Abschnitt 7.1).
- Schwachstellen in fremden Bibliotheken melden wir vertraulich an deren Maintainer, bevor wir Details veröffentlichen.

### 7.1 Bekannte Schwachstellen in Abhängigkeiten (Stand 31.12.2026)

**Paketabhängigkeiten: keine offenen Hinweise.** Die Prüfung aller Sperrdateien vom 30.12.2026 meldet mit `composer audit` und `npm audit` keine Schwachstelle. Alle 149 bisherigen Dependabot-Warnungen sind geschlossen und am 30.12.2026 mit den Versionen in den Sperrdateien nachgerechnet: Bei 147 liegt die eingesetzte Version außerhalb des betroffenen Bereichs, bei 2 ist das Paket entfallen. Damit ist die Frage der Ausnutzbarkeit für diese Hinweise erledigt. Am 31.12.2026 kamen Hinweise zu `minimatch`, `glob` und `ws` in den Bau- und Testwerkzeugen des Themes „Responsive“ dazu (nicht Teil des Shops); sie sind am selben Tag mit neuen Versionen behoben. Ebenfalls am 31.12.2026 erschien ein Hinweis zu `voku/anti-xss` (Eingabefilter der Storefront, GHSA-r243-p3fg-7gvw, mittel); er ist mit Version 4.2.6 behoben.

| Datei | Dependabot-Warnungen seit Beginn | offen |
|---|---|---|
| `composer.lock` | 42 | 0 |
| `themes/package-lock.json` | 57 | 0 |
| `themes/Frontend/Responsive/package-lock.json` | 49 | 0 |
| `vendor-bin/cs-fixer/composer.lock` | 2 | 0 |
| `recovery/common/composer.lock`, `admin-app/package-lock.json`, `tests/accessibility/package-lock.json` | 0 | 0 |

`composer audit` nennt zwei aufgegebene Pakete ohne bekannte Schwachstelle in der eingesetzten Version: `doctrine/annotations` und `doctrine/cache`.

**Eingebettete Bibliotheken: am Code geprüft.** Bibliotheken, die als Dateien im Repository liegen, erfasst kein Prüfwerkzeug für Pakete. Sie wurden am 30.12.2026 von Hand gegen die veröffentlichten Hinweise (GitHub Advisory Database, teilweise NVD und Herstellerangaben) geprüft und ein zweites Mal unabhängig gegengeprüft. Geprüft wurde durch Lesen des Codes, nicht durch Angriffsversuche. Einstufung:

- **nicht betroffen:** Version oder betroffene Funktion ist nicht vorhanden.
- **nicht erreichbar:** Der Code ist vorhanden, nuevo5 lädt oder nutzt ihn nicht.
- **eingeschränkt:** nur für angemeldete Backend-Benutzer mit passendem Recht oder unter den genannten Bedingungen von Bedeutung.

| Bibliothek | Verwendung | Hinweise | Einstufung |
|---|---|---|---|
| jQuery 3.6.0 | Storefront | CVE-2020-11022, CVE-2020-11023, CVE-2019-11358, CVE-2015-9251, CVE-2020-7656, CVE-2012-6708 | nicht betroffen (behoben bis 3.5.0) |
| flatpickr 2.6.3, Modernizr 3.12.0, picturefill 3.0.2, Raphaël 2.1.0, jquery.transit 0.9.12, jquery.event.move und .swipe, Tiny Pub/Sub 0.7.0, Polyfills, Normalize, PocketGrid | Storefront | keine gefunden | – |
| jQuery 1.10.1 | nur Installer und Updater | CVE-2020-11023 | eingeschränkt: Installer nur bis zum Abschluss der Installation, Updater nur während eines Updates und mit Zugangscode; Voraussetzung wäre ein Datenbankserver mit manipulierten Daten |
| jQuery 1.10.1 | wie oben | CVE-2019-11358, CVE-2015-9251 | nicht erreichbar |
| jQuery 1.10.1 | wie oben | CVE-2020-11022, CVE-2020-7656, CVE-2012-6708, CVE-2011-4969 | nicht betroffen |
| Ext JS 4.1.1 | klassisches Backend | CVE-2018-8046 | eingeschränkt: Tooltips zeigen Text als HTML; kein Weg ohne Backend-Anmeldung gefunden. Plugins mit eigenen Ext-JS-Modulen müssen Werte in Tooltips selbst maskieren. |
| Ext JS 4.1.1 | klassisches Backend | CVE-2007-6758, CVE-2007-2285 | nicht betroffen (Beispieldateien nicht enthalten) |
| Ace Editor 1.4.3 | klassisches Backend | keine gefunden; ältere Bibliotheken in seinen Zusatzdateien (lodash 3.7 und 3.10, XML-Parser) | nicht erreichbar |
| TinyMCE 3.5.12 | klassisches Backend | CVE-2026-47762, CVE-2026-47759, CVE-2024-38357, CVE-2024-29203, CVE-2024-29881, CVE-2023-48219, CVE-2023-45818, CVE-2024-21910, CVE-2024-21908, CVE-2024-21911, CVE-2020-12648, CVE-2020-17480, CVE-2019-1010091, GHSA-5vm8-hhgr-jcjp | eingeschränkt, siehe unten |
| TinyMCE 3.5.12 | klassisches Backend | CVE-2026-47761, CVE-2024-38356, CVE-2022-23494, CVE-2012-4230, CVE-2013-2204 | nicht erreichbar (Plugins und Optionen nicht in Gebrauch) |
| TinyMCE 3.5.12 | klassisches Backend | CVE-2026-116675, CVE-2026-47760, CVE-2023-45819, CVE-2012-6112, GHSA-h96f-fc7c-9r55, GHSA-hr8p-3p6h-9fw3, GHSA-4fq4-f4jg-3vmx, GHSA-4pv6-c8h9-q8v6 | nicht betroffen |
| Eingebettete Teile von Zend Framework 1 (`engine/Library/Zend`: Auth, Cache, Locale, Mail), Enlight, DejaVu | Server | CVE-2015-5723, CVE-2016-10034 und die übrigen Hinweise zu diesen Klassen | nicht betroffen |
| Geänderte Klassen aus Doctrine und Symfony (`engine/Library/Doctrine`, `LegacyPhpDumper.php`) | Server | CVE-2015-5723, CVE-2019-10910 | nicht betroffen |

**TinyMCE 3.5.12:** Der Editor wird vom Hersteller seit Langem nicht mehr gepflegt. nuevo5 lädt ihn nur im klassischen Backend nach der Anmeldung, nicht im Shop und nicht im neuen Backend, das einen anderen Editor nutzt. Er ist kein Schutzfilter: Die als „eingeschränkt“ eingestuften Hinweise setzen HTML voraus, das ein angemeldeter Benutzer mit Schreibrecht hinterlegt oder einfügt. HTML-Tags werden bei Eingaben im Shop entfernt. Eigene E-Mail-Vorlagen sollen Angaben von Kunden mit `|escape` ausgeben; die Systemprüfung „Kundendaten in E-Mail-Vorlagen“ nennt fehlende Stellen. Mit dem klassischen Backend entfällt auch der Editor.

**Grenzen der Prüfung:** Plugins Dritter sind nicht geprüft. Hinweise, deren Bewertung oder Behebung noch läuft, stehen nach der Regel in Abschnitt 4 („Vertraulichkeit“) erst nach der Behebung hier. Die Prüfung der eingebetteten Bibliotheken wird vor jedem Release wiederholt.

#### Verlauf bis 15.12.2026

Zahlen und Tabellen in diesem Teil geben den damaligen Stand wieder.

**Sicherheitsupdates innerhalb der Hauptversion (12.12.2026, Roadmap Phase A, Schritt 2 des ersten Releases):** Alle Abhängigkeiten mit einer Korrektur in der bereits genutzten Hauptversion sind angehoben, soweit das ohne Hauptversionssprung geht, auch bei indirekten Abhängigkeiten. Die Sperrdatei ist für PHP 8.2 aufgelöst, wie die CI prüft. `composer.json` nennt weiter PHP 7.4 bis 8.2; die Angabe stellt Phase B um. Seitdem verlangen `laminas/laminas-code` 4.11.0 (eine der beiden in `composer.json` erlaubten Versionen; die CI hat sie schon bisher vor der Installation eingespielt) PHP 8.1 oder 8.2 und das Entwicklungswerkzeug `myclabs/deep-copy` 1.14 PHP 8.0. Eine Installation unter PHP 7.4 oder 8.0 ist damit nicht mehr möglich. Was danach offen bleibt, steht in den Tabellen mit Grund und Zielphase; bei den behobenen Paketen ist die frühere Angabe „Behebung Phase B“ erledigt. **Nachtrag (12.12.2026, Phase B, B2):** `composer.json` verlangt jetzt PHP 8.3 bis 8.5, die Sperrdatei ist für PHP 8.3 aufgelöst (`config.platform.php`).

**Phase B, Schritt B7, Teil 1 (13.12.2026):** HTTP-Client und Medienspeicher sind auf dem neuesten Stand ihrer Hauptversion, soweit das ohne weiteren Hauptversionssprung und ohne neue Pakete geht: `guzzlehttp/guzzle` 7.9.3 → 7.18.0 mit `guzzlehttp/promises` 1.5.3 → 2.6.2 (Hauptversionssprung einer Unterabhängigkeit, in der Roadmap so vorgesehen), `aws/aws-sdk-php` 3.337.3 → 3.365.0, `google/cloud-storage` 1.31.2 → 1.38.0, `google/cloud-core` 1.51.2 → 1.53.1, `google/auth` 1.28.0 → 1.37.2, `firebase/php-jwt` 6.5.0 → 6.11.1 (Liste in `CHANGELOG.md`). `composer audit --locked`: 38 → 24 Hinweise, davon Laufzeit 32 → 18 (0 kritisch, 5 hoch, 7 mittel, 6 niedrig) und unverändert 6 Entwicklung; Dependabot für `composer.lock` 27 → 18 (davon 5 in Entwicklungspaketen; nachgerechnet aus den Versionsbereichen der Warnungen). Alle Guzzle-Hinweise sind behoben.

| Bereich | Werkzeug | vorher | nachher |
|---|---|---|---|
| `composer.lock` | `composer audit --locked` (Datenbank von Packagist) | 56 Hinweise: 49 Laufzeit (1 kritisch, 10 hoch, 28 mittel, 10 niedrig), 7 Entwicklung | 38 Hinweise: 32 Laufzeit (0 kritisch, 6 hoch, 17 mittel, 9 niedrig), 6 Entwicklung |
| `composer.lock` | Dependabot-Warnungen (GitHub) | 42 | 27 (nachgerechnet aus den Versionsbereichen der Warnungen) |
| `vendor-bin/cs-fixer/composer.lock` | `composer audit` / Dependabot | 3 / 2 | 0 / 0 |
| `themes/package-lock.json` | Dependabot | 30 | 4 (nachgerechnet) |
| `themes/Frontend/Responsive/package-lock.json` | Dependabot | 30 | 6 (nachgerechnet) |

`recovery/common/composer.lock` hat keine Funde. Die vollständige Liste zeigt der CI-Job „Abhängigkeiten (Bericht)“ bei jedem Lauf.

**Angehoben (PHP, Laufzeit):** `mtdowling/jmespath.php` 2.6.1 → 2.11.0, `aws/aws-sdk-php` 3.271.2 → 3.337.3 (letzte Version mit `guzzlehttp/promises` 1), `guzzlehttp/psr7` 2.5.0 → 2.13.7, `guzzlehttp/guzzle` 7.7.0 → 7.9.3, `setasign/fpdi` 2.3.7 → 2.6.11, `symfony/serializer` 5.4.23 → 5.4.58, `symfony/mime` und `symfony/cache` 5.4.23 → 5.4.57, `symfony/http-kernel` 4.4.50 → 4.4.51, Symfony-Polyfills 1.27 → 1.38 bis 1.44 sowie Hilfspakete derselben Hauptversion (Liste in `sbom/composer-licenses.md`); `laminas/laminas-code` 4.7.1 → 4.11.0. **Entwicklung:** `phpunit/phpunit` 9.6.8 → 9.6.39 (mit `nikic/php-parser` innerhalb von 4.x, `myclabs/deep-copy` 1.14.0); `vendor-bin/cs-fixer`: `symfony/process` 5.4.24 → 5.4.54, `symfony/filesystem` 5.4.23 → 5.4.56.

**npm (Werkzeuge zum Bauen und Testen, nicht ausgeliefert):** `npm audit fix` ohne `--force`; in `themes/package.json` zusätzlich `overrides` für `lodash` 4.18 und `js-yaml` 4.3 (innerhalb der Hauptversion; `load-grunt-config` legt beide auf eine feste ältere Version fest). An Shopbesucher ausgeliefert werden aus npm nur die Bibliotheken unter `themes/Frontend/Responsive/frontend/_public/vendors/` (jQuery, flatpickr, picturefill, jquery.event.*, jquery.transit, Modernizr-Build, Normalize, PocketGrid, Open Sans). Sie sind im Repository eingecheckt, keine Warnung betrifft sie, und ihre Versionen bleiben unverändert; ein Testlauf von `grunt` im Theme `Responsive` erzeugt dieselben Dateien.

**Phase D, Schritt D2a (13.12.2026, in Arbeit):** Symfony 4.4 → 5.4 LTS, auch in `recovery/common`, und damit `aws/aws-sdk-php` 3.365.0 → 3.413.2 (Versionen mit Fix verlangen `symfony/filesystem` ab 5.4.45). `composer audit --locked`: 24 → 2 Hinweise (Laufzeit 18 → 2, Entwicklung 6 → 0); behoben sind alle Hinweise zu `symfony/http-foundation`, `symfony/http-kernel`, `symfony/expression-language`, `symfony/process`, `symfony/validator`, `symfony/config`, `symfony/yaml`, `symfony/dom-crawler` und zum AWS SDK. `recovery/common/composer.lock` hat weiter keine Funde. Liste der Paketversionen in `CHANGELOG.md`.

**Phase D, Schritt D2b (13.12.2026, in Arbeit):** Symfony 5.4 → 6.4 LTS, auch in `recovery/common`. Wegen `symfony/serializer` 6.4 ersetzt `handcraftedinthealps/elasticsearch-dsl` 7.5.0 (MIT, gleicher Namensraum `ONGR\ElasticsearchDSL`, laut `composer.json` des Pakets Ersatz für `ongr/elasticsearch-dsl`) `ongr/elasticsearch-dsl` 7.2.2, das `symfony/serializer` ^5.0 verlangt. `composer audit --locked`: unverändert 2 Hinweise (`firebase/php-jwt`, `league/flysystem`, je 1 niedrig); `recovery/common/composer.lock` ohne Funde. Die Hinweise zu `symfony/serializer`, die in 6.4.51 behoben sind, betreffen die eingesetzte 6.4.52 nicht.

**Phase D, Schritt D2c (13.12.2026):** Symfony 6.4 → 7.4 LTS, auch in `recovery/common`; Entwicklungswerkzeuge Behat 3.35 und `friends-of-behat/mink-extension` 2.8. `composer audit --locked`: unverändert 2 Hinweise, aufgegebene Pakete 4 → 3 (`behat/transliterator` entfällt); `recovery/common/composer.lock` ohne Funde. Symfony 7 wirft bei ungültigen Werten in `InputBag::getInt()` eine `BadRequestException`; der Kern liest das Cookie `allowCookie` und zwei weitere Parameter deshalb tolerant, damit manipulierte Cookies keine Fehlerseite auslösen.

**Phase D, Schritt D5d (14.12.2026):** Flysystem 1.1.10 → 3.36.0 (`league/flysystem`; Fix für GHSA-cxf4-7mrp-vvpr / CVE-2026-102601 ab 3.36.0, betroffen bis 3.35.2), Adapter `league/flysystem-aws-s3-v3` 3.35.3, neu `league/flysystem-local` 3.35.3 und `league/flysystem-ftp` 3.36.0, `league/flysystem-google-cloud-storage` 3.34.0 statt `superbalist/flysystem-google-storage` 7.2.2. `composer audit --locked`: 2 → 1 Hinweis (Laufzeit 2 → 1, Entwicklung 0); es bleibt `firebase/php-jwt` (1 niedrig). Aufgegebene Pakete unverändert 2; `recovery/common/composer.lock` ohne Funde.

**Phase D, Schritt D5f (14.12.2026):** `google/auth` 1.37.2 → 1.56.0 (erlaubt ab 1.50 `firebase/php-jwt` 7) mit `firebase/php-jwt` 6.11.1 → 7.3.0 (Fix für GHSA-2x45-7fc3-mxwq / CVE-2025-45769 ab 7.0.0). Keine neuen Pakete; `google/cloud-core` 1.53.1 und `google/cloud-storage` 1.38.0 bleiben, weil neuere Versionen `google/gax` mit gRPC und Protobuf verlangen. `composer audit --locked`: 1 → 0 Hinweise. Aufgegebene Pakete unverändert 2; `recovery/common/composer.lock` ohne Funde.

Verbleibende Funde in `composer.lock`: keine (Stand 14.12.2026, nach D5f).

**npm-Werkzeuge (15.12.2026):** `overrides` in den beiden `package.json` heben die Unterabhängigkeiten mit bekannten Lücken an: `gruntify-eslint` nutzt das ohnehin installierte ESLint 7 statt ESLint 5 (damit entfallen `flatted` 2.0.2 und `tmp` 0.0.33), Modernizr nutzt `markdown-it` 14.3.4 mit `linkify-it` 5.0.4. Dependabot-Warnungen 10 → 2 (nachgerechnet mit `npm audit`).

Die danach noch offenen zwei Warnungen zu `glob` sind seit dem 20.12.2026 behoben.

Das aufgegebene Paket `symfony/debug` (Nachfolger `symfony/error-handler`) ist seit D2a (13.12.2026) nicht mehr in der Sperrdatei; der Kern verweist seit Phase B, Schritt B6 nicht mehr darauf. `composer audit` meldet noch zwei aufgegebene Pakete: `doctrine/annotations` (seit D1b nur noch für das Lesen von Plugin-Modellen mit Docblock-Annotationen, siehe `docs/handbuch/STICHPUNKTE.md`, „Doctrine ORM 3 / DBAL 4: Änderungen für Plugins“) und `doctrine/cache` (Doctrine, Phase D). `doctrine/common` ist seit D1b (13.12.2026) nicht mehr in der Sperrdatei, das Entwicklungspaket `behat/transliterator` seit D2c.

### 7.2 Sperre vor Beta, Release Candidate und Release

`build/update/package.sh` baut kein Paket und `build/update/update.php describe` schreibt keine Beschreibung für Updates aus dem Backend, solange die Prüfung nicht bestanden ist. Alles, auch die CI und die wöchentliche Prüfung, nutzt dasselbe Skript: [`.github/scripts/dependency-audit.php`](./.github/scripts/dependency-audit.php).

- **Was aufhält:** jeder Hinweis zu einem Composer-Paket; bei npm Hinweise der Schwere „hoch“ und „kritisch“, bei den ausgelieferten Paketen jeder. Ausgeliefert sind die Pakete ohne `dev` des neuen Backends (`admin-app/`) und des Themes „Responsive“ (`themes/Frontend/Responsive/`); die übrigen Sperrdateien enthalten nur Werkzeuge. Aufgegebene Pakete werden nur genannt.
- **Prüfdienst nicht erreichbar:** Nach drei Versuchen endet das Skript mit Code 2 und „NOT CHECKED“. Das ist kein Fund, hält den Bau aber ebenso auf. Später denselben Befehl noch einmal ausführen; die CI lässt sich mit „Re-run jobs“ wiederholen.
- **Nachweis:** Neben dem Paket liegt `nuevo5-<Version>.audit.json` mit Commit, Zeit, Prüfsummen der Sperrdateien und der Pakete. Er gilt 24 Stunden und lässt sich für denselben Commit erneuern, ohne neu zu bauen.
- **Ausnahmen:** nur in [`.github/audit-exceptions.json`](./.github/audit-exceptions.json), per Pull Request und mit Entscheidung der Projektleitung. Ein Eintrag nennt Hinweis, Paket, Grund, wer entschieden hat und bis wann er gilt, höchstens 30 Tage. Er ist für Fälle da, in denen der Shop nicht betroffen oder anders geschützt ist, nicht für fehlende Zeit. Unvollständige, abgelaufene und nicht mehr gebrauchte Einträge halten den Bau auf.
- Probebauten mit `NUEVO5_TRIAL_BUILD=1` laufen ohne die Prüfung. Sie bekommen keinen Nachweis und dürfen nicht veröffentlicht werden.

## 8. Sichere Entwicklung

- **Änderungen nur per Pull Request**; zusammengeführt wird erst, wenn die CI für genau diesen Stand grün ist. Beiträge Dritter prüft vorher eine Maintainerin oder ein Maintainer im Review ([CONTRIBUTING.md](./CONTRIBUTING.md), Abschnitt 3).
- **CI:** PHP-Lint für alle unterstützten PHP-Versionen, PHPStan, Code-Stil, Unit- und Functional-Tests, Referenz-Testset mit Bestellprozess, Prüfung der Lizenzköpfe, der Fremdlizenzen und der SBOM.
- **Keine Verbindungen nach außen ohne Grund:** Update-Prüfung, Plugin-Store, News-Feed und Tracking der shopware AG sind abgeschaltet; neue Verbindungen zu Dritten brauchen eine dokumentierte Entscheidung. Einzige Verbindung im Standard ist der News-Feed von nuevo5.de für das Dashboard: höchstens alle 8 Stunden, ohne Kennungen, abschaltbar; die Einträge werden als Text angezeigt und nur Links auf nuevo5.de und das Projekt-Repository übernommen. Die Suche nach Updates in den Releases auf GitHub beginnt erst, wenn die Betreiberin bzw. der Betreiber sie einschaltet.
- **Updates aus dem Backend:** Der Shop vergleicht Größe und SHA-256 des Pakets mit der Beschreibung am selben Release. Das zeigt Übertragungsfehler, nicht die Herkunft; die sichern `https`, das fest eingetragene Repository und das GitHub-Konto des Projekts ([Technik](./docs/backend/software-updates.md#was-die-prüfsumme-leistet)).
- **Keine Geheimnisse im Repository**, keine personenbezogenen Daten in Code, Logs, Issues oder Pull Requests ([CONTRIBUTING.md](./CONTRIBUTING.md), Abschnitt 7).
- **Herkunft von Beiträgen** per Developer Certificate of Origin (`git commit -s`).
- **Zugänge:** Schreibrechte nur für Maintainer. Secret Scanning, Push Protection, Code Scanning, Dependabot-Warnungen und Private Vulnerability Reporting sind eingeschaltet.

## 9. Zusammenarbeit mit Behörden

Auf begründetes Verlangen einer Marktüberwachungsbehörde stellen wir diese Strategie und die zugehörigen Unterlagen in Papier- oder elektronischer Form bereit und arbeiten an der Minderung von Cybersicherheitsrisiken mit (Art. 24 Abs. 2 CRA). Kontakt: [security@hqgmbh.de](mailto:security@hqgmbh.de) bzw. die Angaben im [Impressum der HQ GmbH](https://www.hqgmbh.de/impressum/).

## 10. Haftung und Gewährleistung

Die Software wird unentgeltlich bereitgestellt; für Haftung und Gewährleistung gilt der Abschnitt „Rechtliche Hinweise“ im [README](./README.md) (dort auch der Bezug auf AGPLv3 §§ 15, 16 in [`license.txt`](./license.txt)). Die Maintainer sagen nicht zu, dass das Projekt vor allen Sicherheitsbedrohungen schützt. Updates bitte zuerst in einer Testumgebung prüfen und vorher eine Datensicherung anlegen.

---

## English summary

- **Report privately** to [security@hqgmbh.de](mailto:security@hqgmbh.de) or via [GitHub Private Vulnerability Reporting](https://github.com/HQ-GmbH/nuevo5/security/advisories/new). Never use public issues or pull requests. Do not include credentials or personal data; test only on your own installations.
- **Security team:** Mathias Goldhan (project lead) and Daniel Vogel (deputy), both HQ GmbH.
- **Targets (best effort):** acknowledgement within 3 business days, assessment within 10 business days, fixes for critical issues as fast as possible (target 14 days), high 30 days, medium 90 days. Coordinated disclosure, at the latest 90 days after the report unless agreed otherwise.
- **Publication:** GitHub Security Advisory (machine-readable via the GitHub API), CVE where appropriate, entry in `CHANGELOG.md`; reporters are credited on request.
- **Role under the EU Cyber Resilience Act:** In the project's assessment, HQ GmbH acts as open-source software steward (Art. 3(14), Art. 24 CRA); this classification is well arguable but not guaranteed. Reporting obligations under Art. 14 apply to manufacturers since 11 September 2026 and to stewards (Art. 24(3)) only from 11 December 2027; until then, reports are voluntary (Art. 15). From then on, actively exploited vulnerabilities and severe incidents affecting the project's development infrastructure are reported via ENISA's single reporting platform (early warning within 24 hours, notification within 72 hours, final report as required by Art. 14 CRA).
- **Supported versions (target, best effort, from the first stable version on; test versions only get fixes with the next test version):** bug fixes and security fixes for the latest minor release of the current major version; security fixes only for the latest minor release of the previous major version for 12 months after the new major version is released; nothing for older versions. Supported PHP versions are those with upstream security support at release time; a PHP version is dropped at the earliest in the next minor release after its end of life, announced at least 6 months in advance. End of support for a release line is announced at least 6 months in advance. `main` is a development branch.
- **Known vulnerabilities in dependencies (section 7.1):** as of 31 December 2026, no advisories are open for the packages in any lock file; all 149 former Dependabot alerts are closed and were rechecked against the locked versions. Libraries embedded as files (such as TinyMCE, Ext JS and jQuery) were checked against the published advisories by reading the code: some advisories for the unmaintained editor TinyMCE 3.5.12 and for Ext JS 4.1.1 in the classic backend are rated as limited, because they require a logged-in backend user with the matching right. Third-party plugins were not checked. Advisories whose assessment or fix is still in progress are published here after the fix. nuevo5 is a pre-release and not intended for production use.
- **Dependencies:** All lock files are checked with `composer audit` and `npm audit`. On pull requests and pushes the result is a report. No package (beta, release candidate, stable) is built while a Composer advisory, an npm advisory of severity high or critical, or any npm advisory for a delivered package (new backend, theme “Responsive”) is open, or while the advisory service cannot be reached; in that case repeat the command later. Exceptions need a reason, the decision of the project lead and an end date (at most 30 days), see [`.github/audit-exceptions.json`](./.github/audit-exceptions.json).
- **Liability and warranty:** provided free of charge; see the section "Legal notices" in the README (including sections 15 and 16 of the AGPLv3).
