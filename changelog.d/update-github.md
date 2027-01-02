# Updates aus den Releases auf GitHub

## CHANGELOG: Geändert
- **Updates aus dem Backend ohne Signaturschlüssel** (2027-01-02; neu `engine/Nuevo5/Components/Update/Release.php`, `admin-app/src/features/software-updates/TurnOnCard.vue`, `admin-app/src/features/software-updates/SearchResult.vue`; geändert `engine/Nuevo5/Components/Update/`, `engine/Nuevo5/AdminApi/Controller/SoftwareUpdateController.php`, `engine/Nuevo5/AdminApi/Dashboard/Task/SoftwareUpdateTask.php`, `engine/Shopware/Configs/Default.php`, `admin-app/src/features/software-updates/`, `docs/admin-api/`; entfernt `SignedManifest.php`, `UpdateKeys.php`): Neue Versionen kommen aus den Releases des Projekts auf GitHub und lassen sich im neuen Backend installieren. Der Shop vergleicht Größe und SHA-256, bevor er das Paket öffnet. Ein Schritt schaltet Updates und tägliche Suche ein; vorher fragt der Shop keinen Server. In `config.php` ersetzt `nuevo5_update.repository` die Einträge `url` und `preReleaseUrl`. Die PHP-Erweiterung „sodium“ ist dafür nicht mehr nötig.
  *Updates from the backend come from the releases of the project on GitHub, without signing keys. Size and SHA-256 are checked before the package is opened. Off until switched on. `nuevo5_update.repository` replaces `url` and `preReleaseUrl`.*
- **Beschreibung für Updates entsteht beim Bau des Pakets** (2027-01-02; neu `build/update/release.json`; geändert `build/update/package.sh`, `build/update/update.php`, `build/update/AuditEvidence.php`, `docs/RELEASE-CHECKLISTE.md`): `package.sh` schreibt `update.json` neben das Paket. Die Befehle zum Erzeugen von Schlüsseln, Unterschreiben, Erneuern und Erinnern entfallen. Ab RC 1 ist Zwei-Faktor-Anmeldung für alle Personen mit Schreibzugriff auf das Repository Voraussetzung.
  *`package.sh` writes the description of an update. The commands for keys and signatures are gone.*
- **Checkliste zur Einrichtung erinnert an Updates** (2027-01-02; `engine/Nuevo5/AdminApi/Setup/SetupItems.php`, `admin-app/src/features/setup-checklist/`): neuer Punkt, solange Updates möglich, aber ausgeschaltet sind. Er lässt sich als nicht nötig kennzeichnen.
  *Setup checklist: new item until updates are switched on.*

## CHANGELOG: Entfernt
- **Suche nach Updates im klassischen Modul „SwagUpdate“** (2027-01-02; `engine/Shopware/Plugins/Default/Backend/SwagUpdate/`, `engine/Shopware/Configs/Default.php`): Das Modul fragt keinen Server mehr und bietet keine Updates an, auch nicht mit alten Einträgen in `config.php`. Die Einstellungen unter `update` und der Dienst `update_api_client` entfallen; das Fenster verweist auf das neue Backend.
  *The classic module "SwagUpdate" no longer searches for updates; the settings below `update` and the service `update_api_client` are gone.*

