# Roadmap

Stand: 18.12.2026 · **Unverbindlich:** Die Roadmap beschreibt Vorhaben und Reihenfolge. Sie sagt weder Zeitpunkte noch Umfang zu. Größen sind relative Einschätzungen (S < M < L < XL). Was nicht belegt ist, ist als „zu verifizieren“ markiert.

*Non-binding roadmap: planned work and order, no commitment regarding timing or scope. English summary at the end.*

## Ausgangslage

- **Basis:** Shopware 5.7.20. Erster Commit dieses Repositorys ist der unveränderte Upstream-Stand.
- **Schon erledigt:** Lizenzbereinigung (siehe [`CHANGELOG.md`](../CHANGELOG.md)):
  - mPDF (GPL-2.0-only) durch Dompdf ersetzt
  - JSMin (JSON-Lizenz) ersetzt
  - fehlende Lizenztexte ergänzt, SBOM erstellt
  - Verbindungen zur shopware AG (Store, Update, Tracking) abgeschaltet
  - neutrale Grafiken
- **PHP:** Der Upstream-Stand verlangte PHP 7.4–8.2 (PHP 8.2 erhält ab 01.01.2027 keine Sicherheitsupdates mehr). Seit B2 verlangt der Kern PHP 8.3–8.5 (empfohlen 8.4).
- **Abhängigkeiten:** `composer audit` meldet bekannte Sicherheitslücken, vor allem in Guzzle und in Symfony-4.4-Komponenten. Für Symfony 4.4 gibt es keine Fixes mehr.
- **Backend:** Die Backend-Oberfläche beruht auf Ext JS 4.1 (GPL-3.0) aus dem Jahr 2012. Dafür gibt es keine Updates mehr.

## Erstes Release: Umfang und Reihenfolge

**Entschieden am 12.12.2026:** Das erste Release kommt erst mit modernisiertem Stack und neuem Backend. Damit entfällt die Zwischenstufe „altes Backend auf neuem PHP“.

**Stack-Ziel des ersten Releases** (entschieden am 13.12.2026): Symfony 7.4 LTS und Doctrine ORM 3 / DBAL 4. Grund: Doctrine ORM 2 (Reihe 2.20) und DBAL 3 (Reihe 3.10) stehen seit dem 07.11.2026 im „Life Support“ und bekommen nur noch Sicherheitskorrekturen und Anpassungen an neue PHP-Versionen, keine neuen Funktionen und keine regulären Fehlerbehebungen (Doctrine-Blog, doctrine-project.org, „ORM 2 and DBAL 3 are now on Life Support“). Technisch geht es über Zwischenschritte: Symfony 5.4 und 6.4, Doctrine ORM 2.20 als Brücke. Ein eigenes Release dazwischen gibt es nicht.

Stand: offen · in Arbeit seit TT.MM.JJJJ (bei Teilschritten: in Arbeit (D2a) seit TT.MM.JJJJ) · ✓ erledigt am TT.MM.JJJJ.

| Schritt | Inhalt | Phase | Stand |
|---|---|---|---|
| 1 | Fundament: CI grün, Sicherheitslage eingeordnet | A | ✓ erledigt am 12.12.2026 |
| 2 | Sicherheitsupdates der Abhängigkeiten innerhalb ihrer Hauptversion, vor den Paket-Upgrades | A | ✓ erledigt am 12.12.2026 |
| 3 | PHP 8.3 bis 8.5, Abhängigkeiten auf aktuellem Stand ihrer Hauptversion | B | ✓ erledigt am 13.12.2026 |
| 4 | Doctrine ORM 3 / DBAL 4, über ORM 2.20 als Brücke (Zwischenschritt ohne eigenes Release) | D1 | ✓ erledigt am 13.12.2026 |
| 5 | Symfony 4.4 → 5.4 → 6.4 → 7.4 LTS (Zwischenschritte ohne eigenes Release) | D2 | ✓ erledigt am 13.12.2026 |
| 6 | Smarty 4, Zend Framework 1 → zf1-future, Monolog, Flysystem und weitere Bibliotheken | D3, D4 (erste Stufe), D5 | ✓ erledigt am 14.12.2026 |
| 7 | Barrierefreiheit der Storefront, nach dem Smarty-Update; interaktive Teile als Vue-Komponenten | R5, F | offen |
| 8 | Neues Backend (Vue 3) mit Admin-API, alle Modulwellen und Plugin-SDK; Ext-JS-Plugins über den Kompatibilitätsmodus | C1–C4 | offen |
| parallel | Plugin-Migrationstool: Grundgerüst früh, jeder Stack-Schritt liefert seine Regeln in die gemeinsame Regel-Engine (D1 Doctrine, D2 Symfony, D3 Smarty 4, F jQuery-Ersatz); fertig zum ersten Release | Grundsatz, D1–D3, F | in Arbeit seit 14.12.2026 |
| parallel | nuevo5-Store: Hersteller-Portal und -Konten, Plugin-Upload mit automatischer Prüfung, Katalog, Installation und Updates aus dem Plugin-Manager, neutrale Erweiterungspunkte im Kern, optionales Plugin „nuevo5-Store-Anbindung“ mit Lizenzprüfung (Kauf, Miete, Test), Verkauf kostenpflichtiger Plugins mit Bezahlung, Rechnungen und Auszahlung an die Hersteller; der Store-Server ist ein eigenes Projekt und muss zum ersten Release fertig sein | nuevo5-Store (E1–E4) | offen |
| 9 | Abnahme und Release nach [`RELEASE-CHECKLISTE.md`](./RELEASE-CHECKLISTE.md) | – | offen |

Das neue Backend kann beginnen, sobald Symfony 7.4 steht (Admin-API), und parallel zu Schritt 6 und 7 laufen. Die übrigen rechtlichen Pflichten (Phase R) laufen parallel. Große Brüche (D6) und die Abschaltung des Ext-JS-Backends (C5) folgen in einer späteren Major-Version.

**Zum ersten Release gehören außerdem** der Umstiegs-Check mit Anleitung (✓ erledigt am 13.12.2026) und das Plugin-Migrationstool (offen, parallel zu den Schritten 4 bis 8 mitgeführt), siehe Grundsatz unten, sowie der nuevo5-Store mit dem optionalen Plugin „nuevo5-Store-Anbindung“ (Lizenzprüfung) und Verkauf kostenpflichtiger Plugins (entschieden am 13.12.2026, offen), siehe „nuevo5-Store“ unten. Ebenfalls zum ersten Release (entschieden am 19.12.2026, offen): **Import und Update von Artikeln aus Tabellen (CSV, XLSX)** und ein **DATEV-kompatibler Export** der Belege, beide im Kern, nach dem Artikelmodul (C3c), siehe „Import und Export von Artikeln“ und „DATEV-Export“ unten.

**Plugin-Bruch im ersten Release:** ja, durch Symfony 7.4, Doctrine ORM 3 / DBAL 4 und Smarty 4. Das Plugin-Migrationstool, der Plugin-Importer (siehe unten) und der Kompatibilitätsmodus sollen den Umstieg erleichtern. Der Umstieg von Shopware 5 bleibt trotzdem für Betreiber selbst durchführbar (siehe Grundsatz unten).

## Grundsatz: Umstieg von Shopware 5 – immer möglich und selbst durchführbar

**Entschieden am 12.12.2026:** Jede Version von nuevo5 muss einen einfachen Umstieg von Shopware 5 bieten, den Betreiberinnen und Betreiber selbst durchführen können, ohne Agentur und ohne Programmierkenntnisse. Das gilt dauerhaft, auch nach den großen Brüchen (D6, C5).

- **Ausgangsstand:** Shopware 5.7 (bis 5.7.20). Ältere 5.x-Versionen werden zuerst auf 5.7 gebracht; ob nuevo5 dafür einen eigenen Weg anbietet, wird geprüft.
- **Gleiche Datenbank, keine Datenübertragung:** Der Umstieg arbeitet auf dem bestehenden Shop. Artikel, Kunden, Bestellungen, Medien, Einstellungen und SEO-URLs bleiben erhalten; die Anpassungen laufen als Migrationen.
- **Prüfung vorab:** Systemvoraussetzungen (PHP, Datenbank), installierte Plugins und Themes (Bewertung mit dem Prüf-Modus des Plugin-Importers) und Änderungen an Kerndateien. Das Ergebnis ist ein verständlicher Bericht mit „geht“, „geht nach Anpassung“ und „blockiert“.
- **Sicherung zuerst:** Dateien und Datenbank werden vor dem Umstieg gesichert, wo möglich automatisch, sonst mit Schritt-für-Schritt-Anleitung. Der Rückweg zum alten Stand ist dokumentiert.
- **Durchführung:** im Browser mit einem Assistenten und alternativ per Konsole. Plugins, die nicht passen, werden gemeldet und können vorher abgeschaltet werden; der Shop läuft ohne sie weiter.
- **Nach dem Umstieg:** Prüfbericht (Shop erreichbar, Bestellung möglich, Themes kompiliert) und Hinweise auf offene Punkte.
- **Anleitung:** im Handbuch in Alltagssprache, für jede Version aktuell.
- **PHP-Version beim Umstieg** (entschieden am 13.12.2026): PHP 8.3 bleibt Mindestversion von nuevo5. Shopware 5.7.20 läuft offiziell bis PHP 8.2, nuevo5 ab 8.3; Software und PHP-Version wechseln deshalb in einem Schritt. Der Umstiegs-Check macht diesen Schritt vorab prüfbar.
- **Umstiegs-Check und Anleitung** (Stand: ✓ erledigt am 13.12.2026): eine einzelne, nur lesende PHP-Datei für den bestehenden Shop (`tools/umstiegs-check/`, PHP 7.4 bis 8.5, nur Kommandozeile, ohne Netzaufrufe). Sie prüft Shopware-Version, Datenbank, PHP-Version und -Erweiterungen (auch der neuen PHP-Version, soweit auf dem Server vorhanden), Plugins (verschlüsselte Dateien, Freigaben, PHP-Bedingungen, Kerneingriffe), Themes, Speicherplatz und Schreibrechte und nennt die Änderungen von nuevo5, die Betreiber kennen sollten; Ergebnis OK, WARNUNG oder FEHLER mit Empfehlung. Dazu die Anleitung [`docs/handbuch/umstieg-von-shopware-5.md`](./handbuch/umstieg-von-shopware-5.md) mit Sicherung, Wartungsmodus, Wechsel, Prüfung und Rückweg. Später: Abgleich der Kerndateien mit Prüfsummen, Prüf-Modus des Plugin-Importers, Assistent im Browser.
- **Plugin-Migrationstool** (Stand: offen, nächster Schritt nach dem Umstiegs-Check): passt Plugins automatisch an PHP 8.3 bis 8.5 und an Änderungen von nuevo5 an, z. B. entfernte oder veraltete PHP-Funktionen, die abgeschaltete Store- und Konto-Anbindung und die Rundung von Geldbeträgen über `Nuevo5\Math\Rounding`. Grundlage ist Rector mit eigenen nuevo5-Regeln; das Tool setzt auf den Funden des Umstiegs-Checks auf.
  - **Parallel mitgeführt** (entschieden am 13.12.2026): Das Grundgerüst kommt früh, und jeder Stack-Schritt liefert seine Regeln mit: D1 Doctrine, D2 Symfony, D3 Smarty 4, F Ersatz der jQuery-Plugins. Das Tool ist zum ersten Release fertig und gehört zu dessen Umfang. Die folgenden Bedingungen bleiben unverändert.
  - **Oberfläche im nuevo5-Backend** (entschieden am 14.12.2026; Stand: M1c1 – Admin-API für Upload, Bericht, Zustimmung, Vergleich und Download – M1c2 – Seite „Plugin anpassen“ im neuen Backend – und M1c3 – Installation im Testshop – in Arbeit seit 17.12.2026, Teilschritte in [`BACKEND-ARCHITEKTUR.md`](./BACKEND-ARCHITEKTUR.md)): Das Tool ist Teil des Kerns und standardmäßig ausgeschaltet; eingeschaltet wird es in einer Testumgebung mit einem Schalter in `config.php` (`'plugin_migration' => ['enabled' => true]`), dazu die Konsolenbefehle. Entschieden am 17.12.2026: Schalter statt eines eigenen Plugins „Plugin-Migration“; `nikic/php-parser` (BSD-3-Clause) wird dafür Laufzeit-Abhängigkeit des Kerns. Ablauf: nuevo5 in einer Testumgebung installieren, im neuen Backend unter „Plugin anpassen“ die ZIP-Datei des Shopware-5-Plugins hochladen, Funde („geht“, „geht nach Anpassung“, „blockiert“) und jede Änderung als Vorher/Nachher ansehen, nach Bestätigung das angepasste Plugin im Testshop installieren und testen; zusätzlich als ZIP-Datei herunterladen, etwa für den Live-Shop. Der Upload geht nur in den eigenen Shop, nicht an das nuevo5-Projekt oder Dritte. Nur für Administratoren, mit Hinweis „nur in einer Testumgebung verwenden“; der hochgeladene Code wird nur gelesen und erst ausgeführt, wenn ein Administrator die angepasste Kopie bewusst im Testshop installiert (mit Bestätigung; ein vorhandenes Plugin gleichen Namens wird nie überschrieben). Längere Umbauten sollen im Hintergrund mit Fortschrittsanzeige laufen (M1c4, offen; entschieden am 17.12.2026: über eine Warteschlange im Kern). Anleitung: `docs/handbuch/plugin-anpassen.md`.
  - **Gemeinsame Regel-Engine** (entschieden am 13.12.2026): Umstiegs-Check, Plugin-Migrationstool, Plugin-Importer und die Prüfung beim Upload in den nuevo5-Store nutzen eine gemeinsame Regel-Engine, ein eigenes Paket mit Regeln und Erkennung. Jede Regel kann „nur melden“ und, wo möglich, „umbauen“; die Werkzeuge sind dünne Oberflächen darauf. Jeder Stack-Schritt (D1 Doctrine, D2 Symfony, D3 Smarty 4, F jQuery-Ersatz) liefert seine Regeln einmal in dieses Paket.
  - **Rector** (entschieden am 13.12.2026): wird Entwicklungsabhängigkeit des Kerns (`require-dev`) und Abhängigkeit des Plugins „Plugin-Migration“ (nicht des Kerns, damit das Release-Paket des Kerns klein bleibt). Die Aufnahme in `composer.json` ist ein eigener Schritt. Geändert am 17.12.2026: vorerst ohne Rector. Das Tool baut mit eigenen Fixern auf `nikic/php-parser` um; Rector kommt nur, wenn eine Regel es wirklich braucht, dann als eigener Schritt mit Lizenzprüfung.
  - Arbeitet nur auf einer Kopie des Plugins im eigenen Shop bzw. auf dem eigenen Rechner, zeigt jede Änderung zuerst als Diff und schreibt erst nach Bestätigung. Es überträgt nichts an das nuevo5-Projekt oder Dritte.
  - Angeboten für Open-Source-Plugins. Findet das Tool im Plugin eine andere Lizenz oder keine erkennbare Lizenz, fragt es vor dem Start, ob der Hersteller bzw. Lizenzgeber der Anpassung an PHP 8.x und der Nutzung in nuevo5 schriftlich zugestimmt hat; ohne Bestätigung bricht es ab. Dazu zeigt es eine Vorlage für eine Anfrage an den Hersteller (Bitte um Zustimmung zur Anpassung an PHP 8.x und zur Nutzung unter nuevo5) zum Kopieren; das Tool versendet nichts. Eine unbekannte Lizenz gilt nicht als Open Source.
  - Verschlüsselte Plugins (z. B. ionCube) werden nicht verändert; das Tool verweist an den Hersteller. Lizenz- und Urheberangaben im Plugin bleiben unverändert.
  - **Erprobung** (entschieden am 13.12.2026): Erprobt wird das Tool an Open-Source-Plugins Dritter mit eindeutiger Open-Source-Lizenz. Ihr Code wird nicht ins Repository übernommen (nur Verweise mit festem Stand), umgebaute Fassungen werden nicht verbreitet. Gemessen wird der Anteil der Plugins, die nach dem Umbau ohne Handarbeit installiert und aktiviert werden können.
  - **Zahlungs-Plugins** (erstes Release, entschieden am 13.12.2026, Stand: offen): Verbreitete Zahlungs-Plugins für Shopware 5 unter freien Lizenzen (z. B. MIT, Apache-2.0) dienen als erste Testfälle des Plugin-Migrationstools. Zuerst wird geprüft, ob das meistgenutzte Zahlungs-Plugin unverändert unter nuevo5 läuft; wo nicht, liefern Regeln des Migrationstools oder eine Anpassung den Weg. Danach folgen weitere gepflegte Zahlungs-Plugins unter freier Lizenz. Ziel ist, dass die Anbieter offizielle nuevo5-Fassungen selbst pflegen. Zahlungs-Plugins bleiben eigene Plugins außerhalb des Kerns (`CONTRIBUTING.md` Abschnitt 9).
  - Abgrenzung: Der Plugin-Importer (siehe unten) richtet sich an Hersteller, die ihre eigenen Plugins anpassen.
