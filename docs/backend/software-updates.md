# Modul „Updates“

Modulname `software-updates`, Klassen in `Nuevo5\Components\Update`. Endpunkte: [`../admin-api/software-updates.md`](../admin-api/software-updates.md). Ersetzt das Ext-JS-Modul `SwagUpdate` im neuen Backend und nutzt den vorhandenen Updater (`recovery/update`). Updates von Plugins gehören nicht dazu.

## Solange kein Schlüssel im Code steht

Betreiberinnen und Betreiber spielen Updates von Hand ein, zuerst in einer Kopie des Shops (entschieden am 31.12.2026). Meldet der Server den Grund `no_key`, zeigt die Seite dafür eine kurze Anleitung (`ManualUpdate.vue`) statt der Gründe, Schalter und Suche. Die bisherigen Updates erscheinen nur, wenn es welche gibt. Endpunkte, Prüfungen und Updater bleiben unverändert; mit einem Schlüssel in `UpdateKeys` zeigt die Seite wieder den folgenden Ablauf.

## Ablauf

1. Betreiber schaltet Updates über das Backend ein (Passwort nötig). Vorher fragt der Shop keinen Server.
2. Suche: Der Shop holt die unterschriebene Beschreibung, auf Knopfdruck oder nachts über den Cronjob `Shopware_CronJob_Nuevo5UpdateSearch` (eigener Schalter).
3. Herunterladen nach `var/updates/`, in Schritten mit Fortsetzung. Erst wenn Größe und SHA-256 zur Beschreibung passen, wird das ZIP geöffnet. Ein falsches Paket wird gelöscht.
4. Voraussetzungen prüfen, Sicherung bestätigen.
5. Entpacken nach `files/update/`, in Schritten mit Fortsetzung. Am Shop ändert sich noch nichts.
6. Start (Passwort nötig): Der Updater bekommt seine neuen Dateien, `files/update/update.json` entsteht, und der Shop zeigt die Wartungsseite. Der Browser wechselt zum Updater.
7. Nach Erfolg löscht der Updater `files/update/` und das Paket in `var/updates/`, sobald der Shop wieder offen ist (`UpdateLeftovers`). Läuft der Shop mit der neuen Version, gilt das Update als fertig; blieb etwas liegen, löscht es der nächste Aufruf der Seite „Updates“.

## Klassen

| Klasse | Aufgabe |
|---|---|
| `SoftwareUpdates` | Sperrgründe, Suche, gültige Beschreibung, Abschluss |
| `SignedManifest`, `UpdateManifest` | Signatur, danach Inhalt der Beschreibung |
| `UpdateKeys`, `Nuevo5Version` | öffentliche Schlüssel und Version, beide im Code |
| `UpdateSource` | Verbindung zum Server |
| `UpdatePackage`, `PackageContents` | Paket auf der Platte und Regeln für seinen Inhalt |
| `UpdateChecks` | Voraussetzungen |
| `UpdateSettings` | Schalter, letzte Suche, bisherige Updates |

## Wann nichts eingespielt wird

`SoftwareUpdates::blockers()`; die Seite nennt jeden Grund, bei `no_key` zeigt sie stattdessen die Anleitung von oben:

| Code | Grund |
|---|---|
| `locked` | `'nuevo5_update' => ['enabled' => false]` in `config.php` |
| `no_key` | kein öffentlicher Schlüssel im Code |
| `no_version` | Entwicklungsstand, Platzhalter `___NUEVO5_VERSION___` |
| `no_source` | eine Adresse fehlt, die der Shop braucht: `nuevo5_update.url` oder `nuevo5_update.preReleaseUrl` |
| `no_sodium`, `no_zip` | PHP-Erweiterung fehlt |

