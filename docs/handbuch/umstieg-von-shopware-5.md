<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Umstieg von Shopware 5 auf nuevo5

*English version: [umstieg-von-shopware-5.en.md](./umstieg-von-shopware-5.en.md)*

Stand: 31.12.2026 · Mit dem Umstiegs-Assistenten stellst Du einen Shop mit Shopware 5.7 selbst auf nuevo5 um, im Browser oder auf der Konsole. Programmierkenntnisse brauchst Du nicht. Der Assistent prüft den Shop, sichert ihn, schaltet unpassende Plugins ab und bringt Dich bei Bedarf zum alten Stand zurück.

> [!WARNING]
> **nuevo5 ist eine Vorabversion und nicht für den Produktivbetrieb freigegeben** (siehe [`README.md`](../../README.md)). Eine stabile Version gibt es noch nicht. Das Paket einer Testversion steht, sobald sie erschienen ist, unter [Releases](https://github.com/HQ-GmbH/nuevo5/releases) als „Pre-release“. Probiere die Schritte nur in einer **Testkopie** Deines Shops aus.

## Inhalt

1. [Das Wichtigste in Kürze](#1-das-wichtigste-in-kürze)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Zuerst mit einer Testkopie üben](#3-zuerst-mit-einer-testkopie-üben)
4. [Dateien hochladen](#4-dateien-hochladen)
5. [Shop prüfen](#5-shop-prüfen)
6. [Umstellen im Browser](#6-umstellen-im-browser)
7. [Umstellen auf der Konsole](#7-umstellen-auf-der-konsole)
8. [Prüfung nach dem Umstieg](#8-prüfung-nach-dem-umstieg)
9. [Zurück zum alten Stand](#9-zurück-zum-alten-stand)
10. [Wenn etwas hängen bleibt](#10-wenn-etwas-hängen-bleibt)
11. [Neues Backend: wo alles steht](#11-neues-backend-wo-alles-steht)
12. [Ohne Assistenten: alles von Hand](#12-ohne-assistenten-alles-von-hand)
13. [Hilfe](#13-hilfe)

## 1. Das Wichtigste in Kürze

- nuevo5 arbeitet mit Deiner bestehenden Datenbank weiter. Artikel, Kunden, Bestellungen, Medien, Einstellungen und SEO-Adressen bleiben, wo sie sind.
- Shopware 5.7.20 läuft offiziell bis **PHP 8.2**, nuevo5 ab **PHP 8.3**. Deshalb stellst Du PHP mitten im Umstieg um, dann, wenn der Assistent es sagt. Nicht vorher.
- Während des Umstiegs sehen Kunden eine Wartungsseite.
- Vor der ersten Änderung sichert der Assistent Dateien und Datenbank und liest die Sicherung zur Kontrolle wieder ein. Damit kommst Du jederzeit zurück.
- Plugins, die nicht passen, werden abgeschaltet, nicht gelöscht. Der Shop läuft ohne sie weiter.

Ablauf: hochladen → prüfen → starten → warten → PHP umstellen → Updater → Bericht ansehen → aufräumen.

## 2. Voraussetzungen

- **Shopware 5.7.20.** Die Version steht im Backend unter „?“ › „Über Shopware“. Einen älteren Stand bringst Du zuerst mit dem Updater von Shopware auf 5.7.20.
- **PHP 8.3, 8.4 oder 8.5** lässt sich bei Deinem Hoster für die Domain einstellen (oft unter „PHP-Version“ oder „PHP-Einstellungen“). Bis zum Umstieg bleibt PHP auf der alten Version.
- **Datenbank:** MySQL ab 8.0 oder MariaDB ab 10.6, empfohlen MySQL 8.4 oder MariaDB 10.11 ([Gründe](../SYSTEMANFORDERUNGEN.md#datenbank)). Ist sie älter, frage Deinen Hoster nach einer Aktualisierung und prüfe danach zuerst Deinen bestehenden Shop. Der Assistent beginnt sonst nicht.
- **Speicherplatz** für die Sicherung und das Paket. Wie viel, sagt der Assistent. Bilder und hochgeladene Dateien sichert er nur auf Wunsch, denn der Umstieg ändert sie nicht.
- **Zugang zu den Dateien** des Shops per FTP, SFTP oder Dateimanager des Hosters. SSH ist nicht nötig.
- **Eine ruhige Zeit** ohne Bestellungen, für einen kleinen Shop etwa eine Stunde. Sage angebundenen Programmen wie der Warenwirtschaft Bescheid und halte geplante Aufgaben (Cronjobs) an.
- **Zahlung:** Zahlungs-Plugins für Shopware 5 laufen meist nicht unter nuevo5. Kläre vorher, womit Deine Kunden danach zahlen. Vorkasse, Rechnung und Nachnahme sind eingebaut.

## 3. Zuerst mit einer Testkopie üben

Übe den Umstieg einmal mit einer Kopie. Dabei zeigt sich, welche Plugins fehlen und wie lange es dauert.

1. Lege beim Hoster eine Subdomain an, z. B. `test.dein-shop.de`, mit eigenem Verzeichnis, eigener leerer Datenbank und der PHP-Version Deines Shops. Schütze das Verzeichnis mit einem Passwort.
2. Kopiere alle Dateien des Shops dorthin, auch die versteckten wie `.htaccess`.
3. Exportiere die Datenbank des Shops, z. B. in phpMyAdmin, und importiere sie in die leere.
4. Trage in der `config.php` **der Kopie** Name, Benutzer und Passwort der neuen Datenbank ein. Prüfe das zweimal: Sonst arbeitet die Kopie mit den Daten Deines echten Shops.
5. Stelle in der Datenbank der Kopie, Tabelle `s_core_shops`, die Spalten `host` und `hosts` auf die neue Adresse um. In `secure` steht 1, wenn die Subdomain über HTTPS läuft.
6. Leere in der Kopie das Verzeichnis `var/cache` (Unterordner löschen).
7. Damit die Kopie keine Post an echte Kunden schickt: Richte keine Cronjobs ein und stelle im Backend der Kopie unter Einstellungen › Grundeinstellungen › Shopeinstellungen › Mailer die Versandart auf „file“.

Den Assistenten kannst Du in der Kopie beliebig oft laufen lassen: Nimm danach den Rückweg und fange neu an.

## 4. Dateien hochladen

Du brauchst zwei Dateien aus den [Releases des Projekts auf GitHub](https://github.com/HQ-GmbH/nuevo5/releases):

- `nuevo5-<Version>.zip`, das Paket,
- `nuevo5-umstieg.php`, den Assistenten.

Die Datei `nuevo5-<Version>.sha256` daneben enthält die Prüfsummen: Stimmt die Summe des Pakets, die der Assistent anzeigt, mit der Zeile darin überein, ist das Paket vollständig und unverändert.

Lade beide in das **Hauptverzeichnis des Shops**, dorthin, wo `shopware.php` und `config.php` liegen. Das Paket bleibt eine ZIP-Datei: **nicht entpacken** (auf dem Mac entpackt Safari Downloads von selbst; dann mit Rechtsklick „Verknüpfte Datei laden unter …“ laden). Im FTP-Programm die Übertragungsart „binär“ wählen.

## 5. Shop prüfen

Öffne `https://dein-shop.de/nuevo5-umstieg.php`.

1. Der Assistent fragt nach einem **Zugangscode**. Er legt dafür die Datei `nuevo5-umstieg-code.php` neben sich an. Öffne sie per FTP oder im Dateimanager, kopiere den Code und gib ihn ein. So kommt nur hinein, wer an die Dateien des Shops darf.
2. Klicke auf „Shop prüfen“. Das ändert nichts am Shop.
3. Lies das Ergebnis:

| Ergebnis | Bedeutung | Was Du tust |
|---|---|---|
| Fehler | so geht der Umstieg nicht | beheben, dann „Noch einmal prüfen“ |
| Warnung | der Umstieg geht, aber etwas ändert sich für Dich | lesen und entscheiden |
| In Ordnung | passt | nichts |

Jedes aktive Plugin hat ein eigenes Ergebnis mit Gründen und Lizenz:

- **geht:** Es wurde nichts gefunden, was gegen nuevo5 spricht. Das ist kein Versprechen; probiere es in der Testkopie.
- **geht nach Anpassung:** Das Plugin braucht Änderungen. Bei Open-Source-Plugins hilft in einer Testumgebung das Werkzeug [„Plugin anpassen“](./plugin-anpassen.md), sonst der Hersteller.
- **blockiert:** Das Plugin ist verschlüsselt oder nutzt etwas, das es nicht mehr gibt. Frage den Hersteller nach einer Fassung für nuevo5 oder suche Ersatz.

Was nicht passt, ist zum Abschalten angehakt. Lass den Haken im Zweifel stehen: Ein unpassendes Plugin kann den ganzen Shop lahmlegen. Einschalten kannst Du später. Zahlungsarten eines abgeschalteten Plugins schaltet der Assistent mit ab, damit kein Kunde sie wählt; hast Du keine andere Zahlungsart, richte vor dem Umstieg eine ein, z. B. Vorkasse. Manche Plugins ordnen ihre Zahlungsarten nicht zu: Die nennt nach dem Umstieg der Prüfbericht, schalte sie dann sofort von Hand ab.

Steht dort **„Eigene Änderungen an Kerndateien“**, hat jemand Programmdateien von Shopware verändert. nuevo5 ersetzt sie, die Änderung wirkt danach nicht mehr. Der Assistent nennt jede Datei. Frage die Person, die den Shop betreut hat, wofür die Änderung war; sie gehört in ein Plugin oder ein eigenes Theme.

### Was die Prüfung ansieht

- **Shopware-Version:** aus `engine/Shopware/Kernel.php` und den Migrationen in der Datenbank. Alles außer 5.7.20 ist ein Fehler, ebenso ein nicht abgeschlossenes Update. Abgebrochene Migrationen früherer Updates werden gemeldet.
- **Konfiguration:** Liegt neben `config.php` eine `config_production.php`, liest der Shop nur diese. Der Umstieg beginnt erst, wenn alles in `config.php` steht.
- **Datenbank:** Server und Version (`FEHLER` bei MySQL vor 8.0 und MariaDB vor 10.6), Rechte des Datenbank-Benutzers (die Migrationen müssen Tabellen ändern dürfen), Größe.
- **PHP:** Version, benötigte Erweiterungen und Einstellungen in der PHP-Version, mit der Du den Check startest. Findet der Check `php8.3`, `php8.4` oder `php8.5` im Suchpfad, fragt er deren Erweiterungen ab (nur `-v` und `-m`). **Entscheidend ist die neue PHP-Version im Webserver**: Dort müssen alle Erweiterungen installiert sein. Die Kommandozeile hat oft andere Einstellungen als der Webserver.
- **Plugins:** Liste aller installierten Plugins mit Hersteller, Quelle und Lizenz, dazu die Regeln des Werkzeugs „Plugin anpassen“, soweit sie ohne Netz und ohne den neuen Shop auskommen. Warnungen gibt es für aktive Plugins, die
  - verschlüsselt sind (ionCube, SourceGuardian, Zend Guard, phpBolt). Sie laufen nur mit einer Fassung des Herstellers für die neue PHP-Version und dem passenden Loader. Verschlüsselte Plugins kann nur der Hersteller anpassen; der Check meldet sie als Altlast (Shopware hat die ionCube-Prüfung mit Version 5.5 aus dem Plugin-Manager entfernt). Nicht mehr benötigte verschlüsselte Plugins entfernst Du am besten vor dem Umstieg.
  - laut `plugin.xml` bzw. `plugin.json` nur bis zu einer älteren Shopware-Version freigegeben sind.
  - laut `composer.json` keine PHP-Version ab 8.3 erlauben.
  - die PDF-Bibliothek mPDF direkt nutzen (nuevo5 erzeugt Belege mit Dompdf und liefert mPDF nicht mehr mit).
  - Klassen im Namensraum des Kerns anlegen oder Dienste des Kerns ersetzen (Hinweis, keine sichere Erkennung).
  - in der Datenbank installiert sind, deren Dateien aber fehlen.

  Was hilft: beim Hersteller eine Fassung für PHP 8.3+ besorgen oder das Plugin vor dem Umstieg deaktivieren (Backend: Einstellungen > Plugin Manager, oder `php bin/console sw:plugin:deactivate NameDesPlugins`). Der Shop läuft ohne das Plugin weiter.
- **Themes:** welche Themes die Shops nutzen, eigene Themes mit Vererbung, alte Templates aus Shopware 4 und Eingabefelder in eigenen Themes, die nur einen Platzhalter und kein Label haben (wichtig für die Barrierefreiheit).
- **Shop-Pfade:** ob SEO-URLs (Kategorien, Einkaufswelten, Shopseiten) oder Verzeichnisse im Shop mit `admin`, `admin-api` oder `admin-app` beginnen. Unter diesen Pfaden liegt in nuevo5 das neue Backend, und es hat Vorrang. Was hilft: die SEO-URL ändern oder in `config.php` eigene Pfade einstellen, z. B. `'admin' => ['path' => 'verwaltung', 'api_path' => 'verwaltung-api']`. Der Check berücksichtigt Pfade, die schon in `config.php` stehen.
- **Proxy oder Lastverteiler:** ob die Anfrage über einen kommt und seine Adresse in `config.php` unter `trustedproxies` steht. Das geht nur im Browser, also mit dem Assistenten; auf der Konsole nennt der Check nur den Eintrag. Einzelheiten: [Abschnitt 8](#was-sich-mit-nuevo5-ändert).
- **Speicherplatz und Schreibrechte:** genug Platz für Sicherung und Paket; der Umstieg ersetzt fast alle Programmdateien, die müssen beschreibbar sein.
- **Änderungen in nuevo5:** was sich für Dich ändert (abgeschalteter Plugin-Store und Update-Assistent, kein Tracking, News-Widget, Belege mit Dompdf, neutrale Texte) und welche Lizenzen in `s_core_licenses` hinterlegt sind. Sie bleiben beim Umstieg erhalten; der lokale Lizenzmechanismus von Shopware 5 läuft weiter. Vollständig in [`CHANGELOG.md`](../../CHANGELOG.md).
- **Kerndateien:** Vergleich aller Programmdateien mit Prüfsummen von Shopware 5.7.20. Geänderte, fehlende und zusätzliche Dateien werden genannt.

## 6. Umstellen im Browser

1. **„Umstieg starten“** anklicken. Der Shop zeigt jetzt eine Wartungsseite. Ist die Prüfung älter als einen Tag, will der Assistent zuerst eine neue.
2. **Warten.** Der Assistent sichert Dateien und Datenbank, prüft die Sicherung, schaltet Plugins ab und entpackt das Paket. Die Seite lädt sich selbst neu. Je nach Größe dauert das wenige Minuten bis eine halbe Stunde. Du darfst das Fenster schließen; öffne später dieselbe Adresse und klicke „Weitermachen“. Hast Du den Browser beendet, fragt der Assistent wieder nach dem Code aus `nuevo5-umstieg-code.php`.
3. **PHP umstellen.** Sagt der Assistent „Jetzt PHP umstellen“, wähle in der Verwaltung Deines Hosters PHP 8.3, 8.4 oder 8.5 für diese Domain. Das wirkt oft erst nach einigen Minuten. Klicke dann „Noch einmal prüfen“. Fehlt eine PHP-Erweiterung, nennt der Assistent sie; schalte sie an derselben Stelle ein oder frage Deinen Hoster.
4. **„Updater vorbereiten“**, dann **„Updater öffnen“**. Er tauscht die Dateien aus und passt die Datenbank an, das dauert einige Minuten. Zeigt er „Aufräumen“, klicke auf „Weiter“: Damit löschst Du Dateien, die nur Shopware 5 brauchte.
5. **„Zum Backend“** anklicken, wenn „Update abgeschlossen“ erscheint. **Erst damit öffnet der Shop wieder.** Du landest im neuen Backend beim Prüfbericht. Melde Dich mit Deinem gewohnten Benutzer an. Weiter mit [Abschnitt 8](#8-prüfung-nach-dem-umstieg).

## 7. Umstellen auf der Konsole

Für alle mit SSH-Zugang. Arbeite als der Benutzer, dem die Dateien gehören, und im Verzeichnis des Shops. Notiere Dir vorher die PHP-Version der Domain: Für den Rückweg brauchst Du sie wieder, und die Konsole kennt sie nicht.

```bash
php nuevo5-umstieg.php pruefen     # ändert nichts
php nuevo5-umstieg.php umstieg     # sichert, stellt um, vergleicht die Zahlen
```

Der Assistent läuft mit der alten PHP-Version. Für den Updater sucht er selbst nach PHP ab 8.3; findet er keines, nennst Du den Pfad: `--php=/usr/bin/php8.4`. **PHP der Domain** stellst Du im Anschluss beim Hoster um. Bis dahin zeigt der Shop nur eine Fehlermeldung.

| Angabe | Wirkung |
|---|---|
| `--abschalten=A,B` | weitere Plugins abschalten |
| `--behalten=A,B` | diese Plugins nicht abschalten, auch wenn sie nicht passen |
| `--mit-medien` | auch `media/` und `files/` sichern |
| `--ja` | nicht nachfragen |

Alle Befehle: `php nuevo5-umstieg.php hilfe`. Nach einem Abbruch denselben Befehl noch einmal aufrufen.

## 8. Prüfung nach dem Umstieg

Der **Prüfbericht zum Umstieg** im neuen Backend (`https://dein-shop.de/admin/migration-report`, auch über die Suche mit Strg+K) sagt Dir:

- ob jeder Shop erreichbar und sein Theme kompiliert ist,
- ob Artikel, Versandart und Zahlungsart zum Bestellen da sind,
- ob die Zahlen stimmen: Artikel, Preise, Kunden, Bestellungen, Medien, Einstellungen, SEO-Adressen vorher und nachher,
- welche Plugins abgeschaltet wurden und warum,
- welche Kerndateien geändert waren und was noch offen ist.

Das kann der Bericht nicht für Dich tun:

- **Testbestellung** mit jeder Zahlungsart bis zum Ende, samt Bestellmail.
- **Startseite, Kategorie, Artikel, Suche und Kundenkonto** im Browser und auf dem Handy ansehen, vor allem bei einem eigenen Theme.
- **Plugins** nur einzeln und nur in einer passenden Fassung wieder einschalten, danach jedes Mal eine Testbestellung.
- **Cronjobs** und angebundene Programme wieder einschalten. Ruft der Cronjob PHP mit fester Version auf, z. B. `php8.2 bin/console …`, stelle ihn auf die neue um.

**Rückmeldung,** wenn Du magst: Sag uns, wie es lief, am besten vor dem Aufräumen ([Abschnitt 13](#rückmeldung-geben)).

**Aufräumen,** wenn alles läuft: Öffne noch einmal `nuevo5-umstieg.php` und klicke „Assistent und Paket löschen“ (Konsole: `php nuevo5-umstieg.php aufraeumen`). Lade vorher die Sicherung aus `files/backup/nuevo5-umstieg-…` herunter. Sie enthält Kundendaten: Lösche sie auf dem Server, sobald Du sicher nicht zurück willst.

### Was sich mit nuevo5 ändert

Die folgenden Punkte brauchst Du nur, wenn sie auf Deinen Shop zutreffen.

- **Benutzer und Rollen:** Jede Funktion des Backends verlangt jetzt ein Recht des zugehörigen Moduls. Melde Dich mit einem Benutzer jeder Rolle ohne Administratorrechte an, gehe die täglichen Aufgaben durch und ergänze fehlende Rechte in der Benutzerverwaltung. Product Streams und Eigenschaften dürfen nur Rollen öffnen, die schon ein Recht für Artikel, Artikelübersicht oder Kategorien haben; wer sie sonst braucht, etwa für Einkaufswelten, bekommt `productstream` bzw. `property` von Hand. Listen von Kunden, Bestellungen und abgebrochenen Bestellungen zu exportieren ist ein eigenes Recht (`customer`, `order` bzw. `canceledorder` `export`): Rollen, die sie bisher lesen durften, haben es; nimm es denen, die nur nachsehen sollen. Einzelheiten: [`STICHPUNKTE.md`](./STICHPUNKTE.md#rechte-im-klassischen-backend).
- **Uhrzeit der Datenbank:** Lief Deine Datenbank bisher in einer anderen Zeitzone als PHP (oft Weltzeit), stimmen Uhrzeit und Tag neuer Einträge jetzt mit PHP überein. Alte Einträge bleiben, wie sie sind, meist ein bis zwei Stunden zu früh. Einzelheiten: [Systemanforderungen](../SYSTEMANFORDERUNGEN.md#datenbank). Gleiche Zeitzone wie bisher: nichts ändert sich.
- **Einkaufswelten:** Vorhandene Einkaufswelten sehen aus wie bisher, bearbeitet werden sie im neuen Backend unter „Marketing“ → „Einkaufswelten“. Das klassische Modul bleibt von dort über „Im klassischen Backend öffnen“ erreichbar. Einkaufswelten, die sich selbst mit Artikeln füllen, stellst Du nur im neuen Backend ein. Eigene Themes mit einer Vorlage in `widgets/emotion/`, die `index.tpl` nicht erweitert, brauchen dafür einen Block mehr: [`STICHPUNKTE.md`](./STICHPUNKTE.md#einkaufswelten-freie-flaechen).
- **E-Mail-Vorlagen:** Darin sind Variablen, Modifier, Blöcke, `{include}` und alles erlaubt, was Plugins anmelden. Eine Vorlage mit einem gesperrten Befehl verschickt der Shop nicht. Öffne die Systemprüfung im neuen Backend und starte „Befehle in E-Mail-Vorlagen“; sie nennt jede betroffene Vorlage, auch die von Plugins; „Befehle in Dokumenten, Newslettern und Exporten“ prüft die übrigen Vorlagen. Einzelheiten: [E-Mail-Vorlagen](../backend/mail-templates.md#erlaubte-befehle). Dieselben Regeln gelten für Newsletter, Textbausteine der Belege, Produktexporte und SEO-Vorlagen: Erzeuge je einen Beleg und einen Export, sieh eine Newsletter-Vorschau an und baue den SEO-Index neu auf.
- **Kundendaten in E-Mail-Vorlagen:** Der HTML-Teil der mitgelieferten Vorlagen gibt Namen, Anschriften und andere Angaben von Kunden als reinen Text aus. Der Updater ergänzt das nur in Vorlagen, deren HTML-Teil noch dem Auslieferungsstand entspricht. Eigene Vorlagen bleiben unverändert; die Systemprüfung „Kundendaten in E-Mail-Vorlagen“ nennt sie. Ergänze dort `|escape`, z. B. `{$sUser.billing_lastname|escape}`. Einzelheiten: [Angaben von Kunden](../backend/mail-templates.md#angaben-von-kunden).
- **Texte auf Shopseiten:** Hinweise zu Ländern, Beschreibungen von Zahlungsarten, Code-Elemente in Einkaufswelten, die Einstellung „Wesentliche Merkmale“ und Textbausteine können Befehle enthalten und folgen denselben Regeln. Eine Seite fällt deshalb nicht aus: Sie erscheint ohne den gesperrten Befehl. Die Systemprüfung „Befehle in Texten der Shopseiten“ nennt jede Stelle. Braucht Dein Shop einen Befehl, etwa `{action}` in einem Code-Element, erlaubst Du ihn in `config.php`: `'template_security' => ['storefront_tags' => ['action']]`, danach Cache leeren. `'storefront_rules' => false` schaltet die Regeln für diese Texte ab. Einzelheiten: [Texte auf Shopseiten](../backend/mail-templates.md#texte-auf-shopseiten).
- **Antworten von Formularen:** Newsletter-Abmeldung und die Benachrichtigung „wieder verfügbar“ antworten für jede Adresse gleich. Wer sich für einen Artikel ein zweites Mal einträgt, bekommt die Bestätigungsmail noch einmal, aber keinen zweiten Eintrag. Eigene Themes brauchen keine Änderung.
- **Newsletter im Browser:** Links „im Browser ansehen“ in Newslettern, die vor dem Umstieg verschickt wurden, öffnen sich nicht mehr. Neue Newsletter enthalten den neuen Link.
- **Cache:** Nach jedem Update einmal den ganzen Cache leeren, auch einen vorgeschalteten Varnish. Seiten aus dem Cache einer älteren Version passen nicht zu den Kundengruppen der neuen. Erst danach die Systemprüfung öffnen.
- **Systemprüfung:** Im neuen Backend öffnen und die Prüfungen auf Knopfdruck starten: „Befehle in E-Mail-Vorlagen“, „Befehle in Dokumenten, Newslettern und Exporten“, „Befehle in Texten der Shopseiten“ und „Kundendaten in E-Mail-Vorlagen“. „Gespeicherte Kennwörter“ und „Schutz der Zugangsdaten“ laufen von selbst mit.
- **REST-API:** `/api/users` liefert die Stammdaten der Benutzer, keine Anmeldedaten (`apiKey`, `sessionId`, `password`, `encoder`); setzen lassen sie sich. `DELETE /api/shops/{id}` lehnt den Standardshop, aktive Shops und Shops in Verwendung mit Status 409 ab. Einen aktiven Shop vorher mit `PUT` und `{"active": false}` abschalten. Weitere Änderungen für angebundene Programme:
  - Der API-Benutzer braucht die Rechte des Moduls, das dieselben Daten im Backend bearbeitet, z. B. `customer` für Adressen, `performance` für den Cache, `article` für Varianten und `config` zum Ändern von Ländern, Kundengruppen und Shops. Stammdaten wie Länder, Hersteller und Medien darf jeder API-Benutzer lesen. Übersetzungen brauchen das Recht für die übersetzten Daten. Benutzer mit einer Administratorrolle sind nicht betroffen.
  - Kunden, auch in Bestellungen, kommen ohne Anmeldedaten; setzen lassen sich die Felder wie bisher.
  - Bestellungen liefern `temporaryId` immer leer; Filter und Sortierung danach beantwortet die REST-API mit Status 400. Beim Anlegen einer Bestellung lässt sich das Feld setzen.
  - Das eigene SQL der Versandart (`bindSql`, `calculationSql` unter `dispatch`) enthalten Bestelldetails nur mit dem Recht `shipping` / `sql_rule`, sonst `null`.
  - Anmeldung: Basic (Benutzername und API-Schlüssel) funktioniert wie bisher. Digest bleibt eingeschaltet, wenn Dein Shop beim Umstieg schon einen Benutzer mit API-Schlüssel hat, sonst ist es aus. Empfohlen ist Basic über HTTPS: Können das alle angebundenen Programme, schalte Digest aus (neues Backend, Einstellungen > Backend > „Digest-Anmeldung an der REST-API erlauben“).
  - `filter` und `sort` müssen Listen sein, sonst antwortet der Shop mit Status 400. Antworten auf Sammelaufrufe enthalten kein `trace` mehr.
- **Einkaufswelten über das Widget:** Inaktive und zeitlich abgelaufene Einkaufswelten liefert auch die Adresse `/widgets/emotion/index` nicht mehr aus. Die Vorschau im Backend zeigt sie weiter.
- **SVG-Dateien:** Beim Hochladen (Medienverwaltung und REST-API) lehnt der Shop fehlerhafte SVG-Dateien ab. Vorhandene Dateien bleiben unverändert.
- **REST-API, Konfigurator:** Fehlt beim Aktualisieren eines Artikels in `configuratorSet` der Schlüssel `groups`, bleiben Gruppen und Optionen erhalten; Shopware 5.7.20 entfernte sie. Zum Entfernen eine leere Liste senden: `"groups": []`.
- **Filter für Freitextfelder:** Zwei Filter auf dasselbe Feld erscheinen jetzt beide. Der erste heißt intern weiter `product_attribute_<Feld>`, der zweite `product_attribute_<Feld>_2`. Das ist nur für Plugins wichtig, die Filter über diesen Namen suchen.
- **Bestellmail:** Anschriften samt ihren Freitextfeldern stehen darin als reiner Text; HTML-Tags aus Freitextfeldern entfallen.
- **CSV-Dateien:** In den Exporten von Auswertungen, Partner-Statistik und Gutscheincodes beginnt ein Text mit einem Apostroph, wenn sein erstes Zeichen `=`, `+`, `-` oder `@` ist. Zahlen sind unverändert.
- **Cookies vor der Entscheidung des Besuchers:** Setzt der Shop laut „Cookie-Hinweis-Modus“ Cookies erst nach Erlaubnis, gilt das jetzt auch bei ausgeschaltetem HTTP-Cache, zum Beispiel für den Merkzettel (`sUniqueID`) und das Partnerprogramm (`partner`). Ohne Zustimmung findet ein Gast seinen Merkzettel deshalb nicht wieder. Mit eingeschaltetem HTTP-Cache war das bei einzeln wählbaren Cookies schon bisher so; erlaubt der Besucher alle Cookies auf einmal, ist es in beiden Fällen neu. Ein Plugin, das eigene Cookies setzt, meldet sie wie in Shopware 5.6 und 5.7 über `CookieCollector_Collect_Cookies` an; bei einzeln wählbaren Cookies mit HTTP-Cache war das schon bisher nötig. Soll der Shop Cookies ohne Zustimmung setzen, wähle dort „Nur Hinweis anzeigen“.
- **Nummernkreise im klassischen Backend:** Speichern ändert die Nummer nur noch, wenn Du sie selbst geändert hast. Hat der Shop inzwischen eine Nummer vergeben, zeigt das Formular die aktuelle. Würden durch eine kleinere Nummer Nummern ein zweites Mal vergeben, verlangt der Shop eine Bestätigung; gibt es Belege mit höheren Nummern, lehnt er sie ab. Nummernkreise des Shops und der Belegarten lassen sich nicht umbenennen oder löschen. Eigene Programme, die `backend/config/saveValues` aufrufen, können eine Nummer erhöhen; zum Verringern senden sie zusätzlich `numberLoaded` (gelesene Nummer) und `confirmed`.
- **Löschen im klassischen Backend:** Länder, Ländergruppen, Währungen, Sprachen, Einheiten, Preisgruppen und Hersteller, die noch verwendet werden, bleiben bestehen; eine Meldung nennt den Grund. Unter „Abgebrochene Bestellungen“ lassen sich nur abgebrochene Bestellungen ohne Belege löschen.
- **Weitere Änderungen im klassischen Backend:** Eine kopierte Einkaufswelt ist immer inaktiv. Bei Blog-Kommentaren ändert das Modul nur Freigabe und Shop, nicht den Text. Newsletter-Empfänger brauchen eine gültige Adresse und stehen je Gruppe nur einmal. Reste gelöschter Shops unter „Versandkosten“ sind ausgeblendet statt gelöscht; das neue Backend zeigt sie.
- **Klassisches Backend mit eigenen Erweiterungen:** Tabellenspalten ohne `renderer` und Felder vom Typ `displayfield` geben reinen Text aus. HTML zeigen sie nur mit `allowHtml: true`, bei Spalten zusammen mit einem `renderer`. Auswahlfelder ohne eigene `tpl` zeigen ihre Einträge ebenfalls als reinen Text. Namen in Bäumen (`treecolumn`) sind ebenfalls reiner Text, außer mit `allowHtml: true`. Meldungen, Fenster- und Gruppentitel, Hilfetexte und Namen von Freitextfeldern dürfen weiter Formatierungen und Links enthalten, aber keine Skripte und keine Attribute wie `onclick`.
- **Eigene `.htaccess`:** Der Updater ersetzt den Abschnitt zwischen `# BEGIN Shopware` und `# END Shopware`. Was darüber oder darunter steht, bleibt. Eigene Zeilen innerhalb (z. B. `RewriteBase`) trägst Du neu ein; der Umstiegs-Check nennt sie, die alte Datei liegt in der Sicherung. Fehlen die beiden Markierungen, ändert der Updater nichts: Übernimm dann die neuen Zeilen aus `.htaccess.dist`, zuletzt die Regel für `files/update` und `files/backup`. Für nginx gilt dasselbe in Deiner Konfiguration. Beide Vorlagen senden `X-Content-Type-Options: nosniff`: Der Browser nimmt Skripte und Stylesheets nur mit passendem MIME-Typ an. Für die üblichen Dateitypen setzt ihn `.htaccess.dist`; liefert ein Plugin eigene Skripte über PHP aus, muss es ihn selbst senden.
- **Belege:** eine Probe-Rechnung erzeugen und ansehen (Belege entstehen jetzt mit Dompdf). Fehlen Bilder, die auf einem **fremden Host** liegen (z. B. Medien auf S3 oder einem CDN, ein Logo mit fremder Adresse): Aus Sicherheitsgründen lädt nuevo5 sie erst, wenn der Host in `config.php` freigegeben ist, z. B. `'pdf' => ['allowedRemoteHosts' => ['medien.example']]` (nur der Hostname, ohne `https://` und Pfad). Bilder aus Deinem eigenen Shop brauchen keinen Eintrag. Einzelheiten: [`STICHPUNKTE.md`](./STICHPUNKTE.md#pdf-belege-mit-dompdf).
- **Plugins:** vorher deaktivierte Plugins nur einzeln wieder aktivieren, wenn es dafür eine passende Fassung gibt, und nach jedem Plugin Storefront und Bestellung prüfen.
- **Funktionen von Plugins ohne eigenes Recht:** Die Systemprüfung im neuen Backend nennt Funktionen aktiver Plugins, für die es kein Recht gibt. Am Verhalten der Plugins ändert der Shop nichts.
- **Angebundene Programme (REST-API), Dateien:** Bilder, Medien und Downloads, die ein Programm als Adresse schickt, lädt der Shop aus dem Internet (Port 80, 443 oder über 1023) und aus dem Ordner `media` des Shops. Liegen sie woanders, etwa auf einem Server im eigenen Netz, in einem anderen Ordner des Servers oder auf einem FTP-Server, trage die Quelle in `config.php` ein und leere danach den Cache:

  ```php
  'nuevo5_api_files' => [
      'internal_hosts' => ['erp.example:80'],          // Name und Port wie in der Adresse
      'directories' => ['/pfad/zum/shop/media', '/pfad/zum/import'],
      'ftp_hosts' => ['ftp.example'],
  ],
  ```

  Das gilt auch, wenn der Name Deines eigenen Shops auf dem Server zu einer internen Adresse führt, und für Plugins, die Schnittstellen auf Basis der Ressourcen des Shops anbieten. Eigene Ressourcen von Plugins, Kommandozeile und Backend sind nicht betroffen. Ohne Eintrag antwortet die Schnittstelle mit `400` und nennt die Einstellung. Als ESD-Datei nimmt sie dieselben Dateitypen an wie das Backend.
- **Angebundene Programme (REST-API), Inhaltstypen:** Einträge eigener Inhaltstypen (`/api/Custom…`) verlangen jetzt die Rechte des Inhaltstyps, wie im Backend. Gib der Rolle des API-Benutzers die Rechte zum Lesen, Anlegen, Bearbeiten oder Löschen. Rollen mit Vollzugriff haben sie schon.
- **Klassisches Backend mit eigenen Erweiterungen, Aufrufe:** `Order/createDocument` verlangt wie andere ändernde Aktionen das CSRF-Token, nur die Vorschau (`preview=1`) nicht. Ein Plugin, das Belege über einen einfachen Link erzeugt, hängt es an (`__csrf_token`, in Ext JS `Ext.CSRFService.getToken()`) oder ruft die Aktion mit `Ext.Ajax` auf. Themes werden wie Plugins nur noch auf der Seite des neuen Backends hochgeladen. `Mail/getMails` und `Mail/getMailVariables` liefern zu den Variablen der letzten E-Mail nur noch die Namen.
- **Widerrufsfunktion:** Unten auf jeder Seite steht jetzt die Schaltfläche „Vertrag widerrufen“ (gesetzlich vorgeschrieben seit 19.06.2026, § 356a BGB). Einen Testwiderruf mit Deiner eigenen E-Mail-Adresse absenden und prüfen, ob die Eingangsbestätigung ankommt. In der Widerrufsbelehrung den Satz „Sie können Ihr Widerrufsrecht auch online unter … ausüben …“ mit der Adresse `/withdrawal` Deines Shops ergänzen. Nur reine B2B-Shops schalten die Funktion ab (Grundeinstellungen > Storefront > Bestellabschluss). Einzelheiten: [`STICHPUNKTE.md`](./STICHPUNKTE.md#widerrufsfunktion).
- **Gespeicherte Kennwörter:** Der Updater verschlüsselt das SMTP-Passwort und legt den Schlüssel in `config_secrets.php` neben die `config.php`. Diese Datei getrennt von der Datenbank sichern und eine Test-E-Mail senden. Liest ein eigenes Skript das Passwort direkt aus `s_core_config_values`, stelle es auf `Shopware()->Config()` um oder schalte die Verschlüsselung aus: `php bin/console nuevo5:secrets:decrypt`, oder schon vor dem Umstieg `'nuevo5_secrets' => ['enabled' => false]` in der `config.php`. Einstellungen von Plugins bleiben, wie sie sind. Mehrere Webserver, Container, Umzug: [`gespeicherte-kennwoerter.md`](./gespeicherte-kennwoerter.md).
- **Proxy oder Lastverteiler vor dem Shop:** Die Adresse des Proxys muss in der `config.php` unter `trustedproxies` stehen, zum Beispiel `'trustedproxies' => ['127.0.0.1']`. Trage sie am besten schon vor dem Umstieg ein. Das gilt jetzt auch für `X-Forwarded-Host` und die daraus abgeleitete Verschlüsselung. Fehlt der Eintrag, können Links mit `http://` beginnen; der Assistent warnt davor bei „Shop prüfen“ im Browser, nach dem Umstieg die Systemprüfung. Auf der Konsole ist ein Proxy nicht zu erkennen. Setzt der Webserver die Adresse der Besucher schon selbst ein (zum Beispiel nginx mit `realip`) und stimmen Host und HTTPS, ist kein Eintrag nötig. Steht `trustedproxies` schon dort, ändert sich daran nichts. Der Shop wertet ohne eigene Angabe nur noch die Kopfzeilen `X-Forwarded-For`, `-Host`, `-Proto` und `-Port` aus, nicht mehr `Forwarded` und `X-Forwarded-Prefix`. Sendet Dein Proxy nur `Forwarded`, trage neben `trustedproxies` ein: `'trustedheaderset' => \Symfony\Component\HttpFoundation\Request::HEADER_FORWARDED`. Sonst zeigen Links auf `http://`, und alle Besucher haben die Adresse des Proxys. Ein eigener Wert für `trustedheaderset` gilt weiter. Steht dort `-1`, entferne den Eintrag; die Systemprüfung weist darauf hin.
- **Kundenanmeldung:** Passwörter bleiben gültig. Nur wenige mit besonderen Zeichenfolgen, zum Beispiel `<a…=` oder `<%20`, liest der neuere Eingabefilter anders. Betroffene Kunden setzen ihr Passwort über „Passwort vergessen“ neu. Passwörter nur aus Buchstaben und Ziffern sind nicht betroffen.
- **Protokolle:** `var/log/` auf neue Fehlermeldungen prüfen.
- **Systeminfo:** Backend > Einstellungen > Systeminfo zeigt die Systemvoraussetzungen.
- **Wartungsmodus:** Der Umstieg öffnet den Shop selbst wieder. Hast Du ihn vorher unter „Grundeinstellungen“ in den Wartungsmodus gesetzt, schalte ihn dort aus.

> [!NOTE]
> **Neu installieren über einen vorhandenen Shop:** Die Installation startet nur in einem Ordner ohne eingerichteten Shop. Lösche dafür `recovery/install/data/install.lock` und `config.php`, falls vorhanden auch `config_production.php`. Die Datenbank bleibt dabei unberührt; wähle im Installer eine leere.
- **Sicherungen nach dem Umstieg:** `config_secrets.php` (neben der `config.php`) gehört dazu, aber an einen anderen Ort als die Datenbank. Ohne sie sind die gespeicherten Kennwörter einer Datenbanksicherung verloren ([Gespeicherte Kennwörter](./gespeicherte-kennwoerter.md#sicherung)).

## 9. Zurück zum alten Stand

Der Rückweg geht ab dem Moment, in dem die Sicherung fertig ist: während des Umstiegs, mitten im Updater und auch danach, solange die Sicherung da ist.

> [!IMPORTANT]
> Alles, was seit der Sicherung im Shop passiert ist, geht verloren, auch neue Bestellungen. Schreibe sie vorher ab.
>
> Auch die **Nummernkreise** springen auf den Stand der Sicherung zurück. Damit keine Bestell-, Rechnungs- oder Kundennummer zweimal vergeben wird, setze sie danach unter Einstellungen › Grundeinstellungen › Shopeinstellungen › Nummernkreise über die letzte vergebene Nummer.

**Im Browser:**

1. `https://dein-shop.de/nuevo5-umstieg.php` öffnen. Hast Du den Assistenten schon gelöscht, lade ihn noch einmal hoch.
2. „Zurück zum alten Stand …“ anklicken und bestätigen. Der Assistent liest zuerst die Sicherung ganz durch. Ist sie beschädigt, sagt er das und ändert nichts. Danach zeigt der Shop wieder die Wartungsseite.
3. Warten, bis „Der alte Stand ist zurück“ erscheint.
4. PHP beim Hoster auf die alte Version zurückstellen; der Assistent nennt sie. Dann „Noch einmal prüfen“ und „Shop öffnen“.

**Auf der Konsole:** `php nuevo5-umstieg.php zurueck`, danach PHP der Domain auf die notierte Version zurückstellen.

Siehst Du danach im Browser noch Bilder von nuevo5, etwa das Logo, hat er sie gespeichert. Lade die Seite neu mit Strg+F5 (Mac: Cmd+Shift+R).

Dateien, die nuevo5 mitgebracht hat, entfernt der Assistent. Eigene Dateien, die nach der Sicherung dazugekommen sind, bleiben liegen, ebenso neue Bilder und die PDF-Belege der verlorenen Bestellungen in `files/documents`. Hebe die Belege auf.

Ist die Sicherung noch nicht fertig, gibt es nichts zurückzuspielen: „Abbrechen und Shop wieder öffnen“ (Konsole: `abbrechen`) genügt.

## 10. Wenn etwas hängen bleibt

| Was Du siehst | Was hilft |
|---|---|
| Die Seite des Assistenten bleibt stehen oder zeigt einen Fehler 500, 503 oder 504 | Adresse ohne Zusatz neu öffnen, „Weitermachen“. Der Assistent beginnt das letzte Stück noch einmal. |
| „config.php lädt noch eine Datei des abgeschalteten Plugins …“ | Das Plugin hat sich in `config.php` eingetragen und nicht wieder ausgetragen. Kopiere die Datei zur Sicherheit, lösche die Zeile mit `require` und den Eintrag, der die Klasse des Plugins nennt, dann „Weitermachen“. |
| „Das ging nicht“ mit Speicherplatz | Platz schaffen, dann „Weitermachen“ |
| „… kann nicht geschrieben werden“ | Die Dateien gehören einem anderen Benutzer. Bitte Deinen Hoster, die Besitzrechte des Shop-Verzeichnisses zu korrigieren. |
| „Die Sicherung … ist beschädigt“ | Der Rückweg hat nicht begonnen, der Shop bleibt, wie er ist. Hast Du die Sicherung heruntergeladen, lade ihren Ordner wieder nach `files/backup` hoch und versuche es noch einmal. |
| Der Updater zeigt einen Fehler | Fehler notieren, `nuevo5-umstieg.php` öffnen, „Updater fortsetzen“ und dann „Updater öffnen“: Er macht weiter, erledigte Schritte laufen nicht doppelt. Kommt der Fehler wieder, nimm den Rückweg und melde ihn. |
| Der Shop zeigt nach dem Umstieg eine Fehlermeldung zur PHP-Version | PHP der Domain umstellen |
| Der Shop oder das Backend zeigt nach dem Umstieg nur einen Fehler | Meist ist ein Plugin schuld, das nicht abgeschaltet wurde. `nuevo5-umstieg.php` öffnen und „Alle Plugins abschalten“ (Konsole: `plugins-aus`), danach im Backend einzeln wieder einschalten. Hilft das nicht, beim Hoster „PHP neu starten“ ([Hintergrund](./STICHPUNKTE.md#zwischenspeicher-nach-updates)) |
| Der Shop zeigt weiter die Wartungsseite, obwohl der Updater fertig ist | `nuevo5-umstieg.php` öffnen, „Updater fortsetzen“, „Updater öffnen“ und am Ende „Zum Backend“ anklicken; bleibt sie, den Ordner `update-assets/` im Shop löschen |
| „In diesem Shop läuft schon nuevo5“ | Der Umstieg ist fertig. Neue Versionen spielst Du im Backend ein. |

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
| Auswertungen › Übersicht, Statistiken / Diagramme, E-Mail-Benachrichtigung | Marketing › Auswertungen |
| Einstellungen › Shops | Einstellungen › Grundeinstellungen |
| Einstellungen › Wartungsläufe | Einstellungen › Performance |
| Einstellungen › Plugin anpassen, Systemprüfung | neu in nuevo5 |
| Einstellungen › Alle Einstellungen | Einstellungen › Grundeinstellungen; außerdem Zugangsschlüssel, Freitextfeld-Verwaltung und Inhaltstypen |
| Kopfzeile, „Hilfe“ | ?-Menü mit Onlinehilfe, Feedback, Tastaturkürzeln und „Über nuevo5“ |
| Kopfzeile, „Cache leeren“ | Einstellungen › Caches / Performance › Shopcache leeren |

Kunden, Inhalte und Marketing sind sonst unverändert. Einträge von Plugins stehen dort, wo ihr bisheriger Oberpunkt steht. Ein Plugin mit eigenem Hauptpunkt hat einen eigenen Bereich nach „Einstellungen“; ab drei solchen Plugins stehen sie unter „Weitere“.

## 12. Ohne Assistenten: alles von Hand

Nur nötig, wenn der Assistent bei Dir nicht laufen kann. Du brauchst SSH.

**Prüfen:** Den Umstiegs-Check gibt es auch einzeln: [`tools/umstiegs-check/nuevo5-umstiegs-check.php`](../../tools/umstiegs-check/nuevo5-umstiegs-check.php) in das Hauptverzeichnis des Shops legen, `php nuevo5-umstiegs-check.php` aufrufen, danach löschen. Er liest nur und läuft mit PHP 7.4 bis 8.5. Angaben: `--bericht=DATEI`, `--rueckmeldung=DATEI` ([Rückmeldung geben](#rückmeldung-geben)), `--json`, `--ohne-groesse`, `--shop=PFAD`. Exit-Code 0: möglich, 1: mit Warnungen möglich, 2: nicht empfohlen.

**Unpassende Plugins abschalten:** `php bin/console sw:plugin:deactivate NAME`.

**Shop schließen:** im Backend unter Einstellungen › Grundeinstellungen › System › Wartung.

**Sichern,** Dateien und Datenbank direkt nacheinander:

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

**Umstellen:**

1. Paket entpacken und den Inhalt über die Dateien des Shops kopieren. `config.php`, `media/`, `files/` und Deine Plugins sind nicht im Paket und bleiben. Der Ordner `update-assets/` sorgt dafür, dass der Shop geschlossen bleibt.
2. PHP der Domain auf 8.3, 8.4 oder 8.5 umstellen.
3. Updater starten: `php8.4 recovery/update/index.php` (ohne weitere Angabe; beginnt mit der Eingabetaste, Meldungen auf Englisch) oder im Browser `https://dein-shop.de/recovery/update/`. Der Zugangscode dafür steht in `update-assets/access-code.php`.
4. Ordner `update-assets/` löschen, dann `php8.4 bin/console sw:cache:clear` und `php8.4 bin/console sw:theme:cache:generate`.
5. Wartungsmodus ausschalten.

**Zurück:** PHP zurückstellen, das Shop-Verzeichnis umbenennen und die Dateisicherung neu entpacken (nicht darüberkopieren, sonst bleiben Dateien von nuevo5 übrig). Die Datenbank leeren oder eine neue nehmen, dann die Sicherung einspielen: `zcat shop-datenbank-JJJJ-MM-TT.sql.gz | mysql -u BENUTZER -p DATENBANKNAME`. Zuletzt den Cache leeren.

## 13. Hilfe

- Fragen und Probleme: [GitHub-Discussions](https://github.com/HQ-GmbH/nuevo5/discussions) bzw. Issues dieses Projekts, wie in der [`README.md`](../../README.md) beschrieben. Hilfreich ist das Ergebnis der Prüfung. **Den Ordner mit der Sicherung und die Datei mit dem Zugangscode nie weitergeben.**
- **Keine Zugangsdaten, Kundendaten oder anderen personenbezogenen Daten mitschicken.** Der Check gibt das Datenbank-Passwort nicht aus; prüfe die Ausgabe trotzdem vor dem Teilen (Pfade, Shop-Namen, Plugin-Namen).
- Sicherheitslücken nicht öffentlich melden, sondern wie in [`SECURITY.md`](../../SECURITY.md) beschrieben.

### Rückmeldung geben

Freiwillig: Du kannst uns mitteilen, ob der Umstieg geklappt hat, wo es ein Problem gab oder warum Du nicht weiterkommst. Assistent und Umstiegs-Check erstellen dafür eine kurze Datei. **Sie senden nichts.**

| Wo | So geht es |
|---|---|
| Assistent im Browser | „Rückmeldung ansehen“ anklicken: nach dem Umstieg, nach dem Rückweg, bei Hindernissen in der Prüfung, wenn unterwegs etwas nicht geht und auf der Seite „Bereit für nuevo5“. Texte eintragen, Vorschau ansehen, „Datei herunterladen“. |
| Assistent auf der Konsole | `php nuevo5-umstieg.php rueckmeldung` zeigt den Inhalt, mit `--datei=../nuevo5-rueckmeldung.json` speichert er ihn auch. |
| Umstiegs-Check | `php nuevo5-umstiegs-check.php --rueckmeldung=../nuevo5-rueckmeldung.json` speichert die Datei und zeigt sie an. |

- **Darin steht:** Versionen von Shopware, PHP, Datenbank und nuevo5, wie weit der Umstieg ist, bekannte Plugins mit Version und Ergebnis, die Zahl geänderter Kerndateien, Warnungen und Hindernisse als kurze Kennungen.
- **Nicht darin steht:** Name und Adresse des Shops, Pfade, Zugangsdaten, Kunden, Bestellungen und Umsätze. Plugins, die nicht allgemein bekannt sind, heißen „eigenes Plugin 1“, „eigenes Plugin 2“ und so weiter.
- **Ändern:** Die Datei ist Text. Du kannst sie im Texteditor öffnen, Angaben löschen und in `problem` und `erfolg` etwas schreiben. Einen Zeilenumbruch schreibst Du dort als `\n`, ein Anführungszeichen als `\"`. Im Browser macht der Assistent das für Dich.
- **Deine Texte** übernimmt der Assistent, wie Du sie schreibst. Schreibe keine Zugangsdaten, Kundendaten, Namen oder Adressen hinein, und prüfe kopierte Fehlermeldungen darauf.
- **Abgeben:** von Hand über das Formular auf nuevo5.de, sobald es dort angeboten wird. Bis dahin hebe die Datei auf. Eine E-Mail-Adresse brauchst Du nur anzugeben, wenn Du eine Antwort möchtest.

Alle Felder: [Dateiformat](../umstieg-rueckmeldung.md).

---