- **Lizenzanzeige im Umstiegs-Check** (Stand: offen): Für bekannte Plugins der shopware AG zeigt der Check an, ob sie Open Source sind, anhand einer kleinen, geprüften Liste im Repository (Plugin-Name, Lizenz, Quelle der Angabe, Prüfdatum; z. B. `SwagPaymentPayPalUnified`: MIT laut `plugin.xml`, `composer.json` und Lizenzdatei im öffentlichen Repository der shopware AG). Für andere Plugins liest er die Lizenz aus `plugin.xml`, `composer.json` und der Lizenzdatei des Plugins; die Liste ist nur eine Hilfe, maßgeblich bleibt die Lizenz im Plugin selbst.
- **Lizenzen bestehender Plugins** (entschieden am 13.12.2026): Lizenzdaten bestehender Plugins (`s_core_licenses`, Lizenzmechanismus von Shopware 5) bleiben beim Umstieg unverändert erhalten. Die Anbindung an den Store der shopware AG bleibt eine Entscheidung der Betreiberin bzw. des Betreibers (Schalter `store.enabled`, Standard aus). nuevo5 umgeht, ersetzt oder emuliert keine Lizenzprüfung von Plugins aus dem Store der shopware AG; die eigene Lizenzprüfung des nuevo5-Stores liegt im optionalen Plugin „nuevo5-Store-Anbindung“, nicht im Kern, und ist davon getrennt (siehe „nuevo5-Store“, E4).
- **Umstiegs-Check ausbauen** (entschieden am 13.12.2026, Stand: offen, Größe S): Ergänzt wird nur, was der Check heute noch nicht meldet.
  - Verschlüsselte Plugins (✓ erledigt am 17.12.2026): Der Check findet verschlüsselte Dateien schon heute. Künftig meldet er sie als Altlast: Reste verschlüsselter Plugins (von Shopware seit Version 5.5 nicht mehr unterstützt, siehe `UPGRADE-5.5.md`) mit dem Hinweis, sie zu entfernen oder beim Hersteller eine aktuelle Version zu holen.
  - Einträge in `s_core_licenses` (✓ erledigt am 17.12.2026): Statt der heutigen Warnung (nur für aktive Einträge) erscheint ein reiner Hinweis für alle Einträge, dass die Lizenzen beim Umstieg erhalten bleiben und der lokale Lizenzmechanismus von Shopware 5 unverändert weiterläuft.
- **Absicherung:** Vor jedem Release wird der Umstieg von einem Shopware-5.7.20-Shop mit Testdaten geprüft (Referenz-Testset und [`RELEASE-CHECKLISTE.md`](./RELEASE-CHECKLISTE.md)). Ein Release ohne funktionierenden Umstieg wird nicht veröffentlicht.

## Phase A – Fundament · S

- Referenz-Testset in der CI wieder grün (Kompilieren der Themes).
- Bekannte Sicherheitslücken der Abhängigkeiten in [`SECURITY.md`](../SECURITY.md) einordnen (erledigt am 12.12.2026, Abschnitt 7.1).
- **Sicherheitsupdates innerhalb der Hauptversion, vor den Paket-Upgrades** (entschieden am 12.12.2026, erledigt am 12.12.2026: 104 → 37 Dependabot-Warnungen, `composer audit` 56 → 38, siehe [`CHANGELOG.md`](../CHANGELOG.md)): Alle bekannten Lücken, für die es eine Korrektur in der bereits genutzten Hauptversion gibt, werden vor Phase B und D geschlossen, in einem eigenen PR ohne Plugin-Bruch.
  - PHP-Pakete (`composer.lock`): Fehlerbehebungs-Versionen innerhalb der Hauptversion, etwa Symfony 5.4.x, Guzzle 7.x, aws-sdk-php 3.x, setasign/fpdi 2.x. Die Grenze setzt die unterstützte PHP-Version.
  - npm-Werkzeuge zum Bauen der Themes (`themes/package-lock.json`, `themes/Frontend/Responsive/package-lock.json`): `npm audit fix` ohne Hauptversionssprünge; vorher prüfen, ob Teile davon an Shopbesucher ausgeliefert werden.
  - Werkzeuge der Entwicklung (`vendor-bin/`): ebenso.
  - Was erst eine neue Hauptversion behebt, bleibt mit Begründung in `SECURITY.md` Abschnitt 7.1 und wird in Phase B oder D geschlossen.
  - Abnahme: CI grün, Referenz-Testset grün, Testshop geprüft; Zahl der offenen Warnungen vorher und nachher im Changelog.

## Phase B – PHP 8.3 bis 8.5 · M

- Unterstützte PHP-Versionen: **8.3, 8.4 und 8.5**. PHP 8.6 läuft in der CI experimentell mit, PHP 8.2 entfällt.
- Composer-Abhängigkeiten, die PHP 8.3+ blockieren, anheben; `plugin.xsd` für aktuelles libxml2 reparieren; PHP-Deprecations im Kern beseitigen; `symfony/debug` durch `symfony/error-handler` ersetzen.
- **Sicherheits-Patches:** Was Schritt 2 innerhalb der Hauptversion schließen konnte, ist erledigt. In Phase B folgen die übrigen Abhängigkeiten auf den neuesten Stand ihrer Hauptversion, darunter Guzzle ab 7.10 und AWS SDK ab 3.338; beide brauchen `guzzlehttp/promises` 2 (Hauptversionssprung einer Unterabhängigkeit; mit B7 geprüft: `google/cloud-core` 1.53.1 erlaubt es, ab 1.54 käme `google/gax` mit gRPC als neues Paket hinzu; seit 18.12.2026 eingespielt: `google/cloud-storage` 1.51.0 mit `google/cloud-core` 1.75.1 und `google/gax`). Das AWS SDK kommt innerhalb von Phase B nur bis 3.365.0, weil neuere Versionen `symfony/filesystem` ab 5.4.45 verlangen; seine Lücken werden mit D2 geschlossen. Lücken, die danach nur noch in Symfony 4.4 stecken, bleiben in `SECURITY.md` eingeordnet und werden in D2 behoben. `symfony/debug` bleibt als Unterabhängigkeit von `symfony/error-handler` 4.4 bis D2 im Lock; mit B6 entfällt der letzte Verweis im Kern.
- **Umsetzung in kleinen Pull Requests:** B0 CI-Probelauf und Bericht über Warnungen, B1 `plugin.xsd`, B4 veraltete Syntax in Zend und Smarty, B3 Entwicklungswerkzeuge, B2 Umstellung auf PHP 8.3–8.5, B5 Laufzeit-Warnungen im Kern, B6 `symfony/debug`, B7 übrige Abhängigkeiten (ohne Doctrine ORM/DBAL/Common, die folgen in D1), B8 Abschluss.
- **Stand der Teilschritte:** B0, B1 und B4 ✓ erledigt am 12.12.2026; B3, B2, B5, B6, B7 und B8 ✓ erledigt am 13.12.2026. Mit B8 sind Testsuite und Referenz-Testset auf PHP 8.4 und 8.5 Pflicht in der CI (Sammel-Check „CI-Ergebnis“); PHP-Lint 8.6 läuft weiter experimentell mit.
- **Deprecations aus Fremdpaketen in der Testumgebung:** Einige Pakete unter `vendor/` (Symfony 4.4, `react/promise` 2) lösen auf PHP 8.4/8.5 beim Laden ihrer Dateien Deprecations aus. Tests in einem eigenen Prozess (`@runInSeparateProcess`) schlugen deshalb fehl, obwohl der eigene Code nicht betroffen war. Seit B8 startet die Testsuite über `tests/phpunit.php`: Deprecations (`E_DEPRECATED`), die PHP beim Laden einer Datei unter `vendor/` in genau dieser Datei auslöst, werden nicht ausgegeben, sondern nur ins PHP-Fehlerlog geschrieben. Der Deprecation-Bericht der CI führt sie weiter auf. Deprecations im eigenen Code (`engine/`, `recovery/`, `tests/`) bleiben unverändert sichtbar; die Fehlerbehandlung von PHPUnit bleibt aktiv. Die Pakete selbst werden in Phase D aktualisiert.
- Eigenes Versionsschema, das nicht wie ein Upstream-Release aussieht (wird vor dem Release festgelegt).
- Abnahme der Phase: Testsuite und Referenz-Testset grün auf allen unterstützten PHP-Versionen. Erfüllt am 13.12.2026: beide laufen in der CI auf PHP 8.3, 8.4 und 8.5 als Pflicht und sind grün. Ein eigenes Release gibt es für diese Phase nicht.
- **Plugin-Bruch in dieser Phase: keiner beabsichtigt.**
- Abnahme des ersten Releases zusätzlich: Storefront-Prüfung nach WCAG 2.1 AA ohne offene Befunde der Schwere „hoch“.

