<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Shopware-5-Plugin für nuevo5 anpassen

Stand: 14.12.2026 · Diese Anleitung beschreibt, wie Du ein Plugin für Shopware 5 mit dem Plugin-Migrationstool an nuevo5 anpasst und testest.

*English summary at the end.*

> [!WARNING]
> **Geplanter Ablauf – das Plugin-Migrationstool gibt es noch nicht.** Es ist in der [Roadmap](../ROADMAP.md) vorgesehen und soll zum ersten Release fertig sein. Diese Anleitung beschreibt, wie es nach heutiger Planung funktionieren soll; Einzelheiten können sich bis dahin ändern. nuevo5 selbst ist eine Vorabversion und nicht für den Produktivbetrieb freigegeben (siehe [`README.md`](../../README.md)).

> [!NOTE]
> **Schon jetzt auf der Kommandozeile (Stand 14.12.2026, für Entwicklerinnen und Entwickler):** In einer nuevo5-Testinstallation mit Entwicklungsabhängigkeiten (`composer install` ohne `--no-dev`; im Release-Paket fehlen sie noch) prüft `bin/console nuevo5:plugin:migrate:check <Plugin-Ordner oder ZIP-Datei>` ein Plugin und zeigt die Funde mit den drei Ergebnissen aus Abschnitt 5. `bin/console nuevo5:plugin:migrate:apply <Plugin-Ordner oder ZIP-Datei>` zeigt die automatischen Änderungen als Vergleich; erst mit `--output=<neues Verzeichnis>` schreibt er eine angepasste Kopie, das Original bleibt unverändert. Ohne erkannte Open-Source-Lizenz brechen beide Befehle ab und zeigen eine Vorlage für die Anfrage an den Hersteller (Abschnitt 2); liegt die schriftliche Zustimmung vor, gibst Du zusätzlich `--vendor-consent` an. Einzelheiten: [Plugin-Migrationstool](STICHPUNKTE.md#plugin-migrationstool).

> [!NOTE]
> **Über die Admin-API (Stand 17.12.2026, Schritt M1c1):** Hochladen, Bericht, Zustimmung, Vergleich und Download der angepassten Kopie gibt es auch als Endpunkte der Admin-API (`docs/admin-api/README.md`, Abschnitt „Plugin-Migration“). Sie sind standardmäßig aus und werden in einer Testumgebung in `config.php` mit `'plugin_migration' => ['enabled' => true]` eingeschaltet, nur für Administratoren. Im neuen Backend (`/admin/`) steht dafür die Seite **„Plugin anpassen“** bereit (Schritt M1c2): ZIP-Datei hochladen, Bericht lesen, Zustimmung bestätigen, Änderungen ansehen, angepasste Kopie erstellen und als ZIP herunterladen. Installieren geht danach über den Plugin-Manager; das Installieren direkt aus dem Tool (Abschnitt 6) folgt.

## Inhalt

1. [Worum es geht](#1-worum-es-geht)
2. [Vorher: Freigabe des Herstellers](#2-vorher-freigabe-des-herstellers)
3. [nuevo5 in einer Testumgebung installieren](#3-nuevo5-in-einer-testumgebung-installieren)
4. [ZIP-Datei des Plugins hochladen](#4-zip-datei-des-plugins-hochladen)
5. [Ausgaben lesen](#5-ausgaben-lesen)
6. [Angepasstes Plugin testen und herunterladen](#6-angepasstes-plugin-testen-und-herunterladen)
7. [Grenzen](#7-grenzen)
8. [Hilfe](#8-hilfe)

## 1. Worum es geht

- nuevo5 nutzt neuere Versionen von PHP, Symfony, Doctrine und Smarty als Shopware 5. Viele Plugins laufen deshalb nicht ohne Anpassung.
- Das **Plugin-Migrationstool** findet die Stellen, die nicht mehr passen, und baut sie nach festen Regeln um, wo das automatisch geht.
- Es kommt als optionales Plugin **„Plugin-Migration“** mit nuevo5 und ist zunächst nicht aktiv. Es gibt es auch als Befehl für die Kommandozeile.
- **Alles bleibt in Deinem Shop.** Die ZIP-Datei lädst Du in Deinen eigenen nuevo5-Testshop hoch, nicht zum nuevo5-Projekt oder zu Dritten. Das Tool überträgt nichts.

## 2. Vorher: Freigabe des Herstellers

- Steht das Plugin unter einer **Open-Source-Lizenz** (zum Beispiel MIT, Apache-2.0, GPL), brauchst Du keine Freigabe. Die Lizenz steht meist in `plugin.xml`, `composer.json` oder einer Datei `LICENSE`.
- Hat das Plugin **eine andere oder keine erkennbare Lizenz**, darfst Du es nur anpassen, wenn der Hersteller zugestimmt hat. Bitte den Hersteller **schriftlich** (zum Beispiel per E-Mail) um Zustimmung zu zwei Dingen:
  - zur Anpassung des Plugins an PHP 8.x und
  - zur Nutzung des angepassten Plugins unter nuevo5.
- Das Tool fragt beim Hochladen nach dieser Zustimmung und bricht ohne Bestätigung ab. Eine Vorlage für die Anfrage an den Hersteller zeigt es zum Kopieren an; es versendet selbst nichts.
- Oft ist der einfachste Weg, den Hersteller zu fragen, ob es schon eine Fassung für nuevo5 gibt oder geplant ist.

## 3. nuevo5 in einer Testumgebung installieren

- Richte eine **Testumgebung** ein: eine eigene Installation von nuevo5 mit eigener Adresse und eigener Datenbank, nie Deinen Live-Shop. Die Systemanforderungen stehen in [`docs/SYSTEMANFORDERUNGEN.md`](../SYSTEMANFORDERUNGEN.md).
- Steigst Du von Shopware 5 um, nimm am besten eine Testkopie Deines Shops, die Du nach [Umstieg von Shopware 5](umstieg-von-shopware-5.md) auf nuevo5 gebracht hast. Dann testest Du das Plugin mit Deinen echten Einstellungen.
- Aktiviere im Plugin-Manager das Plugin **„Plugin-Migration“**. Es steht nur Administratoren zur Verfügung.

## 4. ZIP-Datei des Plugins hochladen

- Nimm die ZIP-Datei des Plugins, wie Du sie vom Hersteller bekommen hast, oder packe den Plugin-Ordner aus `custom/plugins/` Deines alten Shops als ZIP.
- Wähle im Plugin-Manager **„Shopware-5-Plugin anpassen“** und lade die ZIP-Datei hoch.
- Das Tool liest den Code nur; es führt ihn nicht aus. Größere Plugins werden im Hintergrund geprüft, der Fortschritt wird angezeigt.

## 5. Ausgaben lesen

Das Tool teilt jeden Fund in eine von drei Gruppen ein:

| Ergebnis | Bedeutung | Was Du tust |
|---|---|---|
| **geht** | Diese Stelle läuft unter nuevo5 unverändert. | nichts |
| **geht nach Anpassung** | Das Tool kann die Stelle automatisch umbauen. | Änderung ansehen und bestätigen |
| **blockiert** | Das Tool kann die Stelle nicht umbauen, zum Beispiel verschlüsselten Code oder eine entfernte Funktion ohne Ersatz. | Hersteller fragen oder von einer Entwicklerin bzw. einem Entwickler anpassen lassen |

- Jede Änderung siehst Du **vorher als Vergleich** (alter Code, neuer Code). Erst nach Deiner Bestätigung wird gespeichert.
- Lies auch die Hinweise zu jedem Fund. Sie sagen, warum etwas geändert wird, und verweisen auf die Liste der Änderungen für Plugins in [`docs/handbuch/STICHPUNKTE.md`](STICHPUNKTE.md).

## 6. Angepasstes Plugin testen und herunterladen

- Installiere und aktiviere das angepasste Plugin **im Testshop** direkt aus dem Tool.
- Teste alles, was das Plugin tut, in Storefront und Backend: zum Beispiel Bestellung mit einer Zahlungsart, Versand, Einstellungen im Backend, E-Mails. Sieh danach in die Protokolle unter `var/log/` und in die Browser-Konsole.
- Läuft alles, lade das angepasste Plugin **als ZIP-Datei herunter**. So kannst Du es später, nach dem Umstieg, in Deinem Live-Shop installieren. Vorher dort eine Sicherung anlegen.
- Das angepasste Plugin darfst Du nur in dem Umfang nutzen und weitergeben, den die Lizenz oder die Zustimmung des Herstellers erlaubt.

## 7. Grenzen

- **Verschlüsselte Plugins** (zum Beispiel mit ionCube) ändert das Tool nicht. Hier hilft nur eine neue Fassung vom Hersteller.
- Lizenz- und Urheberangaben im Plugin bleiben unverändert.
- Nicht jede Stelle lässt sich automatisch umbauen. Gerade bei großen Plugins bleibt oft Handarbeit.
- Ein Plugin, das im Testshop läuft, kann sich im Live-Shop mit anderen Plugins oder Einstellungen trotzdem anders verhalten. Deshalb immer zuerst in einer Testkopie mit Deinem eigenen Plugin- und Theme-Stand prüfen.

## 8. Hilfe

- Fragen und Probleme: [GitHub-Discussions](https://github.com/HQ-GmbH/nuevo5/discussions) bzw. Issues dieses Projekts, wie in der [`README.md`](../../README.md) beschrieben.
- **Keinen fremden Plugin-Code, keine Zugangsdaten und keine personenbezogenen Daten öffentlich posten.** Beschreibe den Fund mit Datei, Zeile und Meldung des Tools.
- Sicherheitslücken nicht öffentlich melden, sondern wie in [`SECURITY.md`](../../SECURITY.md) beschrieben.

---

## English summary

**Planned workflow – the plugin migration tool does not exist yet** (see the roadmap; planned for the first release). The tool comes as an optional plugin "Plugin-Migration" shipped with nuevo5 (not active by default) plus a console command. Workflow: (1) if the plugin has no open-source licence, ask the vendor in writing for consent to adapt it to PHP 8.x and to use it under nuevo5 – the tool asks for this and aborts without confirmation; (2) install nuevo5 in a test environment (ideally a migrated test copy of your shop) and activate "Plugin-Migration" (administrators only); (3) upload the plugin ZIP in the plugin manager via "Shopware-5-Plugin anpassen" – the upload stays in your own shop, nothing is transferred to the nuevo5 project or third parties, and the code is only read, never executed; (4) review the findings ("works", "works after adaptation", "blocked") and every change as a diff, confirm; (5) install and test the adapted plugin in the test shop and download it as a ZIP for later use in the live shop. Encoded plugins are not changed; licence and copyright notices stay unchanged; use and distribution of the adapted plugin only within the licence or the vendor's consent.

Already available for developers (as of 14 Dec 2026): `bin/console nuevo5:plugin:migrate:check <plugin directory or ZIP>` reports the findings, `bin/console nuevo5:plugin:migrate:apply <plugin directory or ZIP>` shows the automatic changes as a diff and writes an adapted copy only with `--output=<new directory>`; plugins without a recognised open-source licence need `--vendor-consent` after the vendor has agreed in writing.
