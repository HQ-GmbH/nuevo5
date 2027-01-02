# Schritte des Updaters

## CHANGELOG: Behoben
- **Updater räumt erst auf und öffnet den Shop erst, wenn alle Schritte davor fertig sind** (2027-01-02; neu `recovery/update/src/UpdateProgress.php`; geändert `recovery/update/src/app.php`, `UpdateRun.php`, `UpdateLeftovers.php`, `Controller/BatchController.php`, `Controller/CleanupController.php`, `DependencyInjection/Container.php`, `recovery/update/templates/`, `recovery/update/assets/javascript/`, `recovery/update/data/lang/`): Luden im Browser die Skripte des Updaters nicht, führte „Weiter“ am Ersetzen der Dateien und an den Migrationen vorbei zum Aufräumen. Jetzt prüft der Updater bei jedem Aufruf, ob noch Dateien oder Migrationen offen sind und ob die Textbausteine eingespielt wurden. Fehlt etwas, führt er zurück, nennt den offenen Schritt und wartet auf „Starten“. Ohne JavaScript nennt die Seite die Ursache und den Befehl für die Konsole. Nach einem Abbruch, auf der Konsole und ohne neue Migrationen geht das Update weiter wie bisher.
  *The updater deletes old files and opens the shop only after files, migrations and snippets are done, whatever the browser asks for; otherwise it names the open step. Without JavaScript the page says so and names the command for the console.*
- **Entwicklungs-Webserver liefert die gemeinsamen Dateien von Installer und Updater aus** (2027-01-02; `build/server/router.php`): `recovery/common/assets/` fehlte.
  *The development web server delivers `recovery/common/assets/`.*
- **Einrichtungs-Checkliste: Knopf bei eingeschalteten oder gesperrten Updates** (2027-01-02; `admin-app/src/features/setup-checklist/`): Er heißt dort „Updates öffnen“ statt „Updates einschalten“.
  *Setup checklist: the button reads "Open updates" if there is nothing to switch on.*

## CHANGELOG: Geändert
- **Updates: Hinweis auf die Cronjobs beim Einschalten** (2027-01-02; `admin-app/src/features/software-updates/i18n.ts`, `docs/BETA.md`, `docs/BETA.en.md`): Die tägliche Suche braucht laufende Cronjobs.
  *Switching on updates mentions that the daily search needs running cron jobs.*
- **Neue Beschreibung eines Pakets erneuert auch die Prüfsumme** (2027-01-02; `build/update/update.php`, `build/update/README.md`): `describe` trägt die Prüfsumme der neuen `update.json` in die Datei `nuevo5-<Version>.sha256` ein, wenn sie neben dem Paket liegt.
  *`describe` renews the checksum of `update.json` in the checksum file next to the package.*

## HANDBUCH: Betreiberinnen und Betreiber
### Updates aus dem Backend

Die tägliche Suche läuft nur, wenn die Cronjobs des Shops laufen. Ohne sie suchst du mit „Jetzt nach Updates suchen“.

Meldungen des Updaters:

- „Das Update ist noch nicht fertig“: Es fehlen Dateien, Schritte an der Datenbank oder Textbausteine; die Meldung nennt den ersten offenen Schritt. Klicke auf „Starten“. Sie erscheint auch, wenn du die Seite „Aufräumen“ sehr lange offen gelassen hast; dann geht es nach kurzer Zeit dort weiter.
- „Die Skripte des Updaters wurden nicht geladen“: JavaScript ist aus, oder ein Werbeblocker oder der Webserver hält die Skripte zurück. Behebe das und lade die Seite neu, oder beende das Update auf der Konsole mit `php recovery/update/index.php`.
