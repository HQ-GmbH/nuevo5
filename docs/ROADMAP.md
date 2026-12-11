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
- Bekannte Sicherheitslücken der Abhängigkeiten in [`SECURITY.md`](../SECURITY.md) einordnen. Behoben werden sie mit der Anhebung der Abhängigkeiten in Phase B, nicht in einem eigenen Zwischenschritt.
- **Markenbereinigung der Oberflächen:** Sichtbare Nennungen von „Shopware“ in Storefront, Backend, Installer, E-Mail- und Belegvorlagen werden durch „nuevo5“ ersetzt oder neutral formuliert. Es bleiben:
  - technische Namen, auf die Plugins und Themes aufbauen (Namensräume, Template-Blöcke, `shopware.php`); sie ändern sich frühestens mit dem gebündelten Bruch in D6, und dort nur mit Kompatibilitätsbrücke (siehe unten),
  - Lizenz- und Copyright-Hinweise (AGPLv3 §§ 5, 7),
  - der sachliche Hinweis, dass nuevo5 auf Shopware 5 basiert.
- **Eigene Demodaten:** ein neuer Demodatensatz ohne Inhalte der shopware AG, mit eigenen Produkten, Texten und lokal erzeugten Bildern, angelegt per Konsolenbefehl. Die bisherigen Demodaten bleiben ausschließlich als Testdaten für Tests und CI.

## Phase B – Erstes Release: PHP 8.3 bis 8.5 · M

- Unterstützte PHP-Versionen: **8.3, 8.4 und 8.5**. PHP 8.6 läuft in der CI experimentell mit, PHP 8.2 entfällt.
- Composer-Abhängigkeiten, die PHP 8.3+ blockieren, anheben; `plugin.xsd` für aktuelles libxml2 reparieren; PHP-Deprecations im Kern beseitigen; `symfony/debug` durch `symfony/error-handler` ersetzen.
- **Sicherheits-Patches:** Alle Abhängigkeiten werden auf die neuesten Versionen innerhalb ihrer Hauptversion angehoben, darunter Guzzle, PSR-7, FPDI, AWS SDK, php-jwt und die Symfony-Komponenten, soweit es Fixes gibt. Lücken, die danach nur noch in Symfony 4.4 stecken, werden in `SECURITY.md` eingeordnet.
- Ob der Sprung auf Symfony 5.4 schon ins erste Release gehört oder direkt danach kommt, wird anhand des Audits nach dem Update entschieden.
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

## Phase C – Lizenzen und neues Backend · L–XL

**Entschieden:** Das Ext-JS-Backend wird durch ein neues Backend ersetzt, schrittweise und früh geplant.

- **Technik:** Vue 3, Vite und Vuetify (alle MIT), dazu eine neue, versionierte Admin-API. Editor: Tiptap (MIT) statt TinyMCE 3. Alle Dateien werden lokal ausgeliefert, ohne CDN. Quellen und Build-Skripte liegen im Repository.
- **Warum nicht Ext JS weiterführen:** Ext JS 4.1 bekommt keine Updates. Aktuelle Ext-JS-Versionen (8.x) bietet der Hersteller kommerziell an; eine GPL-Fassung ist nicht belegt.
- **Vorgehen:**
  1. **C0 Inventar:** erledigt, siehe [`BACKEND-INVENTAR.md`](./BACKEND-INVENTAR.md). 52 Apps mit rund 238 500 Zeilen JavaScript, 1 775 Erweiterungspunkte.
  2. **C1 Grundgerüst:** neues Backend unter eigenem Pfad, gleiche Anmeldung und Rechte, Admin-API.
  3. **C2 Generische Bausteine:** Listen, Formulare, Plugin-Konfiguration und Freitextfelder werden automatisch dargestellt.
  4. **C3 Module in Wellen:**
     - Welle 1: Bestellungen, Kunden, Artikel
     - Welle 2: Stammdaten und Einstellungen
     - Welle 3: Marketing, Inhalte, Auswertungen
     - zuletzt: Einkaufswelten
  5. **C4 Plugin-SDK:** Erweiterungspunkte für Plugins mit Dokumentation und Beispiel. Vorgesehene Lizenz MIT, rechtliche Prüfung offen.
  6. **C5 Abschaltung des Ext-JS-Backends:** erst in einer eigenen Major-Version, nach einer Übergangszeit.
- **Kompatibilitätsmodus für Ext-JS-Plugins:**
  - Eigene Plugin-Module laufen im neuen Backend in einem eingebetteten Bereich mit der alten Ext-JS-Laufzeit weiter.
  - Für Plugins, die Kern-Module erweitern, bleibt die klassische Ansicht dieser Module befristet erreichbar.
  - Der Modus ist nur aktiv, wenn ein installiertes Plugin ihn braucht. Später soll er als eigenes, optionales Paket ausgelagert werden.
