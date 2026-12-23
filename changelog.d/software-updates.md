# Updates aus dem Backend

## CHANGELOG: Hinzugefügt
- **Updates von nuevo5 aus dem Backend** (2026-12-23; neu `engine/Nuevo5/Components/Update/`, `engine/Nuevo5/AdminApi/Controller/SoftwareUpdateController.php`, `engine/Nuevo5/AdminApi/Dashboard/Task/SoftwareUpdateTask.php`, `admin-app/src/features/software-updates/`, `recovery/update/src/AccessGuard.php`, `recovery/update/access-denied.html`, `build/update/`, Migration für `s_nuevo5_update_settings`, `s_nuevo5_update_history` und den Cronjob `Nuevo5UpdateSearch`; geändert `engine/Shopware/Configs/Default.php`, `recovery/update/src/app.php`, `nginx.conf.dist`): Seite „Updates“ mit Suche, Herunterladen, Voraussetzungen, Bestätigung der Sicherung und Übergabe an den Updater. Der Shop prüft die Signatur (Ed25519) der Beschreibung und danach das Paket, bevor er es öffnet, und lehnt ältere, abgelaufene und ausgetauschte Pakete ab. Standardmäßig aus und gesperrt, solange kein öffentlicher Schlüssel im Code steht. Werkzeug zum Signieren mit Anleitung. Den Updater kann nur der Browser bedienen, der das Update gestartet hat, oder die Konsole.
  *Updates of nuevo5 from the backend: search, download, checks, confirmation of the backup and hand-over to the updater. Signature and package are checked before anything is unpacked. Off by default and locked until the project key exists.*

## CHANGELOG: Geändert
- **Klassisches Update-Modul installiert nichts mehr** (2026-12-23; `engine/Shopware/Plugins/Default/Backend/SwagUpdate/`: Aktionen `download`, `unpack` und `startUpdate`): Es verweist auf die Seite „Updates“ im neuen Backend, die nur signierte Pakete annimmt. Updates von Hand mit Paket und Updater bleiben möglich.
  *The classic update module no longer installs packages; it points to the new page. Updates by hand still work.*
- **Updater überspringt ungültige Zeilen der Löschliste** (2026-12-23; `recovery/update/src/CleanupFilesFinder.php`): Leere Zeilen und Angaben, die keine Datei unterhalb des Shops nennen, zählen nicht.
  *The updater skips invalid lines in the list of deleted files.*

- **Updater auf der Konsole öffnet den Shop wieder** (2026-12-23; `recovery/update/src/Command/UpdateCommand.php`): Nach einem Update, das im Backend gestartet wurde, endet die Wartungsseite von selbst. Updates von Hand wie bisher.
  *After an update started in the backend, the console updater opens the shop again.*
- **Updater läuft nach einer Unterbrechung weiter** (2026-12-23; `recovery/update/src/Steps/UnpackStep.php`, `Cleanup.php`, `PathBuilder.php`): Eine schon vorhandene Sicherung ersetzter Dateien in `files/backup/auto_update` hält ihn nicht mehr an. Sie bleibt unter anderem Namen erhalten, bis das Update fertig ist.
  *The updater goes on after an interruption: an existing backup of replaced files no longer stops it.*

## FEATURELISTE: Backend
| Updates von nuevo5 aus dem Backend: signierte Pakete, Prüfung der Voraussetzungen, Übergabe an den Updater; aus, bis der Betreiber es einschaltet, und gesperrt, bis der Schlüssel des Projekts feststeht | in Arbeit | Betreiber | 2026-12-23 | [Updates aus dem Backend](docs/handbuch/STICHPUNKTE.md#updates-aus-dem-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Updates aus dem Backend
<a id="updates-aus-dem-backend"></a>
- Was: Neue Versionen von nuevo5 im Backend suchen, prüfen und installieren. Nichts geschieht von allein.
- Wo: Einstellungen → „Updates“.
- Voraussetzung: Der Server braucht die PHP-Erweiterung „sodium“. Kann der Shop keine Updates installieren, nennt die Seite jeden Grund.
- Einschalten: „Updates über das Backend erlauben“, dann Passwort eingeben. Vorher fragt der Shop keinen anderen Server. Auf Wunsch sucht er einmal täglich und zeigt ein Update auf der Startseite.
- So geht es: „Jetzt nach Updates suchen“, herunterladen, Voraussetzungen prüfen, Sicherung bestätigen, installieren. Danach führt der Updater durch die restlichen Schritte.
- Sicherung: Der Shop legt sie nicht an. Sichere vorher Dateien und Datenbank vom selben Zeitpunkt, außerhalb des Shops.
- Während des Updates sehen Kunden eine Wartungsseite. Schließe den Browser nicht. Ist er doch zu, öffne im selben Browser `/recovery/update/`. Geht das nicht mehr, beendet `php recovery/update/index.php` auf der Konsole das Update und öffnet den Shop wieder.
- Der Updater meldet ein Problem und hat noch nichts ersetzt: Datei `files/update/update.json` löschen, dann ist der Shop mit der alten Version wieder da.
- Abbruch beim Herunterladen oder Entpacken: noch einmal klicken, es geht an derselben Stelle weiter.
- „Die Unterschrift stimmt nicht“ oder „nicht das angekündigte Paket“: Installiere dieses Paket auch nicht von Hand und melde es beim Projekt.
- Updates sperren, z. B. weil der Hoster sie einspielt: `'nuevo5_update' => ['enabled' => false]` in `config.php`.
- Von Hand geht es weiterhin: Dateien des Pakets hochladen, `/recovery/update/` aufrufen.
- Plugins aktualisierst du auf der Seite „Plugins“.
- Rechte: `swagupdate` mit `read`, `update` und `notification` (Hinweis auf der Startseite).

## HANDBUCH: Entwicklung und Betrieb
### Updates signieren
- Technik und Regeln: `docs/backend/software-updates.md`. Schlüssel erzeugen, Paket unterschreiben, Beschreibung erneuern, Schlüssel wechseln: `build/update/README.md`.
- Vor dem ersten Release: öffentlichen Schlüssel, Adresse und Versionsnummer nach `docs/RELEASE-CHECKLISTE.md`, Abschnitt 2b, eintragen.
