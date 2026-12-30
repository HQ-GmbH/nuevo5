# Vorbereitung der Beta

## CHANGELOG: Hinzugefügt
- **Hinweise für die Testversion 1.0.0-beta** (2026-12-31; neu `docs/BETA.md`; `README.md`, `docs/RELEASE-CHECKLISTE.md`, `docs/ROADMAP.md`): Wofür sie da ist, Voraussetzungen, Installation, Umstieg an einer Kopie, bekannte Lücken und wie man Fehler meldet.
  *Notes for the test version 1.0.0-beta: purpose, requirements, installation, migration of a copy, known gaps and how to report bugs.*
- **Paket für neue Shops** (2026-12-31; `build/update/package.sh`, `build/update/README.md`): Neben dem Paket für Umstieg und Updates entsteht `nuevo5-<Version>-installation.zip`. Beide enthalten jetzt die Lizenztexte der Bibliotheken und Prüfsummen der Programmdateien.
  *The package script also builds an archive for new shops. Both archives contain the licence texts of the libraries and checksums of the program files.*

## CHANGELOG: Geändert
- **Vorabversionen nur für Testshops** (2026-12-31; `engine/Nuevo5/Components/Update/SoftwareUpdates.php`, `Nuevo5Version.php`, `build/update/update.php`): Ein Shop mit einer stabilen Version bekommt nie eine Beta oder einen Release Candidate angeboten. Shops mit einer Vorabversion bekommen die nächste und danach die stabile Version.
  *Shops with a stable version are never offered a beta or release candidate. Shops with a pre-release get the next one and then the stable version.*
- **Version von nuevo5 sichtbar** (2026-12-31; `engine/Nuevo5/AdminApi/Controller/SystemInfoController.php`, `engine/Shopware/Controllers/Backend/Index.php`, `engine/Shopware/Components/Console/Application.php`, `themes/Backend/ExtJs/backend/index/controller/main.js`, `admin-app/src/features/system-info/VersionsTab.vue`): Systeminfo, „Über nuevo5“ und die Konsole nennen die Version von nuevo5, `GET /v1/system/versions` das neue Feld `version`.
  *System information, "About nuevo5" and the console show the version of nuevo5; `GET /v1/system/versions` has the new field `version`.*

## CHANGELOG: Behoben
- **Neuinstallation aus dem Paket** (2026-12-31; neu `recovery/install/src/Service/DatabaseMigrations.php`; `recovery/install/src/ContainerProvider.php`, `recovery/install/src/app.php`, `recovery/install/src/Command/InstallCommand.php`, `recovery/install/assets/javascript/jquery.installer.js`): Der Installer erwartete einen Datenbank-Abzug, den kein Paket enthielt. Er richtet die Datenbank jetzt aus `_sql/install/latest.sql` ein und führt danach die Migrationen aus, im Browser und auf der Konsole.
  *Installation from the package: the installer expected a database dump that no package contained. It now uses `_sql/install/latest.sql` and runs the migrations, in the browser and on the console.*
- **Plugins sehen im Paket die Version 5.7.20** (2026-12-31; `build/update/package.sh`): Der Bau trägt sie in `engine/Shopware/Kernel.php` ein. Vorher blieb der Platzhalter stehen, und eigene Versionsprüfungen von Plugins konnten fehlschlagen.
  *Plugins see version 5.7.20 in packages: the build enters it in the kernel. Before, the placeholder stayed and version checks of plugins could fail.*
- **Gelöschte Dateien ab dem zweiten Paket** (2026-12-31; `build/update/package.sh`): Die Liste für den Updater berücksichtigt mehrere frühere Versionen, damit Umstieg und Update aus demselben Paket aufräumen.
  *The list of deleted files covers several earlier versions, so that migration and update clean up with the same package.*
- **Installer, Updater und Umstieg mit Datenbank-Socket** (2026-12-31; `recovery/install/src/app.php`, `recovery/update/src/Utils.php`, `tools/umstieg/nuevo5-umstieg.php`, `tools/umstiegs-check/nuevo5-umstiegs-check.php`): Steht in `config.php` ein `socket`, wie ihn der Installer einträgt, verbinden sie sich darüber. Vorher sprachen sie den Standard-Datenbankserver der Maschine an, und das Update brach mit einer Fehlermeldung ab. Der Installer im Browser fragte nach dem Socket, benutzte ihn aber nicht.
  *If `config.php` contains a `socket`, as written by the installer, the updater and the migration tools now use it. Before, they contacted the default database server of the machine and the update stopped with an error. The installer in the browser asked for the socket but did not use it.*
- **Plugin-Konfiguration auf dem Handy** (2026-12-31; `admin-app/src/features/plugins/PluginConfigView.vue`, `i18n.ts`): Der Knopf zum klassischen Backend ist nicht mehr abgeschnitten.
  *Plugin configuration on phones: the button that opens the classic backend is no longer cut off.*

## HANDBUCH: Entwicklung und Betrieb
### Pakete und Vorabversionen
- Zwei Versionen: die von nuevo5 (`Nuevo5Version`, Anzeige und Updates) und die der Plugins (`shopware.release.version`, immer 5.7.20). Im Repository stehen Platzhalter, `build/update/package.sh` ersetzt sie.
- Vorabversionen (`-alpha.N`, `-beta.N`, `-rc.N`) bietet die Suche nur Shops an, die selbst eine haben. Eine Einstellung dafür gibt es nicht.
- Anleitung: [`build/update/README.md`](../../build/update/README.md), Hinweise für Tester: [`docs/BETA.md`](../BETA.md).