- **Lizenz von Backend-Erweiterungen:** Die Zusatzerlaubnis für Plugins (AGPLv3 § 7, `license.txt`) bezieht sich auf das AGPL-Programm, Ext JS steht unter GPL-3.0 ohne entsprechende Ausnahme. Wie weit die Zusatzerlaubnis bei Ext-JS-basierten Backend-Modulen trägt, wird geklärt. Im neuen Backend mit SDK stellt sich die Frage nicht.
- **Eingebettete, gepatchte Bibliotheken** (Smarty, Zend Framework 1) werden in Phase D durch Composer-Pakete ersetzt.
- **Quellcodehinweis nach AGPLv3 § 13:** Ob zusätzlich ein Hinweis im Shop-Frontend nötig ist, wird geklärt.

## Plugin-Importer für Plugin-Anbieter

Werkzeug für Hersteller, um **ihre eigenen** Shopware-5-Plugins für nuevo5 zu prüfen und anzupassen, im PHP-Code ebenso wie in Templates, `plugin.xml` und Backend-Modulen.

- **Prüfen:** Bericht je Plugin, auch für die CI des Herstellers (Text, JSON, JUnit). Er erfasst PHP 8.3–8.5, geänderte Kern-Schnittstellen, das Plugin-Schema, Smarty, Ext-JS-Module und Abhängigkeiten mit Lizenz.
- **Anpassen:** automatische Umschreibungen nach festen Regeln (Rector), nachvollziehbar im Git-Arbeitsverzeichnis.
- **Testen:** fertige Testumgebung mit nuevo5 über alle unterstützten PHP-Versionen.
- Eigenes Paket, vorgesehene Lizenz MIT. Es entschlüsselt keinen Code und entfernt keine Lizenzprüfungen.
- **Zeitplan:** Prüf-Modus und Testumgebung mit dem ersten Release, Anpassen danach, Regeln je Stufe der Phase D.

## Phase D – Modernisierung des Stacks

| Stufe | Inhalt | Größe | Plugin-Bruch |
|---|---|---|---|
| D1 | Doctrine DBAL 3.10 und ORM 2.20 | M | gering |
| D2 | Symfony 4.4 → 5.4 → 6.4 → **7.4 LTS** (Bugfixes bis 11/2028, Sicherheit bis 11/2029); 4.4 → 5.4 direkt nach dem ersten Release | L | mittel |
| D3 | Smarty 3.1 → 4.6 (Composer statt eingebetteter Kopie, LGPL-3.0) | L | mittel |
| D4 | Zend Framework 1 → `shardj/zf1-future` (BSD-3-Clause), danach schrittweise Ablösung | M / XL | keiner / hoch |
| D5 | Monolog 3, Flysystem 3, Elasticsearch-Client, less.php, PHPUnit | M | gering–mittel |
| D6 | Große Brüche: Doctrine ORM 3 / DBAL 4, Smarty 5, Ablösung von Zend_Db, Abschaltung des Ext-JS-Backends | XL | hoch, eigene Major-Version |

D1 und D2 können je nach Sicherheitslage getauscht werden.