## Einstellung in `config.php`

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
'nuevo5_update' => [
    'enabled' => true,
    'url' => 'https://updates.example/stable/update.json',
    'preReleaseUrl' => 'https://updates.example/pre-release/update.json',
],
```

Nur `https`, ohne Zugangsdaten und Parameter, Dateiname endet auf `.json`. Das Paket liegt im selben Verzeichnis. Umleitungen sind erlaubt, wenn sie bei `https` bleiben. Anfragen tragen nur den User-Agent `nuevo5`, keine Angaben zum Shop. Ob ein Shop auch die Adresse der Vorabversionen abruft, sieht der Server.

## Stabile Versionen und Vorabversionen

Je Adresse gibt es genau eine Beschreibung. Welche der Shop abfragt, entscheidet `SoftwareUpdates::addresses()`:

| Shop | Adressen | Angebot |
|---|---|---|
| stabile Version | `url` | nur stabile Versionen, auch wenn dort versehentlich eine Vorabversion liegt |
| stabile Version, Schalter „Auch Vorabversionen anbieten“ an (Passwort nötig) | `url` und `preReleaseUrl` | zuerst die neuere stabile Version, danach die Vorabversion |
| Vorabversion | `preReleaseUrl`, dazu `url`, wenn eingetragen | weitere Vorabversionen und die fertige Version; danach gilt die erste Zeile |

- Eine stabile Version geht immer vor, wenn sie neuer ist als die installierte. So verdeckt eine Beta von 1.1.0 kein Sicherheitsupdate 1.0.1. Ist 1.0.1 installiert, kommt die Beta an die Reihe.
- Eine Vorabversion, die älter ist als eine schon gesehene stabile Version, bietet der Shop nicht an.
- Fehlt eine nötige Adresse, weicht der Shop nicht auf die andere aus, sondern nennt `no_source`. Nur ein Shop mit einer Vorabversion kommt ohne `url` aus, solange es noch keine stabile Version gibt.
- Scheitert eine von zwei Adressen, steht der Fehler auf der Seite. Was an der anderen gefunden wurde oder vorher schon da war, bleibt angeboten.
- Gefundenes Update, höchste Version und neuestes Erstelldatum merkt er sich je Adresse. Sonst wäre nach einer gesehenen Beta von 1.1.0 die stabile 1.0.1 „älter“. Eine stabile Version, die er an der Adresse der Vorabversionen sieht, zählt auch an `url` als höchste Version, ihr Erstelldatum nicht.
- Beim Umschalten verfällt das gefundene Update; der Benutzer sucht neu.

## Beschreibung

`update.json` enthält die Beschreibung als Base64 und eine oder mehrere Unterschriften (Ed25519). Unterschrieben sind genau die Bytes der Beschreibung mit einem festen Text davor. Felder: `format`, `product`, `version`, `package` (nur Dateiname), `size`, `sha256`, `files`, `unpackedSize`, `minimumVersion`, `minimumPhp`, `minimumMysql`, `minimumMariadb`, `created`, `released`, `expires`, `security`, `notes` (de, en, einfacher Text). Werkzeug: [`../../build/update/README.md`](../../build/update/README.md).

- Der Shop prüft die Unterschrift bei jeder Benutzung neu, auch die der gespeicherten Beschreibung.
- Er merkt sich je Adresse die höchste Version und das neueste Erstelldatum, die er gesehen hat. Älteres lehnt er ab (`rollback`), Abgelaufenes ebenso (`expired`).
- `created` ist das Datum der Beschreibung und wird beim Erneuern neu gesetzt. `released` ist der Tag der Veröffentlichung, bleibt dabei gleich und steht auf der Seite. Fehlt es, gilt `created`.
- Eine Beschreibung gilt höchstens 90 Tage. `php build/update/update.php expiry` erinnert ab 21 Tagen vor Ablauf.
- Liegt eine Vorabversion (`1.0.0-beta.1`, `-rc.1`) an der Adresse der stabilen Versionen, gilt für Shops dort: kein Update, und sie zählt nicht als höchste gesehene Version. Mehr: [`../../build/update/README.md`](../../build/update/README.md), Abschnitt „Vorabversionen“.
- Unbekannte Felder werden ignoriert. Wer die Bedeutung eines Felds ändert, erhöht `UpdateManifest::FORMAT`.

## Regeln für das Paket

`PackageContents`, beim Unterschreiben und im Shop gleich: nur einfache relative Pfade, keine Verknüpfungen, keine doppelten Namen; keine `config.php`, keine Dateien in `files/update/`, `var/updates/`, `custom/plugins/*/` oder in `Community` und `Local`; Version im Paket gleich der Version der Beschreibung; mindestens eine Migration in `update-assets/migrations/`. `cleanup.txt` darf keine Daten von Betreibern nennen.

## Voraussetzungen

Fehler halten das Update an, Hinweise muss der Benutzer bestätigen: bisherige Version, PHP, Datenbank, verknüpfte Verzeichnisse (nach dem Herunterladen alle, in die das Paket schreibt), Schreibrechte in allen Verzeichnissen des Pakets, freier Speicher (Paket, entpackte Dateien, 200 MB Reserve), aktive Plugins anderer Hersteller, geänderte Dateien des Shops. Der Server prüft beim Start alles noch einmal.

## Updater

`update.json` in `files/update/` enthält Sprache, Version, Rücksprungadresse und den Hash eines Zugangscodes. Der Browser schickt den Code einmal per POST, danach steht er in einem Cookie (`recovery/update/src/AccessGuard.php`). Das Cookie gilt einen Tag, auch wenn der Browser zwischendurch geschlossen wird. Sonst geht es auf der Konsole weiter: `php recovery/update/index.php`; danach ist der Shop wieder offen. Hat der Betreiber den Installer gelöscht, kommt er mit dem Paket gesperrt zurück.

Zusätzlich gilt der Code aus der Datei `access-code.php` (`AccessCodeFile`): bei Updates von Hand in `update-assets/`, sonst in `files/update/`. Der Updater legt sie beim ersten Aufruf im Browser an und nennt sie auf der Startseite, auf Deutsch und Englisch. Damit kann weitermachen, wer Zugriff auf die Dateien des Shops hat, auch in einem anderen Browser oder nach einem Abbruch. Kann der Updater die Datei nicht anlegen, zeigt er den Inhalt; ein eigener Code hat mindestens 12 Zeichen. Ein Aufruf der Datei im Browser zeigt nichts. Am Ende verschwindet sie mit den übrigen Dateien des Updates. Updates aus dem Backend und auf der Konsole brauchen diesen Schritt nicht.

Reihenfolge im Browser und auf der Konsole: Dateien ersetzen (nur bei Updates aus dem Backend), `.htaccess`, Migrationen, Textbausteine, alte Dateien entfernen und Caches leeren, Themes abgleichen, Kennwörter verschlüsseln ([Gespeicherte Kennwörter](../handbuch/gespeicherte-kennwoerter.md)). Die Kennwörter kommen zuletzt, weil sie die neuen Tabellen und Klassen brauchen. Misslingt dieser Schritt, bleibt alles lesbar, wie es war, und die Systemprüfung nennt den Grund.

Ersetzte Dateien legt der Updater bis zum Ende des Updates in `files/backup/auto_update` ab. Setzt man ihn nach einer Unterbrechung fort, bekommt der erste Teil den Namen `auto_update_…`; am Ende werden alle Teile gelöscht.

Nach einem Abbruch bleiben Paket, Migrationen und noch nicht ersetzte Dateien liegen, damit das Update weitergehen kann. Bei Updates von Hand löscht der Updater `update-assets/` nicht, das bleibt Aufgabe des Betreibers.

Bricht der Updater ab, bleibt der Shop auf der Wartungsseite, bis er beendet ist. Wurde noch nichts ersetzt, bringt das Löschen von `files/update/update.json` den Shop zurück.

## Für Entwickler

- Zwei Schlüssel, Haupt- und Ersatzschlüssel; der Shop nimmt beide an. Ein Test verlangt, dass entweder beide oder keiner im Code stehen.
- Schlüssel gehören in den Code, nie in eine Einstellung oder die Datenbank.
- Tests erzeugen ihre Schlüssel selbst (`tests/Unit/Components/Update/UpdateWorld.php`) und rufen keinen Server auf.
- Rechte: `swagupdate` mit `read` und `update`; `notification` genügt für den Hinweis auf der Startseite.
