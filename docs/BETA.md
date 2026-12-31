<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Testversion 1.0.0-beta

Stand: 31.12.2026 · Geplant für die Woche ab 18.01.2027, noch nicht erschienen. *English summary at the end.*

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
| `nuevo5-1.0.0-beta.1.sha256` | Prüfsummen |

Lade die Dateien nur aus den [Releases des Projekts auf GitHub](https://github.com/HQ-GmbH/nuevo5/releases). Mit der Prüfsumme siehst Du, ob eine Datei vollständig und unverändert ist: `sha256sum -c nuevo5-1.0.0-beta.1.sha256` (es müssen alle Dateien im selben Ordner liegen).

## Neu installieren

1. Leere Datenbank anlegen, Paket `…-installation.zip` in das leere Verzeichnis der Subdomain entpacken.
2. Im Browser `https://test.dein-shop.de/recovery/install/` öffnen und den Schritten folgen.
3. Danach öffnet `/admin/` das neue Backend, `/backend/` das klassische.

Auf der Konsole, im Verzeichnis des Shops (die Datenbank muss es schon geben):

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
php recovery/install/index.php
```

Der Installer fragt alles ab, was er braucht.

## Umstieg an einer Kopie testen

Stelle **nie** Deinen echten Shop um. Lege eine Kopie an und folge der Anleitung [Umstieg von Shopware 5](./handbuch/umstieg-von-shopware-5.md). Abschnitt 3 zeigt, wie Du die Kopie anlegst, damit sie keine Post an echte Kunden schickt und nicht mit der Datenbank des echten Shops arbeitet.

**Rückweg:** Der Assistent sichert Dateien und Datenbank, bevor er etwas ändert, und stellt den alten Stand auf Wunsch wieder her ([Abschnitt 9](./handbuch/umstieg-von-shopware-5.md#9-zurück-zum-alten-stand)). Probiere auch das aus.

Zahlungen testest Du nur mit einem Testzugang des Anbieters.

## Neue Testversion einspielen

Sichere Dateien und Datenbank. Entpacke das Paket ohne `-installation` im Namen über die Dateien des Shops, rufe `/recovery/update/` auf und folge den Schritten. Der Zugangscode, nach dem die Seite fragt, steht in der Datei `update-assets/access-code.php`. Lösche am Ende den Ordner `update-assets`. Einen Weg zurück auf eine ältere Testversion gibt es nur über Deine Sicherung.

Welche Version läuft, steht im neuen Backend auf der Seite „Updates“ und in der Systeminfo unter „Versionen“, im klassischen Backend unter „?“ › „Über nuevo5“. Dort steht auch 5.7.20: Das ist die Version, auf der nuevo5 beruht. Plugins prüfen diese Nummer.

## Was noch fehlt oder nicht fertig ist

Stand der [Roadmap](./ROADMAP.md) und der [Featureliste](../FEATURELISTE.md) vom 30.12.2026:

- **nuevo5-Store:** noch nicht enthalten. Plugins installierst Du als ZIP-Datei.
- **Neues Backend:** Einstellungen, Plugins, Eigenschaften, Freitextfelder und Inhaltstypen sind noch als „Vorschau“ gekennzeichnet. Was dort fehlt, erledigst Du im klassischen Backend.
- **Plugins für Shopware 5:** Viele müssen erst angepasst werden. Dabei hilft das Werkzeug „Plugin anpassen“; verschlüsselte Plugins kann es nicht ändern.
- **Umstieg:** geprüft an Probeshops. Mit einem großen echten Shop und auf gewöhnlichem Webhosting steht die Probe noch aus.
- **Produktexporte:** Der Ausbau der Vorlagen für Google Shopping und Preisportale kommt später.
- **DATEV-Export:** vorhanden, aber noch in Arbeit. Stimme die Ergebnisse mit Deiner Steuerberatung ab.
- **Barrierefreiheit und Suchmaschinen:** Vieles ist umgesetzt, Prüfungen von Hand und mit echten Shopdaten laufen noch.
- **Updates über das Backend:** nur möglich, wenn die Seite „Updates“ sie anbietet. Sonst spielst Du neue Versionen von Hand ein.
- **Sicherheit:** Bekannte Punkte in mitgelieferten Bibliotheken stehen in [`SECURITY.md`](../SECURITY.md), Abschnitt 7.1.

## Fehler melden

1. Sieh in den [Issues](https://github.com/HQ-GmbH/nuevo5/issues) nach, ob der Fehler schon bekannt ist.
2. Lege sonst ein neues Issue mit dem Formular „Fehlerbericht“ an. Nenne die Version von nuevo5, PHP und Datenbank, aktive Plugins und die Schritte bis zum Fehler.
3. **Keine Zugangsdaten und keine Kundendaten** in Text, Protokollen und Bildschirmfotos: keine Passwörter und Schlüssel, keine Namen, Adressen, E-Mail-Adressen oder Bestellungen echter Kunden. Issues sind öffentlich.
4. **Sicherheitslücken nie als Issue**, sondern vertraulich, wie in [`SECURITY.md`](../SECURITY.md) beschrieben.

Fragen gehören in die [Discussions](https://github.com/HQ-GmbH/nuevo5/discussions).

## Sagen, wie der Umstieg lief

Assistent und Umstiegs-Check erstellen auf Wunsch eine kurze Datei mit Versionen, Ergebnissen der Plugins, Warnungen und Hindernissen, ohne Name und Adresse des Shops, Pfade, Zugangsdaten, Kunden- und Bestelldaten. Sie senden nichts. Du siehst vorher, was darin steht, kannst es ändern und gibst die Datei von Hand über das Formular auf nuevo5.de ab, sobald es dort angeboten wird. So geht es: [Rückmeldung geben](./handbuch/umstieg-von-shopware-5.md#rückmeldung-geben). Auch Erfolge helfen uns.

## English summary

**nuevo5 1.0.0-beta is for testing only, never for a live shop.** It is planned for the week of 18 January 2027 and will be published as a pre-release in the [GitHub releases](https://github.com/HQ-GmbH/nuevo5/releases) of the project.

- **Requirements:** PHP 8.3 to 8.5 (8.4 recommended), MySQL 8.0 or MariaDB 10.6 or later, a separate test domain with its own empty database.
- **New shop:** create an empty database, unpack `nuevo5-1.0.0-beta.1-installation.zip` and open `/recovery/install/`, or run `php recovery/install/index.php`.
- **Migration from Shopware 5.7.20:** only with a **copy** of your shop, using `nuevo5-umstieg.php` and `nuevo5-1.0.0-beta.1.zip` ([guide, German with English summary](./handbuch/umstieg-von-shopware-5.md)). The assistant makes a backup first and can restore it.
- **Next test version:** make a backup, unpack the package without `-installation` over the shop, open `/recovery/update/` (the access code is in `update-assets/access-code.php`), then delete `update-assets`.
- **Version:** shown in the new backend under “Updates” and in the system information, in the classic backend under “?”. The number 5.7.20 next to it is the version nuevo5 is based on; plugins check it.
- **Known gaps:** no nuevo5 Store yet; in the new backend settings, plugins, properties, free text fields and content types are still a preview; many Shopware 5 plugins have to be adapted; the migration has not yet been tried with a large real shop or on ordinary shared hosting; extended product export templates come later; the DATEV export, accessibility and search engine checks are still in progress; known issues of bundled libraries are listed in [`SECURITY.md`](../SECURITY.md), section 7.1.
- **Tell us how the migration went** (voluntary): on request, assistant and check create a short file without shop name, address, paths, access data, customer or order data. They send nothing; you can read and edit it and submit it by hand through the form on nuevo5.de once it is offered there ([format](./umstieg-rueckmeldung.md)).
- **Report bugs** as a [GitHub issue](https://github.com/HQ-GmbH/nuevo5/issues), without any credentials or customer data. Report security vulnerabilities only in private, see [`SECURITY.md`](../SECURITY.md).
