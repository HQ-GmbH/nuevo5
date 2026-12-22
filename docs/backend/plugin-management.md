# Modul „Plugin-Verwaltung“

Modulname `plugin-management`. Endpunkte: [`../admin-api/plugin-management.md`](../admin-api/plugin-management.md). Erweitert die Plugin-Liste und die Konfiguration des Moduls `plugin-config` ([`../admin-api/plugin-config.md`](../admin-api/plugin-config.md)) um Installieren, Aktualisieren, Entfernen, Hochladen und den Notfall-Zugang. Ersetzt die lokalen Teile des Ext-JS-Moduls `plugin_manager`; die Seiten sind eine Vorschau, das klassische Modul bleibt erreichbar. Eine Verbindung zu einem Store gibt es nicht.

Oberfläche: `admin-app/src/features/plugins/` mit `PluginsView.vue` (Liste, abgesicherter Modus), `PluginView.vue` (ein Plugin), `PluginUploadView.vue` (Hochladen in drei Schritten) und `PluginRescueView.vue` (Notfall-Seite).

## Dienste

Alle in `engine/Nuevo5/AdminApi/Plugin/`, angemeldet in `DependencyInjection/admin-api/plugin-management.xml`.

| Klasse | Aufgabe |
|---|---|
| `PluginDirectories` | Orte der Plugins (`custom/plugins`, `custom/project`, `Local`, `Community`), Verschieben, Ablage und Rückholen der vorigen Dateien, Löschen ohne Verknüpfungen zu folgen |
| `PluginPackageInspector` | prüft ZIP-Datei und entpackten Ordner, ohne Code des Plugins auszuführen |
| `PluginUploads` | Upload, Ergebnis der Prüfung, Übernehmen; auch für Paketquellen |
| `PluginRecords` | Zeilen aus `s_core_plugins` |
| `PluginDetails` | Antwort des Details, mit `PluginDependencies` und den Folgen einer Deinstallation |
| `PluginActions` | führt eine Aktion über den `InstallerService` des Kerns aus und fängt ab, was das Plugin dabei anrichtet |
| `PluginSafeMode` | abgesicherter Modus (`s_core_plugins.in_safe_mode`, wie im klassischen Backend) |
| `PluginRescue` | Ausschalten und Zurücknehmen ohne Code des Plugins |

## Aktionen

`PluginActions` nutzt denselben `InstallerService` wie das klassische Backend und `sw:plugin:*`. Ereignisse und Methoden der Plugins (`install()`, `update()`, `uninstall()`, …) laufen also unverändert. Drum herum:

- `ShopLock` lässt nur eine Aktion gleichzeitig zu (`busy`).
- Ausgaben des Plugins landen nicht in der Antwort. Eine offen gelassene Transaktion wird zurückgerollt.
- Eine Ausnahme wird zu `422` / `plugin_failed`. Den Text sieht der Benutzer nur, wenn das Plugin ihn selbst geschrieben hat; Pfade, SQL und Programmfehler stehen nur im Log.
- Beendet das Plugin die Anfrage (`exit`, schwerer Fehler), antwortet eine Shutdown-Funktion mit `500` / `plugin_aborted`. Die Oberfläche erklärt das und bietet an, das Plugin auszuschalten.
- Scheitert eine Aktualisierung, ist das Plugin danach so aktiv wie vorher. Beendet es dabei die Anfrage, bleibt es aus.
- Fehlen die Dateien eines aktiven Plugins, lässt es sich ohne seinen Code ausschalten.
- Nach Installieren, Einschalten und Aktualisieren liest `ThemeFileManager::refresh()` die Themes eines aktiven Plugins ein. Der Shop kennt nur Themes aktiver Plugins; scheitert das Einlesen, gilt die Aktion trotzdem und die Oberfläche weist darauf hin (`themes`).
- Deinstallieren ist gesperrt, solange ein Shop ein Theme des Plugins nutzt oder ein anderes Theme davon erbt (`theme_in_use`), denn die Themes gehen mit.
- Caches leert der Server nicht selbst. `caches` nennt, was das Plugin verlangt; die Oberfläche fragt mit `askToClearCaches()`.

„Neu installieren“ hat keinen eigenen Endpunkt. Die Oberfläche sendet Deinstallieren (mit Daten, wenn das Plugin sie behalten kann), Installieren und, wenn es vorher aktiv war, Aktivieren als einzelne Anfragen: So arbeitet jede mit einem frischen Container.

## Upload

1. `POST /plugin-uploads`: eigenes Recht `upload` und bestätigtes Passwort. Geprüft wird vor dem Entpacken (Größe, Zahl und Größe der Einträge, Pfade, Verknüpfungen, genau ein Ordner), dann wird in einen eigenen Ordner unter `plugin_management.directory` entpackt und dort weiter geprüft: Name frei und kein Plugin des Shops, Hauptklasse, `plugin.xml`, Mindest- und Höchstversion, Syntax der PHP-Dateien, Version im Vergleich zur installierten.
2. Die Oberfläche zeigt das Ergebnis. Bis hier ist am Shop nichts geändert.
3. `POST /plugin-uploads/{id}/apply` prüft noch einmal, legt vorhandene Dateien zur Seite und verschiebt den Ordner an seinen Platz. Mit Hinweisen (`warning`) nur mit `force`.
4. `POST /plugins/refresh` nimmt das Plugin in die Liste auf; danach Installieren oder Aktualisieren.

