<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Shopware-5-Plugin für nuevo5 anpassen

Stand: 26.12.2026 · Diese Anleitung beschreibt, wie Du ein Plugin für Shopware 5 mit dem Plugin-Migrationstool an nuevo5 anpasst und testest.

*English summary at the end.*

> [!WARNING]
> **Entwicklungsstand (26.12.2026):** Das Plugin-Migrationstool ist im neuen Backend und auf der Kommandozeile fertig für das erste Release, aber nuevo5 selbst ist eine Vorabversion und nicht für den Produktivbetrieb freigegeben (siehe [`README.md`](../../README.md)). Einzelheiten können sich bis zum ersten Release ändern.

> [!NOTE]
> **Auf der Kommandozeile (für Entwicklerinnen und Entwickler):** In einer nuevo5-Testinstallation prüft `bin/console nuevo5:plugin:migrate:check <Plugin-Ordner oder ZIP-Datei>` ein Plugin und zeigt die Funde mit den drei Ergebnissen aus Abschnitt 5. `bin/console nuevo5:plugin:migrate:apply <Plugin-Ordner oder ZIP-Datei>` zeigt die automatischen Änderungen als Vergleich; erst mit `--output=<neues Verzeichnis>` schreibt er eine angepasste Kopie, das Original bleibt unverändert. Ohne erkannte Open-Source-Lizenz brechen beide Befehle ab und zeigen eine Vorlage für die Anfrage an den Hersteller (Abschnitt 2); liegt die schriftliche Zustimmung vor, gibst Du zusätzlich `--vendor-consent` an. Einzelheiten: [Plugin-Migrationstool](STICHPUNKTE.md#plugin-migrationstool). Für eigene Werkzeuge gibt es dieselben Schritte als Endpunkte der Admin-API (`docs/admin-api/plugin-migration.md`).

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
- Es ist Teil von nuevo5, aber zunächst **ausgeschaltet**. Eingeschaltet erscheint es im neuen Backend unter **„Plugin anpassen“**. Es gibt es auch als Befehl für die Kommandozeile.
- **Alles bleibt in Deinem Shop.** Die ZIP-Datei lädst Du in Deinen eigenen nuevo5-Testshop hoch, nicht zum nuevo5-Projekt oder zu Dritten. Das Tool überträgt nichts.

## 2. Vorher: Freigabe des Herstellers

- Steht das Plugin unter einer **Open-Source-Lizenz** (zum Beispiel MIT, Apache-2.0, GPL), brauchst Du keine Freigabe. Die Lizenz steht meist in `plugin.xml`, `composer.json` oder einer Datei `LICENSE`.
- **Fehlt im Plugin-Ordner eine Lizenzdatei**, weist das Werkzeug darauf hin. Manche Hersteller veröffentlichen sie nur in ihrem Repository (zum Beispiel auf GitHub). Gilt sie dort für genau Deine Version, lege die unveränderte Datei in den Plugin-Ordner und prüfe erneut.
- Hat das Plugin **eine andere oder keine erkennbare Lizenz**, darfst Du es nur anpassen, wenn der Hersteller zugestimmt hat. Bitte den Hersteller **schriftlich** (zum Beispiel per E-Mail) um Zustimmung zu zwei Dingen:
  - zur Anpassung des Plugins an PHP 8.x und
  - zur Nutzung des angepassten Plugins unter nuevo5.
- Das Tool fragt beim Hochladen nach dieser Zustimmung und bricht ohne Bestätigung ab. Eine Vorlage für die Anfrage an den Hersteller zeigt es zum Kopieren an; es versendet selbst nichts.
- Oft ist der einfachste Weg, den Hersteller zu fragen, ob es schon eine Fassung für nuevo5 gibt oder geplant ist.

## 3. nuevo5 in einer Testumgebung installieren

- Richte eine **Testumgebung** ein: eine eigene Installation von nuevo5 mit eigener Adresse und eigener Datenbank, nie Deinen Live-Shop. Die Systemanforderungen stehen in [`docs/SYSTEMANFORDERUNGEN.md`](../SYSTEMANFORDERUNGEN.md).
- Steigst Du von Shopware 5 um, nimm am besten eine Testkopie Deines Shops, die Du nach [Umstieg von Shopware 5](umstieg-von-shopware-5.md) auf nuevo5 gebracht hast. Dann testest Du das Plugin mit Deinen echten Einstellungen.
- Schalte das Tool in der `config.php` der Testumgebung ein:

  *MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

  ```php
  'plugin_migration' => ['enabled' => true],
  ```

  Es steht nur Administratoren zur Verfügung, angemeldet im neuen Backend (`/admin/`).
- Hochgeladene Plugins liegen unter `var/plugin-migration/jobs/`. Dieses Verzeichnis darf nicht über das Web erreichbar sein. Unter Apache sorgt die mitgelieferte `.htaccess` dafür; **bei nginx** musst Du `var/` in der Server-Konfiguration sperren (Beispiel in [`docs/SYSTEMANFORDERUNGEN.md`](../SYSTEMANFORDERUNGEN.md#nginx-var-sperren)) oder das Verzeichnis mit `'plugin_migration' => ['enabled' => true, 'directory' => '/pfad/außerhalb/des/web-verzeichnisses']` verlegen.

## 4. ZIP-Datei des Plugins hochladen

- Nimm die ZIP-Datei des Plugins, wie Du sie vom Hersteller bekommen hast, oder packe den Plugin-Ordner aus `custom/plugins/` Deines alten Shops als ZIP.
- Öffne im neuen Backend **„Plugin anpassen“** und lade die ZIP-Datei hoch.
- Das Tool liest den Code nur; es führt ihn nicht aus. Uploads sieht nur, wer sie hochgeladen hat; sie werden nach 24 Stunden gelöscht.
- Die Prüfung läuft beim Hochladen und dauert meist wenige Sekunden. Dauert sie bei einem großen Plugin länger als etwa 15 Sekunden, läuft sie im Hintergrund weiter: Du siehst den Fortschritt, kannst die Seite schließen und später zurückkommen oder mit „Abbrechen“ beenden; ein Upload, der noch geprüft wird, ist danach gelöscht. Dasselbe gilt für die angepasste Kopie. Dafür müssen die Cronjobs des Shops laufen; sonst zeigt die Seite einen Hinweis.

**Wenn das Hochladen scheitert:**

| Meldung | Was Du tust |
|---|---|
| Die ZIP-Datei lässt sich nicht lesen. | Datei beim Hersteller noch einmal herunterladen. |
| Die Datei ist größer, als der Server erlaubt. | `upload_max_filesize` und `post_max_size` in PHP erhöhen oder den Befehl auf der Kommandozeile nehmen. |
| Der Shop konnte nicht alle Dateien schreiben. | Freien Speicherplatz und Schreibrechte des Arbeitsordners prüfen, dann noch einmal versuchen. Eine halb geschriebene Kopie behält das Tool nicht. |
| Verschlüsselte Datei (im Bericht) | Beim Hersteller nach einer Fassung für nuevo5 fragen; das Tool ändert verschlüsselten Code nicht. |
| Zustimmung des Herstellers fehlt | Lizenz klären, siehe Abschnitt 2. Den Bericht siehst Du erst nach der Bestätigung. |
| Der Server hat die Arbeit mehrmals abgebrochen. | `memory_limit` und `max_execution_time` in PHP erhöhen oder den Befehl auf der Kommandozeile nehmen. |
| Du hast zu viele Uploads. | Ältere Uploads in der Liste löschen (höchstens 10). |

## 5. Ausgaben lesen

Das Tool teilt jeden Fund in eine von drei Gruppen ein:

| Ergebnis | Bedeutung | Was Du tust |
|---|---|---|
| **geht** | Diese Stelle läuft unter nuevo5 unverändert. | nichts; Warnungen lesen |
| **geht nach Anpassung** | Das Tool kann die Stelle automatisch umbauen. | Änderung ansehen und bestätigen |
| **blockiert** | Das Tool kann die Stelle nicht umbauen, zum Beispiel verschlüsselten Code oder eine entfernte Funktion ohne Ersatz. | Hersteller fragen oder von einer Entwicklerin bzw. einem Entwickler anpassen lassen |

- Jede Änderung siehst Du **vorher als Vergleich** (alter Code, neuer Code, über „Änderungen ansehen“). Erst „Angepasste Kopie erstellen“ schreibt eine Kopie; der Upload selbst bleibt unverändert.
- Das Gesamtergebnis ist das schlechteste Ergebnis aller Funde. Stellen in der Testsuite des Plugins (Ordner `tests/`) zählen nicht mit, weil dieser Code nicht im Shop läuft.
- „Klasse, die nuevo5 nicht enthält“ heißt oft: Die ZIP-Datei ist der reine Quellcode von GitHub ohne den Ordner `vendor/`. Nimm dann das fertige Paket des Herstellers.
- **Funde zur Sicherheit:** Der Bericht nennt auch Stellen, die laufen, aber besser werden sollten: REST-API ohne eigenes Recht, ändernde Aktionen ohne Schutz vor fremden Aufrufen (CSRF), Zugangsdaten im Klartext oder unverschlüsselt gespeicherte Einstellungen. Das Tool ändert sie nicht; gib sie dem Hersteller weiter.
- Lies auch die Hinweise zu jedem Fund. Sie sagen, warum etwas geändert wird, und verweisen auf die Liste der Änderungen für Plugins in [`docs/handbuch/STICHPUNKTE.md`](STICHPUNKTE.md).

## 6. Angepasstes Plugin testen und herunterladen

- Installiere und aktiviere das angepasste Plugin **im Testshop** direkt aus dem Tool: **„Im Testshop installieren“**. Dabei läuft der Code des Plugins – vorher eine Sicherung des Testshops anlegen. Das Tool kopiert das Plugin nach `custom/plugins/` (Plugins im alten Format nach `engine/Shopware/Plugins/Community/`), installiert und aktiviert es. Fehlt bei einem Plugin im alten Format im ZIP der Ordner `Frontend`, `Backend` oder `Core`, fragt das Tool danach; im Zweifel weiß der Hersteller, wohin das Plugin gehört.
- Ein Plugin gleichen Namens, das schon im Shop liegt, wird **nie überschrieben**. Entferne es vorher im Plugin-Manager oder installiere die heruntergeladene ZIP-Datei dort selbst.
- Nennt der Bericht noch blockierte Funde, weist der Dialog vor dem Installieren darauf hin.
- Vor dem Aktivieren probiert der Shop das Plugin aus. Startet er damit nicht, bleibt es ausgeschaltet und der Shop läuft weiter.
- Scheitert die Installation, bleiben die Dateien im Shop. Die Meldung steht im Tool; danach kannst Du es mit „Installation abschließen“ erneut versuchen oder das Plugin im Plugin-Manager prüfen und entfernen.
- Teste alles, was das Plugin tut, in Storefront und Backend: zum Beispiel Bestellung mit einer Zahlungsart, Versand, Einstellungen im Backend, E-Mails. Sieh danach in die Protokolle unter `var/log/` und in die Browser-Konsole.
- Läuft alles, lade das angepasste Plugin **als ZIP-Datei herunter**. So kannst Du es später, nach dem Umstieg, in Deinem Live-Shop installieren. Vorher dort eine Sicherung anlegen.
- Das angepasste Plugin darfst Du nur in dem Umfang nutzen und weitergeben, den die Lizenz oder die Zustimmung des Herstellers erlaubt.

**JavaScript in der Storefront:** Bitte nutze in neuen Plugins kein jQuery mehr, sondern reines JavaScript oder Vue. nuevo5 stellt den Shop nach Version 1.0 schrittweise auf Vue um. Bestehende Plugins mit jQuery laufen weiter. Welche Ereignisse der Shop dafür meldet, steht mit Beispielen in [`storefront-ereignisse.md`](storefront-ereignisse.md).

**Skripte des Themes, auf die Plugins zugreifen:**

| Skript | Stand |
|---|---|
| jQuery, `$.fn.transition`, `$.support.transition` (jquery.transit), Ereignisse `movestart`, `move`, `moveend`, `swipe…` (jquery.event.move, jquery.event.swipe), `Modernizr` | unverändert vorhanden |
| `picturefill()` | bleibt als leere Funktion, damit Aufrufe nicht scheitern. Der Browser wertet `<picture>` und `srcset` selbst aus, auch in nachgeladenem Inhalt. |
| Polyfills für `CustomEvent` und `Symbol` | entfernt; jeder unterstützte Browser hat beides selbst |
| flatpickr | wird erst geladen, wenn die Seite ein Feld mit `data-datepicker="true"` hat oder ein Skript darauf zugreift |

- **flatpickr** nutzt Du wie bisher: `data-datepicker="true"`, `swDatePicker`, `window.flatpickr`, `$.fn.flatpickr`, `element.flatpickr()`. Der erste Zugriff lädt die Datei, ohne dass Du etwas ändern musst. Hat die Seite beim Start noch kein Datumsfeld, geschieht das mit einer synchronen Anfrage. Schneller ist es, das Feld schon im Template auszugeben. Setzt Dein Plugin eine eigene Fassung als `window.flatpickr`, nachdem das Skript des Themes gelaufen ist (`document.asyncReady`), gilt diese. Eine Fassung von vorher ersetzt der Shop wie bisher durch seine eigene.
- Liegt das Theme auf einer anderen Domain (CDN), muss sie die Datei mit `Access-Control-Allow-Origin` ausliefern. Sonst bleibt das Datumsfeld ein einfaches Textfeld.
- Sucht Dein Plugin in der Liste der Skripte (Ereignis `Theme_Compiler_Collect_Javascript_Files_FilterResult`) nach dem Pfad von flatpickr, picturefill oder den Polyfills, findet es ihn nicht mehr. Die Dateien selbst liegen weiter unter `vendors/js/`; ein Theme kann sie in `$javascript` eintragen.
- **Minimierte Kopien:** Im Release-Paket verwendet der Theme-Compiler für die Skripte des Themes „Responsive“ vorbereitete, minimierte Kopien. Umbenannt sind nur lokale Variablen, nie Namen von Funktionen, Plugins, Optionen, Methoden oder Ereignissen. Eine geänderte Datei, Dateien eigener Themes und das JavaScript der Plugins komprimiert der Shop wie bisher. Wer einen eigenen Dienst `js_compressor` einsetzt, bekommt weiterhin alle Quellen.

## 7. Grenzen

- **Verschlüsselte Plugins** (zum Beispiel mit ionCube) ändert das Tool nicht. Hier hilft nur eine neue Fassung vom Hersteller.
- Lizenz- und Urheberangaben im Plugin bleiben unverändert.
- „Geht“ heißt: Das Tool hat keinen Bruch gefunden. Es liest den Code nur und kann nicht alles erkennen. Ein Plugin kann trotzdem den ganzen Shop lahmlegen; deshalb nie zuerst im Live-Shop aktivieren.
- Nicht jede Stelle lässt sich automatisch umbauen. Gerade bei großen Plugins bleibt oft Handarbeit.
- Ein Plugin, das im Testshop läuft, kann sich im Live-Shop mit anderen Plugins oder Einstellungen trotzdem anders verhalten. Deshalb immer zuerst in einer Testkopie mit Deinem eigenen Plugin- und Theme-Stand prüfen.

## 8. Hilfe

- Fragen und Probleme: [GitHub-Discussions](https://github.com/HQ-GmbH/nuevo5/discussions) bzw. Issues dieses Projekts, wie in der [`README.md`](../../README.md) beschrieben.
- **Keinen fremden Plugin-Code, keine Zugangsdaten und keine personenbezogenen Daten öffentlich posten.** Beschreibe den Fund mit Datei, Zeile und Meldung des Tools.
- Sicherheitslücken nicht öffentlich melden, sondern wie in [`SECURITY.md`](../../SECURITY.md) beschrieben.

---

## English summary

**Development status (26 Dec 2026):** the plugin migration tool is ready for the first release. It is part of nuevo5 (a pre-release, not for production use), switched off by default, and available in the new backend ("Plugin anpassen") and as console commands. The check runs during the upload; for a large plugin it goes on in the background (this needs the cron jobs of the shop), so the page can be closed, and it can be stopped at any time without leaving anything half done. The report also names security findings (REST API without a privilege, changing actions without a CSRF token, secrets in plain text), which the tool does not change. Workflow: (1) if the plugin has no open-source licence, ask the vendor in writing for consent to adapt it to PHP 8.x and to use it under nuevo5 – the tool asks for this and offers a request template to copy, it sends nothing; (2) install nuevo5 in a test environment (ideally a migrated test copy of your shop) and switch the tool on in `config.php` with `'plugin_migration' => ['enabled' => true]` (administrators only); with nginx, block `var/` in the server configuration (example in `docs/SYSTEMANFORDERUNGEN.md`); (3) upload the plugin ZIP in the new backend – the upload stays in your own shop, nothing is transferred to the nuevo5 project or third parties, and the code is only read, never executed; (4) review the findings ("works", "works after adaptation", "blocked") and the changes as a diff, then create the adapted copy; (5) install and activate the adapted copy in the test shop with "Im Testshop installieren" (this runs the plugin's code; an existing plugin of the same name is never overwritten), test it and download it as a ZIP for later use in the live shop. Encoded plugins are not changed; licence and copyright notices stay unchanged; use and distribution of the adapted plugin only within the licence or the vendor's consent.

Please do not use jQuery in new plugins any more, but plain JavaScript or Vue; existing jQuery plugins keep working. The events of the storefront are described in [`storefront-ereignisse.md`](storefront-ereignisse.md). The theme loads flatpickr on demand; all its known names keep working. `picturefill()` is an empty function now, the polyfills for `CustomEvent` and `Symbol` are gone, jquery.transit, jquery.event.move, jquery.event.swipe and Modernizr stay.

For developers: `bin/console nuevo5:plugin:migrate:check <plugin directory or ZIP>` reports the findings, `bin/console nuevo5:plugin:migrate:apply <plugin directory or ZIP>` shows the automatic changes as a diff and writes an adapted copy only with `--output=<new directory>`; plugins without a recognised open-source licence need `--vendor-consent` after the vendor has agreed in writing.
