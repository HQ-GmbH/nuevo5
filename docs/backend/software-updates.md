# Modul „Updates“

Modulname `software-updates`, Klassen in `Nuevo5\Components\Update`. Endpunkte: [`../admin-api/software-updates.md`](../admin-api/software-updates.md). Ersetzt das Ext-JS-Modul `SwagUpdate` im neuen Backend und nutzt den vorhandenen Updater (`recovery/update`). Updates von Plugins gehören nicht dazu.

Entschieden am 02.01.2027: Updates laufen ohne Signaturschlüssel, wie in Shopware 5. Die Quelle sind die Releases des Projekts auf GitHub.

## Ablauf

1. Betreiber schaltet Updates ein (Passwort nötig): auf der Seite „Updates“ mit einem Knopf, der auch die tägliche Suche einschaltet. Die Checkliste zur Einrichtung erinnert daran (`software-updates`, wegklickbar). Vorher fragt der Shop keinen Server.
2. Suche, auf Knopfdruck oder nachts über den Cronjob `Shopware_CronJob_Nuevo5UpdateSearch` (eigener Schalter; ohne laufende Cronjobs des Shops sucht niemand). Der Shop liest die Liste der Releases und die Beschreibung des neuesten passenden. Ein Fund steht auch auf der Startseite.
3. Herunterladen nach `var/updates/`, in Schritten mit Fortsetzung. Erst wenn Größe und SHA-256 zur Beschreibung passen, wird das ZIP geöffnet. Ein falsches Paket wird gelöscht.
4. Voraussetzungen prüfen, Sicherung bestätigen.
5. Entpacken nach `files/update/`, in Schritten mit Fortsetzung. Am Shop ändert sich noch nichts.
6. Start (Passwort nötig): Der Updater bekommt seine neuen Dateien, `files/update/update.json` entsteht, und der Shop zeigt die Wartungsseite. Der Browser wechselt zum Updater.
7. Nach Erfolg löscht der Updater `files/update/` und das Paket in `var/updates/`, sobald der Shop wieder offen ist (`UpdateLeftovers`). Läuft der Shop mit der neuen Version, gilt das Update als fertig; blieb etwas liegen, löscht es der nächste Aufruf der Seite „Updates“.

## Klassen

| Klasse | Aufgabe |
|---|---|
| `SoftwareUpdates` | Sperrgründe, Suche, Auswahl der Version, Abschluss |
| `UpdateSource`, `Release` | Verbindung zu GitHub, ein Release daraus |
| `UpdateManifest` | Inhalt der Beschreibung |
| `Nuevo5Version` | Version im Code |
| `UpdatePackage`, `PackageContents` | Paket auf der Platte und Regeln für seinen Inhalt |
| `UpdateChecks` | Voraussetzungen |
| `ConfigFile` | Konfigurationsdatei, die statt der `config.php` gelesen wird; nutzt auch der Updater |
| `UpdateSettings` | Schalter, letzte Suche, bisherige Updates |

## Wann nichts eingespielt wird

`SoftwareUpdates::blockers()`; die Seite nennt jeden Grund und öffnet die Anleitung für Updates von Hand. Sonst steht diese Anleitung eingeklappt unter dem Ablauf.

| Code | Grund |
|---|---|
| `locked` | `'nuevo5_update' => ['enabled' => false]` in `config.php` |
| `no_version` | Entwicklungsstand, Platzhalter `___NUEVO5_VERSION___` |
| `no_source` | `nuevo5_update.repository` in `config.php` ist kein gültiges Repository |
| `no_zip` | PHP-Erweiterung fehlt |

## Quelle

`UpdateSource` fragt das Repository `HQ-GmbH/nuevo5`, es steht im Code. Eine Suche braucht in der Regel zwei Abrufe:

1. `https://api.github.com/repos/HQ-GmbH/nuevo5/releases?per_page=100`, weitere Seiten nur, wenn GitHub sie ankündigt (höchstens zehn)
2. `https://github.com/HQ-GmbH/nuevo5/releases/download/<Version>/update.json` des gewählten Release