## Phase R – Rechtliche Pflichten für Shops (vorrangig, parallel zu Phase B)

Seit dem Supportende von Shopware 5 sind für Onlineshops neue Pflichten hinzugekommen, die der Kern nicht abbildet. Sie sollen im Kern als **abschaltbare Funktionen** umgesetzt werden, standardmäßig aus. Ausgenommen sind Korrekturen der Barrierefreiheit.

| Nr. | Pflicht | gilt seit / ab | Stand |
|---|---|---|---|
| R1 | Widerrufsbutton (Art. 11a Verbraucherrechte-RL, RL (EU) 2023/2673; in Deutschland § 356a BGB) | 19.06.2026 | umgesetzt 18.12.2026 (Widerrufsfunktion, standardmäßig an, je Shop abschaltbar; offene Rechtsfragen in `docs/handbuch/STICHPUNKTE.md`, Abschnitt „Widerrufsfunktion“) |
| R2 | Hinweis auf die gesetzliche Gewährleistung, Label für Haltbarkeitsgarantien (RL (EU) 2024/825, DVO (EU) 2025/1960) | gilt bereits (seit 27.09.2026) | teilweise (18.12.2026: Anzeige auf Produkt- und Bestellseite; offen: PDF zur Bestellbestätigung, AGB, Fundstellen im BGB und EGBGB im Wortlaut zu verifizieren) |
| R3 | E-Rechnung im B2B-Geschäft nach EN 16931 (§ 14 UStG) | Ausstellung ab 01.01.2027 bei mehr als 800.000 € Vorjahresumsatz, ab 01.01.2028 für alle (§ 27 Abs. 38 UStG); Empfang seit 01.01.2025 | umgesetzt (Stand 19.12.2026): XML (XRechnung 3.0, EN 16931) seit 18.12.2026; am 19.12.2026 ZUGFeRD/Factur-X als PDF/A-3 (Profil EN 16931, Standard an), Stornorechnung als Gutschrift 381 mit eigener Nummer, Reverse Charge AE mit Hinweis auf der PDF (Einstellung, Standard aus), Steuerbetrag in Euro bei Fremdwährung (BT-111), bezahlte Bestellungen (BT-113); Prüfung mit KoSIT-Validator in der CI. XRechnung wird als eigene XML-Datei erzeugt, nicht in die PDF eingebettet. Offen: Zahlungsarten Lastschrift/PayPal in der XML (BT-81; derzeit nur SEPA-Überweisung). Interne Prüfpunkte (PDF/A-3-Prüfung mit veraPDF in der CI, steuerliche Einordnung Storno als 381) stehen in `docs/handbuch/STICHPUNKTE.md`, „E-Rechnung nach EN 16931“ |
| R4 | Herstellerangaben und Sicherheitshinweise (GPSR, VO (EU) 2023/988) | 13.12.2024 | teilweise (18.12.2026: Attribute und Anzeige auf der Produktseite; Pflichtprüfung als Hinweis in Admin-API, neuem Backend und Konsole; Import/Export über REST-API-Attribute; offen: Listen- und Marktplatz-Exporte) |
| R5 | Barrierefreiheit (BFSG, RL (EU) 2019/882) | 28.06.2025 | in Arbeit (Teilstand 19.12.2026: Teil 2 umgesetzt – sichtbare Beschriftungen, Fehlermeldungen am Feld, Fokusführung der Off-Canvas-Dialoge, Filter per Tastatur, Kontraste von Responsive; offen: Vue-Komponenten der Phase F, Inhalte der Betreiber, manuelle Prüfung mit Screenreader, Tastatur und 200 % Zoom, PDF/UA) |
| R7 | Niedrigster Preis der letzten 30 Tage bei Preisermäßigungen (§ 11 PAngV) | gilt bereits (seit 2022, Datum zu verifizieren) | in Arbeit (Preisverlauf, Anzeige auf Produktseite, Listing und Vergleich; offen: verderbliche Waren, Mails und Exporte, siehe Handbuch-Stichpunkte) |
| R8 | Angaben zur Echtheit von Kundenbewertungen (§ 5b Abs. 3 UWG) | gilt bereits (seit 2022, Datum zu verifizieren) | teilweise (18.12.2026: Hinweis über den Bewertungen; R8b: Kennzeichnung „Verifizierter Kauf“ für künftige Bewertungen von Käufern, Einstellung „Wer darf bewerten“, signierte Einmal-Links in der Erinnerungsmail; bestehende Bewertungen bleiben ohne Merkmal, kein Abgleich über die E-Mail-Adresse) |

R1 weicht von „standardmäßig aus“ ab: Die Widerrufsfunktion ist für jeden Shop Pflicht, der Fernabsatzverträge mit Verbrauchern über eine Online-Benutzeroberfläche schließt; ausgeschaltet wäre ein solcher Shop ab Installation rechtswidrig. Abschalten ist deshalb nur für reine B2B-Shops oder Shops ohne Widerrufsrecht vorgesehen.

Die Abschaltung der OS-Plattform (VO (EU) 2024/3228, seit 20.07.2025) betrifft nur Texte der Betreiber; der Kern enthält keinen Link darauf.

Reihenfolge: **R5 (Storefront) vor dem ersten Release, nach dem Smarty-Update (D3)**, **R3 und R1 zuerst** unter den übrigen, dann R2, R4, R7, R8.

### R5 Barrierefreiheit – vor dem ersten Release, nach dem Smarty-Update

Maßstab ist WCAG 2.1 AA, wie sie die EN 301 549 aufgreift. Eine Prüfung des Testshops vom 12.12.2026 hat Befunde in allen folgenden Punkten ergeben. Die Korrekturen sind nicht abschaltbar.

- Dialoge, Bedienelemente und Statusmeldungen werden in den Vue-Komponenten der Phase F umgesetzt.
- **Stand 18.12.2026 (Teilstand, PR „R5 Barrierefreiheit: axe-Test der Storefront, Korrekturen, Erklärung“):** automatischer Test (Stufe 1) eingebaut; auf allen geprüften Seiten keine Befunde „critical“ mehr. Behoben: Sprungmarke zum Hauptinhalt, Namen für Auswahlfelder, Kontrollkästchen und Icon-Schaltflächen (Warenkorb, Cookie-Manager, Sprache/Währung, Formulare, Bildnavigation), Menürollen an Linklisten, Service-Menü per Tastatur, sichtbarer Text im Namen, unterstrichene Links im Fließtext, Brotkrumen als gültige Liste. Offen: sichtbare Beschriftungen statt Platzhalter und Fehlermeldungen am Feld (Formulare), Fokusführung und Escape in Offcanvas-Warenkorb, Menü und Dialogen (Phase F), Produktfilter per Tastatur, Kontraste der Standardfarben von „Responsive“, Banner ohne Titel (Inhalt der Betreiber), PDF/UA, manuelle Prüfung mit Screenreader und 200 % Zoom.
- **Stand 19.12.2026 (Teil 2):** fest eingebaut in Bare und Responsive (Einzelheiten im `CHANGELOG.md`).
  - Formulare: sichtbare, verknüpfte Beschriftungen statt Platzhaltern (Registrierung, Anmeldung, Passwort, Profil, Adressen, Warenkorb, Bestellbestätigung, Kontaktformular, Newsletter, Produktbewertung); Fehlertexte am Feld (`aria-describedby`, `aria-invalid`) und Zusammenfassung mit Fokus; Meldungen ohne „rot markiert“; Live-Region für „in den Warenkorb gelegt“ und die Trefferzahl beim Filtern.
  - Tastatur und Fokus: Produktfilter komplett per Tastatur (Schaltflächen mit `aria-expanded`, Escape, aktive Filter entfernen, Preisregler als `role="slider"`); Off-Canvas-Warenkorb, mobiles Menü, Filter (mobil) und Kontomenü als modale Dialoge mit Fokusführung, Fokusfalle, Escape und Rückkehr des Fokus; sichtbarer Fokus (`:focus-visible`) überall.
  - Kontraste und Zoom: neue Standardfarben von Responsive (Text, Preise, Lieferstatus, Hinweise, Schaltflächen ≥ 4,5 : 1, Feldrahmen ≥ 3 : 1), Migration `3093` nur für unveränderte Werte; Umbruch langer Wörter und PLZ/Ort untereinander bis 320 px.
  - Test: `tests/accessibility/storefront-axe.mjs` mit Tastatur-, Formular- und Reflow-Prüfungen.
  - Offen: (1) Phase F: Dialoge, Bedienelemente und Statusmeldungen der künftigen Vue-Komponenten (Variantenauswahl, Mengenauswahl, Bildergalerie/Lightbox, modale Fenster von `$.modal`, Einkaufswelten-Slider, Suche mit Vorschlägen); bis dahin gelten die jQuery-Korrekturen. (2) Inhalte der Betreiber: Banner und Bilder ohne Titel/Alternativtext, eigene Farben und die Farbschemata der Theme-Konfiguration (werden nicht geändert), eigene Themes und Plugin-Vorlagen mit eigenen Formularen. (3) Datumsfilter (flatpickr) und Geburtsdatum als Einzelfeld mit Datumsauswahl: Tastaturbedienung zu verifizieren. (4) Fehlertexte am Feld bei der clientseitigen Prüfung (`jquery.register.js`, Ajax-Prüfung beim Verlassen eines Feldes) zu verifizieren; die serverseitige Prüfung ist umgesetzt. (5) Manuelle Prüfung mit Screenreader, Tastatur und 200 %/400 % Zoom auf den Dev-Shops. (6) PDF/UA.