**Technische Namen in D6:** Mit derselben Major-Version werden die technischen Namen umgestellt, ohne Plugins zu brechen. Vorbild ist der Wechsel von Zend Framework zu Laminas.
- **Namespace:** Der Kern zieht von `Shopware\` nach `Nuevo5\` (automatisiert mit Rector). Eine Brücke leitet die alten Namen weiter: Autoloader mit `class_alias`, Aliase für Service-IDs im DI-Container, Doctrine-Entitäten unter beiden Namen, Controller-Klassen `Shopware_Controllers_*` und die Funktion `Shopware()` bleiben aufrufbar. Die alten Namen gelten als veraltet, funktionieren aber weiter; über das Entfernen der Brücke wird frühestens eine Major-Version später entschieden. Neuer Code liegt schon jetzt in `Nuevo5\`.
- **Bleiben unverändert:** Event-Namen, Smarty-Blöcke und Snippet-Namespaces (reine Textschlüssel, an denen Plugins und Themes hängen).
- **Header und Cookies:** `x-shopware-*` (HTTP-Cache, Varnish), `Shopware-Listing-Total` und der Backend-Cookie `SHOPWAREBACKEND` bekommen nuevo5-Namen. Während einer Übergangsfrist werden die alten Header zusätzlich gesendet bzw. gelesen; die Umstellung des Cookies meldet einmalig alle Backend-Benutzer ab und wird angekündigt.
- **Risiken:** Plugins, die Klassennamen als Text vergleichen (`get_class()`), und serialisierte Daten mit alten Klassennamen; beides wird vor dem Release mit dem Referenz-Testset und dem Plugin-Importer geprüft.

## Phase K – KI-Integration

- **Im Kern nur eine KI-Schnittstelle, die an keinen Anbieter gebunden ist.** Standardmäßig ist keine KI aktiv und es gibt keine Verbindung nach außen.
- **Anbieter als Plugins**, die Betreiberinnen und Betreiber selbst einschalten:
  - bevorzugt lokale Modelle auf eigener Infrastruktur
  - Cloud-Anbieter nur mit eigenem Schlüssel und ausdrücklicher Einwilligung
- **Keine Modelle im Lieferumfang.** Ergebnisse sind Vorschläge, die im Backend geprüft werden. Personenbezogene Daten nur, wo eine Funktion sie zwingend braucht.
- **Stufen:**
  1. Schnittstelle
  2. Alternativtexte für Bilder (Barrierefreiheit)
  3. Vorschläge für Produkttexte und Übersetzungen
  4. semantische Suche
  5. Assistent im Backend
  6. Chat-Assistent in der Storefront mit Kennzeichnung nach der KI-Verordnung
- Bewertungen werden nie von KI erzeugt.
- **Reihenfolge:** Die Schnittstelle frühestens nach dem ersten Release, die Backend-Funktionen im neuen Backend.

## Phase E – ERP-Plugin (Open Source)

- Natives nuevo5-Plugin mit Shop-ERP-Funktionen:
  1. Lager und Bestand
  2. Einkauf und Wareneingang
  3. Kommissionierung und Versandvorbereitung
  4. Retouren
  5. Rechnungen und E-Rechnung
  6. DATEV-Export als Datei
  7. Inventur
- Keine Finanzbuchhaltung.
- Gleicher Stack wie der Kern, eigenes Repository, keine Verbindung nach außen. Versandetiketten nur als optionale Erweiterung.
- **Start** nach den Kern-Updates, dem Plugin-Importer, dem neuen Backend mit SDK und den ersten Stufen der KI-Integration.

## Support für Releases

Ab dem ersten Release gilt die Support-Regel in [`SECURITY.md`](../SECURITY.md), Abschnitt 2. Kurz:

- Gepflegt werden höchstens zwei Linien: die neueste Minor-Version der aktuellen Major-Version (Fehlerbehebungen und Sicherheit) und die neueste Minor-Version der vorigen Major-Version (nur Sicherheit, 12 Monate nach Erscheinen der neuen Major-Version).
- PHP-Versionen richten sich nach den Terminen des PHP-Projekts. Für Release 1 (Phase B) bedeutet das:

| PHP | Sicherheitsupdates des PHP-Projekts bis | Release 1 |
|---|---|---|
| 8.3 | 31.12.2027 | unterstützt |
| 8.4 | 31.12.2028 | unterstützt |
| 8.5 | 31.12.2029 | unterstützt |
| 8.6 (erschienen am 19.11.2026) | 31.12.2030 | experimentell; offiziell, sobald die CI grün ist |

Termine laut php.net, gelesen am 11.12.2026.

## Laufend

- Wöchentlich `composer audit`; Sicherheits-Patches unabhängig von den Phasen.
- Schwachstellenprozess nach [`SECURITY.md`](../SECURITY.md).
- Plugin-Schnittstellen bleiben in den Phasen A, B, R und D1–D5 so weit wie möglich unverändert. Brüche werden angekündigt und in einer eigenen Major-Version gebündelt.

---

## English summary

- **Phase A:** green CI; known dependency vulnerabilities documented in SECURITY.md; visible "Shopware" mentions in the user interfaces replaced by "nuevo5" or neutral wording (technical names and legal notices stay); own demo data free of shopware AG content, the existing demo data remain test data only.
- **Phase B:** first release supporting PHP 8.3–8.5 (8.6 experimental), including security updates of all dependencies within their major versions; no intended plugin break.
- **Phase R (priority, parallel to B):** legal requirements for online shops added since the end of Shopware 5 support (withdrawal button, e-invoicing, GPSR, accessibility, 30-day lowest price, review authenticity), as optional core features. Not legal advice.
- **Phase C:**
  - New backend with Vue 3, Vite and Vuetify (MIT) and a new admin API, replacing Ext JS 4.1 module by module. The inventory is in `BACKEND-INVENTAR.md`.
  - A compatibility mode keeps Ext JS plugin modules running during the transition.
  - Tiptap replaces TinyMCE 3.
- **Phase D:** modernise the stack: Doctrine, Symfony 7.4 LTS, Smarty, Zend Framework 1 and other libraries. In D6 the core moves from the `Shopware\` to the `Nuevo5\` namespace with a compatibility bridge for the old names (as Zend Framework → Laminas); headers and cookies get nuevo5 names with a transition period. Event names, Smarty blocks and snippet namespaces stay.
- **Plugin importer for plugin vendors:** check, migrate and test their own plugins for nuevo5.
- **Phase K:** provider-neutral AI interface in the core, off by default, no outbound connection; providers as opt-in plugins, local models preferred.
- **Support:** at most two maintained release lines (latest minor of the current major; security fixes only for the previous major for 12 months); PHP versions follow upstream PHP support dates. Details in SECURITY.md.
- **Phase E:** open-source ERP plugin (stock, purchasing, picking, returns, invoices, DATEV export), after the core updates.