- Das Paket kommt aus demselben Release. Alle Adressen baut der Code; keine stammt aus einer Antwort.
- Umleitungen sind nur über `https` und nur auf `github.com`, `api.github.com` und Subdomains von `githubusercontent.com` erlaubt. Dort liegen die Dateien der Releases, derzeit auf `release-assets.githubusercontent.com` (geprüft am 02.01.2027; [`api.github.com/meta`](https://api.github.com/meta) nennt `*.githubusercontent.com`). Die Regel nennt keine einzelne Subdomain, damit ein Wechsel bei GitHub die Updates nicht anhält.
- Anfragen tragen nur den User-Agent `nuevo5`, keine Angaben zum Shop. GitHub sieht die IP-Adresse des Servers und welche Dateien er lädt.
- GitHub beantwortet ohne Anmeldung 60 Anfragen je Stunde und IP-Adresse. Deshalb verwendet die Suche ein Ergebnis fünf Minuten lang wieder, nach einem Fehlschlag beim Abruf (`unreachable`) eine Minute, nach dem Erreichen der Grenze (`limited`) eine Stunde. Auch Anfragen, die GitHub mit einem Fehler beantwortet, können mitzählen.
- Entwürfe und Releases, deren Tag keine Version ist, zählen nicht. Der Tag ist die Version ohne „v“, z. B. `1.0.1`.
- Scheitert eine Suche, steht der Grund auf der Seite; ein vorher gefundenes Update bleibt angeboten. Ein zurückgezogenes Release verschwindet mit der nächsten Suche.

Ein anderes Repository, für eine Probe oder eine eigene Fassung, lässt sich nur in `config.php` eintragen, nie im Backend:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
'nuevo5_update' => [
    'enabled' => true,
    'repository' => 'owner/name',
],
```

## Stabile Versionen und Vorabversionen

Als Vorabversion gilt ein Release mit dem Häkchen „Pre-release“ auf GitHub oder mit Zusatz in der Version (`-alpha.N`, `-beta.N`, `-rc.N`).

| Shop | Angebot |
|---|---|
| stabile Version | nur stabile Versionen |
| stabile Version, Schalter „Auch Vorabversionen anbieten“ an (Passwort nötig) | auch Vorabversionen |
| Vorabversion | weitere Vorabversionen und die fertige Version; danach gilt die erste Zeile |

- Eine stabile Version geht immer vor, wenn sie neuer ist als die installierte. So verdeckt eine Beta von 1.1.0 kein Sicherheitsupdate 1.0.1. Ist 1.0.1 installiert, kommt die Beta an die Reihe.
- Nur höhere Versionen als die installierte zählen.
- Ändert der Schalter, ob Vorabversionen zählen, verfällt das gefundene Update; der Benutzer sucht neu. Die Pause nach dem Erreichen der Grenze bleibt.

## Beschreibung

`update.json` liegt neben dem Paket am Release. Felder: `format`, `product`, `version`, `package` (nur Dateiname), `size`, `sha256`, `files`, `unpackedSize`, `minimumVersion`, `minimumPhp`, `minimumMysql`, `minimumMariadb`, `released`, `security`, `notes` (de, en, einfacher Text). `build/update/package.sh` schreibt sie beim Bau des Pakets: [`../../build/update/README.md`](../../build/update/README.md).

- Version in Beschreibung, Release und Paket müssen gleich sein, ebenso die Größe des Pakets in Beschreibung und Release. Sonst meldet die Suche `invalid`.
- Der Shop speichert die Beschreibung und prüft sie bei jeder Benutzung neu.
- Unbekannte Felder werden ignoriert. Wer die Bedeutung eines Felds ändert, erhöht `UpdateManifest::FORMAT`.

## Was die Prüfsumme leistet

Größe und SHA-256 zeigen, dass das Paket vollständig ist und zur Beschreibung passt. Sie belegen nicht, von wem es stammt: Paket und Beschreibung liegen am selben Ort. Dafür stehen `https`, das fest eingetragene Repository und der Schutz des GitHub-Kontos. Wer dort Releases ändern kann, kann Shops ein eigenes Paket anbieten. Deshalb ist ab dem ersten Release Candidate Zwei-Faktor-Anmeldung für alle Personen mit Schreibzugriff Voraussetzung ([Release-Checkliste](../RELEASE-CHECKLISTE.md), Abschnitt 2b).

## Regeln für das Paket

`PackageContents`, beim Bau des Pakets und im Shop gleich: nur einfache relative Pfade, keine Verknüpfungen, keine doppelten Namen; keine `config.php`, keine Dateien in `files/update/`, `var/updates/`, `custom/plugins/*/` oder in `Community` und `Local`; Version im Paket gleich der Version der Beschreibung; mindestens eine Migration in `update-assets/migrations/`. `cleanup.txt` darf keine Daten von Betreibern nennen.

## Voraussetzungen

Fehler halten das Update an, Hinweise muss der Benutzer bestätigen: bisherige Version, PHP, Datenbank, eine andere Konfigurationsdatei als `config.php` (`config_production.php` oder die zur Umgebung des Servers), verknüpfte Verzeichnisse (nach dem Herunterladen alle, in die das Paket schreibt), Schreibrechte in allen Verzeichnissen des Pakets, freier Speicher (Paket, entpackte Dateien, 200 MB Reserve), aktive Plugins anderer Hersteller, geänderte Dateien des Shops. Der Server prüft beim Start alles noch einmal.

## Updater

`update.json` in `files/update/` enthält Sprache, Version, Rücksprungadresse und den Hash eines Zugangscodes. Der Browser schickt den Code einmal per POST, danach steht er in einem Cookie (`recovery/update/src/AccessGuard.php`). Das Cookie gilt einen Tag, auch wenn der Browser zwischendurch geschlossen wird. Sonst geht es auf der Konsole weiter: `php recovery/update/index.php`; danach ist der Shop wieder offen. Hat der Betreiber den Installer gelöscht, kommt er mit dem Paket gesperrt zurück.

Zusätzlich gilt der Code aus der Datei `access-code.php` (`AccessCodeFile`): bei Updates von Hand in `update-assets/`, sonst in `files/update/`. Der Updater legt sie beim ersten Aufruf im Browser an und nennt sie auf der Startseite, auf Deutsch und Englisch. Damit kann weitermachen, wer Zugriff auf die Dateien des Shops hat, auch in einem anderen Browser oder nach einem Abbruch. Kann der Updater die Datei nicht anlegen, zeigt er den Inhalt; ein eigener Code hat mindestens 12 Zeichen. Ein Aufruf der Datei im Browser zeigt nichts. Am Ende verschwindet sie mit den übrigen Dateien des Updates. Updates aus dem Backend und auf der Konsole brauchen diesen Schritt nicht.

Reihenfolge im Browser und auf der Konsole: Dateien ersetzen (nur bei Updates aus dem Backend), `.htaccess`, Migrationen, Textbausteine, alte Dateien entfernen und Caches leeren, Themes abgleichen, Kennwörter verschlüsseln ([Gespeicherte Kennwörter](../handbuch/gespeicherte-kennwoerter.md)). Die Kennwörter kommen zuletzt, weil sie die neuen Tabellen und Klassen brauchen. Misslingt dieser Schritt, bleibt alles lesbar, wie es war, und die Systemprüfung nennt den Grund.

Ersetzte Dateien legt der Updater bis zum Ende des Updates in `files/backup/auto_update` ab. Setzt man ihn nach einer Unterbrechung fort, bekommt der erste Teil den Namen `auto_update_…`; am Ende werden alle Teile gelöscht.

Aufräumen, Abschlussseite und das Öffnen des Shops prüft der Updater selbst, unabhängig vom Skript im Browser (`UpdateProgress`): In `files/update/files` liegt keine Datei mehr, `s_schema_version` kennt alle Migrationen des Pakets, und die Textbausteine sind eingespielt. Das Letzte lässt sich nicht nachsehen und steht deshalb in der Sitzung (`DB_DONE`); ist sie abgelaufen, spielt der Updater sie noch einmal ein. Fehlt ein Schritt, führt er zurück zu „Dateien und Datenbank“ und nennt ihn. Dort startet dann nichts von allein. Bei Updates von Hand kann er nicht erkennen, ob alle Dateien hochgeladen sind. Ohne JavaScript, oder wenn die Skripte nicht laden, zeigt die Seite einen Hinweis und den Befehl für die Konsole.

Nach einem Abbruch bleiben Paket, Migrationen und noch nicht ersetzte Dateien liegen, damit das Update weitergehen kann. Bei Updates von Hand löscht der Updater `update-assets/` nicht, das bleibt Aufgabe des Betreibers.

Bricht der Updater ab, bleibt der Shop auf der Wartungsseite, bis er beendet ist. Wurde noch nichts ersetzt, bringt das Löschen von `files/update/update.json` den Shop zurück.

## Für Entwickler

- Tests stellen GitHub im Speicher nach (`tests/Unit/Components/Update/UpdateWorld.php`) und rufen keinen Server auf.
- Die Spalten `highest_*`, `pre_highest_*` und `pre_manifest` in `s_nuevo5_update_settings` (Migrationen 3224 und 3345) stammen aus der Zeit der Signaturschlüssel. Niemand liest oder schreibt sie mehr.
- Das klassische Modul `SwagUpdate` sucht keine Updates mehr und verweist auf das neue Backend.
- Rechte: `swagupdate` mit `read` und `update`; `notification` genügt für den Hinweis auf der Startseite.