- **Tastatur und Fokus:** Menüs (auch mobil), Produktfilter, Warenkorb (Offcanvas als Dialog mit Fokusführung und Escape) und der gesamte Checkout ohne Maus bedienbar; sichtbarer Fokus überall.
- **Kontraste und Zoom:** Standardfarben des Themes, Badges, Preise, Lieferstatus und Buttons mit mindestens 4,5:1 (große Schrift 3:1); Darstellung bis 200 % ohne abgeschnittene Inhalte.
- **Alternativtexte und Namen:** Produktbilder mit beschreibenden Alternativtexten aus der Medienbeschreibung, Rückfall auf den Artikelnamen; Icon-Buttons und Auswahlfelder mit eindeutigen Namen.
- **Formulare:** fest verknüpfte Beschriftungen in Registrierung, Anmeldung, Adressen und Checkout; Fehlermeldungen als Text am Feld und als Zusammenfassung, nicht nur farblich; Statusmeldungen (z. B. „in den Warenkorb gelegt“) für Screenreader.
- **Dokumente:** Rechnungen, Lieferscheine und Gutschriften als barrierefreie PDFs (PDF/UA). Ob die eingesetzte PDF-Bibliothek das kann, ist zu verifizieren; sonst wird sie ersetzt oder ergänzt.
- **Erklärung zur Barrierefreiheit:** Vorlage als Shopseite mit Link in der Fußzeile, die Betreiberinnen und Betreiber anpassen. Den Inhalt verantworten sie selbst. Stand 18.12.2026: umgesetzt (`_sql/migrations/3091-accessibility-statement-page.php`), gegliedert nach § 14 Abs. 1 BFSG mit Anlage 3 Nr. 1 (Beschreibung der Dienstleistung, Erläuterungen zur Durchführung, Erfüllung der Anforderungen, Marktüberwachungsbehörde); bei Updates zunächst inaktiv.
- **Automatischer Test der Storefront** (entschieden am 13.12.2026, Stand 18.12.2026: Stufe 1 umgesetzt, CI-Job „Barrierefreiheit Storefront (axe-core)“, siehe [`REFERENZ-TESTSET.md`](./REFERENZ-TESTSET.md)): Die Storefront des Referenz-Testshops wird automatisch nach WCAG 2.1 A und AA geprüft, z. B. mit axe-core über einen Headless-Browser. Geprüft werden Startseite, Kategorie mit Filter, Produkt mit Varianten, Suche, Warenkorb, Checkout, Anmeldung und Registrierung sowie das Kontaktformular.
  - Stufe 1: Bericht in der CI, ohne Einfluss auf das Sammelergebnis „CI-Ergebnis“. Der Job selbst schlägt bei Befunden der Schwere „critical“ fehl (axe-core: Funktion für betroffene Nutzer ganz blockiert, z. B. Feld oder Schaltfläche ohne Namen), damit keine neuen Totalbarrieren hinzukommen; „serious“ und darunter sind Bericht, bis die Befunde aus dem Bestand abgearbeitet sind.
  - Stufe 2: nach Abschluss von R5 Pflicht im Sammel-Check „CI-Ergebnis“ und Punkt der [`RELEASE-CHECKLISTE.md`](./RELEASE-CHECKLISTE.md).
  - Der automatische Test ersetzt die manuelle Prüfung nicht. Vor jedem Release wird zusätzlich mit Tastatur, Screenreader und 200 % Zoom geprüft.
  - Die Werkzeuge werden nur in Entwicklung und CI genutzt und nicht mit dem Shop ausgeliefert: axe-core und `@axe-core/playwright` (MPL-2.0), `playwright-core` (Apache-2.0) mit dem Chrome des CI-Runners, festgeschrieben in `tests/accessibility/package-lock.json`.
- **Backend:** keine Pflicht nach dem BFSG. Es kann aber für Betriebe relevant werden, deren Beschäftigte damit arbeiten (zu verifizieren). Ziel ist ein barrierefreies neues Backend in Phase C; das Ext-JS-Backend wird nur bei einfachen Korrekturen nachgebessert. Die Umsetzung im Kern ersetzt keine Prüfung durch die Betreiberin bzw. den Betreiber. Das ist keine Rechtsberatung.

## Phase C – Lizenzen und neues Backend · L–XL

**Entschieden:** Das Ext-JS-Backend wird durch ein neues Backend ersetzt, schrittweise und früh geplant.

- **Technik:** Vue 3, Vite und Vuetify (alle MIT), dazu eine neue, versionierte Admin-API. Editor: Tiptap (MIT) statt TinyMCE 3. Alle Dateien werden lokal ausgeliefert, ohne CDN. Quellen und Build-Skripte liegen im Repository. Node.js wird nur zum Bauen gebraucht (feste LTS-Version); das Release-Paket enthält die fertig gebauten Dateien, der Server braucht kein Node.js. npm-Abhängigkeiten sind per Lockfile festgeschrieben und werden wie die Composer-Pakete regelmäßig geprüft und in SBOM und Lizenznachweise aufgenommen.
- **Admin-API für alles, was das neue Backend kann** (entschieden am 13.12.2026, Stand: offen): Jede Funktion des neuen Backends ist auch über die Admin-API erreichbar; es gibt keine Funktion nur im Backend. Die Admin-API ist versioniert und dokumentiert. Eine Store-API für den Shop selbst ist davon getrennt (siehe Phase F und „Einkaufen über KI-Assistenten“).
- **Warum nicht Ext JS weiterführen:** Ext JS 4.1 bekommt keine Updates. Aktuelle Ext-JS-Versionen (8.x) bietet der Hersteller kommerziell an; eine GPL-Fassung ist nicht belegt.
- **Vorgehen:**
  1. **C0 Inventar:** erledigt, siehe [`BACKEND-INVENTAR.md`](./BACKEND-INVENTAR.md). 52 Apps mit rund 238 500 Zeilen JavaScript, 1 775 Erweiterungspunkte.
  2. **C1 Grundgerüst:** neues Backend unter eigenem Pfad, gleiche Anmeldung und Rechte, Admin-API. Architektur und Teilschritte C1a (Admin-API-Kern), C1b (Vue-Grundgerüst), C1c (Kompatibilitätsmodus) und C1d (Zugangsschlüssel für Anbindungen): [`BACKEND-ARCHITEKTUR.md`](./BACKEND-ARCHITEKTUR.md). Stand: in Arbeit seit 17.12.2026. Die Oberfläche des Plugin-Migrationstools (M1c) folgt als erstes Vue-Modul nach C2 (entschieden am 17.12.2026).
  3. **C2 Generische Bausteine:** Listen, Formulare, Plugin-Konfiguration und Freitextfelder werden automatisch dargestellt.
  4. **C3 Module in Wellen:**
     - Welle 1: Kunden, Bestellungen, Artikel (Reihenfolge entschieden am 17.12.2026; jedes Modul vollständig, Einzelheiten in [`BACKEND-ARCHITEKTUR.md`](./BACKEND-ARCHITEKTUR.md)). Stand Kunden: C3a1 bis C3a8 umgesetzt, zuletzt C3a8 „Als Kunde einloggen“ am 18.12.2026 (entschieden am 18.12.2026), warten auf den Test in den Dev-Shops. Stand Bestellungen (C3b): C3b1 bis C3b7 (Dokumente, Stapelverarbeitung, abgebrochene Bestellungen) in Arbeit seit 17.12.2026 bzw. 18.12.2026. Stand Artikel (C3c): Teilschritte C3c1 bis C3c12 festgelegt am 19.12.2026; C3c1 (Artikelübersicht mit Filtern, Suche, Spaltenauswahl und Löschen, Seite „Artikel (Vorschau)“, Endpunkte `/v1/articles…`) umgesetzt am 19.12.2026; C3c2 (Artikelseite mit Stammdaten, Hauptvariante, Freitextfeldern, Anlegen und Duplizieren) und C3c3 (Staffelpreise je Kundengruppe, Preishistorie nur lesend) umgesetzt am 19.12.2026; C3c4 (Kategorien mit Baum, Suche und SEO-Kategorie je Shop) und C3c5 (Bilder: Upload, Auswahl, Reihenfolge, Hauptbild, Alternativtext mit Hinweis, Regeln für Varianten) umgesetzt am 19.12.2026; C3c6 (Varianten: Konfigurator, Erzeugen in Schritten, Variantenliste, Hauptvariante, Löschen, Nummern, Stammdaten übernehmen, Duplizieren mit Varianten) umgesetzt am 19.12.2026; alle warten auf den Test in den Dev-Shops. Die übrigen Reiter (C3c7 ff.) im klassischen Modul.
     - Welle 2: Stammdaten und Einstellungen
     - Welle 3: Marketing, Inhalte, Auswertungen
     - zuletzt: Einkaufswelten
  5. **C4 Plugin-SDK:** Erweiterungspunkte für Plugins mit Dokumentation und Beispiel, dazu eine Build-Vorlage für eigene Komponenten in Backend und Storefront. Vorgesehene Lizenz der SDK-Pakete: MIT. Beispiele und Plugin-Vorlagen unter MIT-0 nach der Abgrenzungsregel für Codebeispiele (`CONTRIBUTING.md` Abschnitt 5.4a). Offen: Bestandsprüfung der vorhandenen Codebeispiele in der Dokumentation auf Shopware-Codefragmente; bis dahin bleiben sie ungekennzeichnet und unter der AGPL. Anforderungen aus Anbindungen an externe Systeme (siehe unten), die SDK und Admin-API abdecken sollen:
     - Ereignisse nach dem Speichern für Bestellung (inkl. Zahlungs-, Liefer- und Bestellstatus), Kunde, Artikel/Variante, Hersteller und Einstellungen, mit den IDs der Datensätze, auch bei Massenänderungen (Import, API), und mit einer Kennzeichnung eigener Schreibvorgänge eines Plugins gegen Rückschreib-Schleifen.
     - Lesen, Anlegen und Ändern der Stammdaten und Bestellungen über eine stabile PHP-API und die Admin-API; Statuswechsel über die Statusverwaltung statt direkter Feldänderung; Bestand je Variante setzen; Freitextfelder an Bestellung, Kunde und Artikel; Liste der verfügbaren Felder je Entität mit Typ (für frei konfigurierbare Zuordnungen); eigene Belegtypen und Belege an Bestellungen.
     - Hintergrundverarbeitung: zeitgesteuerte Aufgaben mit zur Laufzeit einstellbarem Intervall, eine Warteschlange im Kern, Sperren gegen parallele Läufe.
     - Eigene Admin-API-Routen eines Plugins mit Rechten (ansehen, verwalten), eingehende Webhooks mit gemeinsamem Geheimnis ohne Backend-Anmeldung, Konsolenbefehle.
     - Plugin-Konfiguration mit Passwortfeld, Textbereich, Auswahl von Kategorien, Verkaufskanälen und Benutzern (einfach und mehrfach), eigenen Schaltflächen und Werten je Verkaufskanal; eigene Tabellen per Migration mit Aufräumen bei der Deinstallation; Kern-Mailer, HTTP-Client und eigener Log-Kanal.
  6. **C5 Abschaltung des Ext-JS-Backends:** erst in einer eigenen Major-Version, nach einer Übergangszeit.
- **Kompatibilitätsmodus für Ext-JS-Plugins:**
  - Eigene Plugin-Module laufen im neuen Backend in einem eingebetteten Bereich mit der alten Ext-JS-Laufzeit weiter.
  - Für Plugins, die Kern-Module erweitern, bleibt die klassische Ansicht dieser Module befristet erreichbar.
  - Der Modus ist nur aktiv, wenn ein installiertes Plugin ihn braucht. Später soll er als eigenes, optionales Paket ausgelagert werden.
- **Mitgelieferte Plugins** (entschieden am 18.12.2026, Stand: in Arbeit seit 18.12.2026): Die Elasticsearch-Suche „HQ Enterprise Suche“ (bisher privates Shopware-5-Plugin der HQ GmbH) wird unter der nuevo5-Lizenz in `custom/project/HQGmbHEnterpriseSearch` mitgeliefert, kostenlos und erst nach Aktivierung im Plugin-Manager aktiv. Pflege im neuen Backend als erste Plugin-Seite (Zuordnung Ext-JS-Menüeintrag → Vue-Route, siehe [`BACKEND-ARCHITEKTUR.md`](./BACKEND-ARCHITEKTUR.md)); Endpunkte über den Plugin-Erweiterungspunkt der Admin-API. Jedes mitgelieferte Plugin muss das Plugin-Migrationstool ohne Fund bestehen (Test in der CI). Anleitung: [`handbuch/enterprise-suche.md`](./handbuch/enterprise-suche.md).
- **Lizenz von Backend-Erweiterungen:** Die Plugin-Erlaubnisse (AGPLv3 § 7: Zusatzerlaubnis der shopware AG in `license.txt`, nuevo5-Plugin-Erlaubnis in `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`) beziehen sich auf das AGPL-Programm, Ext JS steht unter GPL-3.0 ohne entsprechende Ausnahme. Wie weit die Erlaubnisse bei Ext-JS-basierten Backend-Modulen tragen, wird geklärt. Im neuen Backend mit SDK stellt sich die Frage nicht.
- **Eingebettete, gepatchte Bibliotheken** (Smarty, Zend Framework 1) werden in Phase D durch Composer-Pakete ersetzt.
- **Quellcodehinweis nach AGPLv3 § 13:** Ob zusätzlich ein Hinweis im Shop-Frontend nötig ist, wird geklärt.

## Phase F – Interaktive Storefront-Komponenten mit Vue · M–L

**Entschieden am 12.12.2026:** Die Storefront bleibt server-gerendert (Smarty 4), damit Suchmaschinen, Hosting mit reinem PHP, Themes und Plugins weiter funktionieren. Nur die interaktiven Teile, heute jQuery-Plugins, werden schrittweise zu Vue-3-Komponenten, die in die fertige Seite eingebunden werden.

