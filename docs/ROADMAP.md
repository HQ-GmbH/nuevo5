# Roadmap

Stand: 11.12.2026 · **Unverbindlich:** Die Roadmap beschreibt Vorhaben und Reihenfolge. Sie sagt weder Zeitpunkte noch Umfang zu. Größen sind relative Einschätzungen (S < M < L < XL). Was nicht belegt ist, ist als „zu verifizieren“ markiert.

*Non-binding roadmap: planned work and order, no commitment regarding timing or scope. English summary at the end.*

## Ausgangslage

- **Basis:** Shopware 5.7.20. Erster Commit dieses Repositorys ist der unveränderte Upstream-Stand.
- **Schon erledigt:** Lizenzbereinigung (siehe [`CHANGELOG.md`](../CHANGELOG.md)):
  - mPDF (GPL-2.0-only) durch Dompdf ersetzt
  - JSMin (JSON-Lizenz) ersetzt
  - fehlende Lizenztexte ergänzt, SBOM erstellt
  - Verbindungen zur shopware AG (Store, Update, Tracking) abgeschaltet
  - neutrale Grafiken
- **PHP:** Der Kern verlangt heute PHP 7.4–8.2. PHP 8.2 erhält ab 01.01.2027 keine Sicherheitsupdates mehr.
- **Abhängigkeiten:** `composer audit` meldet bekannte Sicherheitslücken, vor allem in Guzzle und in Symfony-4.4-Komponenten. Für Symfony 4.4 gibt es keine Fixes mehr.
- **Backend:** Die Backend-Oberfläche beruht auf Ext JS 4.1 (GPL-3.0) aus dem Jahr 2012. Dafür gibt es keine Updates mehr.

## Phase A – Fundament · S–M

- Referenz-Testset in der CI wieder grün (Kompilieren der Themes).
- Sicherheits-Patches innerhalb der eingesetzten Major-Versionen (u. a. Guzzle, PSR-7, FPDI, AWS SDK, php-jwt). Was ohne Fix bleibt, wird in [`SECURITY.md`](../SECURITY.md) eingeordnet.

## Phase B – Erstes Release: PHP 8.3 bis 8.5 · M

- Unterstützte PHP-Versionen: **8.3, 8.4 und 8.5**. PHP 8.6 läuft in der CI experimentell mit, PHP 8.2 entfällt.
- Composer-Abhängigkeiten, die PHP 8.3+ blockieren, anheben; `plugin.xsd` für aktuelles libxml2 reparieren; PHP-Deprecations im Kern beseitigen; `symfony/debug` durch `symfony/error-handler` ersetzen.
- Eigenes Versionsschema, das nicht wie ein Upstream-Release aussieht (wird vor dem Release festgelegt).
- Abnahme: Testsuite und Referenz-Testset grün auf allen unterstützten PHP-Versionen; Release nach [`RELEASE-CHECKLISTE.md`](./RELEASE-CHECKLISTE.md).
- **Plugin-Bruch: keiner beabsichtigt.**

## Phase R – Rechtliche Pflichten für Shops (vorrangig, parallel zu Phase B)

Seit dem Supportende von Shopware 5 sind für Onlineshops neue Pflichten hinzugekommen, die der Kern nicht abbildet. Sie sollen im Kern als **abschaltbare Funktionen** umgesetzt werden, standardmäßig aus. Ausgenommen sind Korrekturen der Barrierefreiheit.

| Nr. | Pflicht | gilt seit / ab |
|---|---|---|
| R1 | Widerrufsbutton (Art. 11a Verbraucherrechte-RL, RL (EU) 2023/2673) | 19.06.2026 |
| R2 | Hinweis auf die gesetzliche Gewährleistung, Label für Haltbarkeitsgarantien (RL (EU) 2024/825) | 27.09.2026 |
| R3 | E-Rechnung im B2B-Geschäft nach EN 16931 (§ 14 UStG) | Ausstellung ab 01.01.2027 bei mehr als 800.000 € Vorjahresumsatz, ab 01.01.2028 für alle (Übergangsregeln) |
| R4 | Herstellerangaben und Sicherheitshinweise (GPSR, VO (EU) 2023/988) | 13.12.2024 |
| R5 | Barrierefreiheit (BFSG, RL (EU) 2019/882) | 28.06.2025 |
| R7 | Niedrigster Preis der letzten 30 Tage bei Preisermäßigungen (§ 11 PAngV) | gilt bereits (seit 2022, Datum zu verifizieren) |
| R8 | Angaben zur Echtheit von Kundenbewertungen (§ 5b Abs. 3 UWG) | gilt bereits (seit 2022, Datum zu verifizieren) |

