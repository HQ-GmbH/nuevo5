# Sicherheitsstrategie / Security Policy

> **Sicherheitslücken nie öffentlich melden** (keine Issues, Diskussionen oder Pull Requests), sondern vertraulich an **[security@hqgmbh.de](mailto:security@hqgmbh.de)** oder über [GitHub Private Vulnerability Reporting](https://github.com/HQ-GmbH/nuevo5/security/advisories/new).
>
> ***Never report security vulnerabilities publicly** (no issues, discussions or pull requests). Report them privately to **[security@hqgmbh.de](mailto:security@hqgmbh.de)** or via [GitHub Private Vulnerability Reporting](https://github.com/HQ-GmbH/nuevo5/security/advisories/new). Reports in English are welcome. A short English summary of this policy is at the end.*

Stand: 12.12.2026 · Verantwortlich: Projektleitung (Mathias Goldhan, HQ GmbH, GitHub `hqgmbh`)

Dieses Dokument ist die dokumentierte Cybersicherheitsstrategie des Projekts im Sinne von Art. 24 Abs. 1 der Verordnung (EU) 2024/2847 (Cyber Resilience Act, CRA). Es beschreibt, wie Schwachstellen gemeldet, bewertet, behoben und veröffentlicht werden und wie das Projekt sicher entwickelt wird.

## 1. Projekt und Rolle

- **nuevo5** ist eine unentgeltliche Open-Source-Fortentwicklung auf Basis von Shopware 5 (Basis 5.7.20) unter `AGPL-3.0-only`, derzeit als Entwicklungs- und Testversion. Das Projekt wurde von der HQ GmbH initiiert und wird von ihr unabhängig betreut. Es ist kein offizielles Produkt der shopware AG; deren Meldeweg für Sicherheitslücken ist für dieses Projekt nicht zuständig.
- **Rolle nach dem CRA:** Die HQ GmbH unterstützt das Projekt systematisch und dauerhaft, bringt es aber nicht in Verkehr. Nach Einschätzung des Projekts ist sie damit „Verwalter quelloffener Software“ (Art. 3 Nr. 14 CRA) mit den Pflichten aus Art. 24 CRA. Diese Einordnung ist gut vertretbar, aber nicht garantiert; sie hängt insbesondere von der Projektregel „kostenlos und ohne Bezahlfassung“ ab ([CONTRIBUTING.md](./CONTRIBUTING.md), Abschnitt 9).
- **Ohne Gewähr:** Die Arbeit erfolgt nach bestem Bemühen, ohne Service-Level-Vereinbarungen und ohne zugesagte Reaktionszeiten (siehe Abschnitt 10). Dienstleistungen der HQ GmbH für Shopware-5-Shops sind davon getrennt und optional.

## 2. Unterstützte Versionen

Es gibt **noch kein Release**. Sobald es Releases gibt, gilt die folgende Support-Regel. Sie ist ein Ziel nach bestem Bemühen, keine Zusage (Abschnitt 1, „Ohne Gewähr“).

**Arten von Releases** (die Bezeichnungen gelten, bis das Versionsschema mit dem ersten Release festgelegt ist):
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
1. **GitHub Private Vulnerability Reporting:** [Meldung anlegen](https://github.com/HQ-GmbH/nuevo5/security/advisories/new). Verfügbar, sobald das Repository öffentlich ist.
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

Zuständig ist die Projektleitung; bei Abwesenheit vertritt sie eine von ihr benannte Person der HQ GmbH. Betroffene Nutzer werden zusätzlich nach Abschnitt 5 informiert. Freiwillige Meldungen nach Art. 15 CRA, z. B. zu Schwachstellen in Abhängigkeiten, sind möglich.

## 7. Abhängigkeiten und Upstream

- **Shopware 5 Upstream** wird von der shopware AG nicht mehr gepflegt. Schwachstellen im Kern beheben wir in diesem Projekt.
- **Composer-Abhängigkeiten:** `composer audit` läuft in der CI bei jedem Push und Pull Request. Gefundene Sicherheitslücken werden bewertet und durch Aktualisierung, Ersatz oder Abschwächung behoben; die derzeit bekannten stehen in Abschnitt 7.1. Die Stückliste der Abhängigkeiten liegt als SBOM unter [`sbom/`](./sbom/) (CycloneDX), die Lizenzprüfung unter [`.github/license-policy.json`](./.github/license-policy.json).
- **Eingebettete Bibliotheken** (`engine/Library`, Theme-Bibliotheken) sind in [`THIRD-PARTY-NOTICES.md`](./THIRD-PARTY-NOTICES.md) erfasst.
- Schwachstellen in fremden Bibliotheken melden wir vertraulich an deren Maintainer, bevor wir Details veröffentlichen.

### 7.1 Bekannte Schwachstellen in Abhängigkeiten (Stand 12.12.2026)

Ergebnis von `composer audit --locked` für `composer.lock` (Sicherheitshinweise aus der Datenbank von Packagist; Schweregrade wie dort angegeben). `recovery/common/composer.lock` hat keine Funde. Insgesamt **56 Hinweise**, davon **49 in Laufzeit-Abhängigkeiten** (1 kritisch, 10 hoch, 28 mittel, 10 niedrig) und 7 in Entwicklungswerkzeugen, die nicht ausgeliefert werden. Die vollständige Liste zeigt der CI-Job „Composer-Audit (Bericht)“ bei jedem Lauf.

**Behebung:** nach [`docs/ROADMAP.md`](./docs/ROADMAP.md) mit der Anhebung der Abhängigkeiten in **Phase B** (neueste Version innerhalb der Hauptversion), nicht in einem eigenen Zwischenschritt. Wo es nur in einer neueren Hauptversion einen Fix gibt, folgt die Behebung mit **Phase D** (z. B. Symfony 4.4 → 7.4 in Stufe D2).

**Erreichbarkeit:** Ob und wie eine Lücke in einem nuevo5-Shop ausnutzbar ist, ist für keinen Fund geprüft (**zu verifizieren**). Die Spalte „Verwendung“ nennt nur, wo das Paket laut Code eingebunden ist.

| Paket | Version | Hinweise (Schwere) | Fix laut Hinweis | Behebung | Verwendung |
|---|---|---|---|---|---|
| `mtdowling/jmespath.php` | 2.6.1 | 1 kritisch (CVE-2026-54133) | 2.9.1 | Phase B | indirekt über `aws/aws-sdk-php` |
| `aws/aws-sdk-php` | 3.271.2 | 1 hoch, 3 mittel | Version 3.x; zwei Hinweise nennen nur die letzte betroffene Version (3.371.3 bzw. 3.383.0) | Phase B | Medienspeicher Amazon S3 (`engine/Shopware/Bundle/MediaBundle/Adapters/AwsS3v3Factory.php`), nur wenn so eingerichtet |
| `guzzlehttp/guzzle` | 7.7.0 | 1 hoch, 10 mittel, 3 niedrig | 7.17.4 | Phase B | HTTP-Client des Kerns und mehrerer Pakete |
| `guzzlehttp/psr7` | 2.5.0 | 5 mittel | 2.13.4 | Phase B | indirekt über Guzzle |
| `setasign/fpdi` | 2.3.7 | 2 mittel | 2.6.7 | Phase B | Zusammenfügen von Belegen im Backend (`engine/Shopware/Controllers/Backend/Order.php`) |
| `symfony/serializer` | 5.4.23 | 3 hoch, 1 mittel | 5.4.57 | Phase B | u. a. `engine/Shopware/Components/Api/Manager.php` |
| `symfony/mime` | 5.4.23 | 1 hoch, 1 mittel | 5.4.55 | Phase B | indirekt über `symfony/http-foundation` |
| `symfony/cache` | 5.4.23 | 1 mittel | 5.4.52 | Phase B | indirekt über `symfony/expression-language` |
| `symfony/polyfill-intl-idn` | 1.27.0 | 1 niedrig | 1.38.1 | Phase B | indirekt über `symfony/mime` |
| `symfony/http-foundation` | 4.4.49 | 1 hoch, 3 mittel, 1 niedrig | erst ab 5.0 | Phase D (D2) | Anfrageverarbeitung des Kerns |
| `symfony/http-kernel` | 4.4.50 | 1 hoch, 1 niedrig | erst ab 5.0 | Phase D (D2) | Anfrageverarbeitung des Kerns |
| `symfony/expression-language` | 4.4.47 | 1 hoch | erst ab 5.0 | Phase D (D2) | Dienstcontainer und `ContentTypeBundle` |
| `symfony/process` | 4.4.44 | 1 hoch, 1 mittel (laut Titel beide nur unter Windows) | erst ab 5.0 bzw. 5.4.51 | Phase D (D2) | Bildoptimierung (`engine/Shopware/Bundle/MediaBundle/Optimizer/BinaryOptimizer.php`) |
| `symfony/validator` | 4.4.48 | 1 mittel, 1 niedrig | erst ab 5.0 | Phase D (D2) | u. a. `engine/Shopware/Bundle/AccountBundle/Constraint/` |
| `symfony/config` | 4.4.44 | 1 niedrig | erst ab 5.0 | Phase D (D2) | Dienstcontainer |
| `firebase/php-jwt` | 6.5.0 | 1 niedrig | erst ab 7.0 | Phase D (Hauptversionswechsel; zu entscheiden) | indirekt über `google/auth` (Medienspeicher Google Cloud Storage) |
| `league/flysystem` | 1.1.10 | 1 niedrig | kein Fix für 1.x genannt (betroffen bis 3.35.2) | Phase D (D5, Flysystem 3) | Medienspeicher |
| `phpunit/phpunit` *(Entwicklung)* | 9.6.8 | 1 hoch | 9.6.33 | Phase B | nur Tests, nicht ausgeliefert |
| `symfony/yaml` *(Entwicklung)* | 5.3.14 | 2 hoch, 3 niedrig | 5.4 | Phase B | nur Entwicklungswerkzeuge, nicht ausgeliefert |
| `symfony/dom-crawler` *(Entwicklung)* | 4.4.45 | 1 niedrig | erst ab 5.0 | Phase D (D2) | nur Tests, nicht ausgeliefert |

Außerdem meldet `composer audit` das Paket `symfony/debug` als aufgegeben (Nachfolger `symfony/error-handler`); der Ersatz ist für Phase B geplant.

## 8. Sichere Entwicklung

- **Änderungen nur per Pull Request** mit Review; zusammengeführt wird erst bei grüner CI ([CONTRIBUTING.md](./CONTRIBUTING.md), Abschnitt 3).
- **CI:** PHP-Lint für alle unterstützten PHP-Versionen, PHPStan, Code-Stil, Unit- und Functional-Tests, Referenz-Testset mit Bestellprozess, Prüfung der Lizenzköpfe, der Fremdlizenzen und der SBOM.
- **Keine Verbindungen nach außen ohne Grund:** Update-Prüfung, Plugin-Store, News-Feed und Tracking der shopware AG sind abgeschaltet; neue Verbindungen zu Dritten brauchen eine dokumentierte Entscheidung. Einzige Verbindung im Standard ist der News-Feed von nuevo5.de für das Dashboard: höchstens alle 8 Stunden, ohne Kennungen, abschaltbar; die Einträge werden als Text angezeigt und nur Links auf nuevo5.de und das Projekt-Repository übernommen.
- **Keine Geheimnisse im Repository**, keine personenbezogenen Daten in Code, Logs, Issues oder Pull Requests ([CONTRIBUTING.md](./CONTRIBUTING.md), Abschnitt 7).
- **Herkunft von Beiträgen** per Developer Certificate of Origin (`git commit -s`).
- **Zugänge:** Schreibrechte nur für Maintainer. Sobald das Repository öffentlich ist, werden Secret Scanning, Push Protection, Dependabot-Warnungen, Private Vulnerability Reporting und Regeln für den Branch `main` aktiviert.

## 9. Zusammenarbeit mit Behörden

Auf begründetes Verlangen einer Marktüberwachungsbehörde stellen wir diese Strategie und die zugehörigen Unterlagen in Papier- oder elektronischer Form bereit und arbeiten an der Minderung von Cybersicherheitsrisiken mit (Art. 24 Abs. 2 CRA). Kontakt: [security@hqgmbh.de](mailto:security@hqgmbh.de) bzw. die Angaben im [Impressum der HQ GmbH](https://www.hqgmbh.de/impressum/).

## 10. Haftung und Gewährleistung

Die Software wird unentgeltlich bereitgestellt; für Haftung und Gewährleistung gilt der Abschnitt „Rechtliche Hinweise“ im [README](./README.md) (dort auch der Bezug auf AGPLv3 §§ 15, 16 in [`license.txt`](./license.txt)). Die Maintainer sagen nicht zu, dass das Projekt vor allen Sicherheitsbedrohungen schützt. Updates bitte zuerst in einer Testumgebung prüfen und vorher eine Datensicherung anlegen.

---

## English summary

- **Report privately** to [security@hqgmbh.de](mailto:security@hqgmbh.de) or via [GitHub Private Vulnerability Reporting](https://github.com/HQ-GmbH/nuevo5/security/advisories/new) (available once the repository is public). Never use public issues or pull requests. Do not include credentials or personal data; test only on your own installations.
- **Targets (best effort):** acknowledgement within 3 business days, assessment within 10 business days, fixes for critical issues as fast as possible (target 14 days), high 30 days, medium 90 days. Coordinated disclosure, at the latest 90 days after the report unless agreed otherwise.
- **Publication:** GitHub Security Advisory (machine-readable via the GitHub API), CVE where appropriate, entry in `CHANGELOG.md`; reporters are credited on request.
- **Role under the EU Cyber Resilience Act:** In the project's assessment, HQ GmbH acts as open-source software steward (Art. 3(14), Art. 24 CRA); this classification is well arguable but not guaranteed. Reporting obligations under Art. 14 apply to manufacturers since 11 September 2026 and to stewards (Art. 24(3)) only from 11 December 2027; until then, reports are voluntary (Art. 15). From then on, actively exploited vulnerabilities and severe incidents affecting the project's development infrastructure are reported via ENISA's single reporting platform (early warning within 24 hours, notification within 72 hours, final report as required by Art. 14 CRA).
- **Supported versions (target, best effort, once releases exist):** bug fixes and security fixes for the latest minor release of the current major version; security fixes only for the latest minor release of the previous major version for 12 months after the new major version is released; nothing for older versions. Supported PHP versions are those with upstream security support at release time; a PHP version is dropped at the earliest in the next minor release after its end of life, announced at least 6 months in advance. End of support for a release line is announced at least 6 months in advance. `main` is a development branch.
- **Known vulnerabilities in dependencies (section 7.1):** `composer audit --locked` reports 56 advisories, 49 of them in runtime dependencies (1 critical, 10 high, 28 medium, 10 low). Fixes within the current major versions follow with phase B of the roadmap, the rest (mainly Symfony 4.4) with phase D. Exploitability in a shop has not been verified. nuevo5 is a pre-release and not intended for production use.
- **Liability and warranty:** provided free of charge; see the section "Legal notices" in the README (including sections 15 and 16 of the AGPLv3).