- **Vor dem ersten Release:** Offcanvas-Warenkorb, Menü und Dialoge; Produktfilter mit Preisregler; Variantenauswahl und Mengenauswahl; Checkout-Schritte (Zahl- und Versandart, Adressen).
- **Danach:** Live-Suche, Slider, Merkzettel und weitere jQuery-Plugins. jQuery bleibt im ersten Release geladen (Ereignis-Brücke, alte Plugins) und entfällt erst in einer späteren Major-Version.
- **Barrierefreiheit:** Fokusführung, Escape, Tastaturbedienung und Ansagen für Screenreader stecken in den Komponenten. Die Pakete Dialoge, Bedienelemente und Statusmeldungen aus R5 werden direkt dort umgesetzt, nicht mehr in den jQuery-Plugins.
- **Technik:** dieselbe Toolchain wie das neue Backend (Vue 3, Vite), alle Dateien lokal ausgeliefert, ohne CDN. Die Seite bleibt ohne JavaScript lesbar; Bestellen setzt wie heute JavaScript voraus (zu verifizieren, ob ein Rückfall ohne JavaScript nötig ist).
- **Bauprinzip „Vue für das Verhalten, Smarty für den Inhalt“:** Die Komponenten übernehmen Dialog, Fokus, Escape, Tastatur und Ansagen. Der Inhalt bleibt server-gerendertes HTML aus den bisherigen Templates (z. B. `checkout/ajax_cart.tpl`) mit allen Smarty-Blöcken. Damit gilt für bestehende Plugins:
  - **Warenkorb-Logik in PHP** (`sBasket`, Events, Hooks, Rabatte, eigene Positionen): durch Vue nicht betroffen, nur durch den Stack-Umbau (Phase D).
  - **Template-Erweiterungen über Smarty-Blöcke:** wirken weiter.
  - **JavaScript gegen die jQuery-Plugins:** Eine Ereignis-Brücke veröffentlicht übergangsweise dieselben `$.publish`-Ereignisse mit denselben Namen (z. B. `plugin/swAddArticle/onAddArticle`, `plugin/swCollapseCart/onLoadCartFinished`, `plugin/swShippingPayment/onInputChanged`). Plugins, die ein Kern-Plugin mit `$.overridePlugin` ganz ersetzen, müssen angepasst werden.
  - **Checkout:** bleibt ein echtes Formular mit unveränderten Feldnamen und IDs, das an den Server abgeschickt wird. Vue verbessert nur Bedienung und Barrierefreiheit. Zahlungs-Plugins sind das größte Risiko; die verbreiteten werden vor dem Release im Checkout getestet (Auswahl noch festzulegen).
- **Themes und Plugins:** Smarty-Blöcke bleiben die Erweiterungspunkte. Für die Komponenten gibt es zusätzlich dokumentierte Erweiterungspunkte (Slots, Ereignisse). Der Plugin-Importer meldet Plugins, die ersetzte jQuery-Plugins überschreiben oder auf DOM-Stellen im Warenkorb und Checkout zugreifen.
- **Später, optional:** eine Headless-Storefront über eine Store-API als eigenes Projekt. Teile der Store-API kommen nach dem ersten Release in den Kern: lesend mit Stufe 2, Checkout mit Stufe 3 des Abschnitts „Einkaufen über KI-Assistenten“. Eine Headless-Storefront kann darauf aufbauen.
- **Node.js nur zum Bauen:** Vite braucht Node.js beim Entwickeln, in der CI und beim Erstellen des Release-Pakets. Das Paket enthält die fertig gebauten Dateien; der Shop-Server bleibt reines PHP, Betreiber brauchen kein Node.js. Theme-Anpassungen über Templates, LESS und Theme-Einstellungen laufen weiter über den PHP-Theme-Compiler. Node.js brauchen nur Entwickler, die Komponenten ändern, und Plugin-Anbieter mit eigenen Komponenten; sie liefern ihre Plugins fertig gebaut aus. Vue-Vorlagen erst im Browser zu übersetzen (ohne Build) ist nicht vorgesehen.
- **Plugin-Bruch:** für Plugins, die ersetzte jQuery-Plugins mit `$.overridePlugin` überschreiben oder sich auf deren DOM verlassen; im ersten Release zusammen mit den übrigen Brüchen.

## Plugin-Importer für Plugin-Anbieter

Werkzeug für Hersteller, um **ihre eigenen** Shopware-5-Plugins für nuevo5 zu prüfen und anzupassen, im PHP-Code ebenso wie in Templates, `plugin.xml` und Backend-Modulen.

- **Prüfen:** Bericht je Plugin, auch für die CI des Herstellers (Text, JSON, JUnit). Er erfasst PHP 8.3–8.5, geänderte Kern-Schnittstellen, das Plugin-Schema, Smarty, Ext-JS-Module und Abhängigkeiten mit Lizenz.
- **Anpassen:** automatische Umschreibungen nach festen Regeln (Rector), nachvollziehbar im Git-Arbeitsverzeichnis.
- **Testen:** fertige Testumgebung mit nuevo5 über alle unterstützten PHP-Versionen.
- Eigenes Paket, vorgesehene Lizenz MIT. Es entschlüsselt keinen Code und entfernt keine Lizenzprüfungen.
- **Gemeinsame Regel-Engine** (entschieden am 13.12.2026): Prüfen und Anpassen beruhen auf derselben Regel-Engine wie Umstiegs-Check, Plugin-Migrationstool und die Prüfung beim Upload in den nuevo5-Store (siehe Grundsatz, Plugin-Migrationstool); der Plugin-Importer ist eine dünne Oberfläche darauf.
- **Zeitplan:** Prüf-Modus und Testumgebung mit dem ersten Release, Anpassen danach, Regeln je Stufe der Phase D.

## nuevo5-Store

Ziel ist ein vollwertiger nuevo5-Store, in dem Plugin-Anbieter Plugins veröffentlichen, auch kostenpflichtige. **Entschieden am 13.12.2026:** Der Store ist zum ersten Release fertig, mit Verkauf kostenpflichtiger Plugins, denn Plugin-Anbieter machen mit, wenn sie damit Geld verdienen können. Die rechtlichen und steuerlichen Fragen des Verkaufs (Verträge mit Herstellern und Käufern, AGB, Umsatzsteuer, Zahlungsabwicklung) werden vor dem ersten Release geklärt; sie sind Voraussetzung für die Abnahme. Der Store-Server ist ein eigenes Projekt außerhalb dieses Repositorys und muss zum ersten Release fertig sein. Der Plugin-Store der shopware AG bleibt abgeschaltet.

E0 ist umgesetzt; E1 bis E4 gehören zum ersten Release.

- **E0 – Übergang:** Der Plugin-Manager zeigt nur die lokale Plugin-Verwaltung mit dem Hinweis „nuevo5-Store folgt bald“; Plugins werden als ZIP-Datei über „Plugin hochladen“ installiert. Store-, Konto- und Lizenzansichten der shopware AG sind ausgeblendet. *(umgesetzt, siehe [`CHANGELOG.md`](../CHANGELOG.md))*
- **E1 – Katalog** (erstes Release): signierter Plugin-Katalog auf einer Subdomain von nuevo5.de, gehostet in der EU, ohne CDN. Installation in dieser Stufe weiter per Upload.
- **E2 – Konsole und Composer** (erstes Release): Plugins aus dem Katalog per Konsole oder Composer prüfen und nach `custom/project` installieren, mit Prüfung der Signatur vor dem Entpacken.
- **E3 – Backend** (erstes Release): Plugin-Modul im neuen Backend (Phase C) mit lokaler Verwaltung, Katalog und Update-Hinweisen; Installation und Updates aus dem Plugin-Manager.
- **E4 – Lizenzen, Hersteller und Verkauf** (erstes Release, entschieden am 13.12.2026, Stand: offen): Der nuevo5-Store bekommt eine eigene Lizenzprüfung für Plugins, vergleichbar mit der von Shopware 5; sie liegt nicht im Kern, sondern in einem eigenen, optionalen Plugin (entschieden am 13.12.2026). Dazu kommen Hersteller-Portal und Verkauf kostenpflichtiger Plugins.
  - **Neutrale Erweiterungspunkte im Kern** (erstes Release): Ein Plugin kann dem Plugin-Manager eine Paketquelle liefern (Katalog, Installation, Updates), und ein Plugin kann Lizenzzustände anderer Plugins melden. Der Kern enthält selbst keine Lizenzprüfung und keine automatische Verbindung zu einem Store oder Dienstleister; einzige Ausnahme ist die vom Betreiber ausgelöste Einrichtung nach `CONTRIBUTING.md` Abschnitt 9. Der vorhandene Schalter für die Store-Anbindung bleibt; der Store der shopware AG bleibt abgeschaltet.
  - **Plugin „nuevo5-Store-Anbindung“** (erstes Release, optional, von Betreiberin bzw. Betreiber bewusst installiert): Anmeldung am nuevo5-Store, Katalog, Käufe, Installation und Updates aus dem Store sowie die Lizenzprüfung: signierte Lizenzen je Shop-Domain, offline prüfbar mit einem öffentlichen Schlüssel des Stores (Signaturverfahren z. B. Ed25519 über die PHP-Erweiterung sodium), Lizenzarten Kauf, Miete und Test. Hersteller kostenpflichtiger Plugins fragen die Lizenz über die dokumentierte Schnittstelle dieses Plugins ab. Ist der Store nicht erreichbar, läuft der Shop weiter; ein Plugin ohne gültige Lizenz schränkt nur seine eigenen Funktionen ein, nie Storefront oder Checkout. Einrichtung per Klick im Plugin-Manager (Download, Signaturprüfung, Installation); eine Verbindung entsteht erst nach dem Klick, der Eintrag lässt sich ausblenden (entschieden am 13.12.2026).
  - **Store-Server** (eigenes Projekt außerhalb dieses Repositorys, zum ersten Release fertig): Hersteller-Portal mit Hersteller-Konten, Plugin-Upload mit automatischer Prüfung (gemeinsame Regel-Engine von Umstiegs-Check, Plugin-Migrationstool und Plugin-Importer), Ausstellen der Lizenzen, Update-Auslieferung.
  - **Verkauf kostenpflichtiger Plugins** (erstes Release): Bezahlung, Rechnungen und Auszahlung an die Hersteller. Voraussetzung für die Abnahme ist die Klärung der rechtlichen und steuerlichen Fragen (siehe oben).
  - **Käufer und Themes** (entschieden am 13.12.2026): Der Store verkauft an Unternehmer. Themes werden als Plugin-Paket eingereicht.
  - **Dokumentation für Hersteller:** mit einem Beispiel zur Lizenzabfrage, mit Phase C4 (Plugin-SDK) bzw. mit dem Handbuch.
- **Update-Prüfung nur nach Zustimmung (Opt-in):** Ohne Zustimmung der Betreiberin oder des Betreibers fragt der Shop den Katalog nicht ab.

## Anbindungen an externe Systeme (Anbieter-Plugins)

Anbindungen an ERP- und Warenwirtschaftssysteme gehören nicht in den Kern. Sie kommen als eigenständige Plugins von Anbietern, mit eigener Lizenz und eigenem Repository, und bauen auf dem Plugin-SDK und der Admin-API auf (Phase C).

- **Odoo-Anbindung** (entschieden am 12.12.2026): Die HQ GmbH portiert ihre Odoo-Anbindung für Shopware 6 als nuevo5-Plugin: Kunden, Bestellungen, Artikel, Kategorien, Bestand, Preise, Versand und Status in beide Richtungen. Eigenes, separat lizenziertes Plugin, nicht Teil dieses Repositorys; die Lizenzfrage für Plugins zum AGPL-Kern wird vorher geprüft.
  - **Zeitpunkt:** nach dem ersten Release, gegen den modernisierten Stack mit Plugin-SDK und Admin-API. Ein Port auf den heutigen Stand würde mit dem ersten Release weitgehend hinfällig.
  - **Aufteilung:** Der Kern liefert die Schnittstellen (Anforderungen bei C4), Dokumentation und den Plugin-Importer; der Anbieter liefert Port, Odoo-Modul und Vertrieb.
- **Verhältnis zu Phase E:** Das ERP-Plugin aus Phase E bildet Shop-ERP-Funktionen im Shop selbst ab (Open Source); Anbindungen verbinden den Shop mit einem bestehenden externen System. Beide nutzen dieselben Kern-Schnittstellen.

## Import und Export von Artikeln (CSV, XLSX) – zum ersten Release