## FEATURELISTE: Backend
<!-- ersetzt: Updates von nuevo5: Anleitung -->
| Updates von nuevo5 im Backend: neue Version aus den Releases auf GitHub suchen, prüfen und installieren; tägliche Suche mit Hinweis auf der Startseite; Anleitung für Updates von Hand | umgesetzt | Betreiber | 2026-12-23, erweitert 2027-01-02 | [Updates aus dem Backend](docs/handbuch/STICHPUNKTE.md#updates-aus-dem-backend) |
<!-- ersetzt: Vorabversionen (Beta, Release Candidate) -->
| Vorabversionen (Beta, Release Candidate) im Backend: für Shops mit einer Vorabversion von allein, für alle anderen nur nach Einschalten mit Passwort | umgesetzt | Betreiber | 2026-12-31 | [Updates aus dem Backend](docs/handbuch/STICHPUNKTE.md#updates-aus-dem-backend) |
<!-- ersetzt: Einrichtung im neuen Backend: Checkliste -->
| Einrichtung im neuen Backend: Checkliste mit zwölf Punkten, Kachel auf der Startseite, „nicht nötig“ mit Grund | umgesetzt | Betreiber | 2026-12-31, erweitert 2027-01-02 | [Einrichtung](docs/handbuch/STICHPUNKTE.md#einrichtung-des-shops) |
<!-- ersetzt: SwagUpdate: Versionsvergleich entfernt -->
| SwagUpdate: Versionsvergleich; das Modul sucht keine Updates mehr | entfernt | Betreiber | 2026-12-11, entfernt 2027-01-02 | [Korrektur Versionsvergleich im Update](docs/handbuch/STICHPUNKTE.md#korrektur-versionsvergleich-im-update) |

## FEATURELISTE: Verbindungen nach außen und Datenschutz
<!-- ersetzt: Backend-Update (SwagUpdate) standardmäßig aus -->
| Klassisches Backend-Update (SwagUpdate) ohne Suche nach Updates; sie stehen im neuen Backend | umgesetzt | Betreiber | 2026-12-11, geändert 2027-01-02 | [Backend-Update abgeschaltet](docs/handbuch/STICHPUNKTE.md#backend-update-abgeschaltet) |

## HANDBUCH: Betreiberinnen und Betreiber
### Backend-Update abgeschaltet
<!-- ersetzt -->

- Was: Das Update im klassischen Backend (Plugin SwagUpdate) sucht nichts und bietet nichts an. Es hätte das Paket der shopware AG eingespielt und die Änderungen von nuevo5 überschrieben. Das Fenster verweist auf das neue Backend, siehe [Updates aus dem Backend](#updates-aus-dem-backend).
- Einträge unter `update` in einer alten `config.php` haben keine Wirkung mehr und können weg.
- Fundstellen: `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Components/UpdateCheck.php`, `tests/Unit/Plugin/Backend/SwagUpdate/Components/UpdateSourceTest.php`.

### JavaScript-Komprimierung der Themes
<!-- ersetzt -->

- Was: Ist die Komprimierung in den Theme-Einstellungen an, fasst der Theme-Compiler alle Skripte zusammen. Für die Skripte des Themes „Responsive“ nimmt er minimierte Kopien aus dem Release-Paket, alles andere (eigene Themes, Plugins, geänderte Dateien) komprimiert `matthiasmullie/minify` (1.3, MIT). Kommentare mit `/*!` bleiben erhalten.
- Kopien: `themes/Frontend/Responsive/javascript.min.json`, geschrieben von `npm run build` (oder `npm run theme-javascript`) in `admin-app/`, nicht eingecheckt. Zu jeder Datei steht die SHA-256-Prüfsumme der Quelle; passt sie nicht, gilt die Quelle. Ohne die Datei (Installation aus dem Repository) ist die Ausgabe wie vorher.
- Umbenannt sind nur lokale Variablen. Namen von Funktionen, Plugins, Optionen, Methoden und Ereignissen sowie die Reihenfolge der Dateien bleiben.
- Prüfung: `php .github/scripts/check-theme-javascript.php [<Verzeichnis>]` in der CI und vor dem Packen; `build/update/package.sh` bricht bei einem Paket ohne passende Kopien ab.
- flatpickr: `nuevo5.flatpickr.js` lädt die Bibliothek beim ersten Datumsfeld oder beim ersten Zugriff eines Skripts. Hinweise für Plugins: [`plugin-anpassen.md`](./plugin-anpassen.md), Abschnitt 6.
- Wo: Klassen `Shopware\Components\Theme\Compiler`, `Nuevo5\Components\Theme\MinifiedJavascript`, `Shopware\Components\Theme\Compressor\Js`; Konsolenbefehl `bin/console sw:theme:cache:generate`.
- Tests: `tests/Unit/Components/Theme/MinifiedJavascriptTest.php`, `admin-app/tests/theme-javascript.test.ts`, `themes/Frontend/Responsive/tests/nuevo5.flatpickr-spec.js`.

### Korrektur Versionsvergleich im Update
<!-- ersetzt -->

- Entfällt seit 02.01.2027: Das Plugin SwagUpdate vergleicht keine Versionen mehr, siehe „Backend-Update abgeschaltet“.

### Einrichtung des Shops
- Updates von nuevo5 (seit 02.01.2027): eigener Punkt der Checkliste, offen, bis du Updates eingeschaltet oder als nicht nötig gekennzeichnet hast.

### Updates aus dem Backend
<!-- ersetzt -->

<a id="updates-aus-dem-backend"></a>
- Wo: Einstellungen → „Updates“. Die Seite nennt die installierte Version.
- Einschalten: „Updates einschalten“, dann Passwort eingeben. Der Shop sucht danach einmal täglich in den Releases von nuevo5 auf GitHub und zeigt eine neue Version auf der Startseite. Vorher fragt er dort nicht nach. GitHub sieht die IP-Adresse deines Servers, sonst nichts über deinen Shop.
- Installiert wird nur, was du selbst startest.

So geht es:

1. Zuerst in einer Kopie des Shops: Kopie anlegen ([Zuerst mit einer Testkopie üben](./umstieg-von-shopware-5.md#3-zuerst-mit-einer-testkopie-üben)), dort die Seite „Updates“ öffnen und das Update installieren. Funktionieren Shop, Plugins und Theme, ist dein Shop an der Reihe.
2. Meldung auf der Startseite anklicken oder „Jetzt nach Updates suchen“.
3. Paket herunterladen. Der Shop vergleicht Größe und Prüfsumme mit den Angaben im Release.
4. Voraussetzungen prüfen.
5. Sicherung bestätigen. Der Shop legt sie nicht an: Sichere vorher Dateien und Datenbank vom selben Zeitpunkt, außerhalb des Shops. Nur damit geht es zurück.
6. Installieren, Passwort eingeben. Danach führt der Updater durch die restlichen Schritte.

- Während des Updates sehen Kunden eine Wartungsseite. Schließe den Browser nicht. Ist er doch zu, öffne im selben Browser `/recovery/update/`. Geht das nicht mehr, beendet `php recovery/update/index.php` auf der Konsole das Update und öffnet den Shop wieder.
- Der Updater meldet ein Problem und hat noch nichts ersetzt: Datei `files/update/update.json` löschen, dann ist der Shop mit der alten Version wieder da.
- Abbruch beim Herunterladen oder Entpacken: noch einmal klicken, es geht an derselben Stelle weiter.
- „GitHub nimmt gerade keine Anfragen mehr an“: GitHub beantwortet je IP-Adresse nur eine bestimmte Zahl von Anfragen pro Stunde. Auf einem geteilten Server zählen andere mit. Warte eine Stunde. Eine neue Suche fragt vorher nicht nach; beim Herunterladen fragt der Shop bei jedem Klick erneut.
- „Nicht das angekündigte Paket“: Der Shop hat es gelöscht. Lade es noch einmal herunter. Bleibt es dabei, installiere es auch nicht von Hand und melde es beim Projekt.
- Betas und Release Candidates: Ein Shop mit einer Vorabversion bekommt weitere und die fertige Version. Ein Shop mit einer fertigen Version bekommt sie nur mit „Auch Vorabversionen anbieten“.
- Plugins aktualisierst du auf der Seite „Plugins“.
- Updates sperren, z. B. weil der Hoster sie einspielt: `'nuevo5_update' => ['enabled' => false]` in `config.php`.
- Rechte: `swagupdate` mit `read`, `update` und `notification` (Hinweis auf der Startseite).

Andere Möglichkeit, von Hand (die Seite zeigt die Schritte unten):

1. Dateien und Datenbank sichern.
2. In einer Kopie einspielen: Paket ohne `-installation` im Namen über die Dateien hochladen, `/recovery/update/` aufrufen. Der Zugangscode steht in `update-assets/access-code.php`. Danach `update-assets` löschen.
3. Prüfen: Startseite, Kategorien, Artikel, Suche, Testbestellung, Backend, Plugins, Systemprüfung.
4. Im Shop frisch sichern und genauso vorgehen.

In beiden Fällen:

- Der Updater liest nur `config.php`. Steht deine Konfiguration in einer `config_production.php` oder einer `config_<umgebung>.php`, übernimm sie vor dem Update in die `config.php` und verschiebe die andere Datei aus dem Ordner des Shops (`config_secrets.php` bleibt). Sonst kann der Updater eine andere Datenbank ändern als die des Shops.
- Gibt es eine `config_production.php`, meldet es die Seite „Updates“ unter „Voraussetzungen prüfen“ und startet das Update nicht. Auch der Updater hält dann vor dem ersten Schritt an („The updater reads only config.php …“). Dasselbe gilt für die `config_<umgebung>.php`, wenn `SHOPWARE_ENV` auf dem Server gesetzt ist oder du den Updater mit `--env=<umgebung>` startest. Eine andere `config_<umgebung>.php` erkennen beide nicht, weil sie auch ein Überbleibsel sein kann; verschiebe sie vor dem Update selbst.
- Meldet der Updater „Unknown time zone“, steht in der `config.php` unter `phpsettings` bei `date.timezone` ein Name, den PHP nicht kennt. Berichtige ihn und starte das Update erneut, zum Beispiel mit `Europe/Berlin`.
- „The time zone in config.php … is empty“: Trage dort eine Zeitzone ein oder lösche die Zeile. Dann gilt `Europe/Berlin`.

## HANDBUCH: Entwicklung und Betrieb
### Updates signieren
<!-- ersetzt -->

- Entfällt seit 02.01.2027: Updates brauchen keine Signaturschlüssel mehr, siehe [Pakete und Vorabversionen](#pakete-und-vorabversionen).

### Pakete und Vorabversionen
<!-- ersetzt -->

- Zwei Versionen: die von nuevo5 (`Nuevo5Version`, Anzeige und Updates) und die der Plugins (`shopware.release.version`, immer 5.7.20). Im Repository stehen Platzhalter, `build/update/package.sh` ersetzt sie.
- Vor dem Bau `build/update/release.json` anpassen: Version, älteste Version für ein direktes Update, Sicherheitsupdate ja oder nein, Hinweise auf Deutsch und Englisch. Daraus entsteht `update.json` neben dem Paket.
- Shops holen Updates aus den Releases auf GitHub. Tag ist die Version ohne „v“. Release als Entwurf anlegen, alle Dateien hochladen, Vorabversionen (`-alpha.N`, `-beta.N`, `-rc.N`) als „Pre-release“ kennzeichnen, dann veröffentlichen.
- Prüfsumme und Paket liegen am selben Ort, die Herkunft sichert das GitHub-Konto. Ab RC 1 ist Zwei-Faktor-Anmeldung für alle Personen mit Schreibzugriff Voraussetzung.
- Anleitung: [`build/update/README.md`](../../build/update/README.md), Technik: [`docs/backend/software-updates.md`](../backend/software-updates.md), Hinweise für Tester: [`docs/BETA.md`](../BETA.md).
- *Shops take updates from the releases on GitHub. The tag is the version without "v". Create the release as a draft, upload all files, mark pre-releases, then publish. `package.sh` writes `update.json` from `build/update/release.json`.*
