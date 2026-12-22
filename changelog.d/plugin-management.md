# Plugin-Verwaltung

## CHANGELOG: Hinzugefügt
- **Plugins im neuen Backend verwalten (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Plugin/`, `engine/Nuevo5/AdminApi/Controller/PluginManagementController.php`, `PluginUploadController.php`, `PluginRescueController.php`, `engine/Nuevo5/Commands/PluginRescueCommand.php`, `var/plugin-management/`, Seiten in `admin-app/src/features/plugins/`; geändert `engine/Shopware/Kernel.php`, `engine/Shopware/Components/HttpCache/AppCache.php`, `engine/Shopware/Components/Plugin/Namespace.php`, `engine/Shopware/Configs/Default.php`, `engine/Shopware/Controllers/Backend/PluginInstaller.php`, `PluginManager.php`, `engine/Nuevo5/AdminApi/Audit/ChangeLog.php`, `bin/console`; neu `engine/Nuevo5/AdminApi/Http/ArchiveProblem.php`, `admin-app/src/archive.ts`): Installieren, Aktivieren, Aktualisieren, neu installieren, Deinstallieren mit oder ohne Daten, Löschen, abgesicherter Modus und Hochladen mit Prüfung vor dem Übernehmen. Legt ein Plugin den Shop lahm, lässt es sich über eine Notfall-Seite oder mit `nuevo5:plugin:rescue` ausschalten. Themes eines Plugins sind nach dem Aktivieren sofort im Theme-Manager auswählbar; solange ein Shop eines davon nutzt, lässt sich das Plugin nicht deinstallieren. `nuevo5_code_upload.enabled` schaltet das Hochladen von Plugins und Themes in beiden Backends ab.
  *New backend: manage plugins (preview): one switch for uploading plugins and themes, install, activate, update, reinstall, uninstall with or without data, delete, safe mode, and upload with checks before anything is put in place. A plugin that stops the shop can be switched off on an emergency page or with a console command.*

## CHANGELOG: Geändert
- **Klassischer Plugin-Manager: Hochladen im neuen Backend** (2026-12-22; `engine/Shopware/Controllers/Backend/PluginInstaller.php`, `PluginManager.php`, `themes/Backend/ExtJs/backend/plugin_manager/app.js`, `controller/plugin.js`, `view/account/upload.js`, `snippets/backend/plugin_manager/translation.ini`): „Plugin hochladen“ führt auf die Seite des neuen Backends, die das Paket prüft und das Passwort abfragt. Die Aktion `PluginInstaller/upload` nimmt keine Datei mehr an.
  *Classic plugin manager: “Upload plugin” leads to the page of the new backend, which checks the package and asks for the password. The action `PluginInstaller/upload` no longer accepts a file.*
- **ZIP-Dateien von Plugins, Themes und der Plugin-Umstellung werden gleich geprüft** (2026-12-22; `engine/Nuevo5/PluginMigration/Archive/`, `engine/Nuevo5/PluginMigration/Job/MigrationJobException.php`, `engine/Nuevo5/Components/Filesystem/ZipEntries.php`, `engine/Nuevo5/AdminApi/Theme/ThemeArchive.php`, `engine/Shopware/Controllers/Backend/Theme.php`): Die Oberfläche nennt den Grund einer Ablehnung auf Deutsch und Englisch. Die Plugin-Umstellung meldet in der Admin-API `archive_invalid` statt `invalid_archive`. Auch ihre übrigen Fehler erscheinen in der Sprache der Oberfläche; bei `not_installable` und `install_failed` nennt `reason` Ordner oder technische Meldung.
  *ZIP files of plugins, themes and the plugin migration pass the same checks, and the reason of a refusal is shown in German and English. The plugin migration answers `archive_invalid` instead of `invalid_archive`.*

## CHANGELOG: Sicherheit und Datenschutz
- **Klassischer Plugin-Manager: Löschen und Rechte** (2026-12-22; `engine/Shopware/Controllers/Backend/PluginInstaller.php`, `PluginManager.php`): Beim Löschen eines Plugins verschwinden nur Dateien in seinem Ordner; Eintrag und Lizenz bleiben, wenn das Löschen scheitert. Angaben zu Plugins brauchen das Recht `pluginmanager` / `read`.
  *Classic plugin manager: deleting a plugin only removes files in its directory, and keeps its entry and licence if that fails. Information on plugins needs the privilege `pluginmanager` / `read`.*

## FEATURELISTE: Backend
| Plugins im neuen Backend verwalten (Vorschau): installieren, aktualisieren, entfernen, ZIP-Datei mit Prüfung hochladen, abgesicherter Modus, Notfall-Seite und Konsolenbefehl für Plugins, die den Shop anhalten | in Arbeit | Betreiber, Plugin-Anbieter | 2026-12-22 | [Plugins verwalten](docs/handbuch/STICHPUNKTE.md#plugins-verwalten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Plugins verwalten im neuen Backend
<a id="plugins-verwalten"></a>
- Was: Plugins installieren, einschalten, aktualisieren und entfernen; neue Plugins als ZIP-Datei hochladen.
- Wo: neues Backend → Einstellungen → „Plugin Manager (Vorschau)“. Der klassische Plugin-Manager bleibt erreichbar.
- Neues Plugin: „Plugin hochladen“, ZIP-Datei wie vom Hersteller geliefert wählen, Ergebnis der Prüfung lesen, übernehmen, installieren, aktivieren. Beim Prüfen ändert sich am Shop noch nichts.
- Nur Plugins aus vertrauenswürdiger Quelle hochladen: Ein Plugin hat Zugriff auf den ganzen Shop. Die Prüfung findet Fehler, keine bösen Absichten.
- Neue Version: genauso hochladen, danach „Aktualisieren“. Vorher eine Datensicherung anlegen; zurück zur alten Version geht es sonst oft nicht.
- Vorübergehend ausschalten: „Deaktivieren“. Einstellungen und Daten bleiben.
- Deinstallieren: „Daten behalten“ hebt Einstellungen und Daten für später auf, „Daten löschen“ entfernt sie endgültig und verlangt das Passwort. Manche Plugins können ihre Daten nicht behalten; der Dialog sagt das vorher.
- Dateien löschen: erst nach der Deinstallation möglich.
- Abgesicherter Modus: schaltet alle zusätzlichen Plugins auf einmal aus und beim Beenden dieselben wieder ein. So zeigt sich, ob ein Plugin eine Störung verursacht. Auch Kunden merken das, etwa bei Zahlungsarten.
- Nichts geht mehr: `/admin/plugin-rescue` öffnen (die Seite erscheint meist von selbst) und das zuletzt geänderte Plugin ausschalten. Hilft das nicht, „Dateien zurücknehmen“. Ohne Anmeldung auf dem Server im Ordner des Shops: `php bin/console nuevo5:plugin:rescue`.
- Rechte: Ressource „pluginmanager“ mit den Rechten zum Ansehen, Installieren, Aktualisieren und Hochladen. Das Recht zum Hochladen ist so mächtig wie Administratorrechte; nur wenigen geben.
- Hochladen ganz abschalten: in `config.php` `'nuevo5_code_upload' => ['enabled' => false]`. Gilt für Plugins und Themes in beiden Backends.
- „Plugin hochladen“ im klassischen Plugin-Manager öffnet die neue Seite. Eventuell ist dort zuerst eine Anmeldung nötig; danach die Liste im klassischen Plugin-Manager neu laden.
- Themes eines Plugins stehen nach dem Aktivieren im Theme-Manager. Deinstallieren geht erst, wenn kein Shop und kein anderes Theme sie mehr braucht.
- Noch im klassischen Backend: Konfigurationsformulare mit eigenen Schaltflächen oder eigenem Code des Plugins.

## HANDBUCH: Plugin-Anbieter
### Plugins hochladen: was geprüft wird
- Die ZIP-Datei enthält genau einen Ordner mit dem technischen Namen des Plugins. Verknüpfungen und Pfade nach außen werden abgelehnt.
- Neues Format: Klasse `<Name>\<Name>` in `<Name>/<Name>.php`, dazu `plugin.xml` mit Version, Hersteller und Mindest-/Höchstversion. Altes Format: `Frontend|Backend|Core/<Name>/Bootstrap.php`.
- PHP-Dateien müssen mit der PHP-Version des Servers lesbar sein. Fehler in `vendor` und ähnlichen Ordnern sind nur ein Hinweis.
- Meldungen von `install()`, `update()` und den übrigen Methoden erscheinen als reiner Text; HTML wird entfernt. Fehler als Ausnahme mit verständlichem Text werfen, nicht mit `exit` enden.
- Erweiterungspunkte für Paketquellen und Lizenzzustand: `docs/backend/plugin-management.md`.

### Plugin-Konfiguration im neuen Backend
<!-- ersetzt -->
- Plugin-Liste: im neuen Backend unter „Plugins“ (Stand 17.12.2026, Schritt C2b), mit Suche nach Name, Bezeichnung und Hersteller, Filtern „Aktiv“, „Installiert“, „Konfiguration“ und Sortierung per Klick auf die Spaltenköpfe. Installieren, Aktualisieren und Entfernen: Abschnitt „Plugins verwalten im neuen Backend“ (seit 22.12.2026).
- Was: Einstellungen installierter Plugins aus ihrer `config.xml` im neuen Backend unter „Plugin-Konfiguration“ (Stand 17.12.2026, Schritt C2a). Das Formular entsteht automatisch aus der Beschreibung des Plugins; Plugins brauchen dafür keinen eigenen Code.
- Shops: Auswahl des Shops über dem Formular. Felder ohne eigenen Wert sind als „geerbt“ markiert; „Zurücksetzen“ entfernt den eigenen Wert des Shops. Einstellungen für alle Shops sind nur im Hauptshop änderbar.
- Passwörter: werden nie angezeigt, auch nicht im Netzwerkverkehr. Leer lassen behält das gespeicherte Passwort.
- Datum, Uhrzeit und Intervall (seit 17.12.2026): im neuen Backend bearbeitbar. Gespeichert wird genau wie im klassischen Backend: Datum als `2026-12-17T00:00:00`, Datum mit Uhrzeit als `2026-12-17T10:30:00` (Ortszeit des Browsers, ohne Zeitzone), Uhrzeit als `2008-01-01T10:30:00` (das Ext-JS-Zeitfeld rechnet vom 1.1.2008), Intervall in Sekunden. Plugins lesen also unverändert dieselben Werte. Intervall: Auswahl wie im klassischen Backend (2 Minuten bis 1 Woche) oder eigene Sekundenzahl. Fundstelle: `engine/Nuevo5/AdminApi/Form/ConfigValueFormat.php`.
- HTML-Felder (seit 17.12.2026): Editor mit Symbolleiste (Fett, Kursiv, Unterstrichen, Durchgestrichen, Überschriften, Listen, Zitat, Link, Rückgängig) und Umschalter „HTML-Quelltext“. Gespeichert wird wie im klassischen Backend ungefiltert, was im Feld steht.
  - Der Editor selbst erzeugt kein Script, keine Styles und keine Event-Attribute (`onclick` usw.); Links nur zu Webadressen, `mailto:`, `tel:` und Pfaden im Shop. Im Quelltext kann weiterhin beliebiges HTML eingegeben werden; wer das Recht „config“ hat, kann also wie bisher auch Script in die Ausgabe des Plugins bringen.
  - Bilder, Tabellen und Ausrichtung kann der Editor auch (seit 22.12.2026). Enthält ein Wert anderes Markup, das er nicht kennt (z. B. Kommentare oder weitere Styles), öffnet das Feld im Quelltext und der Umschalter bleibt gesperrt. Ein Hinweis nennt das Markup. Grund: Der Editor würde es beim Speichern entfernen.
  - Beim Speichern aus dem Editor wird das Markup vereinheitlicht, z. B. `<b>` zu `<strong>`. Felder, die nicht geändert werden, bleiben unverändert.
  - Bibliothek: Tiptap 3 (MIT), lokal ausgeliefert, kein CDN. Fundstellen: `admin-app/src/components/HtmlEditor.vue`, `admin-app/src/html.ts`.
- Nicht im neuen Backend: Medienauswahl, Baumauswahl, Schaltflächen und Felder mit eigenem Ext-JS-Code. Ein Hinweis nennt sie und führt zum Plugin-Manager im klassischen Backend.
- Rechte: wie im klassischen Backend das Recht „config“ (lesen bzw. ändern).
- Über die Admin-API: `GET`/`PUT /admin-api/v1/plugins/{name}/config`, auch mit Zugangsschlüssel. Einzelheiten: `docs/admin-api/plugin-config.md`.

<a id="kunden-vorschau"></a>