**Entschieden am 19.12.2026:** im Kern, zum ersten Release, umgesetzt nach dem Artikelmodul des neuen Backends (C3c). Stand: offen. Hintergrund: Shopware 5 brachte dafür kein Kernmodul mit, sondern das Plugin „Import/Export“ der shopware AG; dessen Menüeintrag ist in nuevo5 ausgeblendet. Umsteiger brauchen einen Ersatz, den sie selbst bedienen können.

- **Formate:** CSV (Trennzeichen, Zeichensatz und Dezimaltrennzeichen wählbar) und XLSX. Bibliothek für XLSX: PhpSpreadsheet (MIT, `phpoffice/phpspreadsheet`, freigegeben am 19.12.2026); Version, Lizenz und Abhängigkeiten werden bei der Aufnahme geprüft und in SBOM und `THIRD-PARTY-NOTICES` eingetragen.
- **Import und Update:** Abgleich über die Artikelnummer (Variante): vorhandene Artikel aktualisieren, neue anlegen; nur die zugeordneten Spalten werden geändert. Felder: Stammdaten, Beschreibungen, Preise je Kundengruppe mit Staffeln, Bestand, Lieferzeit, Hersteller, Kategorien, Eigenschaften, Freitextfelder, rechtliche Angaben (R2, R4); Varianten und Bilder (über URL oder Dateinamen in der Medienverwaltung) in einer zweiten Stufe.
- **Zuordnung:** Spalten der Datei den Feldern zuordnen, als Vorlage speichern; Vorlage mit Beispieldatei zum Herunterladen.
- **Testlauf:** Vorschau vor dem Schreiben (neu, geändert, unverändert, Fehler je Zeile mit Feld und Grund); geschrieben wird erst nach Bestätigung. Optional Sicherung der betroffenen Werte vor dem Import.
- **Export:** dieselben Felder im selben Format (Filter wie in der Artikelübersicht), damit Daten in einer Tabelle bearbeitet und wieder eingespielt werden können.
- **Technik:** Verarbeitung im Hintergrund mit Fortschritt (Warteschlange des Kerns, C4); Speichern über die Kern-Logik (Artikel-Ressource), damit Preisverlauf (R7), Cache, SEO-URLs, Ereignisse und Plugins greifen; Rechte für Import und Export getrennt; alles auch über die Admin-API und die Konsole.
- **Sicherheit:** Dateigröße und Zeilenzahl begrenzt, keine Formeln ausgewertet, Schutz gegen Formel-Injection beim Export (Zellen, die mit `=`, `+`, `-`, `@` beginnen), Dateien außerhalb des Web-Verzeichnisses und nach Abschluss gelöscht.
- **Später:** Kunden, Bestellungen (Export), Kategorien und Hersteller nach demselben Muster.

## DATEV-Export – zum ersten Release

**Entschieden am 19.12.2026:** im Kern statt im ERP-Plugin (Phase E), zum ersten Release, als abschaltbare Funktion (Standard aus), umgesetzt nach dem Artikelmodul des neuen Backends (C3c). Stand: offen.

- **Inhalt:** Rechnungen, Gutschriften und Stornorechnungen eines Zeitraums als Buchungsstapel im DATEV-Format (CSV, Format „EXTF“) zum Import in DATEV bzw. für die Steuerberatung; optional die Beleg-PDFs (Belegbilder) und Debitoren-Stammdaten.
- **Einstellungen:** Berater- und Mandantennummer, Wirtschaftsjahresbeginn, Sachkontenlänge, Kontenrahmen (SKR 03/04), Erlöskonten je Steuersatz und Land (Inland, EU, Drittland, Reverse Charge, innergemeinschaftliche Lieferung), Debitoren je Kunde oder Sammeldebitor.
- **Format:** Aufbau, Pflichtfelder und Versionen werden aus der offiziellen Formatbeschreibung von DATEV übernommen und vor der Umsetzung geprüft (**zu verifizieren**: aktuelle Version des Formats, Zugang zur Beschreibung, Bedingungen für Belegbilder). Die Prüfung erfolgt mit Beispieldaten in der CI, soweit ohne DATEV-Software möglich.
- **Vorschau und Festschreibung** (entschieden am 19.12.2026): Vor dem Export zeigt eine Vorschau alle Buchungen des Zeitraums mit Konto, Gegenkonto, Steuerschlüssel und Betrag, dazu Summen je Konto und Steuersatz sowie Warnungen (fehlende Kontenzuordnung, Belege ohne Nummer, Lücken in den Nummernkreisen). Ein Probeexport ist jederzeit möglich und wird als solcher gekennzeichnet. Der **endgültige Export** schreibt fest: Der Zeitraum wird im Shop gesperrt (keine neuen Belege mit Datum darin, keine Änderung oder Löschung der enthaltenen Belege; Korrekturen nur über neue Belege wie Gutschrift oder Stornorechnung im offenen Zeitraum), die Datei setzt das Festschreibungskennzeichen des DATEV-Formats, und Zeitpunkt, Benutzer, Zeitraum und Prüfsumme der Datei werden protokolliert. **Nachträgliche Exporte** enthalten nur noch, was seit dem letzten endgültigen Export hinzugekommen ist, z. B. Stornorechnungen und Gutschriften nach einer Rücksendung; jeder Beleg wird genau einmal endgültig exportiert (Kennzeichen und Exportnummer am Beleg), bereits exportierte Belege erscheinen in der Vorschau nur zur Information. Aufheben der Sperre nur mit eigenem Recht und Protokolleintrag; Umsetzung und Wortlaut des Kennzeichens nach der Formatbeschreibung (**zu verifizieren**), Bezug zu den GoBD (Unveränderbarkeit) mit der Steuerberatung abzustimmen.
- **Zusammenhang:** gleiche Beleg- und Steuerlogik wie die E-Rechnung (R3), Bestellungen mit Belegen werden nicht gelöscht (C3b1); Export wiederholbar, bereits exportierte Zeiträume werden angezeigt.
- **Grenzen:** keine Finanzbuchhaltung im Shop, keine direkte Übertragung an DATEV (Schnittstelle frühestens später, eigene Entscheidung); Zahlungen und Verrechnung mit Zahlungsanbietern sind nicht Teil der ersten Stufe. Das ist keine Steuerberatung; die Kontenzuordnung legt die Betreiberin bzw. der Betreiber mit der Steuerberatung fest.

## Regel-Engine – Konzept

**Entschieden am 19.12.2026:** als Konzept aufgenommen; Umsetzung und Zeitpunkt werden gesondert entschieden. Stand: offen.

**Ziel:** ein gemeinsamer Baustein für Bedingungen („gilt, wenn …“), der im Kern und von Plugins wiederverwendet wird, statt mehrerer getrennter Systeme mit eigenen Editoren. Regelbasierte Bedingungen, wie sie in aktuellen Shopsystemen verbreitet sind; eigene Umsetzung.

**Heute im Kern (aus Shopware 5), jeweils mit eigener Logik und eigenem Editor:**

- Risikomanagement der Zahlungsarten (`s_core_rulesets`)
- Versandarten und Versandkosten mit festen Bedingungen und freiem SQL (`s_premium_dispatch`, Spalten `bind_sql` und `calculation_sql`)
- Customer Streams und Product Streams (`s_customer_streams`, `s_product_streams`)
- Gutscheine und Rabatte (`s_emarketing_vouchers`, Kundengruppenrabatte, Preisgruppen)

**Bausteine:**

- **Bedingungen** mit Typ und Parametern, kombinierbar mit UND/ODER und Gruppen: Kundengruppe, Customer Stream, Shop, Währung, Sprache, Land der Rechnungs- und Lieferadresse, Firmenkunde, Warenkorbwert, Menge, Gewicht, Artikel/Hersteller/Kategorie/Product Stream im Warenkorb, Zahlungs- und Versandart, Datum und Uhrzeit, Wochentag, Erstbestellung.
- **Regeln** mit Namen und Beschreibung, im neuen Backend gepflegt, mit Anzeige, wo sie verwendet werden, und Test gegen einen Beispielwarenkorb bzw. Kunden.
- **Admin-API und Plugin-SDK:** Regeln lesen, anlegen und prüfen; Plugins registrieren eigene Bedingungstypen (C4).
- **Kein freies SQL** in Regeln; neue Bedingungen nur als Code (Sicherheit, Prüfbarkeit).

**Einsatz in Stufen** (jeweils ohne Umbau der bestehenden Daten; der Umstieg von Shopware 5 bleibt selbst durchführbar):

1. Verfügbarkeit von Zahlungs- und Versandarten, als Alternative zum Risikomanagement und zu `bind_sql`; die bisherigen Einstellungen bleiben gültig.
2. Aktionen und Gutscheine (Bedingungen für Rabatte, Versandkostenfrei).
3. Weitere Stellen: Sichtbarkeit von Einkaufswelten und Inhalten, Bedingungen in Abläufen (Mails, Statuswechsel).
4. **Preise** als „Preislisten mit Regel“ (Staffeln, Zeitraum, Währung, Verkaufskanal) zusätzlich zu den Preisen je Kundengruppe. Erst in einer Major-Version (D6), weil Preisberechnung, Elasticsearch-Index, Exporte, REST-API und Plugins, die `s_articles_prices` lesen, betroffen sind. Vorher wird die Leistung in Listing und Suche mit realistischen Datenmengen gemessen; regelabhängige Preise müssen dort vorab berechnet werden.

**Abgrenzung:** C3c3 (Preise im neuen Backend) bleibt beim bisherigen Modell (Preise je Kundengruppe mit Staffeln, Preisgruppen). Die Oberfläche der Regeln entsteht im neuen Backend, frühestens nach Welle 1 (C3).

**Zeitpunkt** (entschieden am 19.12.2026): Stufen 1 und 2 nach dem ersten Release, in einem späteren Release; Stufe 4 in einer Major-Version.

**Offen:** Datenmodell und Auswertung (im Kern zur Laufzeit oder vorab berechnet); Übernahme bestehender Risikoregeln in Regeln.

## Phase D – Modernisierung des Stacks

| Stufe | Inhalt | Größe | Plugin-Bruch | Stand |
|---|---|---|---|---|
| D1 | Doctrine ORM 3 / DBAL 4, über ORM 2.20 als Brücke; D1a: DBAL 2.13 → 3.10 und ORM 2.15 → 2.20 (Brücke, Plugin-Änderungen in `docs/handbuch/STICHPUNKTE.md`), D1b: ORM 3 / DBAL 4 | L | hoch | ✓ erledigt am 13.12.2026 |
| D2 | Symfony 4.4 → 5.4 → 6.4 → **7.4 LTS** (Bugfixes bis 11/2028, Sicherheit bis 11/2029), ausdrücklich auch `recovery/common` für Installer und Updater (eigene `composer.json`, u. a. `symfony/console` und `symfony/finder` 4.4) | L | mittel | ✓ erledigt am 13.12.2026 |
| D3 | Smarty 3.1 → 4.6 (Composer statt eingebetteter Kopie, LGPL-3.0) | L | mittel | ✓ erledigt am 13.12.2026 |
| D4 | Zend Framework 1 → `shardj/zf1-future` (BSD-3-Clause), danach schrittweise Ablösung; D4a: Ersatz der eingebetteten Kopie durch zf1-future (✓ erledigt am 14.12.2026), schrittweise Ablösung offen | M / XL | gering / hoch | offen |
| D5 | Monolog 3, Flysystem 3, Elasticsearch-Client (mit `react/promise` 3 statt 2, kommt über `ezimuel/ringphp`), less.php, PHPUnit; Teilschritte nach Risiko: D5a `wikimedia/less.php` 5, D5b `react/promise` 3 (Elasticsearch-Client bleibt 7.17), D5c Monolog 3 mit `psr/log` 2, D5d Flysystem 3 mit den Adaptern für S3 und Google Cloud Storage, D5e PHPUnit 12 (nur Entwicklung), D5f `google/auth` mit `firebase/php-jwt` 7 (Sicherheitshinweis, baut auf D5c auf) | M | gering–mittel | ✓ erledigt am 14.12.2026 |
| D6 | Große Brüche: Smarty 5, Ablösung von Zend_Db, Abschaltung des Ext-JS-Backends | XL | hoch, eigene Major-Version | offen |

D1 bis D5 (D4 in der ersten Stufe) gehören zum ersten Release, D6 folgt in einer späteren Major-Version. D1 und D2 können je nach Sicherheitslage getauscht werden. Zwischenstände (Symfony 5.4 und 6.4, Doctrine ORM 2.20) sind Zwischenschritte ohne eigenes Release.

