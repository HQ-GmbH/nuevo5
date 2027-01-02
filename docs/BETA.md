<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Testversion 1.0.0-beta

Stand: 02.01.2027 · Die Dateien stehen unter [Releases](https://github.com/HQ-GmbH/nuevo5/releases), sobald die Testversion erschienen ist. *English version: [BETA.en.md](./BETA.en.md)*

> [!WARNING]
> **Nur zum Testen, nicht für echte Shops.** Die Beta kann Fehler haben, die Bestellungen, Preise oder Daten betreffen. Nimm sie nur in einer Testumgebung ohne echte Kunden und ohne echte Zahlungen.

## Wofür die Beta da ist

Du kannst nuevo5 ausprobieren, bevor Version 1.0 erscheint, und uns sagen, was nicht klappt. Am meisten helfen uns drei Dinge:

1. nuevo5 neu installieren und einen Shop einrichten,
2. eine **Kopie** Deines Shops von Shopware 5.7.20 umstellen,
3. im neuen Backend die Arbeit erledigen, die Du jeden Tag machst.

Danach folgen weitere Testversionen (`1.0.0-beta.2` …), der Release Candidate (`1.0.0-rc.1`) und Version `1.0.0`. Eine Zusage zu Terminen, Umfang oder Support gibt es nicht.

## Voraussetzungen

- PHP 8.3, 8.4 oder 8.5, empfohlen 8.4
- MySQL ab 8.0 oder MariaDB ab 10.6, empfohlen MySQL 8.4 oder MariaDB 10.11
- eine eigene Subdomain mit eigenem Verzeichnis und eigener, leerer Datenbank, mit einem Passwort geschützt

Alle Einzelheiten: [Systemanforderungen](./SYSTEMANFORDERUNGEN.md).

## Welche Datei wofür

| Datei | Wofür |
|---|---|
| `nuevo5-1.0.0-beta.1-installation.zip` | neuer Shop |
| `nuevo5-1.0.0-beta.1.zip` | Umstieg von Shopware 5.7.20 und Update einer älteren Testversion |
| `nuevo5-umstieg.php` | Assistent für den Umstieg |
| `nuevo5-umstiegs-check.php` | nur die Prüfung vorab, für die Konsole |
| `update.json` | Angaben zum Paket, die der Shop beim Update im Backend liest |
| `nuevo5-1.0.0-beta.1.sha256` | Prüfsummen |
| `nuevo5-1.0.0-beta.1.audit.json` | Nachweis der Prüfung auf bekannte Schwachstellen, zum Installieren nicht nötig |
| `composer.cdx.json` | Stückliste der enthaltenen PHP-Bibliotheken (CycloneDX), zum Installieren nicht nötig |
| `THIRD-PARTY-LICENSES.txt` | Lizenztexte dieser Bibliotheken, zum Installieren nicht nötig |

Lade die Dateien nur aus den [Releases des Projekts auf GitHub](https://github.com/HQ-GmbH/nuevo5/releases); dort ist eine Beta als „Pre-release“ gekennzeichnet. Mit der Prüfsumme siehst Du, ob eine Datei vollständig und unverändert ist. Lege dafür die Datei `.sha256` in denselben Ordner:

- Linux: `sha256sum -c --ignore-missing nuevo5-1.0.0-beta.1.sha256`
- macOS: `shasum -a 256 -c --ignore-missing nuevo5-1.0.0-beta.1.sha256`
- Windows: `certutil -hashfile nuevo5-1.0.0-beta.1.zip SHA256` und das Ergebnis mit der Zeile in der Datei `.sha256` vergleichen

## Neu installieren

1. Leere Datenbank anlegen, Paket `…-installation.zip` in das leere Verzeichnis der Subdomain entpacken, auch die versteckte Datei `.htaccess`. Mit nginx gilt stattdessen die Vorlage `nginx.conf.dist` aus dem Paket.
2. Im Browser `https://test.dein-shop.de/recovery/install/` öffnen und den Schritten folgen.
3. Danach öffnet `/admin/` das neue Backend, `/backend/` das klassische.

Auf der Konsole, im Verzeichnis des Shops:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
php recovery/install/index.php
```

Der Installer fragt auf Englisch ab, was er braucht. Shopname, E-Mail-Adressen, Benutzername und Passwort schlägt er nicht vor. Eine Datenbank wählst Du aus oder lässt sie anlegen, wenn der Benutzer das darf. Kann der Installer den Shop unter der angegebenen Adresse nicht erreichen, meldet er das und fragt, ob es weitergehen soll; ist der Webserver noch nicht eingerichtet, ist das kein Problem. Mit `--no-interaction` müssen alle Angaben als Optionen dabeistehen, sonst bricht er ab, bevor er etwas ändert; alle Optionen zeigt `php recovery/install/index.php --help`.

## Erste Schritte

1. Im neuen Backend anmelden (`/admin/`). Die Checkliste dort zeigt, was noch fehlt: Adresse, Zahlung, Versand, Rechtstexte.
2. Cronjobs einrichten: `php bin/console sw:cron:run`, jede Minute, als Benutzer des Shops. Ohne sie bleiben zum Beispiel Massenbearbeitungen, Importe und Exporte von Artikeln stehen.
3. Beispielartikel, wenn Du sie zum Ausprobieren willst: im neuen Backend auf der Seite „Einrichtung“ oder mit `php bin/console nuevo5:demodata:install`. An beiden Stellen lassen sie sich wieder entfernen, auf der Konsole mit `--remove`. Was Du geändert hast oder selbst benutzt, bleibt.

Hast Du als Sprache des Shops Englisch gewählt, sind einige mitgelieferte Texte trotzdem deutsch, zum Beispiel Shopseiten und Beispieldaten. Prüfe sie vor dem Einsatz.

## Umstieg an einer Kopie testen

Stelle **nie** Deinen echten Shop um. Lege eine Kopie an und folge der Anleitung [Umstieg von Shopware 5](./handbuch/umstieg-von-shopware-5.md). Abschnitt 3 zeigt, wie Du die Kopie anlegst, damit sie keine Post an echte Kunden schickt und nicht mit der Datenbank des echten Shops arbeitet.

**Rückweg:** Der Assistent sichert Dateien und Datenbank, bevor er etwas ändert, und stellt den alten Stand auf Wunsch wieder her ([Abschnitt 9](./handbuch/umstieg-von-shopware-5.md#9-zurück-zum-alten-stand)). Probiere auch das aus.

Zahlungen testest Du nur mit einem Testzugang des Anbieters.

## Neue Testversion einspielen

Spiele jede neue Version zuerst in einer [Kopie des Shops](./handbuch/umstieg-von-shopware-5.md#3-zuerst-mit-einer-testkopie-üben) ein und prüfe sie dort, danach genauso im Shop. Sichere jedes Mal vorher Dateien und Datenbank.

**Im Backend:** Schalte auf der Seite „Updates“ die Updates ein. Der Shop sucht dann einmal täglich in den Releases auf GitHub und meldet neue Versionen auf der Startseite. Dafür müssen die [Cronjobs](#erste-schritte) laufen; sonst suchst Du auf der Seite selbst. Klicke die Meldung an und folge den Schritten. GitHub sieht dabei die IP-Adresse Deines Servers.

**Von Hand:** Entpacke das Paket ohne `-installation` im Namen über die Dateien des Shops, rufe `/recovery/update/` auf und folge den Schritten (auf der Konsole: `php recovery/update/index.php`). Der Zugangscode, nach dem die Seite fragt, steht in der Datei `update-assets/access-code.php`. Lösche am Ende den Ordner `update-assets`. Einen Weg zurück auf eine ältere Testversion gibt es nur über Deine Sicherung: Leere das Verzeichnis und die Datenbank und spiele beides vollständig ein. Ein älteres Paket darüber zu entpacken genügt nicht.

Welche Version läuft, steht im neuen Backend auf der Seite „Updates“ und in der Systeminfo unter „Versionen“, im klassischen Backend unter „?“ › „Über nuevo5“. Dort steht auch 5.7.20: Das ist die Version, auf der nuevo5 beruht. Plugins prüfen diese Nummer.

## Was noch fehlt oder nicht fertig ist

Stand der [Roadmap](./ROADMAP.md) und der [Featureliste](../FEATURELISTE.md) vom 02.01.2027:

- **nuevo5-Store:** noch nicht enthalten. Plugins installierst Du als ZIP-Datei.
- **Neues Backend:** Einstellungen von Plugins mit eigenem Ext-JS-Code (z. B. Schaltflächen) öffnest Du im klassischen Backend; das neue Backend verlinkt es dort.
- **Plugins für Shopware 5:** Viele müssen erst angepasst werden. Dabei hilft das Werkzeug „Plugin anpassen“; verschlüsselte Plugins kann es nicht ändern.
- **Umstieg:** geprüft an Probeshops. Mit einem großen echten Shop und auf gewöhnlichem Webhosting steht die Probe noch aus.
- **Produktexporte:** Der Ausbau der Vorlagen für Google Shopping und Preisportale kommt später.
- **DATEV-Export:** vorhanden, aber noch in Arbeit. Stimme die Ergebnisse mit Deiner Steuerberatung ab.
- **Gutscheine:** Rabattaktionen mit Code sind enthalten. Gutscheine als Zahlungsmittel, bei denen der Rest auf dem Code bleibt, folgen nach der Beta und vor Release 1.0.
- **Barrierefreiheit und Suchmaschinen:** Vieles ist umgesetzt, Prüfungen von Hand und mit echten Shopdaten laufen noch.
- **Updates über das Backend:** ausgeschaltet, bis Du sie auf der Seite „Updates“ einschaltest. Von Hand geht es weiterhin, die Seite nennt die Schritte. Ein Shop mit einer Testversion bekommt dort weitere Testversionen und die fertige Version angeboten, danach nur noch fertige Versionen. Ein Shop mit einer fertigen Version bekommt Testversionen nur, wenn Du „Auch Vorabversionen anbieten“ einschaltest.
- **Sicherheit:** Bekannte Punkte in mitgelieferten Bibliotheken stehen in [`SECURITY.md`](../SECURITY.md), Abschnitt 7.1.

## Fehler melden

1. Sieh in den [Issues](https://github.com/HQ-GmbH/nuevo5/issues) nach, ob der Fehler schon bekannt ist.
2. Lege sonst ein neues Issue mit dem Formular „Fehlerbericht“ an. Nenne die Version von nuevo5, PHP und Datenbank, aktive Plugins und die Schritte bis zum Fehler.
3. **Keine Zugangsdaten und keine Kundendaten** in Text, Protokollen und Bildschirmfotos: keine Passwörter und Schlüssel, keine Namen, Adressen, E-Mail-Adressen oder Bestellungen echter Kunden. Issues sind öffentlich.
4. **Sicherheitslücken nie als Issue**, sondern vertraulich, wie in [`SECURITY.md`](../SECURITY.md) beschrieben.

Fragen gehören in die [Discussions](https://github.com/HQ-GmbH/nuevo5/discussions).

## Sagen, wie der Umstieg lief

Assistent und Umstiegs-Check erstellen auf Wunsch eine kurze Datei mit Versionen, Ergebnissen der Plugins, Warnungen und Hindernissen, ohne Name und Adresse des Shops, Pfade, Zugangsdaten, Kunden- und Bestelldaten. Sie senden nichts. Du siehst vorher, was darin steht, kannst es ändern und gibst die Datei von Hand über das Formular auf nuevo5.de ab, sobald es dort angeboten wird ([Dateiformat](./umstieg-rueckmeldung.md)). Das ist freiwillig. So geht es: [Rückmeldung geben](./handbuch/umstieg-von-shopware-5.md#rückmeldung-geben). Auch Erfolge helfen uns.
