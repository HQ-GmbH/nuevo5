<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Umstieg von Shopware 5 auf nuevo5

Stand: 21.12.2026 · Diese Anleitung beschreibt, wie Du einen bestehenden Shop mit Shopware 5.7 selbst auf nuevo5 umstellst: Software und PHP-Version in einem Schritt, mit Sicherung vorher und einem beschriebenen Rückweg.

*English summary at the end.*

> [!WARNING]
> **nuevo5 ist eine Vorabversion und nicht für den Produktivbetrieb freigegeben** (siehe [`README.md`](../../README.md)). Es gibt noch kein Release und damit noch kein fertiges Umstiegs-Paket. Probiere die Schritte nur in einer **Testkopie** Deines Shops aus. Was im Code noch nicht festgelegt ist, ist unten mit „zu verifizieren“ markiert.

## Inhalt

1. [Warum Software und PHP-Version zusammen wechseln](#1-warum-software-und-php-version-zusammen-wechseln)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Umstiegs-Check ausführen](#3-umstiegs-check-ausführen)
4. [Ergebnis des Checks deuten](#4-ergebnis-des-checks-deuten)
5. [Vollständige Sicherung anlegen und prüfen](#5-vollständige-sicherung-anlegen-und-prüfen)
6. [Wartungsmodus einschalten](#6-wartungsmodus-einschalten)
7. [Umstieg: nuevo5 und neue PHP-Version in einem Schritt](#7-umstieg-nuevo5-und-neue-php-version-in-einem-schritt)
8. [Prüfung nach dem Umstieg](#8-prüfung-nach-dem-umstieg)
9. [Rückweg zum alten Stand](#9-rückweg-zum-alten-stand)
10. [Hilfe](#10-hilfe)
11. [Neues Backend: wo alles steht](#11-neues-backend-wo-alles-steht)

## 1. Warum Software und PHP-Version zusammen wechseln

- Shopware 5.7.20 läuft offiziell nur bis **PHP 8.2**.
- nuevo5 braucht **PHP 8.3, 8.4 oder 8.5** (empfohlen: 8.4).
- Es gibt also keine PHP-Version, auf der beide laufen. Deshalb wechselst Du Software und PHP-Version **im selben Wartungsfenster**.
- Damit dabei nichts überrascht, prüft der **Umstiegs-Check** vorher alles, was sich ohne Umstieg prüfen lässt.

## 2. Voraussetzungen

- Ein Shop mit **Shopware 5.7**, am besten auf dem letzten Stand **5.7.20**. nuevo5 baut auf 5.7.20 auf. Ältere 5.7-Stände bringst Du zuerst mit dem Updater von Shopware auf 5.7.20; ob der Umstieg auch direkt von älteren 5.7-Ständen sauber läuft, ist zu verifizieren. Shopware 5.6 und älter muss zuerst auf 5.7 gebracht werden.
- Zugang zur **Kommandozeile** (SSH) des Servers. Ohne SSH: beim Hoster nachfragen, ob sich PHP-Skripte auf der Kommandozeile ausführen lassen.
- Zugang zur **Verwaltungsoberfläche des Hosters** oder zur Server-Konfiguration, um die PHP-Version umzustellen.
- **Datenbank:** MySQL ab 8.0 oder MariaDB ab 10.6, empfohlen MySQL 8.4 oder MariaDB 10.11 ([Gründe](../SYSTEMANFORDERUNGEN.md#datenbank)). Ist Dein Datenbank-Server älter, aktualisiere ihn **vor** dem Umstieg (beim Hoster nachfragen) und prüfe Deinen bestehenden Shop danach, zuerst in der Testkopie. Auf einem älteren Server bricht der Updater ab, bevor er die Datenbank ändert; der Shop bleibt dann im Wartungsmodus. nuevo5 testet automatisch mit MySQL 8.0 und 8.4 sowie MariaDB 10.6 (wöchentlich) und 10.11 und vor jedem Merge von Code-Änderungen persönlich in Testshops mit MariaDB 10.11; andere Versionen sind nicht geprüft.
- **Speicherplatz** für eine vollständige Sicherung (etwa so groß wie Shop-Dateien und Datenbank zusammen) und das neue Paket.
- **Zeit:** ein Wartungsfenster, in dem der Shop für Kundinnen und Kunden gesperrt sein darf.
- **Eine Testkopie** des Shops (gleiche Dateien, Kopie der Datenbank, eigene Adresse). Alle Schritte zuerst dort durchspielen.

## 3. Umstiegs-Check ausführen

Der Umstiegs-Check ist eine einzelne PHP-Datei. Er **liest nur**: Er ändert weder Dateien noch Datenbank, baut keine Verbindung ins Internet auf und gibt das Datenbank-Passwort nicht aus.

1. Datei herunterladen: [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](../../tools/umstiegs-check/nuevo5-umstiegs-check.php) (auf GitHub: Datei öffnen, „Download raw file“).
2. Datei in das **Wurzelverzeichnis Deines Shops** kopieren, also dorthin, wo `config.php` und `shopware.php` liegen.
3. Per SSH in dieses Verzeichnis wechseln und den Check starten:

   ```bash
   php nuevo5-umstiegs-check.php
   ```

   - Wenn es mehrere PHP-Versionen gibt, kannst Du eine bestimmte wählen, z. B. `php8.4 nuevo5-umstiegs-check.php`. Der Check läuft mit PHP 7.4 bis 8.5.
   - Den Check als **derselbe Benutzer** ausführen, dem die Shop-Dateien gehören. Sonst stimmt die Prüfung der Schreibrechte nicht.
4. Optionen:
   - `--bericht=umstieg-bericht.txt` speichert das Ergebnis zusätzlich in einer Datei (eine vorhandene Datei wird nicht überschrieben).
   - `--json` gibt das Ergebnis maschinenlesbar aus.
   - `--ohne-groesse` überspringt das Messen der Shop-Größe (schneller bei sehr vielen Bildern).
   - `--shop=/pfad/zum/shop`, wenn die Datei nicht im Wurzelverzeichnis liegt.
5. **Danach die Datei wieder löschen.** Der Check läuft nur auf der Kommandozeile; wird er im Browser aufgerufen, bricht er sofort ab. Trotzdem gehört er nicht dauerhaft in ein öffentlich erreichbares Verzeichnis.

## 4. Ergebnis des Checks deuten

Jede Prüfung endet mit einem von drei Ergebnissen:

| Ergebnis | Bedeutung | Was Du tust |
|---|---|---|
| `OK` | passt, oder reiner Hinweis | lesen, nichts weiter nötig |
| `WARNUNG` | Umstieg möglich, aber etwas ist zu klären | vor dem Umstieg klären, im Zweifel in der Testkopie ausprobieren |
| `FEHLER` | so nicht umstellen | erst beheben, dann den Check wiederholen |

Am Ende steht eine Zusammenfassung mit allen offenen Punkten:

- **Umstieg möglich** (Exit-Code 0)
- **Umstieg mit Warnungen möglich** (Exit-Code 1)
- **Umstieg derzeit nicht empfohlen** (Exit-Code 2, auch wenn der Check selbst nicht laufen konnte)

Was der Check prüft und was bei Warnungen typischerweise hilft:

- **Shopware-Version:** aus `engine/Shopware/Kernel.php` und den Migrationen in der Datenbank. Abgebrochene Migrationen früherer Updates werden gemeldet.
- **Datenbank:** Server und Version (`FEHLER` bei MySQL vor 8.0 und MariaDB vor 10.6), Rechte des Datenbank-Benutzers (die Migrationen müssen Tabellen ändern dürfen), Größe.
- **PHP:** Version, benötigte Erweiterungen und Einstellungen in der PHP-Version, mit der Du den Check startest. Findet der Check `php8.3`, `php8.4` oder `php8.5` im Suchpfad, fragt er deren Erweiterungen ab (nur `-v` und `-m`). **Entscheidend ist die neue PHP-Version im Webserver**: Dort müssen alle Erweiterungen installiert sein. Die Kommandozeile hat oft andere Einstellungen als der Webserver.
- **Plugins:** Liste aller installierten Plugins mit Hersteller und Quelle. Warnungen gibt es für aktive Plugins, die
  - verschlüsselt sind (ionCube, SourceGuardian, Zend Guard, phpBolt). Sie laufen nur mit einer Fassung des Herstellers für die neue PHP-Version und dem passenden Loader. Verschlüsselte Plugins kann nur der Hersteller anpassen; der Check meldet sie als Altlast (Shopware hat die ionCube-Prüfung mit Version 5.5 aus dem Plugin-Manager entfernt). Nicht mehr benötigte verschlüsselte Plugins entfernen Sie am besten vor dem Umstieg.
  - laut `plugin.xml` bzw. `plugin.json` nur bis zu einer älteren Shopware-Version freigegeben sind.
  - laut `composer.json` keine PHP-Version ab 8.3 erlauben.
  - die PDF-Bibliothek mPDF direkt nutzen (nuevo5 erzeugt Belege mit Dompdf und liefert mPDF nicht mehr mit).
  - Klassen im Namensraum des Kerns anlegen oder Dienste des Kerns ersetzen (Hinweis, keine sichere Erkennung).
  - in der Datenbank installiert sind, deren Dateien aber fehlen.

  Was hilft: beim Hersteller eine Fassung für PHP 8.3+ besorgen oder das Plugin vor dem Umstieg deaktivieren (Backend: Einstellungen > Plugin Manager, oder `php bin/console sw:plugin:deactivate NameDesPlugins`). Der Shop läuft ohne das Plugin weiter.
- **Themes:** welche Themes die Shops nutzen, eigene Themes mit Vererbung, alte Templates aus Shopware 4 und Eingabefelder in eigenen Themes, die nur einen Platzhalter und kein Label haben (wichtig für die Barrierefreiheit).
- **Shop-Pfade:** ob SEO-URLs (Kategorien, Einkaufswelten, Shopseiten) oder Verzeichnisse im Shop mit `admin`, `admin-api` oder `admin-app` beginnen. Unter diesen Pfaden liegt in nuevo5 das neue Backend, und es hat Vorrang. Was hilft: die SEO-URL ändern oder in `config.php` eigene Pfade einstellen, z. B. `'admin' => ['path' => 'verwaltung', 'api_path' => 'verwaltung-api']`. Der Check berücksichtigt Pfade, die schon in `config.php` stehen.
- **Speicherplatz und Schreibrechte:** genug Platz für Sicherung und Paket; der Umstieg ersetzt fast alle Programmdateien, die müssen beschreibbar sein.
- **Änderungen in nuevo5:** was sich für Dich ändert (abgeschalteter Plugin-Store und Update-Assistent, kein Tracking, News-Widget, Belege mit Dompdf, neutrale Texte) und welche Lizenzen in `s_core_licenses` hinterlegt sind. Sie bleiben beim Umstieg erhalten; der lokale Lizenzmechanismus von Shopware 5 läuft weiter. Vollständig in [`CHANGELOG.md`](../../CHANGELOG.md).
- **Nicht geprüft:** direkte Änderungen an Kerndateien. Wer Dateien unter `engine/` oder in den Standard-Themes geändert hat, verliert diese Änderungen beim Umstieg. Solche Änderungen vorher in ein Plugin oder ein eigenes Theme übertragen.

Beispiel (gekürzt, erfundene Daten):

```text
## Plugins

[WARNUNG] Plugin BeispielVersand
    Laut Hersteller nur bis Shopware 5.6.99 freigegeben (nuevo5 baut auf 5.7.20 auf).
    Verschlüsselte Dateien gefunden (ionCube, Anzahl: 12).
    Empfehlung: Neuere Fassung des Plugins beim Hersteller besorgen. ...

============================================================
Zusammenfassung: 18 OK, 2 Warnungen, 0 Fehler
  [WARNUNG] Plugins: Plugin BeispielVersand
  [WARNUNG] Plugins: Loader für verschlüsselte Plugins
Umstieg mit Warnungen möglich: Bitte jede Warnung lesen und vor dem Umstieg klären.
```

## 5. Vollständige Sicherung anlegen und prüfen

Ohne vollständige Sicherung gibt es keinen Rückweg. Sichere **Dateien und Datenbank zum selben Zeitpunkt**, am besten direkt nach dem Einschalten des Wartungsmodus (Schritt 6), damit keine Bestellungen dazwischen fehlen.

**Dateien:** das gesamte Shop-Verzeichnis mit allen Unterordnern und versteckten Dateien (z. B. `.htaccess`), auch `media/`, `files/` und `custom/`. Beispiel per SSH, aus dem Verzeichnis **über** dem Shop:

```bash
tar -czf shop-dateien-JJJJ-MM-TT.tar.gz NAME-DES-SHOP-VERZEICHNISSES
```

**Datenbank:** mit dem Sicherungswerkzeug des Hosters oder per SSH (Zugangsdaten aus `config.php`; das Passwort wird abgefragt und nicht in der Befehlszeile gespeichert):

```bash
mysqldump --single-transaction --default-character-set=utf8mb4 -u BENUTZER -p DATENBANKNAME | gzip > shop-datenbank-JJJJ-MM-TT.sql.gz
```

**Sicherung prüfen:**

- Beide Dateien sind deutlich größer als 0 Byte.
- Das Datei-Archiv lässt sich lesen: `tar -tzf shop-dateien-JJJJ-MM-TT.tar.gz | head` zeigt Dateinamen.
- Die Datenbank-Sicherung ist vollständig: `zcat shop-datenbank-JJJJ-MM-TT.sql.gz | tail -n 1` endet mit `-- Dump completed`.
- Am sichersten: die Sicherung einmal in die Testkopie einspielen und den Shop dort aufrufen.
- **Eine Kopie außerhalb des Servers aufbewahren** (z. B. herunterladen).
- Notiere Dir die **bisherige PHP-Version**. Du brauchst sie für den Rückweg.

## 6. Wartungsmodus einschalten

- Im Backend: **Einstellungen > Grundeinstellungen > System > Wartung**, „Shop wegen Wartung sperren“ einschalten. Unter „Von der Sperrung ausgeschlossene IP“ kannst Du Deine eigene IP-Adresse eintragen, um den Shop trotzdem zu sehen.
- Zusätzlich gilt: Solange im Shop-Verzeichnis der Ordner `update-assets/` liegt (Teil eines Update-Pakets), zeigt der Shop für alle eine Wartungsseite (`shopware.php`).

## 7. Umstieg: nuevo5 und neue PHP-Version in einem Schritt

> [!NOTE]
> Das Release-Paket von nuevo5 und sein genauer Inhalt werden mit dem ersten Release festgelegt (zu verifizieren, siehe [`docs/RELEASE-CHECKLISTE.md`](../RELEASE-CHECKLISTE.md), Abschnitt 2a). Die folgenden Schritte beschreiben den Weg, den der Updater im Code (`recovery/update`) vorsieht.

So läuft der Updater im Code ab:

- Er startet, wenn im Shop-Verzeichnis der Ordner **`update-assets/`** aus dem Update-Paket liegt.
- Er wendet die **Datenbank-Migrationen** aus `update-assets/migrations/` an (eigene Migrationen von nuevo5 beginnen bei Nummer 3000), spielt Textbausteine aus `update-assets/snippets.sql` ein, entfernt Dateien, die nicht mehr zu nuevo5 gehören (Liste `update-assets/cleanup.txt`), aktualisiert die `.htaccess` und gleicht die Themes ab.
- Daten wie Artikel, Kunden, Bestellungen, Medien, Einstellungen und SEO-URLs bleiben in derselben Datenbank. Es gibt keine Datenübertragung.

Schritte:

1. **Umstiegs-Check** (Schritt 3) ein letztes Mal ausführen; nicht passende Plugins sind deaktiviert.
2. **Wartungsmodus** ist an, **Sicherung** ist angelegt und geprüft.
3. **nuevo5-Dateien einspielen:** das Paket entpacken und seinen Inhalt in das Shop-Verzeichnis kopieren, sodass die vorhandenen Programmdateien ersetzt werden. `config.php`, `media/`, `files/` und `custom/plugins/` mit Deinen eigenen Inhalten bleiben bestehen (welche Pfade das Paket genau enthält, ist zu verifizieren).
4. **PHP-Version umstellen** auf 8.3, 8.4 oder 8.5 (empfohlen 8.4), und zwar für den Webserver **und** für die Kommandozeile. Je nach Umgebung zum Beispiel:
   - in der Verwaltungsoberfläche des Hosters bei der Domain bzw. dem Webspace die PHP-Version auswählen,
   - bei eigenem Server: den PHP-FPM-Pool bzw. den PHP-Handler des Webservers auf die neue Version umstellen und den Dienst neu laden,
   - auf der Kommandozeile die neue Version direkt aufrufen, z. B. `php8.4`.

   Prüfe, dass die benötigten Erweiterungen der neuen PHP-Version installiert sind (siehe Ergebnis des Checks).
5. **Updater starten**, entweder
   - im Browser: `https://DEIN-SHOP/recovery/update/` aufrufen und den Schritten folgen, oder
   - auf der Kommandozeile mit der neuen PHP-Version, im Shop-Verzeichnis:

     ```bash
     php8.4 recovery/update/index.php
     ```

     Den Befehl genau so aufrufen, **ohne weiteres Argument**: Ein Zusatz wie `update` wird mit „No arguments expected, got "update".“ abgelehnt. `php8.4 recovery/update/index.php --help` zeigt die Optionen, ohne etwas zu ändern. Findet der Updater kein Update-Paket (`update-assets/` bzw. `files/update/`), meldet er „No update files found.“ und bricht ab.

     Der Updater fragt vor dem Start nach einer Bestätigung und meldet am Ende „The update has been finished successfully.“ Mit der Option `-n` (`--no-interaction`) entfällt die Bestätigung und das Update startet sofort.
6. **Ordner `update-assets/` löschen.** Erst dann zeigt der Shop wieder die Storefront statt der Wartungsseite.
7. **Cache leeren und Themes neu kompilieren:**

   ```bash
   php8.4 bin/console sw:cache:clear
   php8.4 bin/console sw:theme:cache:generate
   ```

8. **Nur wenn die Storefront danach Fehler zeigt (z. B. Fehler 500 auf jeder Seite): PHP neu laden.** PHP hält für die Webseiten einen eigenen Zwischenspeicher im Arbeitsspeicher (APCu), den `sw:cache:clear` auf der Kommandozeile nicht erreicht. nuevo5 legt ihn nach einem Update von selbst neu an, sobald sich Programmbibliotheken oder Datenmodelle geändert haben. Sollte trotzdem noch alter Inhalt stören: PHP-FPM bzw. den PHP-Dienst des Webservers neu laden (beim Hoster z. B. „PHP neu starten“, auf eigenem Server z. B. `systemctl reload php8.4-fpm`). Alternativ im Backend unter Einstellungen > Caches/Performance > „Caches leeren“ den Eintrag „Proxies und Meta-Daten“ leeren, wenn das Backend erreichbar ist. Hintergrund: [Handbuch-Stichpunkte, „Zwischenspeicher nach Updates“](./STICHPUNKTE.md#zwischenspeicher-nach-updates).

## 8. Prüfung nach dem Umstieg

Bevor Du den Wartungsmodus ausschaltest (mit Deiner IP-Adresse als Ausnahme):

- **Storefront:** Startseite, Kategorien, Artikelseiten, Suche und Filter aufrufen.
- **Bestellung:** eine Testbestellung bis zum Ende durchführen (Warenkorb, Anmeldung oder Gastbestellung, Versand- und Zahlungsart, Bestätigung, Bestell-Mail).
- **Backend:** anmelden, Bestellungen, Kunden und Artikel öffnen.
- **Benutzer und Rollen:** Jede Funktion des Backends verlangt jetzt ein Recht des zugehörigen Moduls. Melde Dich mit einem Benutzer jeder Rolle ohne Administratorrechte an, gehe die täglichen Aufgaben durch und ergänze fehlende Rechte in der Benutzerverwaltung. Product Streams und Eigenschaften dürfen nur Rollen öffnen, die schon ein Recht für Artikel, Artikelübersicht oder Kategorien haben; wer sie sonst braucht, etwa für Einkaufswelten, bekommt `productstream` bzw. `property` von Hand. Listen von Kunden, Bestellungen und abgebrochenen Bestellungen zu exportieren ist ein eigenes Recht (`customer`, `order` bzw. `canceledorder` `export`): Rollen, die sie bisher lesen durften, haben es; nimm es denen, die nur nachsehen sollen. Einzelheiten: [`STICHPUNKTE.md`](./STICHPUNKTE.md#rechte-im-klassischen-backend).
- **Einkaufswelten:** Vorhandene Einkaufswelten sehen aus wie bisher, bearbeitet werden sie im neuen Backend unter „Marketing“ → „Einkaufswelten“ (Vorschau). Das klassische Modul bleibt von dort über „Im klassischen Backend öffnen“ erreichbar. Einkaufswelten, die sich selbst mit Artikeln füllen, stellst Du nur im neuen Backend ein. Eigene Themes mit einer Vorlage in `widgets/emotion/`, die `index.tpl` nicht erweitert, brauchen dafür einen Block mehr: [`STICHPUNKTE.md`](./STICHPUNKTE.md#einkaufswelten-freie-flaechen).
- **E-Mail-Vorlagen:** Darin sind Variablen, Modifier, Blöcke, `{include}` und alles erlaubt, was Plugins anmelden. Eine Vorlage mit einem gesperrten Befehl verschickt der Shop nicht. Öffne die Systemprüfung im neuen Backend und starte „Befehle in E-Mail-Vorlagen“; sie nennt jede betroffene Vorlage, auch die von Plugins. Einzelheiten: [E-Mail-Vorlagen](../backend/mail-templates.md#erlaubte-befehle). Dieselben Regeln gelten für Newsletter, Textbausteine der Belege, Produktexporte und SEO-Vorlagen: Erzeuge je einen Beleg und einen Export, sieh eine Newsletter-Vorschau an und baue den SEO-Index neu auf.
- **Newsletter im Browser:** Links „im Browser ansehen“ in Newslettern, die vor dem Umstieg verschickt wurden, öffnen sich nicht mehr. Neue Newsletter enthalten den neuen Link.
- **Cache:** Nach jedem Update einmal den ganzen Cache leeren, auch einen vorgeschalteten Varnish. Seiten aus dem Cache einer älteren Version passen nicht zu den Kundengruppen der neuen.
- **REST-API:** `/api/users` liefert die Stammdaten der Benutzer, keine Anmeldedaten (`apiKey`, `sessionId`, `password`, `encoder`); setzen lassen sie sich. `DELETE /api/shops/{id}` lehnt den Standardshop, aktive Shops und Shops in Verwendung mit Status 409 ab. Einen aktiven Shop vorher mit `PUT` und `{"active": false}` abschalten. Weitere Änderungen für angebundene Programme:
  - Der API-Benutzer braucht die Rechte des Moduls, das dieselben Daten im Backend bearbeitet, z. B. `customer` für Adressen, `performance` für den Cache, `article` für Varianten und `config` zum Ändern von Ländern, Kundengruppen und Shops. Stammdaten wie Länder, Hersteller und Medien darf jeder API-Benutzer lesen. Übersetzungen brauchen das Recht für die übersetzten Daten. Benutzer mit einer Administratorrolle sind nicht betroffen.
  - Kunden, auch in Bestellungen, kommen ohne Anmeldedaten; setzen lassen sich die Felder wie bisher.
  - `filter` und `sort` müssen Listen sein, sonst antwortet der Shop mit Status 400. Antworten auf Sammelaufrufe enthalten kein `trace` mehr.
- **Einkaufswelten über das Widget:** Inaktive und zeitlich abgelaufene Einkaufswelten liefert auch die Adresse `/widgets/emotion/index` nicht mehr aus. Die Vorschau im Backend zeigt sie weiter.
- **SVG-Dateien:** Beim Hochladen (Medienverwaltung und REST-API) lehnt der Shop fehlerhafte SVG-Dateien ab. Vorhandene Dateien bleiben unverändert.
- **Bestellmail:** Anschriften samt ihren Freitextfeldern stehen darin als reiner Text; HTML-Tags aus Freitextfeldern entfallen.
- **CSV-Dateien:** In den Exporten von Auswertungen, Partner-Statistik und Gutscheincodes beginnt ein Text mit einem Apostroph, wenn sein erstes Zeichen `=`, `+`, `-` oder `@` ist. Zahlen sind unverändert.
- **Klassisches Backend mit eigenen Erweiterungen:** Tabellenspalten ohne `renderer` und Felder vom Typ `displayfield` geben reinen Text aus. HTML zeigen sie nur mit `allowHtml: true`, bei Spalten zusammen mit einem `renderer`. Auswahlfelder ohne eigene `tpl` zeigen ihre Einträge ebenfalls als reinen Text.
- **Eigene `.htaccess`:** Hast Du die Datei selbst angepasst, übernimm die neuen Zeilen aus `.htaccess.dist`, zuletzt die Regel für `files/update` und `files/backup`. Für nginx gilt dasselbe in Deiner Konfiguration.
- **Belege:** eine Probe-Rechnung erzeugen und ansehen (Belege entstehen jetzt mit Dompdf). Fehlen Bilder, die auf einem **fremden Host** liegen (z. B. Medien auf S3 oder einem CDN, ein Logo mit fremder Adresse): Aus Sicherheitsgründen lädt nuevo5 sie erst, wenn der Host in `config.php` freigegeben ist, z. B. `'pdf' => ['allowedRemoteHosts' => ['medien.example']]` (nur der Hostname, ohne `https://` und Pfad). Bilder aus Deinem eigenen Shop brauchen keinen Eintrag. Einzelheiten: [`STICHPUNKTE.md`](./STICHPUNKTE.md#pdf-belege-mit-dompdf).
- **Plugins:** vorher deaktivierte Plugins nur einzeln wieder aktivieren, wenn es dafür eine passende Fassung gibt, und nach jedem Plugin Storefront und Bestellung prüfen.
- **Widerrufsfunktion:** Unten auf jeder Seite steht jetzt die Schaltfläche „Vertrag widerrufen“ (gesetzlich vorgeschrieben seit 19.06.2026, § 356a BGB). Einen Testwiderruf mit Deiner eigenen E-Mail-Adresse absenden und prüfen, ob die Eingangsbestätigung ankommt. In der Widerrufsbelehrung den Satz „Sie können Ihr Widerrufsrecht auch online unter … ausüben …“ mit der Adresse `/withdrawal` Deines Shops ergänzen. Nur reine B2B-Shops schalten die Funktion ab (Grundeinstellungen > Storefront > Bestellabschluss). Einzelheiten: [`STICHPUNKTE.md`](./STICHPUNKTE.md#widerrufsfunktion).
- **Protokolle:** `var/log/` auf neue Fehlermeldungen prüfen.
- **Systeminfo:** Backend > Einstellungen > Systeminfo zeigt die Systemvoraussetzungen.
- Wenn alles passt: **Wartungsmodus ausschalten.**

> [!NOTE]
> **Neu installieren über einen vorhandenen Shop:** Die Installation startet nur in einem Ordner ohne eingerichteten Shop. Lösche dafür `recovery/install/data/install.lock` und `config.php`, falls vorhanden auch `config_production.php`. Die Datenbank bleibt dabei unberührt; wähle im Installer eine leere.

## 9. Rückweg zum alten Stand

Wenn etwas nicht funktioniert und sich nicht schnell beheben lässt:

1. **Wartungsmodus** anlassen bzw. wieder einschalten.
2. **PHP-Version zurückstellen** auf die notierte bisherige Version (Webserver und Kommandozeile).
3. **Dateien zurückspielen:** den Inhalt des Shop-Verzeichnisses durch die Dateisicherung ersetzen. Wichtig: nicht nur darüberkopieren, sondern vorher den aktuellen Inhalt wegräumen (z. B. das Verzeichnis umbenennen und die Sicherung neu entpacken), damit keine nuevo5-Dateien übrig bleiben.

   ```bash
   mv NAME-DES-SHOP-VERZEICHNISSES NAME-DES-SHOP-VERZEICHNISSES-nuevo5
   tar -xzf shop-dateien-JJJJ-MM-TT.tar.gz
   ```

4. **Datenbank zurückspielen:** Die Migrationen haben die Datenbank verändert. Deshalb die Datenbank **leeren** (alle Tabellen löschen, z. B. mit dem Werkzeug des Hosters) oder eine neue, leere Datenbank verwenden und darin die Sicherung einspielen:

   ```bash
   zcat shop-datenbank-JJJJ-MM-TT.sql.gz | mysql -u BENUTZER -p DATENBANKNAME
   ```

   Bei einer neuen Datenbank deren Namen in `config.php` eintragen.
5. **Cache leeren** (`php bin/console sw:cache:clear` mit der alten PHP-Version), Shop prüfen, **Wartungsmodus ausschalten**.
6. Bestellungen, die zwischen Sicherung und Rückweg eingegangen sind, fehlen danach. Deshalb bleibt der Shop während des gesamten Umstiegs im Wartungsmodus.

## 10. Hilfe

- Fragen und Probleme: [GitHub-Discussions](https://github.com/HQ-GmbH/nuevo5/discussions) bzw. Issues dieses Projekts, wie in der [`README.md`](../../README.md) beschrieben. Hilfreich ist die Ausgabe des Umstiegs-Checks.
- **Keine Zugangsdaten, Kundendaten oder anderen personenbezogenen Daten mitschicken.** Der Check gibt das Datenbank-Passwort nicht aus; prüfe die Ausgabe trotzdem vor dem Teilen (Pfade, Shop-Namen, Plugin-Namen).
- Sicherheitslücken nicht öffentlich melden, sondern wie in [`SECURITY.md`](../../SECURITY.md) beschrieben.

## 11. Neues Backend: wo alles steht

Das neue Backend (`/admin/`) nutzt dieselben Namen wie bisher. Umgezogen ist, was täglich gebraucht wird oder zu tief lag. Die Suche in der Kopfzeile (Strg+K) findet jede Seite auch unter ihrem bisherigen Namen.

| Neu | Bisher |
|---|---|
| Bestellungen › Alle Bestellungen | Kunden › Bestellungen |
| Bestellungen › Abgebrochene Bestellungen | Marketing › Auswertungen › Abbruch-Analyse |
| Bestellungen › Zahlungen (nur mit Zahlungsplugins) | Kunden › Zahlungen |
| Bestellungen › Stapelläufe, DATEV-Export | neu in nuevo5 |
| Artikel › Import/Export | Inhalte › Import/Export |
| Artikel › Herstellerangaben (GPSR) | neu in nuevo5 |
| Auswertungen › Übersicht, Statistiken / Diagramme, Abbruch-Analyse, E-Mail-Benachrichtigung | Marketing › Auswertungen |
| Einstellungen › Shops | Einstellungen › Grundeinstellungen |
| Einstellungen › Wartungsläufe | Einstellungen › Performance |
| Einstellungen › Plugin anpassen, Systemprüfung | neu in nuevo5 |
| Einstellungen › Alle Einstellungen | Einstellungen › Grundeinstellungen; außerdem Zugangsschlüssel, Freitextfeld-Verwaltung und Inhaltstypen |
| Kopfzeile, „Hilfe“ | ?-Menü mit Onlinehilfe, Feedback, Tastaturkürzeln und „Über nuevo5“ |
| Kopfzeile, „Cache leeren“ | Einstellungen › Caches / Performance › Shopcache leeren |

Kunden, Inhalte und Marketing sind sonst unverändert. Einträge von Plugins stehen dort, wo ihr bisheriger Oberpunkt steht. Ein Plugin mit eigenem Hauptpunkt hat einen eigenen Bereich nach „Einstellungen“; ab drei solchen Plugins stehen sie unter „Weitere“.

---

## English summary

Shopware 5.7.20 officially supports PHP up to 8.2, nuevo5 requires PHP 8.3–8.5, so software and PHP version are switched in one step. Before that, run the read-only migration check `tools/umstiegs-check/nuevo5-umstiegs-check.php` in the shop root (`php nuevo5-umstiegs-check.php`, PHP 7.4–8.5, command line only; options `--json`, `--bericht=FILE`, `--shop=PATH`, `--ohne-groesse`; exit code 0/1/2). The database must be MySQL 8.0 or MariaDB 10.6 or later; update an older server first, the updater stops on it before changing the database. The check covers the Shopware version and migrations, database server, privileges and size, PHP version, extensions and settings (and `php8.3`/`php8.4`/`php8.5` on the PATH), installed plugins (encoded files, compatibility in `plugin.xml`/`plugin.json`, PHP constraint in `composer.json`, direct mPDF use, core overrides, missing files), themes, disk space and write permissions, and lists nuevo5 changes relevant to operators. Then: full backup of files and database (and verify it), maintenance mode, copy the nuevo5 files, switch PHP, run the updater (`/recovery/update/` in the browser or `php recovery/update/index.php`), remove `update-assets/`, clear the cache and compile themes (if every page fails afterwards, reload PHP-FPM: the command line cannot clear the APCu of PHP-FPM), test the shop. Images on foreign hosts in PDF documents need an entry in `pdf.allowedRemoteHosts` (`config.php`). Way back: switch PHP back, restore files and an emptied database from the backup. nuevo5 is a pre-release, not for production use; the release package is defined with the first release (to be verified).