**Stand D2:** D2a (Symfony 4.4 → 5.4 LTS, auch `recovery/common`, mit `aws/aws-sdk-php` 3.413) in Arbeit seit 13.12.2026; Brücken im Kern für `Container::set()` mit Nicht-Objekten und den Controller-Tag, Änderungen für Plugins in `docs/handbuch/STICHPUNKTE.md` („Symfony 5.4: Änderungen für Plugins“). Für D2b (6.4) vorgemerkt: native Rückgabetypen in Unterklassen von Symfony-Klassen gebündelt ergänzen (Konsolenbefehle, `RequestHttp`, `AppCache`, HTTP-Cache-Store, Container), `Container::get(): ?object` gegenüber Ressourcen wie `sessionid` lösen, `LegacyPhpDumper` auf den aktuellen `PhpDumper` umstellen, Validator-Annotationen vor 7.x auf Attribute umstellen. D2c: 7.4 LTS.

**Abnahme der Phase D** (entschieden am 13.12.2026): Updater, Installer und Konsole geben auf PHP 8.3 bis 8.5 keine Deprecation-Meldungen mehr aus, auch nicht aus Fremdpaketen unter `vendor/` und `recovery/common/vendor/`.

**`psr/http-message` 2.0** (erstes Release, entschieden am 17.12.2026, Stand: umgesetzt am 18.12.2026; `composer.json` und `composer.lock` auf 2.0, Regel `psr7-return-types` im Plugin-Migrationstool (meldet, Umbau noch offen)): Wechsel von 1.1 auf 2.0 als eigener kleiner Schritt nach C1a. Version 2.0 ergänzt an allen Methoden der PSR-7-Interfaces Rückgabetypen (z. B. `getBody(): StreamInterface`). Betroffen ist nur Code, der diese Interfaces selbst implementiert (eigene Request-, Response-, Stream- oder URI-Klassen); Code, der sie nur aufruft, läuft unverändert. Stand 17.12.2026 implementiert der Kern keines dieser Interfaces, und alle Abhängigkeiten, die `psr/http-message` verlangen, erlauben bereits 2.0. Eine Brücke für beide Versionen gibt es technisch nicht (pro Interface-Name nur eine Definition). Klassen, die die Rückgabetypen von 2.0 schon deklarieren, laufen aber auch mit 1.1. Das Plugin-Migrationstool bekommt dafür eine Regel mit Umbau, die in Plugins die fehlenden Rückgabetypen ergänzt; angepasste Plugins laufen dann mit beiden Versionen. Sicherheitsupdates bis dahin halten `psr/http-message` bewusst auf 1.1.

**Smarty 5** (nach dem ersten Release, entschieden am 13.12.2026, Stand: offen): Wechsel von Smarty 4 auf 5 als Teil von D6, geplant zusammen mit der weiteren Erneuerung der Storefront (R5/F). Smarty 4 erhält weiterhin Sicherheitsupdates (laut Sicherheitsrichtlinie des Smarty-Projekts wird jeweils die neueste Minor-Version von Smarty 4 und 5 unterstützt, Stand 13.12.2026). Für Plugins und Themes bringt der Wechsel Brüche: Namespaces `\Smarty\…` (z. B. `\Smarty\Smarty`), in Vorlagen nur noch registrierte PHP-Funktionen, entfernte Tags wie `{block_parent}` und `{block_child}` (Ersatz `{$smarty.block.parent}` bzw. `{$smarty.block.child}`), `{insert}` und `{make_nocache}`, geänderte Plugin-Schnittstelle (u. a. kein `plugins_dir` mehr, neue Erweiterungen). Das Plugin-Migrationstool bekommt dafür Regeln (gemeinsame Regel-Engine); häufig genutzte PHP-Funktionen registriert der Kern zentral.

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

## Einkaufen über KI-Assistenten – nach dem ersten Release

**Entschieden am 13.12.2026:** Shops mit nuevo5 sollen von KI-Assistenten gefunden, abgefragt und später auch für Bestellungen genutzt werden können. Gemeint sind Assistenten, die im Auftrag von Kundinnen und Kunden Produkte suchen, vergleichen und bestellen. Der gesamte Abschnitt, auch Stufe 1, folgt **nach dem ersten Release**.

Stand Dezember 2026: Mehrere offene Protokolle für den Einkauf über Assistenten konkurrieren und ändern sich schnell. Ein Kauf direkt im Assistenten ist für Shops in Deutschland und der EU bisher praktisch nicht verfügbar; heute wirkt vor allem, gefunden zu werden.

- **Kern protokollneutral:** Der Kern liefert die Bausteine, die jedes Protokoll braucht: saubere Produktdaten, strukturierte Daten, Feeds zum Abruf und eine Store-API. Anbindungen an einzelne Protokolle (z. B. MCP, UCP) und Zahlungsadapter kommen als Plugins, damit Kern-Releases nicht an den Takt der Protokolle gebunden sind.
- **Keine Verbindung nach außen ohne Einschalten:** Ausgehende Aufrufe (Webhooks, Übertragung von Feeds, Abruf von Schlüsseln) sind standardmäßig aus. Feeds stellt der Shop nur zum Abruf bereit.

| Stufe | Inhalt | Kern / Plugin | Größe | Stand |
|---|---|---|---|---|
| 1 Vorhandenes modernisieren | Shopware 5 bringt schon schema.org-Microdata (u. a. `Product`, `Offer`, `Brand`, `BreadcrumbList`) und Produktexporte mit; die Google-Vorlagen wurden am 13.12.2026 korrigiert (siehe [`CHANGELOG.md`](../CHANGELOG.md)). Ausbau: strukturierte Daten als verknüpfter JSON-LD-Graph (`@graph`) auf Produktseiten mit `Product`/`ProductGroup` für Varianten, `Offer` (Preis, Verfügbarkeit, GTIN, Marke), Versand (`OfferShippingDetails`) und Rückgabe (`MerchantReturnPolicy`); Feed-Vorlage für KI-Assistenten auf Basis der Produktexporte; Pflichtfelder im Backend für GTIN, Marke, Rückgabebedingungen und Kundenservice-Kontakt, Prüfung „Preis im Feed = Preis auf der Seite“; Hinweise in der Dokumentation, damit Bot-Schutz signierte Agenten nicht aussperrt | Kern | S–M | offen |
| 2 Abfragbar | Lesende Store-API im Kern: Katalogsuche, Produktdetails, Verfügbarkeit, Versandkosten, Angaben zu Rückgabe, AGB und Datenschutz, ohne Anmeldung. Anbindung über MCP oder UCP als Plugin auf dieser API | Kern (API), Plugin (Protokolle) | M | offen |
| 3 Bestellbar | Im Kern, standardmäßig aus: Checkout-API (Preise, Steuern und Versand serverseitig berechnet, Gastbestellung, Schutz gegen doppelte Bestellungen) und signierte Webhooks für Bestellereignisse. Protokoll- und Zahlungsadapter als Plugins, erst wenn der Kauf über Assistenten in Deutschland bzw. der EU verfügbar ist | Kern (aus), Plugins | L | offen |

- **Anforderungen an Plugins, die Bestellungen über Assistenten annehmen:**
  - Pflichtinformationen und Widerrufsbelehrung erreichen die Kundin bzw. den Kunden.
  - Bestellungen über Assistenten sind als solche gekennzeichnet.
  - Vor der Bestellung gibt es einen Bestätigungsschritt.
  - Übertragen werden nur die Daten, die für die Bestellung nötig sind.
- **Sicherheit:** Neue öffentliche Endpunkte (Store-API, Plugin-Endpunkte) bekommen Begrenzungen der Anfragen; Zahlungsdaten bleiben beim Zahlungsanbieter (nur Tokens im Shop); Produkttexte können Anweisungen an Assistenten enthalten (Prompt-Injection) und werden bei der Umsetzung berücksichtigt.
- **Hinweis:** Ob und wie der Verkauf über KI-Assistenten für ihren Shop zulässig ist, klären Betreiberinnen und Betreiber selbst. Das ist keine Rechtsberatung.

## Phase E – ERP-Plugin (Open Source)

- Natives nuevo5-Plugin mit Shop-ERP-Funktionen:
  1. Lager und Bestand
  2. Einkauf und Wareneingang
  3. Kommissionierung und Versandvorbereitung
  4. Retouren
  5. Rechnungen und E-Rechnung
  6. DATEV-Export: in den Kern verlegt (entschieden am 19.12.2026, siehe „DATEV-Export“); das ERP-Plugin nutzt ihn und ergänzt eigene Buchungen (z. B. Wareneingang)
  7. Inventur
- Keine Finanzbuchhaltung.
- Gleicher Stack wie der Kern, eigenes Repository, keine Verbindung nach außen. Versandetiketten nur als optionale Erweiterung.
- **Start** nach den Kern-Updates, dem Plugin-Importer, dem neuen Backend mit SDK und den ersten Stufen der KI-Integration.

## Support für Releases

Ab dem ersten Release gilt die Support-Regel in [`SECURITY.md`](../SECURITY.md), Abschnitt 2. Kurz:

- Gepflegt werden höchstens zwei Linien: die neueste Minor-Version der aktuellen Major-Version (Fehlerbehebungen und Sicherheit) und die neueste Minor-Version der vorigen Major-Version (nur Sicherheit, 12 Monate nach Erscheinen der neuen Major-Version).
- PHP-Versionen richten sich nach den Terminen des PHP-Projekts. Für Release 1 bedeutet das (bei späterem Release-Termin wird die Liste angepasst):

| PHP | Sicherheitsupdates des PHP-Projekts bis | Release 1 |
|---|---|---|
| 8.3 | 31.12.2027 | unterstützt |
| 8.4 | 31.12.2028 | unterstützt |
| 8.5 | 31.12.2029 | unterstützt |
| 8.6 (erschienen am 19.11.2026) | 31.12.2030 | experimentell; offiziell, sobald die CI grün ist |

Termine laut php.net, gelesen am 11.12.2026.

## Laufend

- Wöchentlich `composer audit` und Blick auf die Dependabot-Warnungen; Sicherheits-Patches innerhalb der Hauptversion werden unabhängig von den Phasen eingespielt, gebündelt in eigenen PRs.
- Schwachstellenprozess nach [`SECURITY.md`](../SECURITY.md).
- Plugin-Schnittstellen bleiben so weit wie möglich unverändert. Wo der Kern selbst etwas umbenennt oder ersetzt, leiten Brücken die alten Aufrufe weiter (Namespace-Brücke, Ereignis-Brücke für jQuery-Plugins, Kompatibilitätsmodus für Ext-JS-Plugins). Brüche aus den Bibliotheken selbst (Symfony 7.4, Doctrine ORM 3 / DBAL 4, Smarty 4) lassen sich nicht vollständig überbrücken: Sie werden angekündigt, im ersten Release gebündelt und vom Plugin-Migrationstool abgedeckt. Weitere Brüche (D6) folgen gebündelt in einer späteren Major-Version.

---

## English summary