Nicht übernommene Uploads löscht der nächste Upload nach einer Stunde. Die Prüfung erkennt Fehler, keinen bösartigen Code. Die Regeln für das Archiv teilen sich Plugins, Themes und Plugin-Umstellung (`SafeZipExtractor`); `ArchiveProblem` macht aus einer Ablehnung `archive_invalid` mit einem Grund, zu dem die Oberfläche einen Text hat (`archive.*` in `i18n/shared.ts`). Das klassische Backend hat keinen eigenen Upload mehr, sein Knopf „Plugin hochladen“ führt auf diese Seite.

Ein Schalter für Plugins und Themes in beiden Backends:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
// config.php
'nuevo5_code_upload' => [
    'enabled' => false,
],
```

`plugin_management.directory` darf nicht über HTTP erreichbar sein; die Vorgabe `var/plugin-management` ist gesperrt.

## Notfall-Zugang

Ein Plugin wird bei jeder Anfrage geladen, ein Fehler darin hält deshalb Shop und Backend an. Damit es sich trotzdem ausschalten lässt:

- `Shopware\Kernel::bootFor()` startet für `/v1/plugin-rescue` einen Container ohne zusätzliche Plugins (`bootWithoutPlugins()`), mit eigenem Namen im Cache. Die Startseite von `/admin/` wird ausgeliefert, bevor der Container entsteht.
- Antwortet `GET /v1/me` mit einem Serverfehler, öffnet der Router die Seite `/plugin-rescue`. Sie braucht eine bestehende Anmeldung und das Recht `install`.
- Ohne Anmeldung hilft die Konsole: `php bin/console nuevo5:plugin:rescue` zeigt die Plugins, mit Namen schaltet der Befehl eines aus, mit `--withdraw` nimmt er auch die Dateien zurück, mit `--all` startet er den abgesicherten Modus.

Beim Ausschalten auf diesem Weg läuft kein Code des Plugins, also auch nicht `deactivate()`.

## Erweiterungspunkte

Zwei Schnittstellen in `Plugin/Extension/`. Ohne Dienst dafür zeigt die Oberfläche nichts davon.

| Schnittstelle | Tag | Aufgabe |
|---|---|---|
| `PluginPackageSource` | `nuevo5.plugin_package_source` | nennt eine Version eines Plugins und schreibt sie als ZIP-Datei in eine vorgegebene Datei; danach folgt dieselbe Prüfung wie beim Upload |
| `PluginLicenceProvider` | `nuevo5.plugin_licence_provider` | Lizenzzustand eines Plugins: gültig, läuft ab, abgelaufen, fehlt; reine Anzeige, nichts wird gesperrt |

Beide werden beim Öffnen eines Plugins gefragt und müssen schnell antworten. Fehler werden protokolliert und übergangen.

## Vergleich mit dem klassischen Modul

| Klassisch | Neu |
|---|---|
| Liste mit Suche, Gruppen nach Zustand | Seite „Plugins“ mit Ansichten je Zustand; Bestandteile des Shops getrennt |
| Plugin-Ordner bei jedem Laden der Liste einlesen | beim Öffnen der Seite (`POST /plugins/refresh`) |
| Installieren, Aktivieren, Deaktivieren, Aktualisieren | Seite des Plugins, mit Rückfrage und Folgen |
| Deinstallieren mit oder ohne Daten | ein Dialog mit beiden Möglichkeiten; ohne Daten nur mit Passwort |
| Neu installieren | ebenda |
| Löschen | nur nach der Deinstallation, mit Passwort |
| Plugin hochladen | Seite „Plugin hochladen“, mit Prüfung vor dem Übernehmen |
| Sicherheitsmodus | „Abgesicherter Modus“; erfasst alle Plugins, die nicht zum Shop gehören, ohne Ausnahme nach Namen |
| Beschreibung, Änderungen, Symbol | Seite des Plugins |
| Konfigurieren | Seite „Plugin-Konfiguration“; Formulare mit eigenem Ext-JS-Code bleiben klassisch |
| Store, Konto, Lizenzen, Bewertungen, Bilder aus dem Store | entfällt; siehe Erweiterungspunkte |

## Tests

`tests/Unit/AdminApi/Plugin*Test.php`, `tests/Functional/AdminApi/PluginManagementApiTest.php`, `PluginRescueKernelTest.php` und `admin-app/tests/plugin-management.test.ts`. Sie legen eigene Plugins in temporären Ordnern an und fassen vorhandene nicht an.