Die Abschaltung der OS-Plattform (VO (EU) 2024/3228, seit 20.07.2025) betrifft nur Texte der Betreiber; der Kern enthält keinen Link darauf.

Reihenfolge: **R3 und R1 zuerst**, dann R2, R4, R7, R8, R5. Die Umsetzung im Kern ersetzt keine Prüfung durch die Betreiberin bzw. den Betreiber. Das ist keine Rechtsberatung.

## Phase C – Lizenzen und Backend · L–XL

- **Neues Backend (eigener Strang, früh geplant):**
  - Ext JS 4.1 bekommt keine Updates. Neuere Ext-JS-Versionen sind nach unserem Kenntnisstand kommerziell lizenziert; ob es eine GPL-Fassung gibt, ist zu verifizieren. Das Backend soll deshalb langfristig durch eine Oberfläche mit gepflegten, AGPL-verträglichen Bibliotheken ersetzt werden.
  - Erster Schritt ist ein Konzept: Technik, Schnittstellen und ein Übergang, in dem alte Backend-Module von Plugins weiter laufen.
  - Bis zur Ablösung wird Ext JS 4.1 eingefroren und abgesichert.
  - Die Umstellung ist ein Plugin-Bruch und erscheint in einer eigenen Major-Version.
- **Lizenz von Backend-Erweiterungen:** Die Zusatzerlaubnis für Plugins (AGPLv3 § 7, `license.txt`) bezieht sich auf das AGPL-Programm. Ext JS steht unter GPL-3.0 ohne eine entsprechende Ausnahme. Wie weit die Zusatzerlaubnis bei Backend-Modulen von Plugins trägt, die Ext-JS-Klassen erweitern, wird geklärt. Mit einem neuen Backend auf permissiv lizenzierten Bibliotheken entfällt die Frage.
- **Editor:** TinyMCE 3.5.12 (LGPL-2.1) ist veraltet. Geplant ist der Ersatz durch einen gepflegten Editor mit AGPL-verträglicher Lizenz; die Lizenzen aktueller TinyMCE-Versionen sind zu verifizieren.
- **Eingebettete, gepatchte Bibliotheken** (Smarty, Zend Framework 1) werden in Phase D durch Composer-Pakete ersetzt. Damit wird die Herkunft jeder Datei eindeutig.
- **Quellcodehinweis nach AGPLv3 § 13:** Ob zusätzlich ein Hinweis im Shop-Frontend nötig ist, wird geklärt; falls ja, als abschaltbarer Link.

## Phase D – Modernisierung des Stacks

| Stufe | Inhalt | Größe | Plugin-Bruch |
|---|---|---|---|
| D1 | Doctrine DBAL 3 und ORM 2.20 | M | gering |
| D2 | Symfony 4.4 → 5.4 → 6.4 → 7.4 LTS | L | mittel |
| D3 | Smarty 3.1 → 4.x (Composer statt eingebetteter Kopie) | L | mittel |
| D4 | Zend Framework 1 → gepflegter Fork, danach schrittweise Ablösung | M / XL | keiner / hoch |
| D5 | Monolog 3, Flysystem 3, Elasticsearch-Client, less.php, PHPUnit | M | gering–mittel |
| D6 | Große Brüche: Doctrine ORM 3, Smarty 5, Ablösung von Zend_Db, neues Backend | XL | hoch, eigene Major-Version |

D1 und D2 können je nach Sicherheitslage getauscht werden.

## Laufend

- Wöchentlich `composer audit`; Sicherheits-Patches unabhängig von den Phasen.
- Schwachstellenprozess nach [`SECURITY.md`](../SECURITY.md).
- Plugin-Schnittstellen bleiben in den Phasen A, B, R und D1–D5 so weit wie möglich unverändert. Brüche werden angekündigt und in einer eigenen Major-Version gebündelt.

---

## English summary

- **Phase A:** green CI, security patches within current major versions.
- **Phase B:** first release supporting PHP 8.3–8.5 (8.6 experimental), no intended plugin break.
- **Phase R (priority, parallel to B):** legal requirements for online shops added since the end of Shopware 5 support (withdrawal button, e-invoicing, GPSR, accessibility, 30-day lowest price, review authenticity), as optional core features. Not legal advice.
- **Phase C:**
  - Plan a new backend early, replacing Ext JS 4.1, which receives no updates. This will be a new major version.
  - Clarify how far the plugin exception extends to backend modules based on Ext JS (GPL-3.0).
  - Replace TinyMCE 3.
- **Phase D:** modernise the stack: Doctrine, Symfony 7.4 LTS, Smarty, Zend Framework 1 and other libraries.