- **Phase A:** green CI; known dependency vulnerabilities documented in SECURITY.md; before the package upgrades, all vulnerabilities that have a fix within the major version already in use are closed in a separate change without plugin break (PHP packages, npm build tools for the themes, development tools); the rest stays documented in SECURITY.md and is fixed in Phase B or D.
- **Principle (decided 12.12.2026):** every nuevo5 version must offer a simple migration from Shopware 5.7 that shop operators can carry out themselves, without an agency or programming skills: same database (no data transfer), pre-check report on system, plugins and themes, backup first with a documented way back, wizard in the browser and console command, post-check, plain-language guide. Each release is tested with a migration from a Shopware 5.7.20 shop before publication.
- **Migration check and guide (done 13.12.2026):** PHP 8.3 stays the minimum version (decided 13.12.2026). As Shopware 5.7.20 officially runs up to PHP 8.2 and nuevo5 from 8.3, software and PHP version are switched in one step; a read-only, single-file check for the existing shop (`tools/umstiegs-check/`, PHP 7.4–8.5, command line only, no network access) makes this step verifiable beforehand, together with a step-by-step guide including backup and way back (`docs/handbuch/umstieg-von-shopware-5.md`). Both are part of the first release.
- **Plugin migration tool (open, next step after the check; decided 13.12.2026: developed in parallel, ready for and part of the first release):** the framework comes early and each stack step ships its rules (D1 Doctrine, D2 Symfony, D3 Smarty 4, F jQuery replacement). It adapts plugins to PHP 8.3–8.5 and to nuevo5 changes using Rector with nuevo5 rules, based on the findings of the check; works on a copy in the operator's own shop or computer only, shows a diff and writes only after confirmation, transfers nothing to the nuevo5 project or third parties. Interface (decided 14.12.2026, changed 17.12.2026): part of the core, switched off by default and switched on in a test environment in `config.php` (instead of a separate plugin "Plugin-Migration"; `nikic/php-parser` becomes a runtime dependency), plus console commands; the operator installs nuevo5 in a test environment, uploads the Shopware 5 plugin ZIP on the page "Plugin anpassen" of the new backend, reviews findings and diffs, installs and tests the adapted plugin there (never overwriting an existing plugin) and can download it as a ZIP; administrators only, uploaded code is only read until an administrator installs the adapted copy in the test shop; background processing of large plugins is still open (decided 17.12.2026: via a queue in the core); guide: `docs/handbuch/plugin-anpassen.md`. Offered for open-source plugins; if a plugin has a different licence or no recognisable licence, the tool asks whether the vendor or licensor has agreed in writing to the adaptation to PHP 8.x and to the use in nuevo5, and aborts without confirmation; it also shows a request template for the vendor to copy (it sends nothing) (an unknown licence does not count as open source). Encoded plugins are not changed; licence and copyright notices stay unchanged. The tool is tested on third-party plugins with a clear open-source licence; their code is not copied into the repository (only references to a fixed revision) and adapted versions are not distributed; the measure is the share of plugins that can be installed and activated without manual work after the adaptation.
- **Payment plugins (first release, decided 13.12.2026, open):** widely used payment plugins for Shopware 5 under free licences (e.g. MIT, Apache-2.0) are the first test cases of the plugin migration tool. First it is checked whether the most widely used payment plugin runs unchanged on nuevo5; where it does not, rules of the migration tool or an adaptation provide the way. Further maintained payment plugins under a free licence follow. The goal is that the vendors maintain official nuevo5 versions themselves. Payment plugins stay separate plugins outside the core (`CONTRIBUTING.md` section 9).
- **Licence display in the migration check (open):** for known plugins of shopware AG the check shows whether they are open source, based on a small verified list in the repository (plugin name, licence, source, date checked); for other plugins it reads the licence from `plugin.xml`, `composer.json` and the plugin licence file. The list is only an aid; the licence in the plugin itself is authoritative.
- **Licences of existing plugins (decided 13.12.2026):** licence data of existing plugins (`s_core_licenses`, the Shopware 5 licence mechanism) stays unchanged during the migration; connecting to the store of shopware AG remains the operator's decision (`store.enabled`, off by default); nuevo5 does not bypass, replace or emulate any licence check of plugins from the store of shopware AG; the nuevo5 store's own licence check lives in the optional plugin "nuevo5 store connection", not in the core, and is separate from this.
- **Extending the migration check (open, S):** leftovers of encrypted plugins (no longer supported by Shopware since 5.5) are reported as legacy with the advice to remove them or get a current version from the vendor; entries in `s_core_licenses` become a plain notice that the licences are kept and the local licence mechanism keeps working.
- **First release (decided 12.12.2026):** ships only with the modernised stack and the new backend: PHP 8.3–8.5, Doctrine ORM 3 / DBAL 4 (decided 13.12.2026, as Doctrine ORM 2 and DBAL 3 have been on "life support" since 7 November 2026: security and PHP compatibility fixes only), Symfony 7.4 LTS, Smarty 4 and further libraries, storefront accessibility (after the Smarty update), and the new Vue backend with admin API and plugin SDK. The nuevo5 store, with the optional plugin "nuevo5 store connection" (licence check) and the sale of paid plugins, is also part of it (decided 13.12.2026, see nuevo5 store). Intermediate steps (Symfony 5.4 and 6.4, Doctrine ORM 2.20 as a bridge) are intermediate steps without a release of their own. Plugins break; the plugin migration tool, the plugin importer and the compatibility mode help with the transition.
- **Phase B (done 13.12.2026):** PHP 8.3–8.5 (8.6 experimental), dependencies updated within their major versions; no intended plugin break; no separate release. Test suite and reference test set are required in the CI on PHP 8.3, 8.4 and 8.5. The test suite starts via `tests/phpunit.php`, which keeps deprecations raised while third-party files under `vendor/` are loaded off the test output (they are still logged and reported); deprecations in the project's own code stay visible.
- **Phase R (priority, parallel to B):** legal requirements for online shops added since the end of Shopware 5 support (withdrawal button, e-invoicing, GPSR, accessibility, 30-day lowest price, review authenticity), as optional core features. Not legal advice.
- **Phase F (decided 12.12.2026):** the storefront stays server-rendered (Smarty 4); interactive parts (off-canvas cart, menus, dialogs, filters, variant and quantity selection, checkout steps) become Vue 3 components before the first release, the rest later. Principle: Vue for behaviour, Smarty for content, so Smarty-block extensions and PHP cart logic keep working; an event bridge keeps the old `$.publish` events; the checkout stays a real form; jQuery stays loaded until a later major version. Node.js is only needed to build; release packages contain built files and shops need PHP only. Accessibility for these parts is built into the components. Optional headless storefront later as a separate project.
- **Accessibility before the first release (after the Smarty update):** storefront and checkout to WCAG 2.1 AA (keyboard and visible focus, contrast and 200 % zoom, alt texts and labels, accessible form errors), accessible PDF documents (PDF/UA, library to be verified) and a template accessibility statement. The backend is not required by law but may matter for employers; target is the new backend (Phase C). Decided 13.12.2026 (open): an automated WCAG 2.1 A/AA test of the reference test shop storefront (e.g. axe-core via a headless browser; home, category with filter, product with variants, search, cart, checkout, login/registration, contact form); stage 1 as a CI report, stage 2 required in the CI result and the release checklist once R5 is done; manual checks with keyboard, screen reader and 200 % zoom before each release. The tools are used in development and CI only; adding them to the CI is a separate later step.
- **Phase C:**
  - New backend with Vue 3, Vite and Vuetify (MIT) and a new admin API, replacing Ext JS 4.1 module by module (wave 1, decided 17.12.2026: customers, orders, articles, each module complete before the next). The inventory is in `BACKEND-INVENTAR.md`.
  - Decided 13.12.2026 (open): the admin API covers everything the new backend can do (no backend-only features), versioned and documented.
  - A compatibility mode keeps Ext JS plugin modules running during the transition.
  - Tiptap replaces TinyMCE 3.
- **Smarty 5 (after the first release, decided 13.12.2026, open):** switch from Smarty 4 to 5 as part of D6, planned together with the further renewal of the storefront (R5/F). Smarty 4 keeps receiving security updates (the Smarty project's security policy supports the latest minor versions of Smarty 4 and 5, as of 13.12.2026). Breaks for plugins and themes: `\Smarty\…` namespaces, only registered PHP functions in templates, removed tags such as `{block_parent}` and `{block_child}` (replaced by `{$smarty.block.parent}` and `{$smarty.block.child}`), `{insert}` and `{make_nocache}`, changed plugin interface; the plugin migration tool gets rules for this (shared rule engine), and the core registers frequently used PHP functions centrally.
- **Phase D:** modernise the stack: Doctrine ORM 3 / DBAL 4 (via ORM 2.20), Symfony 7.4 LTS, Smarty, Zend Framework 1 and other libraries. D1–D5 are part of the first release; D6 (major breaks: Smarty 5, replacing Zend_Db, switching off the Ext JS backend) follows later. D2 explicitly includes `recovery/common` (own `composer.json`, e.g. `symfony/console` and `symfony/finder` 4.4); step D2a (Symfony 5.4 LTS) in progress since 13.12.2026; D5 includes `react/promise` 3 (pulled in by the Elasticsearch client via `ezimuel/ringphp`). Acceptance of Phase D (decided 13.12.2026): updater, installer and console emit no deprecations on PHP 8.3–8.5. In D6 the core moves from the `Shopware\` to the `Nuevo5\` namespace with a compatibility bridge for the old names (as Zend Framework → Laminas); headers and cookies get nuevo5 names with a transition period. Event names, Smarty blocks and snippet namespaces stay.
- **Integrations with external systems (vendor plugins):** ERP connectors are not part of the core; they are separate plugins with their own licence and repository, built on the plugin SDK and admin API. Decided 12.12.2026: HQ GmbH ports its Odoo connector to nuevo5 after the first release (licence question for plugins checked first). Requirements for the SDK (events after save with IDs and loop protection, state transitions, stock, custom fields, field introspection, queue, runtime-configurable scheduled tasks, plugin routes with ACL, webhooks, extended config field types) are listed under C4.
- **Plugin importer for plugin vendors:** check, migrate and test their own plugins for nuevo5.
- **Shared rule engine and Rector (decided 13.12.2026):** the migration check, the plugin migration tool, the plugin importer and the check on upload to the nuevo5 store share one rule engine, a separate package with rules and detection; each rule can "report only" and, where possible, "rewrite"; the tools are thin interfaces on top of it. Each stack step (D1 Doctrine, D2 Symfony, D3 Smarty 4, F jQuery replacement) ships its rules once into this package. Changed 17.12.2026: no Rector for now; the tool rewrites with its own fixers on `nikic/php-parser`, and Rector is only added, as a separate step with a licence check, if a rule really needs it.
- **nuevo5 store (decided 13.12.2026: complete for the first release, including the sale of paid plugins):** transition with a notice in the plugin manager and ZIP upload (E0, done). Part of the first release: signed plugin catalogue on an EU-hosted subdomain of nuevo5.de without CDN (E1); check and install via console/Composer into `custom/project` (E2); plugin module in the new backend with installation and updates from the plugin manager (E3); E4 (decided 13.12.2026): neutral extension points in the core: a plugin can provide a package source to the plugin manager (catalogue, installation, updates) and a plugin can report licence states of other plugins; the core itself contains no licence check and no automatic connection to a store or service provider; the only exception is the set-up triggered by the operator under CONTRIBUTING.md section 9; the existing store switch stays and the store of shopware AG stays switched off. The optional plugin "nuevo5 store connection", deliberately installed by the operator, is set up with one click in the plugin manager (download, signature check, installation; no connection before the click, the entry can be hidden; decided 13.12.2026) and provides sign-in to the nuevo5 store, catalogue, purchases, installation and updates from the store and the licence check: signed licences per shop domain, verifiable offline (e.g. Ed25519 via sodium), licence types purchase, rental and trial; vendors of paid plugins query the licence through the documented interface of this plugin. If the store cannot be reached the shop keeps running; a plugin without a valid licence only restricts its own functions, never storefront or checkout. The store sells to businesses; themes are submitted as plugin packages. The store server (vendor portal with vendor accounts, plugin upload with automatic checks using the shared rule engine, issuing licences, delivering updates) is a separate project outside this repository and must be ready for the first release. Sale of paid plugins with payment, invoices and payouts to vendors. The legal and tax questions of the sale (contracts with vendors and buyers, terms and conditions, VAT, payment processing) are settled before the first release and are a precondition for its acceptance. Vendor documentation with a licence query example comes with C4 (plugin SDK) or the handbook. Update checks only after opt-in.
- **Phase K:** provider-neutral AI interface in the core, off by default, no outbound connection; providers as opt-in plugins, local models preferred.
- **Shopping via AI assistants (decided 13.12.2026, after the first release, all stages open):** stage 1 modernises what exists (schema.org microdata and product exports) into a linked JSON-LD graph (Product/ProductGroup, Offer, shipping, returns), a feed template for AI assistants and required fields (S–M); stage 2 adds a read-only store API in the core, with MCP/UCP connections as plugins (M); stage 3 adds a checkout API and signed webhooks in the core (off by default), with protocol and payment adapters as plugins only once available in Germany/the EU (L). The core stays protocol-neutral, with no outbound connection unless switched on. Plugins must deliver mandatory information and the withdrawal notice to the customer, flag agent orders, require a confirmation step and transfer only necessary data. Shop operators clarify the legal admissibility for their shop themselves; not legal advice.
- **Support:** at most two maintained release lines (latest minor of the current major; security fixes only for the previous major for 12 months); PHP versions follow upstream PHP support dates. Details in SECURITY.md.
- **Phase E:** open-source ERP plugin (stock, purchasing, picking, returns, invoices, DATEV export), after the core updates.
